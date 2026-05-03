<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/ui.php';

if (isset($_SESSION['user_id'])) {
    if (!securityEnforceSession()) {
        header('Location: logout.php');
        exit;
    }

    if ((string) ($_SESSION['role'] ?? '') === 'admin') {
        header('Location: admin/index.php');
    } else {
        header('Location: dashboard.php');
    }
    exit;
}

$errors = [];
$oldIdentity = '';
$authMode = 'user';
$csrfToken = securityGetCsrfToken('auth_form');

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function normalizePhoneInput(string $phoneInput): string
{
    $phone = preg_replace('/[\s\-\(\)\.]/', '', $phoneInput) ?? '';
    if (strpos($phone, '00') === 0) {
        $phone = '+' . substr($phone, 2);
    }

    return $phone;
}

function loginPhoneCandidates(string $identity): array
{
    $phone = normalizePhoneInput($identity);
    if (!preg_match('/^\+?[0-9]{10,15}$/', $phone)) {
        return [];
    }

    $candidates = [$phone];
    if (strpos($phone, '+') === 0) {
        $digitsOnly = substr($phone, 1);
        if ($digitsOnly !== '') {
            $candidates[] = $digitsOnly;
        }
    } else {
        $candidates[] = '+' . $phone;
    }

    return array_values(array_unique($candidates));
}

if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
    $_SESSION['login_block_until'] = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedMode = (string) ($_POST['auth_mode'] ?? 'user');
    $authMode = $postedMode === 'admin' ? 'admin' : 'user';

    $csrfPosted = (string) ($_POST['csrf_token'] ?? '');
    if (!securityVerifyCsrfToken($csrfPosted, 'auth_form')) {
        $errors[] = 'Invalid request token. Refresh the page and try again.';
    }

    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $rate = rateLimitCheck('login:' . $ip, 12, 300);
    if (!$rate['allowed']) {
        $errors[] = 'Too many login requests. Try again in ' . (int) $rate['retry_after'] . ' seconds.';
    }

    $now = time();
    if (empty($errors) && $_SESSION['login_block_until'] > $now) {
        $waitSeconds = (int) ($_SESSION['login_block_until'] - $now);
        $errors[] = 'Too many attempts. Please wait ' . $waitSeconds . ' seconds and try again.';
    } else {
        $identityInput = trim((string) ($_POST['identity'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $oldIdentity = $identityInput;

        if ($identityInput === '' || $password === '') {
            $errors[] = 'Email/phone and password are required.';
        }

        if (empty($errors)) {
            try {
                $emailCandidates = array_values(array_unique([$identityInput, strtolower($identityInput)]));
                $phoneCandidates = loginPhoneCandidates($identityInput);

                $where = [];
                $params = [];

                foreach ($emailCandidates as $index => $candidate) {
                    $key = ':email_' . $index;
                    $where[] = 'email = ' . $key;
                    $params[$key] = $candidate;
                }

                foreach ($phoneCandidates as $index => $candidate) {
                    $key = ':phone_' . $index;
                    $where[] = 'phone = ' . $key;
                    $params[$key] = $candidate;
                }

                $stmt = $pdo->prepare(
                    'SELECT id, full_name, email, phone, password_hash, role, is_active
                     FROM users
                     WHERE ' . implode(' OR ', $where) . '
                     LIMIT 1'
                );
                $stmt->execute($params);
                $user = $stmt->fetch();

                $hasValidCreds = $user
                    && (int) $user['is_active'] === 1
                    && password_verify($password, $user['password_hash']);

                $roleAllowed = $hasValidCreds
                    && ($authMode !== 'admin' || (string) $user['role'] === 'admin');

                $validLogin = $hasValidCreds && $roleAllowed;

                if (!$validLogin) {
                    $_SESSION['login_attempts']++;
                    if ($_SESSION['login_attempts'] >= 5) {
                        $_SESSION['login_block_until'] = time() + 300;
                        $_SESSION['login_attempts'] = 0;
                    }

                    if ($hasValidCreds && !$roleAllowed) {
                        $errors[] = 'Admin account required for admin login mode.';
                    } else {
                        $errors[] = 'Invalid credentials or inactive account.';
                    }
                } else {
                    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $rehashStmt = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
                        $rehashStmt->execute([
                            ':password_hash' => $newHash,
                            ':id' => (int) $user['id'],
                        ]);
                    }

                    $_SESSION['login_attempts'] = 0;
                    $_SESSION['login_block_until'] = 0;

                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $user['id'];
                    $_SESSION['user_name'] = $user['full_name'];
                    $_SESSION['role'] = $user['role'];

                    if ((string) $user['role'] === 'admin') {
                        header('Location: admin/index.php');
                    } else {
                        header('Location: dashboard.php');
                    }
                    exit;
                }
            } catch (PDOException $e) {
                $errors[] = 'Login failed due to a server issue. Please try again.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | TagSafe</title>
    <?php tagsafeHeadAssets(); ?>
</head>
<body class="ts-page">
    <?php tagsafeRenderNavbar('', 'home'); ?>

    <main class="ts-main">
        <section class="ts-section">
            <div class="ts-container ts-grid ts-grid-2">
                <article class="ts-card ts-reveal" style="padding:24px;">
                    <h1 class="ts-title">Welcome Back</h1>
                    <p class="ts-subtitle">Securely access your TagSafe dashboard and manage QR communication.</p>

                    <div class="ts-form-grid" style="margin-top:14px;">
                        <?php if (isset($_GET['logged_out'])): ?>
                            <div class="alert-ok">You have been logged out.</div>
                        <?php endif; ?>
                        <?php if (isset($_GET['expired'])): ?>
                            <div class="alert-error">Session expired. Please login again.</div>
                        <?php endif; ?>
                        <?php if (!empty($errors)): ?>
                            <div class="alert-error">
                                <?php foreach ($errors as $error): ?>
                                    <div><?php echo e($error); ?></div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <form method="post" action="login.php" novalidate class="ts-form-grid" style="margin-top:12px;">
                        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                        <input type="hidden" name="auth_mode" id="auth_mode" value="<?php echo e($authMode); ?>">

                        <div class="ts-field">
                            <label for="identity">Email or Phone</label>
                            <input id="identity" name="identity" type="text" maxlength="150" required placeholder="name@example.com or +919999999999" value="<?php echo e($oldIdentity); ?>">
                        </div>

                        <div class="ts-field">
                            <label for="password">Password</label>
                            <input id="password" name="password" type="password" required placeholder="Enter password">
                        </div>

                        <label style="display:inline-flex;align-items:center;gap:8px;color:#cbd5e1;font-size:13px;">
                            <input id="admin_mode_toggle" type="checkbox" <?php echo $authMode === 'admin' ? 'checked' : ''; ?> style="width:auto;accent-color:#38bdf8;">
                            Admin Login
                        </label>

                        <div class="actions" style="margin-top:4px;">
                            <button class="ts-btn ts-btn-primary" id="login_submit" type="submit"><?php echo $authMode === 'admin' ? 'Admin Login' : 'Login'; ?></button>
                            <a class="ts-btn ts-btn-outline" href="register.php">Create Account</a>
                            <a class="ts-btn ts-btn-outline" href="forgot_password.php">Forgot Password</a>
                        </div>
                    </form>
                </article>

                <aside class="ts-card ts-reveal" style="padding:24px;">
                    <span class="ts-chip"><i class="fa-solid fa-shield-halved"></i> Privacy-first contact relay</span>
                    <h2 class="ts-title" style="margin-top:14px;">TagSafe QR-Based Anonymous Contact Platform</h2>
                    <p class="ts-subtitle">TagSafe lets anyone reach asset owners using QR scan flow while keeping personal phone numbers protected.</p>
                    <div class="ts-grid" style="margin-top:14px;">
                        <div class="ts-card" style="padding:14px;background:rgba(15,23,42,.55);">
                            <strong>Instant reachability</strong>
                            <p class="ts-muted" style="margin:6px 0 0;">Calls and messages can be initiated in seconds through secure relay flow.</p>
                        </div>
                        <div class="ts-card" style="padding:14px;background:rgba(15,23,42,.55);">
                            <strong>Admin mode supported</strong>
                            <p class="ts-muted" style="margin:6px 0 0;">Use the admin toggle only when signing in with an admin account.</p>
                        </div>
                    </div>
                </aside>
            </div>
        </section>
    </main>

    <?php tagsafeRenderFooter(); ?>

    <script>
        (function () {
            var toggle = document.getElementById('admin_mode_toggle');
            var modeInput = document.getElementById('auth_mode');
            var submitBtn = document.getElementById('login_submit');
            if (!toggle || !modeInput || !submitBtn) {
                return;
            }

            function syncMode() {
                var admin = toggle.checked;
                modeInput.value = admin ? 'admin' : 'user';
                submitBtn.textContent = admin ? 'Admin Login' : 'Login';
            }

            toggle.addEventListener('change', syncMode);
            syncMode();
        }());
    </script>
    <?php tagsafeMainScript(); ?>
</body>
</html>


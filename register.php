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
$old = [
    'full_name' => '',
    'email' => '',
    'phone' => '',
];
$csrfToken = securityGetCsrfToken('register_form');

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function strLenSafe(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }

    return strlen($value);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfPosted = (string) ($_POST['csrf_token'] ?? '');
    if (!securityVerifyCsrfToken($csrfPosted, 'register_form')) {
        $errors[] = 'Invalid request token. Refresh the page and try again.';
    }

    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $rate = rateLimitCheck('register:' . $ip, 6, 600);
    if (!$rate['allowed']) {
        $errors[] = 'Too many registration attempts. Try again in ' . (int) $rate['retry_after'] . ' seconds.';
    }

    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phoneInput = trim((string) ($_POST['phone'] ?? ''));
    $phone = preg_replace('/[\s\-\(\)\.]/', '', $phoneInput) ?? '';
    if (strpos($phone, '00') === 0) {
        $phone = '+' . substr($phone, 2);
    }
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    $old['full_name'] = $fullName;
    $old['email'] = $email;
    $old['phone'] = $phoneInput;

    if (strLenSafe($fullName) < 3 || strLenSafe($fullName) > 100) {
        $errors[] = 'Full name must be between 3 and 100 characters.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }

    if (!preg_match('/^\+?[0-9]{10,15}$/', $phone)) {
        $errors[] = 'Enter a valid phone number with 10 to 15 digits.';
    }

    $strongPassword = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^a-zA-Z0-9]).{8,72}$/';
    if (!preg_match($strongPassword, $password)) {
        $errors[] = 'Password must be 8+ chars and include uppercase, lowercase, number, and symbol.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Password and confirm password do not match.';
    }

    if (empty($errors)) {
        try {
            $check = $pdo->prepare('SELECT id FROM users WHERE email = :email OR phone = :phone LIMIT 1');
            $check->execute([
                ':email' => $email,
                ':phone' => $phone,
            ]);

            if ($check->fetch()) {
                $errors[] = 'Email or phone is already registered.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                $insert = $pdo->prepare(
                    'INSERT INTO users (full_name, email, phone, password_hash, role, is_active)
                     VALUES (:full_name, :email, :phone, :password_hash, :role, :is_active)'
                );

                $insert->execute([
                    ':full_name' => $fullName,
                    ':email' => $email,
                    ':phone' => $phone,
                    ':password_hash' => $passwordHash,
                    ':role' => 'user',
                    ':is_active' => 1,
                ]);

                $userId = (int) $pdo->lastInsertId();

                session_regenerate_id(true);
                $_SESSION['user_id'] = $userId;
                $_SESSION['user_name'] = $fullName;
                $_SESSION['role'] = 'user';

                header('Location: dashboard.php');
                exit;
            }
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '42S02') {
                $errors[] = 'Database tables are missing. Import your project SQL schema first.';
            } else {
                $errors[] = 'Registration failed due to a server issue. Please try again.';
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
    <title>Register | TagSafe</title>
    <?php tagsafeHeadAssets(); ?>
</head>
<body class="ts-page">
    <?php tagsafeRenderNavbar('', 'home'); ?>

    <main class="ts-main">
        <section class="ts-section">
            <div class="ts-auth-wrap">
                <article class="ts-card ts-auth-card ts-reveal">
                    <div class="ts-auth-head">
                        <h1 class="ts-title">Create Your TagSafe Account</h1>
                        <p class="ts-subtitle">Start securing your vehicles and assets with private QR-based contact.</p>
                    </div>

                    <?php if (!empty($errors)): ?>
                        <div class="alert-error" style="margin-bottom:12px;">
                            <?php foreach ($errors as $error): ?>
                                <div><?php echo e($error); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="register.php" novalidate class="ts-form-grid">
                        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

                        <div class="ts-field">
                            <label for="full_name">Full Name</label>
                            <input id="full_name" name="full_name" type="text" maxlength="100" required value="<?php echo e($old['full_name']); ?>" placeholder="Vikas Patil">
                        </div>

                        <div class="ts-field">
                            <label for="email">Email</label>
                            <input id="email" name="email" type="email" maxlength="150" required value="<?php echo e($old['email']); ?>" placeholder="vikas@example.com">
                        </div>

                        <div class="ts-field">
                            <label for="phone">Phone</label>
                            <input id="phone" name="phone" type="tel" maxlength="20" required value="<?php echo e($old['phone']); ?>" placeholder="+919999999999">
                        </div>

                        <div class="ts-field">
                            <label for="password">Password</label>
                            <input id="password" name="password" type="password" minlength="8" required placeholder="Create strong password">
                        </div>

                        <div class="ts-field">
                            <label for="confirm_password">Confirm Password</label>
                            <input id="confirm_password" name="confirm_password" type="password" minlength="8" required placeholder="Repeat password">
                        </div>

                        <button type="submit" class="ts-btn ts-btn-primary">Register</button>
                    </form>

                    <div class="ts-auth-links">
                        Already have an account? <a href="login.php">Login here</a>
                    </div>
                </article>
            </div>
        </section>
    </main>

    <?php tagsafeRenderFooter(); ?>
    <?php tagsafeMainScript(); ?>
</body>
</html>


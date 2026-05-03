<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/mailer.php';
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
$success = '';
$oldIdentity = '';
$csrfToken = securityGetCsrfToken('forgot_password_form');
$otpSessionKey = 'forgot_password_otp';
$otpTtlSeconds = 600;
$maxVerifyAttempts = 5;

$pendingOtp = $_SESSION[$otpSessionKey] ?? null;
$emailOtpInput = '';

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function forgotPhoneCandidates(string $identity): array
{
    $phone = preg_replace('/[\s\-\(\)\.]/', '', $identity) ?? '';
    if (strpos($phone, '00') === 0) {
        $phone = '+' . substr($phone, 2);
    }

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

function forgotGenerateOtp(): string
{
    return (string) random_int(100000, 999999);
}

function forgotHashOtp(string $otp): string
{
    $salt = securityUserAgentHash();
    return hash('sha256', $otp . '|' . $salt);
}

function forgotMaskEmail(string $email): string
{
    $email = trim($email);
    if ($email === '' || strpos($email, '@') === false) {
        return 'your email';
    }

    [$local, $domain] = explode('@', $email, 2);
    if ($local === '') {
        $localMasked = '***';
    } elseif (strlen($local) <= 2) {
        $localMasked = substr($local, 0, 1) . '*';
    } else {
        $localMasked = substr($local, 0, 2) . str_repeat('*', max(1, strlen($local) - 2));
    }

    return $localMasked . '@' . $domain;
}

function forgotSendEmailOtp(string $email, string $otp): array
{
    $to = trim($email);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Invalid user email for OTP delivery.'];
    }

    $subject = 'TagSafe Password Reset OTP';
    $message = "Your TagSafe password reset OTP is: {$otp}\n\n"
        . "It expires in 10 minutes.\n"
        . "If you did not request this, please ignore this message.";

    return appSendEmail($to, $subject, $message);
}

function forgotFindActiveUser(PDO $pdo, string $identityInput): ?array
{
    $emailCandidates = array_values(array_unique([$identityInput, strtolower($identityInput)]));
    $phoneCandidates = forgotPhoneCandidates($identityInput);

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

    if (empty($where)) {
        return null;
    }

    $findUser = $pdo->prepare(
        'SELECT id, email, is_active
         FROM users
         WHERE ' . implode(' OR ', $where) . '
         LIMIT 1'
    );
    $findUser->execute($params);
    $user = $findUser->fetch();

    if (!$user || (int) $user['is_active'] !== 1) {
        return null;
    }

    return $user;
}

if (is_array($pendingOtp) && ((int) ($pendingOtp['expires_at'] ?? 0) < time())) {
    unset($_SESSION[$otpSessionKey]);
    $pendingOtp = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfPosted = (string) ($_POST['csrf_token'] ?? '');
    if (!securityVerifyCsrfToken($csrfPosted, 'forgot_password_form')) {
        $errors[] = 'Invalid request token. Refresh the page and try again.';
    }

    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $action = (string) ($_POST['action'] ?? 'send_otp');
    $identityInput = trim((string) ($_POST['identity'] ?? ''));
    $oldIdentity = $identityInput;

    if ($action === 'send_otp') {
        $rate = rateLimitCheck('forgot-password-send:' . $ip, 5, 600);
        if (!$rate['allowed']) {
            $errors[] = 'Too many OTP requests. Try again in ' . (int) $rate['retry_after'] . ' seconds.';
        }

        if ($identityInput === '') {
            $errors[] = 'Email/phone is required.';
        }

        if (empty($errors)) {
            try {
                $user = forgotFindActiveUser($pdo, $identityInput);
                if ($user === null) {
                    $errors[] = 'Account not found or inactive.';
                } else {
                    $email = trim((string) ($user['email'] ?? ''));

                    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $errors[] = 'Your account does not have a valid email address.';
                    }

                    if (empty($errors)) {
                        $emailOtp = forgotGenerateOtp();
                        $emailSendResult = forgotSendEmailOtp($email, $emailOtp);

                        if (!(bool) ($emailSendResult['ok'] ?? false)) {
                            $sendError = trim((string) ($emailSendResult['error'] ?? ''));
                            $errors[] = 'Could not send OTP to your email right now.'
                                . ($sendError !== '' ? ' ' . $sendError : '');
                        } else {
                            $_SESSION[$otpSessionKey] = [
                                'user_id' => (int) $user['id'],
                                'identity' => $identityInput,
                                'email' => $email,
                                'email_otp_hash' => forgotHashOtp($emailOtp),
                                'expires_at' => time() + $otpTtlSeconds,
                                'verify_attempts' => 0,
                            ];

                            $pendingOtp = $_SESSION[$otpSessionKey];
                            $oldIdentity = (string) $identityInput;
                            $success = 'OTP sent to your email. Enter OTP to reset password.';
                        }
                    }
                }
            } catch (PDOException $e) {
                $errors[] = 'Unable to process OTP request right now. Please try again.';
            }
        }
    } elseif ($action === 'verify_reset') {
        $rate = rateLimitCheck('forgot-password-verify:' . $ip, 10, 600);
        if (!$rate['allowed']) {
            $errors[] = 'Too many OTP verification attempts. Try again in ' . (int) $rate['retry_after'] . ' seconds.';
        }

        $pendingOtp = $_SESSION[$otpSessionKey] ?? null;
        if (!is_array($pendingOtp)) {
            $errors[] = 'No active OTP session found. Please request OTP again.';
        }

        $emailOtpInput = trim((string) ($_POST['email_otp'] ?? ''));
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
        $oldIdentity = (string) ($pendingOtp['identity'] ?? $oldIdentity);

        if (!preg_match('/^\d{6}$/', $emailOtpInput)) {
            $errors[] = 'Enter valid 6-digit email OTP.';
        }

        $strongPassword = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^a-zA-Z0-9]).{8,72}$/';
        if (!preg_match($strongPassword, $newPassword)) {
            $errors[] = 'Password must be 8+ chars and include uppercase, lowercase, number, and symbol.';
        }
        if ($newPassword !== $confirmPassword) {
            $errors[] = 'Password and confirm password do not match.';
        }

        if (empty($errors) && is_array($pendingOtp)) {
            if ((int) ($pendingOtp['expires_at'] ?? 0) < time()) {
                unset($_SESSION[$otpSessionKey]);
                $pendingOtp = null;
                $errors[] = 'OTP expired. Please request a new OTP.';
            }
        }

        if (empty($errors) && is_array($pendingOtp)) {
            $attempts = (int) ($pendingOtp['verify_attempts'] ?? 0) + 1;
            $pendingOtp['verify_attempts'] = $attempts;

            $emailValid = hash_equals((string) ($pendingOtp['email_otp_hash'] ?? ''), forgotHashOtp($emailOtpInput));

            if (!$emailValid) {
                $_SESSION[$otpSessionKey] = $pendingOtp;
                $remaining = max(0, $maxVerifyAttempts - $attempts);

                if ($attempts >= $maxVerifyAttempts) {
                    unset($_SESSION[$otpSessionKey]);
                    $pendingOtp = null;
                    $errors[] = 'Too many failed OTP attempts. Request new OTP.';
                } else {
                    $errors[] = 'Invalid OTP. Remaining attempts: ' . $remaining . '.';
                }
            } else {
                try {
                    $validateUser = $pdo->prepare('SELECT id, is_active FROM users WHERE id = :id LIMIT 1');
                    $validateUser->execute([':id' => (int) $pendingOtp['user_id']]);
                    $user = $validateUser->fetch();

                    if (!$user || (int) $user['is_active'] !== 1) {
                        $errors[] = 'Account not found or inactive.';
                    } else {
                        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                        $update = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
                        $update->execute([
                            ':password_hash' => $newHash,
                            ':id' => (int) $pendingOtp['user_id'],
                        ]);

                        unset($_SESSION[$otpSessionKey]);
                        $pendingOtp = null;
                        $oldIdentity = '';
                        $emailOtpInput = '';
                        $success = 'Password updated successfully after OTP verification. You can now login.';
                    }
                } catch (PDOException $e) {
                    $errors[] = 'Unable to reset password right now. Please try again.';
                }
            }
        }
    } elseif ($action === 'resend_otp') {
        $pendingOtp = $_SESSION[$otpSessionKey] ?? null;
        if (!is_array($pendingOtp)) {
            $errors[] = 'No active OTP session found. Please request OTP again.';
        }

        $rate = rateLimitCheck('forgot-password-resend:' . $ip, 3, 600);
        if (!$rate['allowed']) {
            $errors[] = 'Too many resend requests. Try again in ' . (int) $rate['retry_after'] . ' seconds.';
        }

        if (empty($errors) && is_array($pendingOtp)) {
            $email = trim((string) ($pendingOtp['email'] ?? ''));
            $emailOtp = forgotGenerateOtp();
            $emailSendResult = forgotSendEmailOtp($email, $emailOtp);

            if (!(bool) ($emailSendResult['ok'] ?? false)) {
                $sendError = trim((string) ($emailSendResult['error'] ?? ''));
                $errors[] = 'Could not resend OTP to your email right now.'
                    . ($sendError !== '' ? ' ' . $sendError : '');
            }

            if (empty($errors)) {
                $pendingOtp['email_otp_hash'] = forgotHashOtp($emailOtp);
                $pendingOtp['expires_at'] = time() + $otpTtlSeconds;
                $pendingOtp['verify_attempts'] = 0;
                $_SESSION[$otpSessionKey] = $pendingOtp;
                $success = 'New OTP sent to your email.';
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
    <title>Reset Password | TagSafe</title>
    <?php tagsafeHeadAssets(); ?>
</head>
<body class="ts-page">
    <?php tagsafeRenderNavbar('', 'home'); ?>

    <main class="ts-main">
        <section class="ts-section">
            <div class="ts-auth-wrap">
                <article class="ts-card ts-auth-card ts-reveal">
                    <div class="ts-auth-head">
                        <h1 class="ts-title">Reset Password</h1>
                        <p class="ts-subtitle">Step 1: request OTP on email. Step 2: verify OTP, then set new password.</p>
                    </div>

                    <?php if ($success !== ''): ?>
                        <div class="alert-ok" style="margin-bottom:12px;"><?php echo e($success); ?></div>
                    <?php endif; ?>

                    <?php if (!empty($errors)): ?>
                        <div class="alert-error" style="margin-bottom:12px;">
                            <?php foreach ($errors as $error): ?>
                                <div><?php echo e($error); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!is_array($pendingOtp)): ?>
                        <form method="post" action="forgot_password.php" novalidate class="ts-form-grid">
                            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                            <input type="hidden" name="action" value="send_otp">

                            <div class="ts-field">
                                <label for="identity">Email or Phone</label>
                                <input id="identity" name="identity" type="text" maxlength="150" required value="<?php echo e($oldIdentity); ?>" placeholder="name@example.com or +919999999999">
                            </div>

                            <button class="ts-btn ts-btn-primary" type="submit">Send OTP</button>
                        </form>
                    <?php else: ?>
                        <div class="ts-chip" style="margin-bottom:12px;">
                            OTP sent to <?php echo e(forgotMaskEmail((string) ($pendingOtp['email'] ?? ''))); ?>.
                        </div>

                        <form method="post" action="forgot_password.php" novalidate class="ts-form-grid">
                            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                            <input type="hidden" name="action" value="verify_reset">
                            <input type="hidden" name="identity" value="<?php echo e((string) ($pendingOtp['identity'] ?? $oldIdentity)); ?>">

                            <div class="ts-field">
                                <label for="email_otp">Email OTP</label>
                                <input id="email_otp" name="email_otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required value="<?php echo e($emailOtpInput); ?>" placeholder="6-digit email OTP">
                            </div>

                            <div class="ts-field">
                                <label for="new_password">New Password</label>
                                <input id="new_password" name="new_password" type="password" required placeholder="Create new password">
                            </div>

                            <div class="ts-field">
                                <label for="confirm_password">Confirm New Password</label>
                                <input id="confirm_password" name="confirm_password" type="password" required placeholder="Repeat new password">
                            </div>

                            <button class="ts-btn ts-btn-primary" type="submit">Verify OTP & Reset Password</button>
                        </form>

                        <form method="post" action="forgot_password.php" style="margin-top:10px;">
                            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                            <input type="hidden" name="action" value="resend_otp">
                            <button class="ts-btn ts-btn-outline" type="submit">Resend OTP</button>
                        </form>
                    <?php endif; ?>

                    <div class="ts-auth-links">
                        <a href="login.php">Back to Login</a> | <a href="register.php">Create New Account</a>
                    </div>
                </article>
            </div>
        </section>
    </main>

    <?php tagsafeRenderFooter(); ?>
    <?php tagsafeMainScript(); ?>
</body>
</html>

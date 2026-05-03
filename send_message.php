<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/twilio.php';
require __DIR__ . '/includes/ui.php';

$errors = [];
$success = '';
$item = null;
$isContactEnabled = false;

$code = strtoupper(trim((string) ($_GET['code'] ?? $_POST['code'] ?? '')));
$scannerPhoneRaw = trim((string) ($_POST['scanner_phone'] ?? ''));
$messageText = trim((string) ($_POST['message_text'] ?? ''));

$csrfToken = securityGetCsrfToken('public_message_form');

$twilioConfig = twilioGetConfig();
$twilioRelayNumber = normalizePhoneNumber((string) ($twilioConfig['phone_number'] ?? ''));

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

function subStrSafe(string $value, int $start, int $len): string
{
    if (function_exists('mb_substr')) {
        return (string) mb_substr($value, $start, $len, 'UTF-8');
    }

    return substr($value, $start, $len);
}

function loadItemForMessaging(PDO $pdo, string $code): ?array
{
    $stmt = $pdo->prepare(
        'SELECT
            i.id,
            i.item_type,
            i.model,
            i.color,
            i.partial_identifier,
            i.unique_code,
            i.qr_enabled,
            i.user_id,
            o.payment_status,
            o.order_status,
            o.expires_at,
            u.id AS owner_user_id,
            u.phone AS owner_phone,
            u.is_active AS owner_active
         FROM items i
         INNER JOIN orders o ON o.id = i.order_id
         INNER JOIN users u ON u.id = i.user_id
         WHERE i.unique_code = :unique_code
         LIMIT 1'
    );
    $stmt->execute([':unique_code' => $code]);

    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}

function validateItemForMessaging(?array $item): string
{
    if (!$item) {
        return 'Asset not found for this QR code.';
    }

    if ((int) $item['qr_enabled'] !== 1) {
        return 'This QR is currently disabled by the owner.';
    }

    if ((int) $item['owner_active'] !== 1) {
        return 'Owner account is inactive. Contact is unavailable.';
    }

    if ((string) $item['payment_status'] !== 'paid' || (string) $item['order_status'] !== 'active') {
        return 'This contact service is not active.';
    }

    if (!empty($item['expires_at']) && strtotime((string) $item['expires_at']) < time()) {
        return 'This contact service has expired.';
    }

    return '';
}

if ($code === '') {
    $errors[] = 'Missing QR code. Please scan the QR again.';
} elseif (!preg_match('/^[A-Z0-9\-]{6,64}$/', $code)) {
    $errors[] = 'Invalid QR code format.';
}

if (empty($errors)) {
    try {
        $item = loadItemForMessaging($pdo, $code);
        $itemError = validateItemForMessaging($item);
        if ($itemError !== '') {
            $errors[] = $itemError;
        } else {
            $isContactEnabled = true;
        }
    } catch (PDOException $e) {
        $errors[] = 'Could not load asset details. Please try again.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $rate = rateLimitCheck('public-message:' . $ip, 10, 300);
    if (!$rate['allowed']) {
        $errors[] = 'Too many message requests from your network. Try again in ' . (int) $rate['retry_after'] . ' seconds.';
    }

    $postedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!securityVerifyCsrfToken($postedToken, 'public_message_form')) {
        $errors[] = 'Invalid request token. Refresh the page and try again.';
    }

    if (!$isContactEnabled || !$item) {
        if (empty($errors)) {
            $errors[] = 'Messaging is currently unavailable for this asset.';
        }
    }

    $scannerPhone = normalizePhoneNumber($scannerPhoneRaw);
    if ($scannerPhone === null) {
        $errors[] = 'Enter a valid phone number in international format (example: +14155552671).';
    }

    if ($messageText === '') {
        $errors[] = 'Message cannot be empty.';
    } elseif (strLenSafe($messageText) > 1000) {
        $errors[] = 'Message is too long. Keep it under 1000 characters.';
    }

    $ownerPhone = null;
    if ($item) {
        $ownerPhone = normalizePhoneNumber((string) $item['owner_phone']);
    }
    if ($ownerPhone === null) {
        $errors[] = 'Owner phone is not configured correctly.';
    }

    if (!twilioIsConfigured($twilioConfig) || $twilioRelayNumber === null) {
        $errors[] = 'Twilio is not configured. Set TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, and TWILIO_PHONE_NUMBER.';
    }

    if (empty($errors) && $item && $scannerPhone !== null) {
        try {
            $rateStmt = $pdo->prepare(
                'SELECT COUNT(*)
                 FROM messages
                 WHERE item_id = :item_id
                   AND scanner_phone = :scanner_phone
                   AND sent_at >= (NOW() - INTERVAL 60 SECOND)'
            );
            $rateStmt->execute([
                ':item_id' => (int) $item['id'],
                ':scanner_phone' => $scannerPhone,
            ]);
            $recentCount = (int) $rateStmt->fetchColumn();

            if ($recentCount > 0) {
                $errors[] = 'A message was just sent. Please wait 60 seconds before sending another.';
            }
        } catch (PDOException $e) {
            $errors[] = 'Could not apply message rate limit. Please retry.';
        }
    }

    if (empty($errors) && $item && $scannerPhone !== null && $ownerPhone !== null) {
        try {
            $insertStmt = $pdo->prepare(
                'INSERT INTO messages (item_id, owner_user_id, scanner_phone, message_text, delivery_status)
                 VALUES (:item_id, :owner_user_id, :scanner_phone, :message_text, :delivery_status)'
            );
            $insertStmt->execute([
                ':item_id' => (int) $item['id'],
                ':owner_user_id' => (int) $item['owner_user_id'],
                ':scanner_phone' => $scannerPhone,
                ':message_text' => $messageText,
                ':delivery_status' => 'queued',
            ]);
            $messageId = (int) $pdo->lastInsertId();

            $baseUrl = appBaseUrl();
            $statusCallbackUrl = $baseUrl . '/api/twilio_message_status_callback.php?message_id=' . $messageId;

            $outboundBody = 'QR Contact Message: ' . $messageText;
            if (strLenSafe($outboundBody) > 1500) {
                $outboundBody = subStrSafe($outboundBody, 0, 1500);
            }

            $messageResult = twilioCreateMessage($twilioConfig, [
                'To' => $ownerPhone,
                'From' => $twilioRelayNumber,
                'Body' => $outboundBody,
                'StatusCallback' => $statusCallbackUrl,
            ]);

            if (!$messageResult['ok']) {
                $failStmt = $pdo->prepare(
                    'UPDATE messages
                     SET delivery_status = :delivery_status
                     WHERE id = :id'
                );
                $failStmt->execute([
                    ':delivery_status' => 'failed',
                    ':id' => $messageId,
                ]);

                $errors[] = 'Unable to send message right now. Please try again shortly.';
            } else {
                $mappedStatus = mapTwilioMessageStatus((string) ($messageResult['status'] ?? 'queued'));

                if ($mappedStatus === 'delivered') {
                    $successStmt = $pdo->prepare(
                        'UPDATE messages
                         SET twilio_message_sid = :sid,
                             delivery_status = :delivery_status,
                             delivered_at = NOW()
                         WHERE id = :id'
                    );
                } else {
                    $successStmt = $pdo->prepare(
                        'UPDATE messages
                         SET twilio_message_sid = :sid,
                             delivery_status = :delivery_status
                         WHERE id = :id'
                    );
                }

                $successStmt->execute([
                    ':sid' => (string) $messageResult['sid'],
                    ':delivery_status' => $mappedStatus,
                    ':id' => $messageId,
                ]);

                $success = 'Message sent successfully through anonymous relay.';
                $scannerPhoneRaw = '';
                $messageText = '';
            }
        } catch (PDOException $e) {
            $errors[] = 'Could not store message request. Please try again.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Send Message | TagSafe</title>
    <?php tagsafeHeadAssets(); ?>
</head>
<body class="ts-page">
    <?php tagsafeRenderNavbar('', 'home'); ?>

    <main class="ts-main">
        <section class="ts-section">
            <div class="ts-container" style="max-width:760px;">
                <article class="ts-card ts-reveal" style="padding:24px;">
                    <h1 class="ts-title">Send Message Anonymously</h1>
                    <p class="ts-subtitle">Messages are relayed securely without exposing personal phone numbers.</p>

                    <?php if (!empty($errors)): ?>
                        <div class="alert-error" style="margin-top:14px;">
                            <?php foreach ($errors as $error): ?>
                                <div><?php echo e($error); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($success !== ''): ?>
                        <div class="alert-ok" style="margin-top:14px;"><?php echo e($success); ?></div>
                    <?php endif; ?>

                    <?php if ($item): ?>
                        <div class="ts-card" style="margin-top:14px;padding:14px;">
                            <div class="ts-kv">
                                <div class="ts-kv-row"><span class="ts-kv-key">Item Type</span><span class="ts-kv-value"><?php echo e(strtoupper((string) $item['item_type'])); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Model</span><span class="ts-kv-value"><?php echo e((string) $item['model']); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Color</span><span class="ts-kv-value"><?php echo e((string) $item['color']); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Identifier</span><span class="ts-kv-value"><?php echo e((string) $item['partial_identifier']); ?></span></div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($isContactEnabled && $item): ?>
                        <form method="post" action="send_message.php" novalidate class="ts-form-grid" style="margin-top:14px;">
                            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                            <input type="hidden" name="code" value="<?php echo e($code); ?>">

                            <div class="ts-field">
                                <label for="scanner_phone">Your Phone Number</label>
                                <input id="scanner_phone" name="scanner_phone" type="tel" maxlength="20" required value="<?php echo e($scannerPhoneRaw); ?>" placeholder="+14155552671">
                            </div>

                            <div class="ts-field">
                                <label for="message_text">Message to Owner</label>
                                <textarea id="message_text" name="message_text" maxlength="1000" required placeholder="I found your vehicle near Gate 2."><?php echo e($messageText); ?></textarea>
                            </div>

                            <div class="actions">
                                <button type="submit" class="ts-btn ts-btn-primary">Send Message</button>
                                <a class="ts-btn ts-btn-outline" href="scan.php?code=<?php echo rawurlencode($code); ?>">Back to Scan Page</a>
                            </div>
                        </form>
                    <?php endif; ?>
                </article>
            </div>
        </section>
    </main>

    <?php tagsafeRenderFooter(); ?>
    <?php tagsafeMainScript(); ?>
</body>
</html>


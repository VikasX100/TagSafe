<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/ui.php';

$errors = [];
$item = null;
$isContactEnabled = false;

$code = strtoupper(trim((string) ($_GET['code'] ?? '')));

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

if ($code === '') {
    $errors[] = 'Missing QR code. Please scan again.';
}

if ($code !== '' && !preg_match('/^[A-Z0-9\-]{6,64}$/', $code)) {
    $errors[] = 'Invalid QR code format.';
}

if (empty($errors)) {
    try {
        $stmt = $pdo->prepare(
            'SELECT
                i.id,
                i.item_type,
                i.model,
                i.color,
                i.partial_identifier,
                i.unique_code,
                i.qr_enabled,
                o.payment_status,
                o.order_status,
                o.expires_at,
                u.is_active AS owner_active
             FROM items i
             INNER JOIN orders o ON o.id = i.order_id
             INNER JOIN users u ON u.id = i.user_id
             WHERE i.unique_code = :unique_code
             LIMIT 1'
        );
        $stmt->execute([':unique_code' => $code]);
        $item = $stmt->fetch();

        if (!$item) {
            $errors[] = 'Asset not found for this QR code.';
        } else {
            if ((int) $item['qr_enabled'] !== 1) {
                $errors[] = 'This QR is currently disabled by the owner.';
            } elseif ((int) $item['owner_active'] !== 1) {
                $errors[] = 'Owner account is inactive. Contact is unavailable.';
            } elseif ((string) $item['payment_status'] !== 'paid' || (string) $item['order_status'] !== 'active') {
                $errors[] = 'This service is not active right now.';
            } elseif (!empty($item['expires_at']) && strtotime((string) $item['expires_at']) < time()) {
                $errors[] = 'This service has expired.';
            } else {
                $isContactEnabled = true;
            }
        }
    } catch (PDOException $e) {
        $errors[] = 'Could not load asset information. Please try again.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scan Tag | TagSafe</title>
    <?php tagsafeHeadAssets(); ?>
</head>
<body class="ts-page">
    <?php tagsafeRenderNavbar('', 'home'); ?>

    <main class="ts-main">
        <section class="ts-section">
            <div class="ts-container" style="max-width:760px;">
                <article class="ts-card ts-reveal" style="padding:24px;">
                    <h1 class="ts-title">TagSafe QR Contact</h1>
                    <p class="ts-subtitle">Item details and privacy-safe owner contact actions.</p>

                    <?php if (!empty($errors)): ?>
                        <div class="alert-error" style="margin-top:14px;">
                            <?php foreach ($errors as $error): ?>
                                <div><?php echo e($error); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($item): ?>
                        <div class="ts-card" style="margin-top:14px;padding:14px;">
                            <div class="ts-kv">
                                <div class="ts-kv-row"><span class="ts-kv-key">Item Type</span><span class="ts-kv-value"><?php echo e(strtoupper((string) $item['item_type'])); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Model</span><span class="ts-kv-value"><?php echo e((string) $item['model']); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Color</span><span class="ts-kv-value"><?php echo e((string) $item['color']); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Partial Identifier</span><span class="ts-kv-value"><?php echo e((string) $item['partial_identifier']); ?></span></div>
                            </div>
                        </div>

                        <div class="actions" style="margin-top:14px;">
                            <?php if ($isContactEnabled): ?>
                                <a class="ts-btn ts-btn-primary" href="call_owner.php?code=<?php echo rawurlencode((string) $item['unique_code']); ?>">Call Owner</a>
                                <a class="ts-btn ts-btn-outline" href="send_message.php?code=<?php echo rawurlencode((string) $item['unique_code']); ?>">Send Message</a>
                            <?php else: ?>
                                <button class="ts-btn ts-btn-primary" type="button" disabled>Call Owner</button>
                                <button class="ts-btn ts-btn-outline" type="button" disabled>Send Message</button>
                            <?php endif; ?>
                        </div>

                        <div class="ts-muted" style="margin-top:12px;">Owner number remains hidden. Communication is routed through TagSafe relay.</div>
                    <?php endif; ?>
                </article>
            </div>
        </section>
    </main>

    <?php tagsafeRenderFooter(); ?>
    <?php tagsafeMainScript(); ?>
</body>
</html>


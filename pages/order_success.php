<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
securityRequireLogin('../login.php');
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/ui.php';

$orderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);
$order = null;
$error = '';
$flash = (string) ($_SESSION['flash_success'] ?? '');
unset($_SESSION['flash_success']);

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

if (!$orderId || $orderId < 1) {
    $error = 'Invalid order reference.';
} else {
    try {
        $stmt = $pdo->prepare(
            'SELECT
                o.id,
                o.order_ref,
                o.amount,
                o.currency,
                o.payment_status,
                o.order_status,
                o.starts_at,
                o.expires_at,
                o.created_at,
                p.name AS product_name
             FROM orders o
             INNER JOIN products p ON p.id = o.product_id
             WHERE o.id = :id AND o.user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute([
            ':id' => $orderId,
            ':user_id' => (int) $_SESSION['user_id'],
        ]);
        $order = $stmt->fetch();

        if (!$order) {
            $error = 'Order not found.';
        }
    } catch (PDOException $e) {
        $error = 'Could not load order details.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Summary | TagSafe</title>
    <?php tagsafeHeadAssets('../'); ?>
</head>
<body class="ts-page">
    <?php tagsafeRenderNavbar('../', 'pricing'); ?>

    <main class="ts-main">
        <section class="ts-section">
            <div class="ts-container" style="max-width:820px;">
                <article class="ts-card ts-reveal" style="padding:24px;">
                    <h1 class="ts-title">Order Summary</h1>
                    <p class="ts-subtitle">Purchase details for your newly activated TagSafe service.</p>

                    <?php if ($flash !== ''): ?>
                        <div class="alert-ok" style="margin-top:12px;"><?php echo e($flash); ?></div>
                    <?php endif; ?>

                    <?php if ($error !== ''): ?>
                        <div class="alert-error" style="margin-top:12px;"><?php echo e($error); ?></div>
                        <div class="actions" style="margin-top:12px;">
                            <a class="ts-btn ts-btn-outline" href="marketplace.php">Back to Marketplace</a>
                        </div>
                    <?php elseif ($order): ?>
                        <div class="ts-card" style="margin-top:12px;padding:16px;">
                            <div class="ts-kv">
                                <div class="ts-kv-row"><span class="ts-kv-key">Order Ref</span><span class="ts-kv-value"><?php echo e((string) $order['order_ref']); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Service</span><span class="ts-kv-value"><?php echo e((string) $order['product_name']); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Amount</span><span class="ts-kv-value"><?php echo e((string) $order['currency']); ?> <?php echo number_format((float) $order['amount'], 2); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Payment Status</span><span class="ts-kv-value"><?php echo e((string) $order['payment_status']); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Order Status</span><span class="ts-kv-value"><?php echo e((string) $order['order_status']); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Start</span><span class="ts-kv-value"><?php echo e((string) $order['starts_at']); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Expiry</span><span class="ts-kv-value"><?php echo e((string) $order['expires_at']); ?></span></div>
                            </div>
                        </div>

                        <div class="actions" style="margin-top:14px;">
                            <a class="ts-btn ts-btn-primary" href="../dashboard.php">Go to Dashboard</a>
                            <a class="ts-btn ts-btn-outline" href="../add_item.php?order_id=<?php echo (int) $order['id']; ?>">Add New Tag</a>
                            <a class="ts-btn ts-btn-outline" href="marketplace.php">Buy Another</a>
                        </div>
                    <?php endif; ?>
                </article>
            </div>
        </section>
    </main>

    <?php tagsafeRenderFooter('../'); ?>
    <?php tagsafeMainScript('../'); ?>
</body>
</html>


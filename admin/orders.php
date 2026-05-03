<?php
declare(strict_types=1);

require __DIR__ . '/_shared.php';

$rows = [];
$error = '';

try {
    $stmt = $pdo->query(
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
            u.full_name AS user_name,
            u.email AS user_email,
            p.name AS product_name
         FROM orders o
         INNER JOIN users u ON u.id = o.user_id
         INNER JOIN products p ON p.id = o.product_id
         ORDER BY o.id DESC'
    );
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = 'Unable to load orders list.';
}

adminRenderHeader('Orders', 'orders');
?>
<div class="section">
    <h2>Orders</h2>
    <div class="section-sub">All service purchases across the platform.</div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?php echo e($error); ?></div>
    <?php endif; ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Order Ref</th>
                    <th>User</th>
                    <th>Product</th>
                    <th>Amount</th>
                    <th>Payment</th>
                    <th>Order Status</th>
                    <th>Start</th>
                    <th>Expiry</th>
                    <th>Created</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="10">No orders found.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo (int) $row['id']; ?></td>
                        <td><?php echo e((string) $row['order_ref']); ?></td>
                        <td><?php echo e((string) $row['user_name']); ?><br><small><?php echo e((string) $row['user_email']); ?></small></td>
                        <td><?php echo e((string) $row['product_name']); ?></td>
                        <td><?php echo e((string) $row['currency']); ?> <?php echo number_format((float) $row['amount'], 2); ?></td>
                        <td><?php echo e((string) $row['payment_status']); ?></td>
                        <td><?php echo e((string) $row['order_status']); ?></td>
                        <td><?php echo e((string) ($row['starts_at'] ?? '-')); ?></td>
                        <td><?php echo e((string) ($row['expires_at'] ?? '-')); ?></td>
                        <td><?php echo e((string) $row['created_at']); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php adminRenderFooter(); ?>

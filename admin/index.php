<?php
declare(strict_types=1);

require __DIR__ . '/_shared.php';

$stats = [
    'users' => 0,
    'orders' => 0,
    'items' => 0,
    'calls' => 0,
    'messages' => 0,
    'active_users' => 0,
    'active_orders' => 0,
    'enabled_qr' => 0,
];
$recentUsers = [];
$recentOrders = [];
$errors = [];

try {
    $stmt = $pdo->query(
        'SELECT
            (SELECT COUNT(*) FROM users) AS users,
            (SELECT COUNT(*) FROM orders) AS orders,
            (SELECT COUNT(*) FROM items) AS items,
            (SELECT COUNT(*) FROM call_requests) AS calls,
            (SELECT COUNT(*) FROM messages) AS messages,
            (SELECT COUNT(*) FROM users WHERE is_active = 1) AS active_users,
            (SELECT COUNT(*) FROM orders WHERE order_status = \'active\') AS active_orders,
            (SELECT COUNT(*) FROM items WHERE qr_enabled = 1) AS enabled_qr'
    );
    $row = $stmt->fetch();
    if ($row) {
        foreach ($stats as $key => $_) {
            $stats[$key] = (int) ($row[$key] ?? 0);
        }
    }
} catch (PDOException $e) {
    $errors[] = 'Unable to load summary statistics.';
}

try {
    $usersStmt = $pdo->query(
        'SELECT id, full_name, email, role, is_active, created_at
         FROM users
         ORDER BY id DESC
         LIMIT 8'
    );
    $recentUsers = $usersStmt->fetchAll();
} catch (PDOException $e) {
    $errors[] = 'Unable to load recent users.';
}

try {
    $ordersStmt = $pdo->query(
        'SELECT
            o.id,
            o.order_ref,
            o.amount,
            o.currency,
            o.payment_status,
            o.order_status,
            o.created_at,
            u.full_name AS user_name,
            p.name AS product_name
         FROM orders o
         INNER JOIN users u ON u.id = o.user_id
         INNER JOIN products p ON p.id = o.product_id
         ORDER BY o.id DESC
         LIMIT 8'
    );
    $recentOrders = $ordersStmt->fetchAll();
} catch (PDOException $e) {
    $errors[] = 'Unable to load recent orders.';
}

adminRenderHeader('Admin Overview', 'index');
?>

<div class="section">
    <h2>System Snapshot</h2>
    <div class="section-sub">Quick overview of platform usage.</div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <?php foreach ($errors as $error): ?>
                <div><?php echo e($error); ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="stat-card"><div class="stat-value"><?php echo $stats['users']; ?></div><div class="stat-label">Total Users</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $stats['active_users']; ?></div><div class="stat-label">Active Users</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $stats['orders']; ?></div><div class="stat-label">Total Orders</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $stats['active_orders']; ?></div><div class="stat-label">Active Orders</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $stats['items']; ?></div><div class="stat-label">Total Items</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $stats['enabled_qr']; ?></div><div class="stat-label">Enabled QR</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $stats['calls']; ?></div><div class="stat-label">Call Logs</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $stats['messages']; ?></div><div class="stat-label">Message Logs</div></div>
    </div>
</div>

<div class="section">
    <h2>Recent Users</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Created</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($recentUsers)): ?>
                <tr><td colspan="6">No users found.</td></tr>
            <?php else: ?>
                <?php foreach ($recentUsers as $user): ?>
                    <tr>
                        <td><?php echo (int) $user['id']; ?></td>
                        <td><?php echo e((string) $user['full_name']); ?></td>
                        <td><?php echo e((string) $user['email']); ?></td>
                        <td><?php echo e((string) $user['role']); ?></td>
                        <td><?php echo ((int) $user['is_active'] === 1) ? 'active' : 'inactive'; ?></td>
                        <td><?php echo e((string) $user['created_at']); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="section">
    <h2>Recent Orders</h2>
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
                    <th>Created</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($recentOrders)): ?>
                <tr><td colspan="8">No orders found.</td></tr>
            <?php else: ?>
                <?php foreach ($recentOrders as $order): ?>
                    <tr>
                        <td><?php echo (int) $order['id']; ?></td>
                        <td><?php echo e((string) $order['order_ref']); ?></td>
                        <td><?php echo e((string) $order['user_name']); ?></td>
                        <td><?php echo e((string) $order['product_name']); ?></td>
                        <td><?php echo e((string) $order['currency']); ?> <?php echo number_format((float) $order['amount'], 2); ?></td>
                        <td><?php echo e((string) $order['payment_status']); ?></td>
                        <td><?php echo e((string) $order['order_status']); ?></td>
                        <td><?php echo e((string) $order['created_at']); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php adminRenderFooter(); ?>

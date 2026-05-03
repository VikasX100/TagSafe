<?php
declare(strict_types=1);

require __DIR__ . '/_shared.php';

$rows = [];
$error = '';

try {
    $stmt = $pdo->query(
        'SELECT
            i.id,
            i.item_type,
            i.model,
            i.color,
            i.partial_identifier,
            i.unique_code,
            i.qr_enabled,
            i.qr_image_path,
            i.created_at,
            u.full_name AS owner_name,
            u.email AS owner_email,
            o.order_ref
         FROM items i
         INNER JOIN users u ON u.id = i.user_id
         INNER JOIN orders o ON o.id = i.order_id
         ORDER BY i.id DESC'
    );
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = 'Unable to load items list.';
}

adminRenderHeader('Items', 'items');
?>
<div class="section">
    <h2>Items</h2>
    <div class="section-sub">Registered vehicles/laptops with QR status.</div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?php echo e($error); ?></div>
    <?php endif; ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Owner</th>
                    <th>Order Ref</th>
                    <th>Type</th>
                    <th>Model</th>
                    <th>Color</th>
                    <th>Identifier</th>
                    <th>Code</th>
                    <th>QR Status</th>
                    <th>QR Image</th>
                    <th>Created</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="11">No items found.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo (int) $row['id']; ?></td>
                        <td><?php echo e((string) $row['owner_name']); ?><br><small><?php echo e((string) $row['owner_email']); ?></small></td>
                        <td><?php echo e((string) $row['order_ref']); ?></td>
                        <td><?php echo e(strtoupper((string) $row['item_type'])); ?></td>
                        <td><?php echo e((string) $row['model']); ?></td>
                        <td><?php echo e((string) $row['color']); ?></td>
                        <td><?php echo e((string) $row['partial_identifier']); ?></td>
                        <td><?php echo e((string) $row['unique_code']); ?></td>
                        <td><?php echo ((int) $row['qr_enabled'] === 1) ? 'enabled' : 'disabled'; ?></td>
                        <td>
                            <?php if (!empty($row['qr_image_path'])): ?>
                                <a href="../<?php echo e((string) $row['qr_image_path']); ?>" target="_blank" rel="noopener">View</a>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td><?php echo e((string) $row['created_at']); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php adminRenderFooter(); ?>

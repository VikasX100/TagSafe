<?php
declare(strict_types=1);

require __DIR__ . '/_shared.php';

$rows = [];
$error = '';

try {
    $stmt = $pdo->query(
        'SELECT
            c.id,
            c.scanner_phone,
            c.status,
            c.twilio_call_sid,
            c.requested_at,
            c.completed_at,
            c.notes,
            u.full_name AS owner_name,
            u.email AS owner_email,
            i.item_type,
            i.model,
            i.partial_identifier
         FROM call_requests c
         INNER JOIN users u ON u.id = c.owner_user_id
         INNER JOIN items i ON i.id = c.item_id
         ORDER BY c.id DESC'
    );
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = 'Unable to load call logs.';
}

adminRenderHeader('Call Logs', 'calls');
?>
<div class="section">
    <h2>Call Logs</h2>
    <div class="section-sub">Anonymous call requests initiated from QR scan pages.</div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?php echo e($error); ?></div>
    <?php endif; ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Requested</th>
                    <th>Owner</th>
                    <th>Asset</th>
                    <th>Scanner Phone</th>
                    <th>Status</th>
                    <th>Twilio Call SID</th>
                    <th>Completed</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="9">No call logs found.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo (int) $row['id']; ?></td>
                        <td><?php echo e((string) $row['requested_at']); ?></td>
                        <td><?php echo e((string) $row['owner_name']); ?><br><small><?php echo e((string) $row['owner_email']); ?></small></td>
                        <td><?php echo e(strtoupper((string) $row['item_type']) . ' | ' . (string) $row['model'] . ' | ' . (string) $row['partial_identifier']); ?></td>
                        <td><?php echo e((string) $row['scanner_phone']); ?></td>
                        <td><?php echo e((string) $row['status']); ?></td>
                        <td><?php echo e((string) ($row['twilio_call_sid'] ?? '-')); ?></td>
                        <td><?php echo e((string) ($row['completed_at'] ?? '-')); ?></td>
                        <td><?php echo e((string) ($row['notes'] ?? '-')); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php adminRenderFooter(); ?>

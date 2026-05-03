<?php
declare(strict_types=1);

require __DIR__ . '/_shared.php';

$rows = [];
$error = '';

function shortText(string $text, int $maxLen = 100): string
{
    if ($maxLen < 4 || strlen($text) <= $maxLen) {
        return $text;
    }

    return substr($text, 0, $maxLen - 3) . '...';
}

try {
    $stmt = $pdo->query(
        'SELECT
            m.id,
            m.scanner_phone,
            m.message_text,
            m.delivery_status,
            m.twilio_message_sid,
            m.sent_at,
            m.delivered_at,
            u.full_name AS owner_name,
            u.email AS owner_email,
            i.item_type,
            i.model,
            i.partial_identifier
         FROM messages m
         INNER JOIN users u ON u.id = m.owner_user_id
         INNER JOIN items i ON i.id = m.item_id
         ORDER BY m.id DESC'
    );
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = 'Unable to load message logs.';
}

adminRenderHeader('Message Logs', 'messages');
?>
<div class="section">
    <h2>Message Logs</h2>
    <div class="section-sub">Anonymous SMS sent through Twilio relay.</div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?php echo e($error); ?></div>
    <?php endif; ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Sent</th>
                    <th>Owner</th>
                    <th>Asset</th>
                    <th>Scanner Phone</th>
                    <th>Message</th>
                    <th>Status</th>
                    <th>Twilio Message SID</th>
                    <th>Delivered</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="9">No message logs found.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo (int) $row['id']; ?></td>
                        <td><?php echo e((string) $row['sent_at']); ?></td>
                        <td><?php echo e((string) $row['owner_name']); ?><br><small><?php echo e((string) $row['owner_email']); ?></small></td>
                        <td><?php echo e(strtoupper((string) $row['item_type']) . ' | ' . (string) $row['model'] . ' | ' . (string) $row['partial_identifier']); ?></td>
                        <td><?php echo e((string) $row['scanner_phone']); ?></td>
                        <td title="<?php echo e((string) $row['message_text']); ?>"><?php echo e(shortText((string) $row['message_text'], 110)); ?></td>
                        <td><?php echo e((string) $row['delivery_status']); ?></td>
                        <td><?php echo e((string) ($row['twilio_message_sid'] ?? '-')); ?></td>
                        <td><?php echo e((string) ($row['delivered_at'] ?? '-')); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php adminRenderFooter(); ?>

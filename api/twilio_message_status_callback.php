<?php
declare(strict_types=1);

require __DIR__ . '/../config/db.php';
require __DIR__ . '/../config/twilio.php';

header('Content-Type: text/plain; charset=UTF-8');

$messageId = filter_input(INPUT_GET, 'message_id', FILTER_VALIDATE_INT);
$messageSid = trim((string) ($_POST['MessageSid'] ?? $_POST['SmsSid'] ?? ''));
$rawStatus = trim((string) ($_POST['MessageStatus'] ?? $_POST['SmsStatus'] ?? ''));

if ($messageId === false || $messageId === null || $messageId < 1) {
    $messageId = null;
}

if ($messageSid !== '' && !preg_match('/^[A-Z]{2}[a-zA-Z0-9]{32}$/', $messageSid)) {
    $messageSid = '';
}

if ($rawStatus === '') {
    echo 'OK';
    exit;
}

$dbStatus = mapTwilioMessageStatus($rawStatus);
$isFinal = isFinalMessageStatus($dbStatus);

try {
    $messageRow = null;

    if ($messageId !== null) {
        $findById = $pdo->prepare('SELECT id, twilio_message_sid FROM messages WHERE id = :id LIMIT 1');
        $findById->execute([':id' => $messageId]);
        $messageRow = $findById->fetch() ?: null;
    }

    if (!$messageRow && $messageSid !== '') {
        $findBySid = $pdo->prepare('SELECT id, twilio_message_sid FROM messages WHERE twilio_message_sid = :sid LIMIT 1');
        $findBySid->execute([':sid' => $messageSid]);
        $messageRow = $findBySid->fetch() ?: null;
    }

    if (!$messageRow) {
        echo 'OK';
        exit;
    }

    if ($isFinal && $dbStatus === 'delivered') {
        $update = $pdo->prepare(
            'UPDATE messages
             SET twilio_message_sid = CASE WHEN (twilio_message_sid IS NULL OR twilio_message_sid = \'\') AND :sid <> \'\' THEN :sid ELSE twilio_message_sid END,
                 delivery_status = :delivery_status,
                 delivered_at = NOW()
             WHERE id = :id'
        );
    } else {
        $update = $pdo->prepare(
            'UPDATE messages
             SET twilio_message_sid = CASE WHEN (twilio_message_sid IS NULL OR twilio_message_sid = \'\') AND :sid <> \'\' THEN :sid ELSE twilio_message_sid END,
                 delivery_status = :delivery_status
             WHERE id = :id'
        );
    }

    $update->execute([
        ':sid' => $messageSid,
        ':delivery_status' => $dbStatus,
        ':id' => (int) $messageRow['id'],
    ]);

    echo 'OK';
} catch (PDOException $e) {
    echo 'OK';
}

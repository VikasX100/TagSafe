<?php
declare(strict_types=1);

require __DIR__ . '/../config/db.php';
require __DIR__ . '/../config/twilio.php';

header('Content-Type: text/plain; charset=UTF-8');

$requestId = filter_input(INPUT_GET, 'request_id', FILTER_VALIDATE_INT);
$callSid = trim((string) ($_POST['CallSid'] ?? ''));
$rawStatus = trim((string) ($_POST['CallStatus'] ?? ''));

if ($requestId === false || $requestId === null || $requestId < 1) {
    $requestId = null;
}

if ($callSid !== '' && !preg_match('/^CA[a-zA-Z0-9]{32}$/', $callSid)) {
    // Keep processing by request id; do not fail hard.
    $callSid = '';
}

if ($rawStatus === '') {
    echo 'OK';
    exit;
}

$dbStatus = mapTwilioCallStatus($rawStatus);
$isFinal = isFinalCallStatus($dbStatus);

$noteParts = [];
if ($rawStatus !== '') {
    $noteParts[] = 'cb_status=' . preg_replace('/[^a-zA-Z\-]/', '', $rawStatus);
}
$duration = trim((string) ($_POST['CallDuration'] ?? ''));
if ($duration !== '') {
    $noteParts[] = 'dur=' . preg_replace('/[^0-9]/', '', $duration);
}
$noteToAdd = implode(',', $noteParts);
$noteToAdd = substr($noteToAdd, 0, 120);

try {
    $callRequest = null;

    if ($requestId !== null) {
        $findById = $pdo->prepare('SELECT id, notes, twilio_call_sid FROM call_requests WHERE id = :id LIMIT 1');
        $findById->execute([':id' => $requestId]);
        $callRequest = $findById->fetch() ?: null;
    }

    if (!$callRequest && $callSid !== '') {
        $findBySid = $pdo->prepare('SELECT id, notes, twilio_call_sid FROM call_requests WHERE twilio_call_sid = :sid LIMIT 1');
        $findBySid->execute([':sid' => $callSid]);
        $callRequest = $findBySid->fetch() ?: null;
    }

    if (!$callRequest) {
        echo 'OK';
        exit;
    }

    $existingNotes = trim((string) ($callRequest['notes'] ?? ''));
    $mergedNotes = $existingNotes;
    if ($noteToAdd !== '') {
        $mergedNotes = $mergedNotes === '' ? $noteToAdd : $mergedNotes . ' | ' . $noteToAdd;
    }
    $mergedNotes = substr($mergedNotes, 0, 255);

    if ($isFinal) {
        $update = $pdo->prepare(
            'UPDATE call_requests
             SET twilio_call_sid = CASE WHEN (twilio_call_sid IS NULL OR twilio_call_sid = \'\') AND :sid <> \'\' THEN :sid ELSE twilio_call_sid END,
                 status = :status,
                 completed_at = NOW(),
                 notes = :notes
             WHERE id = :id'
        );
    } else {
        $update = $pdo->prepare(
            'UPDATE call_requests
             SET twilio_call_sid = CASE WHEN (twilio_call_sid IS NULL OR twilio_call_sid = \'\') AND :sid <> \'\' THEN :sid ELSE twilio_call_sid END,
                 status = :status,
                 notes = :notes
             WHERE id = :id'
        );
    }

    $update->execute([
        ':sid' => $callSid,
        ':status' => $dbStatus,
        ':notes' => $mergedNotes,
        ':id' => (int) $callRequest['id'],
    ]);

    echo 'OK';
} catch (PDOException $e) {
    echo 'OK';
}

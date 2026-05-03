<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
securityRequireLogin('login.php');
require __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];

function redirectWithMessage(string $message, bool $isError = false): void
{
    if ($isError) {
        $_SESSION['dashboard_error'] = $message;
    } else {
        $_SESSION['dashboard_success'] = $message;
    }

    header('Location: dashboard.php#assets');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('Invalid request method.', true);
}

$csrfToken = (string) ($_SESSION['csrf_token'] ?? '');
$postedToken = (string) ($_POST['csrf_token'] ?? '');
if ($csrfToken === '' || !hash_equals($csrfToken, $postedToken)) {
    redirectWithMessage('Invalid request token. Please refresh and try again.', true);
}

$itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
$targetState = filter_input(INPUT_POST, 'target_state', FILTER_VALIDATE_INT);

if (!$itemId || $itemId < 1 || ($targetState !== 0 && $targetState !== 1)) {
    redirectWithMessage('Invalid item or QR status request.', true);
}

try {
    $itemStmt = $pdo->prepare('SELECT id, qr_enabled FROM items WHERE id = :id AND user_id = :user_id LIMIT 1');
    $itemStmt->execute([
        ':id' => $itemId,
        ':user_id' => $userId,
    ]);
    $item = $itemStmt->fetch();

    if (!$item) {
        redirectWithMessage('Asset not found.', true);
    }

    $currentState = (int) ($item['qr_enabled'] ?? 0);
    if ($currentState === $targetState) {
        redirectWithMessage($targetState === 1 ? 'QR is already enabled.' : 'QR is already disabled.');
    }

    $updateStmt = $pdo->prepare(
        'UPDATE items
         SET qr_enabled = :qr_enabled,
             updated_at = NOW()
         WHERE id = :id AND user_id = :user_id'
    );
    $updateStmt->execute([
        ':qr_enabled' => $targetState,
        ':id' => $itemId,
        ':user_id' => $userId,
    ]);

    redirectWithMessage($targetState === 1 ? 'QR enabled successfully.' : 'QR disabled successfully.');
} catch (PDOException $e) {
    redirectWithMessage('Could not update QR status. Please try again.', true);
}

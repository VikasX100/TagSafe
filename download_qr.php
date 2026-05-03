<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
securityRequireLogin('login.php');
require __DIR__ . '/config/db.php';

$userId = (int) $_SESSION['user_id'];

function failDownload(string $message): void
{
    $_SESSION['dashboard_error'] = $message;
    header('Location: dashboard.php#assets');
    exit;
}

$itemId = filter_input(INPUT_GET, 'item_id', FILTER_VALIDATE_INT);
if (!$itemId || $itemId < 1) {
    failDownload('Invalid item for QR download.');
}

try {
    $itemStmt = $pdo->prepare(
        'SELECT id, unique_code, qr_image_path
         FROM items
         WHERE id = :id AND user_id = :user_id
         LIMIT 1'
    );
    $itemStmt->execute([
        ':id' => $itemId,
        ':user_id' => $userId,
    ]);
    $item = $itemStmt->fetch();

    if (!$item) {
        failDownload('Asset not found.');
    }

    $relativePath = trim((string) ($item['qr_image_path'] ?? ''));
    if ($relativePath === '') {
        failDownload('QR image not generated for this asset yet.');
    }

    if (!preg_match('/^qrcodes\/[A-Za-z0-9_\-\.]+\.png$/', $relativePath)) {
        failDownload('Invalid QR file path.');
    }

    $baseDir = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'qrcodes');
    $filePath = realpath(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));

    if ($baseDir === false || $filePath === false || !is_file($filePath)) {
        failDownload('QR image file not found.');
    }

    $basePrefix = rtrim(str_replace('\\', '/', $baseDir), '/') . '/';
    $filePrefix = str_replace('\\', '/', $filePath);
    if (strpos($filePrefix, $basePrefix) !== 0) {
        failDownload('Access to QR file denied.');
    }

    $downloadCode = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) ($item['unique_code'] ?? 'QR'));
    if ($downloadCode === null || $downloadCode === '') {
        $downloadCode = 'QR_CODE';
    }
    $downloadName = 'qr_' . $downloadCode . '.png';

    if (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Description: File Transfer');
    header('Content-Type: image/png');
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . (string) filesize($filePath));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    readfile($filePath);
    exit;
} catch (PDOException $e) {
    failDownload('Could not process QR download. Please try again.');
}

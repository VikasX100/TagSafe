<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
securityRequireLogin('login.php');
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/ui.php';

$userId = (int) $_SESSION['user_id'];
$errors = [];
$success = '';
$items = [];
$focusItem = null;

$csrfToken = (string) ($_SESSION['csrf_token'] ?? '');
if ($csrfToken === '') {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $csrfToken;
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function getBaseUrl(): string
{
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = rtrim($dir, '/');
    if ($dir === '.' || $dir === '/') {
        $dir = '';
    }

    return $scheme . '://' . $host . ($dir === '' ? '' : $dir);
}

function buildScanUrl(string $uniqueCode): string
{
    return getBaseUrl() . '/scan.php?code=' . rawurlencode($uniqueCode);
}

function fetchQrImage(string $scanUrl): string
{
    $endpoint = 'https://quickchart.io/qr?size=500&format=png&margin=2&text=' . rawurlencode($scanUrl);
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 12,
            'ignore_errors' => true,
        ],
    ]);

    $binary = @file_get_contents($endpoint, false, $context);
    if (($binary === false || $binary === '') && function_exists('curl_init')) {
        $ch = curl_init($endpoint);
        if ($ch !== false) {
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
            ]);
            $result = curl_exec($ch);
            if ($result !== false) {
                $binary = (string) $result;
            }
            curl_close($ch);
        }
    }

    if ($binary === false || $binary === '') {
        throw new RuntimeException('Could not generate QR image from external service.');
    }

    if (strncmp($binary, "\x89PNG", 4) !== 0) {
        throw new RuntimeException('QR service returned unexpected data.');
    }

    return $binary;
}

function canDeleteQrFile(string $relativePath): bool
{
    if ($relativePath === '') {
        return false;
    }

    if (strpos($relativePath, 'qrcodes/') !== 0) {
        return false;
    }

    $base = basename($relativePath);
    return preg_match('/^qr_item_[0-9]+_[0-9]+\.png$/', $base) === 1;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Invalid request token. Please refresh and retry.';
    }

    $itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
    if (!$itemId || $itemId < 1) {
        $errors[] = 'Invalid asset selected for QR generation.';
    }

    if (empty($errors)) {
        try {
            $itemStmt = $pdo->prepare(
                'SELECT id, unique_code, qr_image_path, qr_enabled
                 FROM items
                 WHERE id = :id AND user_id = :user_id
                 LIMIT 1'
            );
            $itemStmt->execute([
                ':id' => $itemId,
                ':user_id' => $userId,
            ]);
            $focusItem = $itemStmt->fetch();

            if (!$focusItem) {
                $errors[] = 'Asset not found.';
            }
        } catch (PDOException $e) {
            $errors[] = 'Could not validate selected asset.';
        }
    }

    if (empty($errors) && $focusItem) {
        try {
            $scanUrl = buildScanUrl((string) $focusItem['unique_code']);
            $qrBinary = fetchQrImage($scanUrl);

            $qrDir = __DIR__ . DIRECTORY_SEPARATOR . 'qrcodes';
            if (!is_dir($qrDir) && !mkdir($qrDir, 0755, true) && !is_dir($qrDir)) {
                throw new RuntimeException('Unable to create qrcodes directory.');
            }

            $fileName = 'qr_item_' . (int) $focusItem['id'] . '_' . time() . '.png';
            $relativePath = 'qrcodes/' . $fileName;
            $absolutePath = __DIR__ . DIRECTORY_SEPARATOR . $relativePath;

            $bytes = @file_put_contents($absolutePath, $qrBinary);
            if ($bytes === false || $bytes < 100) {
                throw new RuntimeException('Unable to save generated QR image.');
            }

            $oldPath = (string) ($focusItem['qr_image_path'] ?? '');
            if (canDeleteQrFile($oldPath)) {
                $oldAbs = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldPath);
                if (is_file($oldAbs)) {
                    @unlink($oldAbs);
                }
            }

            $updateStmt = $pdo->prepare(
                'UPDATE items
                 SET qr_image_path = :qr_image_path, updated_at = NOW()
                 WHERE id = :id AND user_id = :user_id'
            );
            $updateStmt->execute([
                ':qr_image_path' => $relativePath,
                ':id' => (int) $focusItem['id'],
                ':user_id' => $userId,
            ]);

            $_SESSION['flash_qr_success'] = 'QR generated successfully.';
            header('Location: generate_qr.php?item_id=' . (int) $focusItem['id']);
            exit;
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        } catch (PDOException $e) {
            $errors[] = 'QR generated but DB update failed. Please regenerate.';
        }
    }
}

$success = (string) ($_SESSION['flash_qr_success'] ?? '');
unset($_SESSION['flash_qr_success']);

$focusItemId = filter_input(INPUT_GET, 'item_id', FILTER_VALIDATE_INT);

try {
    $listStmt = $pdo->prepare(
        'SELECT id, item_type, model, color, partial_identifier, unique_code, qr_image_path, qr_enabled, created_at
         FROM items
         WHERE user_id = :user_id
         ORDER BY id DESC'
    );
    $listStmt->execute([':user_id' => $userId]);
    $items = $listStmt->fetchAll();
} catch (PDOException $e) {
    $errors[] = 'Could not load assets list.';
}

if ($focusItemId && $focusItemId > 0) {
    foreach ($items as $row) {
        if ((int) $row['id'] === $focusItemId) {
            $focusItem = $row;
            break;
        }
    }
}

if (!$focusItem && !empty($items)) {
    $focusItem = $items[0];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR Settings | TagSafe</title>
    <?php tagsafeHeadAssets(); ?>
</head>
<body class="ts-page">
    <?php tagsafeRenderNavbar('', 'home'); ?>

    <main class="ts-main">
        <div class="dashboard-shell">
            <?php tagsafeRenderDashboardSidebar('settings'); ?>

            <section class="dashboard-main">
                <article class="ts-card ts-reveal">
                    <h1 class="ts-title">QR Settings</h1>
                    <p class="ts-subtitle">Generate, regenerate, preview, and download QR images for each registered tag.</p>

                    <?php if ($success !== ''): ?>
                        <div class="alert-ok" style="margin-top:12px;"><?php echo e($success); ?></div>
                    <?php endif; ?>

                    <?php if (!empty($errors)): ?>
                        <div class="alert-error" style="margin-top:12px;">
                            <?php foreach ($errors as $error): ?>
                                <div><?php echo e($error); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (empty($items)): ?>
                        <div class="ts-empty" style="margin-top:12px;">No tags found. Add a tag first from <a href="add_item.php">Add New Tag</a>.</div>
                    <?php else: ?>
                        <div class="asset-grid" style="margin-top:14px;">
                            <?php foreach ($items as $item): ?>
                                <article class="asset-card ts-card" style="padding:14px;">
                                    <div class="asset-top">
                                        <h3 class="asset-title"><?php echo e(strtoupper((string) $item['item_type'])); ?> | <?php echo e((string) $item['model']); ?></h3>
                                        <?php if ((int) $item['qr_enabled'] === 1): ?>
                                            <span class="badge badge-on">Enabled</span>
                                        <?php else: ?>
                                            <span class="badge badge-off">Disabled</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="asset-code"><?php echo e((string) $item['unique_code']); ?></div>

                                    <div class="asset-qr" style="margin-top:10px;">
                                        <?php if (!empty($item['qr_image_path'])): ?>
                                            <img src="<?php echo e((string) $item['qr_image_path']); ?>?v=<?php echo time(); ?>" alt="QR code" style="max-height:112px; border-radius:8px;">
                                        <?php else: ?>
                                            QR Preview
                                        <?php endif; ?>
                                    </div>

                                    <div class="ts-inline-actions">
                                        <?php if (!empty($item['qr_image_path'])): ?>
                                            <a class="ts-btn ts-btn-outline" href="<?php echo e((string) $item['qr_image_path']); ?>" target="_blank" rel="noopener">View</a>
                                        <?php endif; ?>

                                        <form method="post" action="generate_qr.php?item_id=<?php echo (int) $item['id']; ?>" style="display:inline; margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                            <input type="hidden" name="item_id" value="<?php echo (int) $item['id']; ?>">
                                            <button type="submit" class="ts-btn ts-btn-primary"><?php echo empty($item['qr_image_path']) ? 'Generate' : 'Regenerate'; ?></button>
                                        </form>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </article>

                <article class="ts-card ts-reveal">
                    <h2 class="ts-title" style="font-size:1.35rem;">Focused Preview</h2>
                    <?php if ($focusItem): ?>
                        <div class="ts-kv" style="margin-top:12px;">
                            <div class="ts-kv-row"><span class="ts-kv-key">Asset</span><span class="ts-kv-value"><?php echo e(strtoupper((string) $focusItem['item_type'])); ?> | <?php echo e((string) $focusItem['model']); ?></span></div>
                            <div class="ts-kv-row"><span class="ts-kv-key">Code</span><span class="ts-kv-value"><?php echo e((string) $focusItem['unique_code']); ?></span></div>
                        </div>
                        <div class="ts-muted" style="margin-top:10px;">Scan URL: <?php echo e(buildScanUrl((string) $focusItem['unique_code'])); ?></div>

                        <div class="asset-qr" style="margin-top:12px; min-height:220px;">
                            <?php if (!empty($focusItem['qr_image_path'])): ?>
                                <div>
                                    <img src="<?php echo e((string) $focusItem['qr_image_path']); ?>?v=<?php echo time(); ?>" alt="QR code" style="max-height:210px; border-radius:10px;">
                                    <div style="margin-top:10px;"><a class="ts-btn ts-btn-outline" href="<?php echo e((string) $focusItem['qr_image_path']); ?>" download>Download QR</a></div>
                                </div>
                            <?php else: ?>
                                Generate QR from the card list to preview here.
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="ts-empty" style="margin-top:12px;">No focus item available.</div>
                    <?php endif; ?>
                </article>
            </section>
        </div>
    </main>

    <?php tagsafeRenderFooter(); ?>
    <?php tagsafeMainScript(); ?>
</body>
</html>


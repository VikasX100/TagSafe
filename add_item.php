<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
securityRequireLogin('login.php');
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/ui.php';

$userId = (int) $_SESSION['user_id'];
$allowedItemTypes = ['car', 'bike', 'laptop'];
$serviceTypeBySlug = [
    'car-qr-contact' => 'car',
    'bike-qr-contact' => 'bike',
    'laptop-qr-contact' => 'laptop',
];

$errors = [];
$orders = [];
$orderMap = [];
$recentItems = [];
$createdItem = null;

$old = [
    'order_id' => '',
    'item_type' => '',
    'model' => '',
    'color' => '',
    'partial_identifier' => '',
];

$csrfToken = (string) ($_SESSION['csrf_token'] ?? '');
if ($csrfToken === '') {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $csrfToken;
}

if (isset($_GET['order_id'])) {
    $prefillOrder = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);
    if ($prefillOrder && $prefillOrder > 0) {
        $old['order_id'] = (string) $prefillOrder;
    }
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function strLenSafe(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }

    return strlen($value);
}

function generateUniqueItemCode(string $itemType): string
{
    $prefixMap = ['car' => 'CAR', 'bike' => 'BIK', 'laptop' => 'LTP'];
    $prefix = $prefixMap[$itemType] ?? 'AST';

    return $prefix . '-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(4)));
}

try {
    $ordersStmt = $pdo->prepare(
        'SELECT
            o.id,
            o.order_ref,
            o.expires_at,
            p.name AS product_name,
            p.slug AS product_slug
         FROM orders o
         INNER JOIN products p ON p.id = o.product_id
         WHERE o.user_id = :user_id
           AND o.payment_status = \'paid\'
           AND o.order_status = \'active\'
           AND (o.expires_at IS NULL OR o.expires_at >= NOW())
         ORDER BY o.created_at DESC'
    );
    $ordersStmt->execute([':user_id' => $userId]);
    $orders = $ordersStmt->fetchAll();

    foreach ($orders as $row) {
        $orderMap[(int) $row['id']] = $row;
    }
} catch (PDOException $e) {
    $errors[] = 'Could not load active services. Please try again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['order_id'] = trim((string) ($_POST['order_id'] ?? ''));
    $old['item_type'] = trim((string) ($_POST['item_type'] ?? ''));
    $old['model'] = trim((string) ($_POST['model'] ?? ''));
    $old['color'] = trim((string) ($_POST['color'] ?? ''));
    $old['partial_identifier'] = strtoupper(trim((string) ($_POST['partial_identifier'] ?? '')));

    $postedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Invalid request token. Refresh the page and try again.';
    }

    $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
    if (!$orderId || $orderId < 1 || !isset($orderMap[$orderId])) {
        $errors[] = 'Please select a valid active service order.';
    }

    $itemType = $old['item_type'];
    if (!in_array($itemType, $allowedItemTypes, true)) {
        $errors[] = 'Please select a valid asset type.';
    }

    if (strLenSafe($old['model']) < 2 || strLenSafe($old['model']) > 100) {
        $errors[] = 'Model must be between 2 and 100 characters.';
    }

    if (strLenSafe($old['color']) < 2 || strLenSafe($old['color']) > 50) {
        $errors[] = 'Color must be between 2 and 50 characters.';
    }

    if (strLenSafe($old['partial_identifier']) < 2 || strLenSafe($old['partial_identifier']) > 40) {
        $errors[] = 'Partial identifier must be between 2 and 40 characters.';
    }

    if (!preg_match('/^[A-Z0-9\- ]+$/', $old['partial_identifier'])) {
        $errors[] = 'Partial identifier can use only A-Z, 0-9, spaces, and hyphens.';
    }

    if ($orderId && isset($orderMap[$orderId])) {
        $productSlug = (string) $orderMap[$orderId]['product_slug'];
        $expectedItemType = $serviceTypeBySlug[$productSlug] ?? '';

        if ($expectedItemType !== '' && $expectedItemType !== $itemType) {
            $errors[] = 'Selected service supports only "' . strtoupper($expectedItemType) . '" assets.';
        }
    }

    if (empty($errors)) {
        $inserted = false;

        for ($attempt = 0; $attempt < 5 && !$inserted; $attempt++) {
            $uniqueCode = generateUniqueItemCode($itemType);

            try {
                $insertStmt = $pdo->prepare(
                    'INSERT INTO items (
                        user_id,
                        order_id,
                        item_type,
                        model,
                        color,
                        partial_identifier,
                        unique_code,
                        qr_enabled
                    ) VALUES (
                        :user_id,
                        :order_id,
                        :item_type,
                        :model,
                        :color,
                        :partial_identifier,
                        :unique_code,
                        :qr_enabled
                    )'
                );

                $insertStmt->execute([
                    ':user_id' => $userId,
                    ':order_id' => $orderId,
                    ':item_type' => $itemType,
                    ':model' => $old['model'],
                    ':color' => $old['color'],
                    ':partial_identifier' => $old['partial_identifier'],
                    ':unique_code' => $uniqueCode,
                    ':qr_enabled' => 1,
                ]);

                $inserted = true;
                $itemId = (int) $pdo->lastInsertId();
                $_SESSION['flash_item_success'] = 'Asset registered successfully.';
                header('Location: add_item.php?item_id=' . $itemId);
                exit;
            } catch (PDOException $e) {
                if ((int) $e->getCode() !== 23000) {
                    $errors[] = 'Could not register asset. Please try again.';
                    break;
                }
            }
        }

        if (!$inserted && empty($errors)) {
            $errors[] = 'Could not generate a unique asset code. Please retry.';
        }
    }
}

$flashItemSuccess = (string) ($_SESSION['flash_item_success'] ?? '');
unset($_SESSION['flash_item_success']);

$itemId = filter_input(INPUT_GET, 'item_id', FILTER_VALIDATE_INT);
if ($itemId && $itemId > 0) {
    try {
        $itemStmt = $pdo->prepare(
            'SELECT id, item_type, model, color, partial_identifier, unique_code, qr_image_path, qr_enabled, created_at
             FROM items
             WHERE id = :id AND user_id = :user_id
             LIMIT 1'
        );
        $itemStmt->execute([
            ':id' => $itemId,
            ':user_id' => $userId,
        ]);
        $createdItem = $itemStmt->fetch() ?: null;
    } catch (PDOException $e) {
        // Ignore created item card if lookup fails.
    }
}

try {
    $recentStmt = $pdo->prepare(
        'SELECT id, item_type, model, color, partial_identifier, unique_code, qr_image_path, qr_enabled, created_at
         FROM items
         WHERE user_id = :user_id
         ORDER BY id DESC
         LIMIT 5'
    );
    $recentStmt->execute([':user_id' => $userId]);
    $recentItems = $recentStmt->fetchAll();
} catch (PDOException $e) {
    // Keep form usable even if recent list query fails.
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New Tag | TagSafe</title>
    <?php tagsafeHeadAssets(); ?>
</head>
<body class="ts-page">
    <?php tagsafeRenderNavbar('', 'home'); ?>

    <main class="ts-main">
        <div class="dashboard-shell">
            <?php tagsafeRenderDashboardSidebar('add'); ?>

            <section class="dashboard-main">
                <article class="ts-card ts-reveal">
                    <h1 class="ts-title">Add New Tag</h1>
                    <p class="ts-subtitle">Register a new asset and create a secure TagSafe QR contact identity.</p>

                    <?php if (!empty($errors)): ?>
                        <div class="alert-error" style="margin-top:12px;">
                            <?php foreach ($errors as $error): ?>
                                <div><?php echo e($error); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($flashItemSuccess !== ''): ?>
                        <div class="alert-ok" style="margin-top:12px;"><?php echo e($flashItemSuccess); ?></div>
                    <?php endif; ?>

                    <?php if (empty($orders)): ?>
                        <div class="ts-empty" style="margin-top:12px;">
                            No active paid service found. Purchase first from <a href="pages/marketplace.php">Marketplace</a>.
                        </div>
                    <?php else: ?>
                        <form method="post" action="add_item.php" novalidate class="ts-form-grid" style="margin-top:14px; max-width:760px;">
                            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

                            <div class="ts-field">
                                <label for="order_id">Service Order</label>
                                <select id="order_id" name="order_id" required>
                                    <option value="">Select service order</option>
                                    <?php foreach ($orders as $order): ?>
                                        <?php $oid = (int) $order['id']; ?>
                                        <option value="<?php echo $oid; ?>" <?php echo ($old['order_id'] === (string) $oid) ? 'selected' : ''; ?>>
                                            <?php echo e((string) $order['order_ref']); ?> - <?php echo e((string) $order['product_name']); ?>
                                            <?php if (!empty($order['expires_at'])): ?>
                                                (expires: <?php echo e((string) $order['expires_at']); ?>)
                                            <?php endif; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="ts-field">
                                <label for="item_type">Item Type</label>
                                <select id="item_type" name="item_type" required>
                                    <option value="">Select item type</option>
                                    <option value="car" <?php echo ($old['item_type'] === 'car') ? 'selected' : ''; ?>>Car</option>
                                    <option value="bike" <?php echo ($old['item_type'] === 'bike') ? 'selected' : ''; ?>>Bike</option>
                                    <option value="laptop" <?php echo ($old['item_type'] === 'laptop') ? 'selected' : ''; ?>>Laptop</option>
                                </select>
                            </div>

                            <div class="ts-field">
                                <label for="model">Model</label>
                                <input id="model" name="model" type="text" maxlength="100" required value="<?php echo e($old['model']); ?>" placeholder="Honda City / Dell XPS 15">
                            </div>

                            <div class="ts-field">
                                <label for="color">Color</label>
                                <input id="color" name="color" type="text" maxlength="50" required value="<?php echo e($old['color']); ?>" placeholder="White / Silver">
                            </div>

                            <div class="ts-field">
                                <label for="partial_identifier">Partial Identifier</label>
                                <input id="partial_identifier" name="partial_identifier" type="text" maxlength="40" required value="<?php echo e($old['partial_identifier']); ?>" placeholder="KA01AB1234 / SN-45A1">
                            </div>

                            <button type="submit" class="ts-btn ts-btn-primary">Submit Tag</button>
                        </form>
                    <?php endif; ?>
                </article>

                <article class="ts-card ts-reveal">
                    <h2 class="ts-title" style="font-size:1.35rem;">Tag Summary</h2>

                    <?php if ($createdItem): ?>
                        <div class="ts-kv" style="margin-top:12px;">
                            <div class="ts-kv-row"><span class="ts-kv-key">Item Type</span><span class="ts-kv-value"><?php echo e((string) strtoupper((string) $createdItem['item_type'])); ?></span></div>
                            <div class="ts-kv-row"><span class="ts-kv-key">Model</span><span class="ts-kv-value"><?php echo e((string) $createdItem['model']); ?></span></div>
                            <div class="ts-kv-row"><span class="ts-kv-key">Color</span><span class="ts-kv-value"><?php echo e((string) $createdItem['color']); ?></span></div>
                            <div class="ts-kv-row"><span class="ts-kv-key">Identifier</span><span class="ts-kv-value"><?php echo e((string) $createdItem['partial_identifier']); ?></span></div>
                        </div>
                        <div class="asset-code" style="margin-top:10px;">Code: <?php echo e((string) $createdItem['unique_code']); ?></div>
                    <?php else: ?>
                        <div class="ts-empty" style="margin-top:12px;">Register a tag to see the generated code here.</div>
                    <?php endif; ?>

                    <h3 style="margin:20px 0 0;">Recent Tags</h3>
                    <?php if (empty($recentItems)): ?>
                        <div class="ts-empty">No tags registered yet.</div>
                    <?php else: ?>
                        <div class="asset-grid" style="margin-top:10px;">
                            <?php foreach ($recentItems as $item): ?>
                                <article class="asset-card ts-card" style="padding:12px;">
                                    <div class="asset-top">
                                        <h4 class="asset-title"><?php echo e(strtoupper((string) $item['item_type'])); ?></h4>
                                        <?php if ((int) $item['qr_enabled'] === 1): ?>
                                            <span class="badge badge-on">Enabled</span>
                                        <?php else: ?>
                                            <span class="badge badge-off">Disabled</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="ts-muted" style="font-size:13px;"><?php echo e((string) $item['model']); ?> | <?php echo e((string) $item['partial_identifier']); ?></div>
                                    <div class="asset-code" style="margin-top:8px;"><?php echo e((string) $item['unique_code']); ?></div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </article>
            </section>
        </div>
    </main>

    <?php tagsafeRenderFooter(); ?>
    <?php tagsafeMainScript(); ?>
</body>
</html>


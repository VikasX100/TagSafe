<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
securityRequireLogin('../login.php');
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/ui.php';

$errors = [];
$product = null;
$csrfToken = $_SESSION['csrf_token'] ?? '';

if ($csrfToken === '') {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $csrfToken;
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function generateOrderRef(): string
{
    return 'ORD-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

$productId = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
}

if (!$productId || $productId < 1) {
    $errors[] = 'Invalid service selected.';
} else {
    try {
        $pstmt = $pdo->prepare(
            'SELECT id, name, description, price, duration_days
             FROM products
             WHERE id = :id AND is_active = 1
             LIMIT 1'
        );
        $pstmt->execute([':id' => $productId]);
        $product = $pstmt->fetch();

        if (!$product) {
            $errors[] = 'Selected service is unavailable.';
        }
    } catch (PDOException $e) {
        $errors[] = 'Unable to fetch service details.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errors) && $product) {
    $postedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Invalid request token. Please refresh and try again.';
    } else {
        $userId = (int) $_SESSION['user_id'];
        $durationDays = max(1, (int) $product['duration_days']);
        $startsAt = new DateTimeImmutable('now');
        $expiresAt = $startsAt->modify('+' . $durationDays . ' days');

        $inserted = false;
        for ($i = 0; $i < 5 && !$inserted; $i++) {
            $orderRef = generateOrderRef();

            try {
                $insert = $pdo->prepare(
                    'INSERT INTO orders (
                        order_ref,
                        user_id,
                        product_id,
                        amount,
                        currency,
                        payment_status,
                        order_status,
                        starts_at,
                        expires_at
                    ) VALUES (
                        :order_ref,
                        :user_id,
                        :product_id,
                        :amount,
                        :currency,
                        :payment_status,
                        :order_status,
                        :starts_at,
                        :expires_at
                    )'
                );

                $insert->execute([
                    ':order_ref' => $orderRef,
                    ':user_id' => $userId,
                    ':product_id' => (int) $product['id'],
                    ':amount' => (float) $product['price'],
                    ':currency' => 'INR',
                    ':payment_status' => 'paid',
                    ':order_status' => 'active',
                    ':starts_at' => $startsAt->format('Y-m-d H:i:s'),
                    ':expires_at' => $expiresAt->format('Y-m-d H:i:s'),
                ]);

                $orderId = (int) $pdo->lastInsertId();
                $inserted = true;

                $_SESSION['flash_success'] = 'Service purchased successfully. Order reference: ' . $orderRef;
                header('Location: order_success.php?order_id=' . $orderId);
                exit;
            } catch (PDOException $e) {
                if ((int) $e->getCode() !== 23000) {
                    $errors[] = 'Order creation failed. Please try again.';
                    break;
                }
            }
        }

        if (!$inserted && empty($errors)) {
            $errors[] = 'Could not generate a unique order reference. Please try again.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Service | TagSafe</title>
    <?php tagsafeHeadAssets('../'); ?>
</head>
<body class="ts-page">
    <?php tagsafeRenderNavbar('../', 'pricing'); ?>

    <main class="ts-main">
        <section class="ts-section">
            <div class="ts-container" style="max-width:820px;">
                <article class="ts-card ts-reveal" style="padding:24px;">
                    <h1 class="ts-title">Purchase Service</h1>
                    <p class="ts-subtitle">Secure your selected TagSafe plan and activate contact service instantly.</p>

                    <?php if (!empty($errors)): ?>
                        <div class="alert-error" style="margin-top:12px;">
                            <?php foreach ($errors as $error): ?>
                                <div><?php echo e($error); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($product): ?>
                        <div class="ts-card" style="margin-top:12px;padding:16px;">
                            <h2 style="margin:0;color:#f8fafc;"><?php echo e((string) $product['name']); ?></h2>
                            <p class="ts-muted" style="margin:8px 0 0;"><?php echo e((string) ($product['description'] ?? '')); ?></p>
                            <div class="ts-kv" style="margin-top:12px;">
                                <div class="ts-kv-row"><span class="ts-kv-key">Duration</span><span class="ts-kv-value"><?php echo (int) $product['duration_days']; ?> days</span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Amount</span><span class="ts-kv-value">Rs <?php echo number_format((float) $product['price'], 2); ?></span></div>
                                <div class="ts-kv-row"><span class="ts-kv-key">Payment</span><span class="ts-kv-value">Auto Confirm (Demo)</span></div>
                            </div>
                        </div>

                        <form method="post" action="purchase.php" class="actions" style="margin-top:14px;">
                            <input type="hidden" name="product_id" value="<?php echo (int) $product['id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                            <button type="submit" class="ts-btn ts-btn-primary">Confirm Purchase</button>
                            <a class="ts-btn ts-btn-outline" href="marketplace.php">Cancel</a>
                        </form>
                    <?php endif; ?>
                </article>
            </div>
        </section>
    </main>

    <?php tagsafeRenderFooter('../'); ?>
    <?php tagsafeMainScript('../'); ?>
</body>
</html>


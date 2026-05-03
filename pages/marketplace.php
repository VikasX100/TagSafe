<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
securityRequireLogin('../login.php');
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/ui.php';

$products = [];
$dbError = '';

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

try {
    $stmt = $pdo->query(
        'SELECT id, name, description, price, duration_days
         FROM products
         WHERE is_active = 1
         ORDER BY id ASC'
    );
    $products = $stmt->fetchAll();
} catch (PDOException $e) {
    $dbError = 'Could not load services right now. Please try again later.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pricing | TagSafe</title>
    <?php tagsafeHeadAssets('../'); ?>
    <style>
        .ts-pricev2-page {
            background:
                radial-gradient(circle at 9% 10%, rgba(50, 197, 255, 0.2), transparent 30%),
                linear-gradient(180deg, #04102a 0%, #030b1f 100%);
        }

        .ts-pricev2-main {
            padding: 38px 0 66px;
        }

        .ts-pricev2-shell {
            border-radius: 20px;
            border: 1px solid rgba(102, 170, 240, 0.34);
            background: linear-gradient(165deg, rgba(7, 26, 55, 0.9), rgba(4, 15, 34, 0.9));
            box-shadow: 0 26px 44px rgba(2, 8, 21, 0.56);
            padding: 24px;
            position: relative;
            overflow: hidden;
        }

        .ts-pricev2-shell::before {
            content: '';
            position: absolute;
            inset: 0;
            background:
                repeating-linear-gradient(
                    90deg,
                    transparent 0,
                    transparent 44px,
                    rgba(88, 142, 219, 0.08) 45px
                );
            mask-image: radial-gradient(circle at 52% 10%, rgba(0, 0, 0, 0.95), transparent 78%);
            pointer-events: none;
        }

        .ts-pricev2-head {
            position: relative;
            z-index: 1;
            text-align: center;
            margin-bottom: 16px;
        }

        .ts-pricev2-head h1 {
            margin: 0;
            color: #f3fbff;
            font-size: clamp(1.6rem, 3.7vw, 2.5rem);
        }

        .ts-pricev2-head p {
            margin: 8px 0 0;
            color: #a5c9e0;
        }

        .ts-pricev2-grid {
            position: relative;
            z-index: 1;
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .ts-pricev2-card {
            border-radius: 16px;
            border: 1px solid rgba(101, 171, 242, 0.28);
            background: linear-gradient(155deg, rgba(9, 30, 61, 0.86), rgba(6, 21, 43, 0.84));
            padding: 16px;
        }

        .ts-pricev2-card.featured {
            border-color: rgba(89, 222, 255, 0.56);
            box-shadow: 0 0 0 1px rgba(98, 228, 255, 0.35), 0 0 22px rgba(62, 208, 255, 0.24);
        }

        .ts-pricev2-badge {
            display: inline-flex;
            border-radius: 999px;
            padding: 4px 9px;
            border: 1px solid rgba(98, 170, 241, 0.36);
            color: #9fd4ee;
            background: rgba(9, 40, 73, 0.7);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .ts-pricev2-name {
            margin: 10px 0 0;
            color: #e9f9ff;
            font-size: 1.1rem;
        }

        .ts-pricev2-price {
            margin: 10px 0 0;
            font-size: 2rem;
            line-height: 1;
            color: #ecfaff;
            font-weight: 700;
        }

        .ts-pricev2-price small {
            color: #93bbd3;
            font-size: 12px;
            margin-left: 5px;
            font-weight: 600;
        }

        .ts-pricev2-copy {
            margin: 10px 0 0;
            color: #a9cce2;
            min-height: 44px;
            font-size: 13px;
        }

        .ts-pricev2-list {
            list-style: none;
            margin: 12px 0 0;
            padding: 0;
            display: grid;
            gap: 7px;
            color: #bfdff1;
            font-size: 13px;
        }

        .ts-pricev2-list li::before {
            content: '•';
            color: #6ee7ff;
            margin-right: 8px;
        }

        .ts-pricev2-card .ts-btn {
            width: 100%;
            margin-top: 14px;
        }

        .ts-pricev2-faq {
            position: relative;
            z-index: 1;
            margin-top: 18px;
            border-radius: 14px;
            border: 1px solid rgba(99, 164, 229, 0.28);
            background: rgba(6, 22, 45, 0.76);
            padding: 14px;
        }

        .ts-pricev2-faq h2 {
            margin: 0 0 10px;
            color: #eaf8ff;
            font-size: 1rem;
        }

        .ts-pricev2-q {
            border-radius: 10px;
            border: 1px solid rgba(98, 165, 230, 0.22);
            background: rgba(7, 28, 53, 0.68);
            padding: 10px;
            color: #b7d7ea;
            font-size: 13px;
        }

        .ts-pricev2-q + .ts-pricev2-q {
            margin-top: 8px;
        }

        @media (max-width: 980px) {
            .ts-pricev2-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="ts-page ts-pricev2-page" data-disable-video-bg>
    <?php tagsafeRenderNavbar('../', 'pricing'); ?>

    <main class="ts-main ts-pricev2-main">
        <section>
            <div class="ts-container">
                <div class="ts-pricev2-shell ts-reveal">
                    <header class="ts-pricev2-head">
                        <h1>Choose Your Secure Contact Plan</h1>
                        <p>Simple monthly plans for personal, business, and fleet needs.</p>
                    </header>

                    <?php if ($dbError !== ''): ?>
                        <div class="alert-error"><?php echo e($dbError); ?></div>
                    <?php endif; ?>

                    <?php if (empty($products) && $dbError === ''): ?>
                        <div class="ts-empty">No active service plans are available right now.</div>
                    <?php endif; ?>

                    <?php if (!empty($products)): ?>
                        <div class="ts-pricev2-grid">
                            <?php foreach ($products as $index => $product): ?>
                                <article class="ts-pricev2-card <?php echo $index === 1 ? 'featured' : ''; ?> ts-reveal">
                                    <span class="ts-pricev2-badge"><?php echo $index === 1 ? 'Most Popular' : 'Starter'; ?></span>
                                    <h2 class="ts-pricev2-name"><?php echo e((string) $product['name']); ?></h2>
                                    <p class="ts-pricev2-price">Rs <?php echo number_format((float) $product['price'], 0); ?><small>/ month</small></p>
                                    <p class="ts-pricev2-copy"><?php echo e((string) ($product['description'] ?? 'Secure contact routing')); ?></p>
                                    <ul class="ts-pricev2-list">
                                        <li><?php echo (int) $product['duration_days']; ?> day coverage window</li>
                                        <li>Private call and message relay</li>
                                        <li>QR dashboard management</li>
                                    </ul>
                                    <a class="ts-btn ts-btn-primary" href="purchase.php?product_id=<?php echo (int) $product['id']; ?>">Choose Plan</a>
                                </article>
                            <?php endforeach; ?>
                        </div>

                        <section class="ts-pricev2-faq ts-reveal">
                            <h2>Frequently Asked Questions</h2>
                            <div class="ts-pricev2-q">How secure is TagSafe? Your number is never directly exposed to finders.</div>
                            <div class="ts-pricev2-q">Can I upgrade later? Yes, you can switch to a higher plan anytime.</div>
                            <div class="ts-pricev2-q">Do I need an app? No, scanning and contact work directly in a browser.</div>
                        </section>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </main>

    <?php tagsafeRenderFooter('../'); ?>
    <?php tagsafeMainScript('../'); ?>
</body>
</html>


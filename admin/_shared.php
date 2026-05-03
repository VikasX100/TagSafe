<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/ui.php';
securityRequireLogin('../login.php');

if ((string) ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Access Denied | TagSafe</title>
        <?php tagsafeHeadAssets('../'); ?>
    </head>
    <body class="ts-page">
        <?php tagsafeRenderNavbar('../', 'home'); ?>
        <main class="ts-main">
            <section class="ts-section">
                <div class="ts-container" style="max-width:760px;">
                    <article class="ts-card">
                        <h1 class="ts-title">Access Denied</h1>
                        <p class="ts-subtitle">You do not have admin privileges for this area.</p>
                        <div class="actions" style="margin-top:12px;">
                            <a class="ts-btn ts-btn-outline" href="../dashboard.php">Back to Dashboard</a>
                            <a class="ts-btn ts-btn-primary" href="../logout.php">Logout</a>
                        </div>
                    </article>
                </div>
            </section>
        </main>
        <?php tagsafeRenderFooter('../'); ?>
        <?php tagsafeMainScript('../'); ?>
    </body>
    </html>
    <?php
    exit;
}

require __DIR__ . '/../config/db.php';

if (!function_exists('e')) {
    function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('adminRenderHeader')) {
    function adminRenderHeader(string $title, string $active = 'index'): void
    {
        $userName = (string) ($_SESSION['user_name'] ?? 'Admin');
        $links = [
            'index' => ['label' => 'Overview', 'href' => 'index.php', 'icon' => 'fa-chart-simple'],
            'users' => ['label' => 'Users', 'href' => 'users.php', 'icon' => 'fa-users'],
            'orders' => ['label' => 'Orders', 'href' => 'orders.php', 'icon' => 'fa-bag-shopping'],
            'items' => ['label' => 'Items', 'href' => 'items.php', 'icon' => 'fa-qrcode'],
            'calls' => ['label' => 'Call Logs', 'href' => 'call_logs.php', 'icon' => 'fa-phone'],
            'messages' => ['label' => 'Message Logs', 'href' => 'message_logs.php', 'icon' => 'fa-message'],
        ];
        ?>
        <!doctype html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?php echo e($title); ?> | TagSafe Admin</title>
            <?php tagsafeHeadAssets('../'); ?>
        </head>
        <body class="ts-page">
            <?php tagsafeRenderNavbar('../', 'home'); ?>
            <main class="ts-main">
                <div class="dashboard-shell">
                    <aside class="ts-glass dashboard-sidebar">
                        <h2 class="sidebar-title">Admin Console</h2>
                        <p class="sidebar-sub">Logged in as <?php echo e($userName); ?></p>
                        <nav class="sidebar-nav" aria-label="Admin menu">
                            <?php foreach ($links as $key => $link): ?>
                                <a href="<?php echo e($link['href']); ?>" class="sidebar-link <?php echo $active === $key ? 'active' : ''; ?>">
                                    <i class="fa-solid <?php echo e($link['icon']); ?>"></i>
                                    <span><?php echo e($link['label']); ?></span>
                                </a>
                            <?php endforeach; ?>
                            <a href="../dashboard.php" class="sidebar-link"><i class="fa-solid fa-house"></i><span>User Dashboard</span></a>
                            <a href="../logout.php" class="sidebar-link"><i class="fa-solid fa-right-from-bracket"></i><span>Logout</span></a>
                        </nav>
                    </aside>
                    <section class="dashboard-main">
                        <article class="ts-card">
                            <h1 class="ts-title"><?php echo e($title); ?></h1>
                            <p class="ts-subtitle">Admin tools for users, orders, items, and communication logs.</p>
                        </article>
        <?php
    }
}

if (!function_exists('adminRenderFooter')) {
    function adminRenderFooter(): void
    {
        ?>
                    </section>
                </div>
            </main>
            <?php tagsafeRenderFooter('../'); ?>
            <?php tagsafeMainScript('../'); ?>
        </body>
        </html>
        <?php
    }
}


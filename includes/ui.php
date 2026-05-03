<?php
declare(strict_types=1);

if (!function_exists('tagsafeEscape')) {
    function tagsafeEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('tagsafeIsLoggedIn')) {
    function tagsafeIsLoggedIn(): bool
    {
        if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
            return false;
        }

        if (function_exists('securityEnforceSession') && !securityEnforceSession()) {
            return false;
        }

        return true;
    }
}

if (!function_exists('tagsafeUserName')) {
    function tagsafeUserName(): string
    {
        $name = trim((string) ($_SESSION['user_name'] ?? 'User'));
        return $name === '' ? 'User' : $name;
    }
}

if (!function_exists('tagsafeHeadAssets')) {
    function tagsafeHeadAssets(string $assetPrefix = ''): void
    {
        $version = (string) ($_SERVER['REQUEST_TIME'] ?? time());
        ?>
        <link rel="stylesheet" href="<?php echo tagsafeEscape($assetPrefix); ?>assets/css/style.css?v=<?php echo tagsafeEscape($version); ?>">
        <?php
    }
}

if (!function_exists('tagsafeMainScript')) {
    function tagsafeMainScript(string $assetPrefix = ''): void
    {
        $version = (string) ($_SERVER['REQUEST_TIME'] ?? time());
        ?>
        <script src="<?php echo tagsafeEscape($assetPrefix); ?>assets/js/main.js?v=<?php echo tagsafeEscape($version); ?>" defer></script>
        <?php
    }
}

if (!function_exists('tagsafeRenderNavbar')) {
    function tagsafeRenderNavbar(string $assetPrefix = '', string $active = 'home'): void
    {
        $loggedIn = tagsafeIsLoggedIn();
        $isAdmin = ((string) ($_SESSION['role'] ?? '')) === 'admin';
        ?>
        <header class="ts-navbar">
            <div class="ts-container ts-nav-inner">
                <a class="ts-brand" href="<?php echo tagsafeEscape($assetPrefix); ?>index.php">
                    <span class="ts-brand-mark"><i class="fa-solid fa-qrcode"></i></span>
                    TagSafe
                </a>

                <nav class="ts-nav-links" aria-label="Primary">
                    <a href="<?php echo tagsafeEscape($assetPrefix); ?>index.php" class="<?php echo $active === 'home' ? 'active' : ''; ?>">Home</a>
                    <a href="<?php echo tagsafeEscape($assetPrefix); ?>index.php#features">Features</a>
                    <a href="<?php echo tagsafeEscape($assetPrefix); ?>pages/marketplace.php" class="<?php echo $active === 'pricing' ? 'active' : ''; ?>">Pricing</a>
                </nav>

                <div class="ts-nav-auth">
                    <?php if ($loggedIn): ?>
                        <a class="ts-btn ts-btn-outline" href="<?php echo tagsafeEscape($assetPrefix); ?>dashboard.php">Dashboard</a>
                        <?php if ($isAdmin): ?>
                            <a class="ts-btn ts-btn-soft" href="<?php echo tagsafeEscape($assetPrefix); ?>admin/index.php">Admin</a>
                        <?php endif; ?>
                        <a class="ts-btn ts-btn-primary" href="<?php echo tagsafeEscape($assetPrefix); ?>logout.php">Logout</a>
                    <?php else: ?>
                        <a class="ts-btn ts-btn-outline" href="<?php echo tagsafeEscape($assetPrefix); ?>login.php">Login</a>
                        <a class="ts-btn ts-btn-primary" href="<?php echo tagsafeEscape($assetPrefix); ?>register.php">Register</a>
                    <?php endif; ?>
                </div>

                <button class="ts-nav-toggle" type="button" data-nav-toggle="mobileMainNav" aria-label="Open menu">
                    <i class="fa-solid fa-bars"></i>
                </button>
            </div>

            <div class="ts-mobile-nav" id="mobileMainNav">
                <div class="ts-container ts-mobile-grid">
                    <a class="ts-btn ts-btn-outline" href="<?php echo tagsafeEscape($assetPrefix); ?>index.php">Home</a>
                    <a class="ts-btn ts-btn-outline" href="<?php echo tagsafeEscape($assetPrefix); ?>index.php#features">Features</a>
                    <a class="ts-btn ts-btn-outline" href="<?php echo tagsafeEscape($assetPrefix); ?>pages/marketplace.php">Pricing</a>
                    <?php if ($loggedIn): ?>
                        <a class="ts-btn ts-btn-outline" href="<?php echo tagsafeEscape($assetPrefix); ?>dashboard.php">Dashboard</a>
                        <?php if ($isAdmin): ?>
                            <a class="ts-btn ts-btn-soft" href="<?php echo tagsafeEscape($assetPrefix); ?>admin/index.php">Admin Panel</a>
                        <?php endif; ?>
                        <a class="ts-btn ts-btn-primary" href="<?php echo tagsafeEscape($assetPrefix); ?>logout.php">Logout</a>
                    <?php else: ?>
                        <a class="ts-btn ts-btn-outline" href="<?php echo tagsafeEscape($assetPrefix); ?>login.php">Login</a>
                        <a class="ts-btn ts-btn-primary" href="<?php echo tagsafeEscape($assetPrefix); ?>register.php">Register</a>
                    <?php endif; ?>
                </div>
            </div>
        </header>
        <?php
    }
}

if (!function_exists('tagsafeRenderFooter')) {
    function tagsafeRenderFooter(string $assetPrefix = ''): void
    {
        ?>
        <footer class="ts-footer">
            <div class="ts-container ts-footer-inner">
                <a class="ts-brand" href="<?php echo tagsafeEscape($assetPrefix); ?>index.php">
                    <span class="ts-brand-mark"><i class="fa-solid fa-qrcode"></i></span>
                    TagSafe
                </a>
                <div class="ts-footer-links">
                    <a href="<?php echo tagsafeEscape($assetPrefix); ?>index.php#features">Features</a>
                    <a href="<?php echo tagsafeEscape($assetPrefix); ?>pages/marketplace.php">Pricing</a>
                    <a href="<?php echo tagsafeEscape($assetPrefix); ?>scan.php">Scan</a>
                </div>
                <div class="ts-footer-copy">Copyright <?php echo date('Y'); ?> TagSafe. All rights reserved.</div>
            </div>
        </footer>
        <?php
    }
}

if (!function_exists('tagsafeRenderDashboardSidebar')) {
    function tagsafeRenderDashboardSidebar(string $active = 'dashboard', string $assetPrefix = ''): void
    {
        $links = [
            'dashboard' => ['label' => 'Dashboard', 'icon' => 'fa-gauge-high', 'href' => 'dashboard.php'],
            'tags' => ['label' => 'My QR Tags', 'icon' => 'fa-qrcode', 'href' => 'dashboard.php#assets'],
            'add' => ['label' => 'Add New Tag', 'icon' => 'fa-plus', 'href' => 'add_item.php'],
            'calls' => ['label' => 'Call Logs', 'icon' => 'fa-phone', 'href' => 'dashboard.php#calls'],
            'messages' => ['label' => 'Messages', 'icon' => 'fa-message', 'href' => 'dashboard.php#messages'],
            'settings' => ['label' => 'Settings', 'icon' => 'fa-sliders', 'href' => 'generate_qr.php'],
            'logout' => ['label' => 'Logout', 'icon' => 'fa-right-from-bracket', 'href' => 'logout.php'],
        ];
        ?>
        <aside class="ts-glass dashboard-sidebar">
            <h2 class="sidebar-title">Welcome back, <?php echo tagsafeEscape(tagsafeUserName()); ?></h2>
            <p class="sidebar-sub">Manage tags, calls, and messages securely.</p>
            <button class="ts-btn ts-btn-outline sidebar-toggle" type="button" data-nav-toggle="dashboardMenu">
                <i class="fa-solid fa-bars"></i> Menu
            </button>
            <nav class="sidebar-nav" id="dashboardMenu" aria-label="Dashboard menu">
                <?php foreach ($links as $key => $link): ?>
                    <a href="<?php echo tagsafeEscape($assetPrefix . $link['href']); ?>" class="sidebar-link <?php echo $active === $key ? 'active' : ''; ?>">
                        <i class="fa-solid <?php echo tagsafeEscape($link['icon']); ?>"></i>
                        <span><?php echo tagsafeEscape($link['label']); ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
        </aside>
        <?php
    }
}

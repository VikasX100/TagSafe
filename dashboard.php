<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
securityRequireLogin('login.php');
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/ui.php';

$userName = (string) ($_SESSION['user_name'] ?? 'User');
$userId = (int) $_SESSION['user_id'];
$isAdmin = (string) ($_SESSION['role'] ?? '') === 'admin';

$csrfToken = (string) ($_SESSION['csrf_token'] ?? '');
if ($csrfToken === '') {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $csrfToken;
}

$flashSuccess = (string) ($_SESSION['dashboard_success'] ?? '');
$flashError = (string) ($_SESSION['dashboard_error'] ?? '');
unset($_SESSION['dashboard_success'], $_SESSION['dashboard_error']);

$stats = [
    'active_services' => 0,
    'total_orders' => 0,
    'assets_registered' => 0,
    'active_qr' => 0,
    'disabled_qr' => 0,
    'total_calls' => 0,
    'total_messages' => 0,
];

$assets = [];
$callLogs = [];
$messageLogs = [];
$dataErrors = [];

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function shortText(string $text, int $maxLen = 80): string
{
    if ($maxLen < 4 || strlen($text) <= $maxLen) {
        return $text;
    }

    return substr($text, 0, $maxLen - 3) . '...';
}

try {
    $orderStatsStmt = $pdo->prepare(
        'SELECT
            SUM(CASE WHEN order_status = \'active\' THEN 1 ELSE 0 END) AS active_services,
            COUNT(*) AS total_orders
         FROM orders
         WHERE user_id = :user_id'
    );
    $orderStatsStmt->execute([':user_id' => $userId]);
    $orderRow = $orderStatsStmt->fetch();
    if ($orderRow) {
        $stats['active_services'] = (int) ($orderRow['active_services'] ?? 0);
        $stats['total_orders'] = (int) ($orderRow['total_orders'] ?? 0);
    }
} catch (PDOException $e) {
    $dataErrors[] = 'Unable to load order statistics.';
}

try {
    $assetStatsStmt = $pdo->prepare(
        'SELECT
            COUNT(*) AS assets_registered,
            SUM(CASE WHEN qr_enabled = 1 THEN 1 ELSE 0 END) AS active_qr,
            SUM(CASE WHEN qr_enabled = 0 THEN 1 ELSE 0 END) AS disabled_qr
         FROM items
         WHERE user_id = :user_id'
    );
    $assetStatsStmt->execute([':user_id' => $userId]);
    $assetRow = $assetStatsStmt->fetch();
    if ($assetRow) {
        $stats['assets_registered'] = (int) ($assetRow['assets_registered'] ?? 0);
        $stats['active_qr'] = (int) ($assetRow['active_qr'] ?? 0);
        $stats['disabled_qr'] = (int) ($assetRow['disabled_qr'] ?? 0);
    }
} catch (PDOException $e) {
    $dataErrors[] = 'Unable to load asset statistics.';
}

try {
    $callStatsStmt = $pdo->prepare('SELECT COUNT(*) FROM call_requests WHERE owner_user_id = :user_id');
    $callStatsStmt->execute([':user_id' => $userId]);
    $stats['total_calls'] = (int) $callStatsStmt->fetchColumn();
} catch (PDOException $e) {
    $dataErrors[] = 'Unable to load call statistics.';
}

try {
    $messageStatsStmt = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE owner_user_id = :user_id');
    $messageStatsStmt->execute([':user_id' => $userId]);
    $stats['total_messages'] = (int) $messageStatsStmt->fetchColumn();
} catch (PDOException $e) {
    $dataErrors[] = 'Unable to load message statistics.';
}

try {
    $assetsStmt = $pdo->prepare(
        'SELECT
            i.id,
            i.item_type,
            i.model,
            i.color,
            i.partial_identifier,
            i.unique_code,
            i.qr_image_path,
            i.qr_enabled,
            i.created_at,
            o.order_ref,
            o.expires_at
         FROM items i
         LEFT JOIN orders o ON o.id = i.order_id
         WHERE i.user_id = :user_id
         ORDER BY i.id DESC'
    );
    $assetsStmt->execute([':user_id' => $userId]);
    $assets = $assetsStmt->fetchAll();
} catch (PDOException $e) {
    $dataErrors[] = 'Unable to load assets list.';
}

try {
    $callsStmt = $pdo->prepare(
        'SELECT
            c.id,
            c.scanner_phone,
            c.status,
            c.twilio_call_sid,
            c.requested_at,
            c.completed_at,
            i.item_type,
            i.model,
            i.partial_identifier
         FROM call_requests c
         INNER JOIN items i ON i.id = c.item_id
         WHERE c.owner_user_id = :user_id
         ORDER BY c.id DESC
         LIMIT 120'
    );
    $callsStmt->execute([':user_id' => $userId]);
    $callLogs = $callsStmt->fetchAll();
} catch (PDOException $e) {
    $dataErrors[] = 'Unable to load call logs.';
}

try {
    $messagesStmt = $pdo->prepare(
        'SELECT
            m.id,
            m.scanner_phone,
            m.delivery_status,
            m.twilio_message_sid,
            m.message_text,
            m.sent_at,
            m.delivered_at,
            i.item_type,
            i.model,
            i.partial_identifier
         FROM messages m
         INNER JOIN items i ON i.id = m.item_id
         WHERE m.owner_user_id = :user_id
         ORDER BY m.id DESC
         LIMIT 120'
    );
    $messagesStmt->execute([':user_id' => $userId]);
    $messageLogs = $messagesStmt->fetchAll();
} catch (PDOException $e) {
    $dataErrors[] = 'Unable to load message logs.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | TagSafe</title>
    <?php tagsafeHeadAssets(); ?>
    <style>
        .ts-dv2-page {
            background:
                radial-gradient(circle at 14% 10%, rgba(63, 178, 255, 0.16), transparent 30%),
                linear-gradient(180deg, #050d1e 0%, #040a18 100%);
        }

        .ts-dv2-page .dashboard-shell {
            width: min(1320px, 96%);
            gap: 14px;
        }

        .ts-dv2-page .dashboard-sidebar {
            border-radius: 16px;
            border: 1px solid rgba(105, 172, 241, 0.28);
            background: linear-gradient(180deg, rgba(9, 24, 50, 0.95), rgba(5, 16, 35, 0.92));
            box-shadow: 0 16px 28px rgba(1, 6, 17, 0.52);
        }

        .ts-dv2-page .sidebar-title {
            color: #e9f8ff;
        }

        .ts-dv2-page .sidebar-sub {
            color: #8eb5cf;
        }

        .ts-dv2-page .sidebar-link {
            border-color: rgba(103, 170, 234, 0.22);
            background: rgba(10, 29, 58, 0.72);
            color: #b9d9ef;
        }

        .ts-dv2-page .sidebar-link.active,
        .ts-dv2-page .sidebar-link:hover {
            border-color: rgba(102, 218, 255, 0.46);
            color: #f1fbff;
            background: rgba(12, 40, 76, 0.84);
        }

        .ts-dv2-page .dashboard-head,
        .ts-dv2-page .ts-card {
            border-radius: 16px;
            border: 1px solid rgba(106, 174, 244, 0.26);
            background: linear-gradient(155deg, rgba(8, 25, 53, 0.9), rgba(5, 17, 37, 0.9));
            box-shadow: 0 18px 30px rgba(1, 6, 17, 0.5);
        }

        .ts-dv2-page .stats-grid {
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
        }

        .ts-dv2-page .stat-card {
            border: 1px solid rgba(107, 177, 248, 0.24);
            background: rgba(7, 25, 50, 0.82);
            box-shadow: inset 0 0 0 1px rgba(174, 222, 255, 0.06);
            padding: 14px;
        }

        .ts-dv2-page .stat-card::after {
            background: radial-gradient(circle, rgba(32, 216, 255, 0.35), rgba(32, 216, 255, 0));
        }

        .ts-dv2-page .stat-icon {
            background: rgba(31, 180, 244, 0.2);
            border-color: rgba(95, 208, 255, 0.42);
            color: #7cecff;
        }

        .ts-dv2-page .asset-card {
            border: 1px solid rgba(106, 173, 242, 0.25);
            background: rgba(6, 22, 45, 0.86);
        }

        .ts-dv2-page .asset-title {
            color: #e7f8ff;
            font-size: 0.94rem;
        }

        .ts-dv2-page .asset-qr {
            min-height: 88px;
            border-style: solid;
            border-color: rgba(104, 171, 236, 0.3);
            background: rgba(8, 30, 57, 0.72);
        }

        .ts-dv2-page .log-card,
        .ts-dv2-page .message-card {
            border: 1px solid rgba(105, 169, 233, 0.24);
            background: rgba(6, 23, 46, 0.82);
        }
    </style>
</head>
<body class="ts-page ts-dv2-page" data-disable-video-bg>
    <?php tagsafeRenderNavbar('', 'home'); ?>

    <main class="ts-main">
        <div class="dashboard-shell">
            <?php tagsafeRenderDashboardSidebar('dashboard'); ?>

            <section class="dashboard-main">
                <article class="ts-glass dashboard-head ts-reveal">
                    <h1 class="ts-title">Welcome back, <?php echo e($userName); ?></h1>
                    <p class="ts-subtitle">Live status of your secure tags, private calls, and contact activity.</p>

                    <div class="actions" style="margin-top:14px;">
                        <a class="ts-btn ts-btn-primary" href="add_item.php">Add New Tag</a>
                        <a class="ts-btn ts-btn-outline" href="generate_qr.php">QR Settings</a>
                        <a class="ts-btn ts-btn-outline" href="pages/marketplace.php">Pricing & Plans</a>
                        <?php if ($isAdmin): ?>
                            <a class="ts-btn ts-btn-soft" href="admin/index.php">Admin Panel</a>
                        <?php endif; ?>
                    </div>

                    <?php if ($flashSuccess !== ''): ?>
                        <div class="alert-ok" style="margin-top:12px;"><?php echo e($flashSuccess); ?></div>
                    <?php endif; ?>

                    <?php if ($flashError !== ''): ?>
                        <div class="alert-error" style="margin-top:12px;"><?php echo e($flashError); ?></div>
                    <?php endif; ?>

                    <?php if (!empty($dataErrors)): ?>
                        <div class="alert-error" style="margin-top:12px;">
                            <?php foreach ($dataErrors as $err): ?>
                                <div><?php echo e($err); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="stats-grid">
                        <div class="stat-card">
                            <span class="stat-icon"><i class="fa-solid fa-qrcode"></i></span>
                            <div class="stat-value"><?php echo $stats['assets_registered']; ?></div>
                            <div class="stat-label">Live Status</div>
                        </div>
                        <div class="stat-card">
                            <span class="stat-icon"><i class="fa-solid fa-circle-check"></i></span>
                            <div class="stat-value"><?php echo $stats['active_qr']; ?></div>
                            <div class="stat-label">Personal QR</div>
                        </div>
                        <div class="stat-card">
                            <span class="stat-icon"><i class="fa-solid fa-phone"></i></span>
                            <div class="stat-value"><?php echo $stats['total_calls']; ?></div>
                            <div class="stat-label">Business Contact</div>
                        </div>
                        <div class="stat-card">
                            <span class="stat-icon"><i class="fa-solid fa-message"></i></span>
                            <div class="stat-value"><?php echo $stats['total_messages']; ?></div>
                            <div class="stat-label">Vehicle Tag</div>
                        </div>
                    </div>
                </article>

                <article id="assets" class="ts-card ts-reveal">
                    <div class="ts-section-head">
                        <h2 class="ts-title">Live Tag Cards</h2>
                        <p class="ts-subtitle">Quick control cards for each registered QR profile.</p>
                    </div>

                    <?php if (empty($assets)): ?>
                        <div class="ts-empty">No tags found. Start with <a href="add_item.php">Add New Tag</a>.</div>
                    <?php else: ?>
                        <div class="asset-grid">
                            <?php foreach ($assets as $asset): ?>
                                <?php $itemId = (int) $asset['id']; ?>
                                <article class="ts-card asset-card" style="padding:14px;">
                                    <div class="asset-top">
                                        <h3 class="asset-title"><?php echo e(strtoupper((string) $asset['item_type'])); ?> | <?php echo e((string) $asset['model']); ?></h3>
                                        <?php if ((int) $asset['qr_enabled'] === 1): ?>
                                            <span class="badge badge-on">Enabled</span>
                                        <?php else: ?>
                                            <span class="badge badge-off">Disabled</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="ts-kv" style="font-size:13px;">
                                        <div><span class="ts-muted">Partial Number:</span> <?php echo e((string) $asset['partial_identifier']); ?></div>
                                        <div><span class="ts-muted">Color:</span> <?php echo e((string) $asset['color']); ?></div>
                                        <div><span class="ts-muted">Code:</span> <span class="asset-code"><?php echo e((string) $asset['unique_code']); ?></span></div>
                                    </div>

                                    <div class="asset-qr">
                                        <?php if (!empty($asset['qr_image_path'])): ?>
                                            <img src="<?php echo e((string) $asset['qr_image_path']); ?>" alt="QR preview" style="max-height:112px; border-radius:8px;">
                                        <?php else: ?>
                                            QR Preview
                                        <?php endif; ?>
                                    </div>

                                    <div class="ts-inline-actions">
                                        <?php if (!empty($asset['qr_image_path'])): ?>
                                            <a class="ts-btn ts-btn-outline" href="<?php echo e((string) $asset['qr_image_path']); ?>" target="_blank" rel="noopener">View QR</a>
                                            <a class="ts-btn ts-btn-outline" href="download_qr.php?item_id=<?php echo $itemId; ?>">Download QR</a>
                                        <?php else: ?>
                                            <a class="ts-btn ts-btn-outline" href="generate_qr.php?item_id=<?php echo $itemId; ?>">View QR</a>
                                        <?php endif; ?>
                                        <a class="ts-btn ts-btn-soft" href="generate_qr.php?item_id=<?php echo $itemId; ?>"><?php echo empty($asset['qr_image_path']) ? 'Generate QR' : 'Regenerate QR'; ?></a>
                                        <form method="post" action="toggle_qr.php" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                            <input type="hidden" name="item_id" value="<?php echo $itemId; ?>">
                                            <input type="hidden" name="target_state" value="<?php echo ((int) $asset['qr_enabled'] === 1) ? '0' : '1'; ?>">
                                            <button class="ts-btn ts-btn-primary" type="submit"><?php echo ((int) $asset['qr_enabled'] === 1) ? 'Disable' : 'Enable'; ?></button>
                                        </form>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </article>

                <article id="calls" class="ts-card ts-reveal">
                    <div class="ts-section-head">
                        <h2 class="ts-title">Call Logs</h2>
                        <p class="ts-subtitle">Track anonymous call requests from people scanning your tags.</p>
                    </div>

                    <?php if (empty($callLogs)): ?>
                        <div class="ts-empty">No call logs yet.</div>
                    <?php else: ?>
                        <div class="log-grid">
                            <?php foreach ($callLogs as $log): ?>
                                <article class="log-card">
                                    <div class="log-meta">
                                        <span><?php echo e((string) $log['requested_at']); ?></span>
                                        <span class="ts-chip"><?php echo e((string) $log['status']); ?></span>
                                    </div>
                                    <div><strong>Caller Number:</strong> <?php echo e((string) $log['scanner_phone']); ?></div>
                                    <div class="ts-muted" style="margin-top:4px;">Asset: <?php echo e(strtoupper((string) $log['item_type']) . ' | ' . (string) $log['model'] . ' | ' . (string) $log['partial_identifier']); ?></div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </article>

                <article id="messages" class="ts-card ts-reveal">
                    <div class="ts-section-head">
                        <h2 class="ts-title">Messages</h2>
                        <p class="ts-subtitle">Anonymous messages from scanners in a clean, chat-style timeline.</p>
                    </div>

                    <?php if (empty($messageLogs)): ?>
                        <div class="ts-empty">No messages yet.</div>
                    <?php else: ?>
                        <div class="message-list">
                            <?php foreach ($messageLogs as $log): ?>
                                <article class="message-card">
                                    <div class="message-top">
                                        <span>Sender: <?php echo e((string) $log['scanner_phone']); ?></span>
                                        <span><?php echo e((string) $log['sent_at']); ?></span>
                                    </div>
                                    <p class="message-text"><?php echo e((string) $log['message_text']); ?></p>
                                    <div class="ts-muted" style="margin-top:8px;">Status: <?php echo e((string) $log['delivery_status']); ?> | Asset: <?php echo e(strtoupper((string) $log['item_type']) . ' | ' . (string) $log['model'] . ' | ' . (string) $log['partial_identifier']); ?></div>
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


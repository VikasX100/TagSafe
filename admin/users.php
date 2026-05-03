<?php
declare(strict_types=1);

require __DIR__ . '/_shared.php';

$rows = [];
$error = '';

try {
    $stmt = $pdo->query(
        'SELECT id, full_name, email, phone, role, is_active, created_at, updated_at
         FROM users
         ORDER BY id DESC'
    );
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = 'Unable to load users list.';
}

adminRenderHeader('Users', 'users');
?>
<div class="section">
    <h2>Users</h2>
    <div class="section-sub">All registered users and admin accounts.</div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?php echo e($error); ?></div>
    <?php endif; ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Updated</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="8">No users found.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php echo (int) $row['id']; ?></td>
                        <td><?php echo e((string) $row['full_name']); ?></td>
                        <td><?php echo e((string) $row['email']); ?></td>
                        <td><?php echo e((string) $row['phone']); ?></td>
                        <td><span class="chip"><?php echo e((string) $row['role']); ?></span></td>
                        <td><?php echo ((int) $row['is_active'] === 1) ? 'active' : 'inactive'; ?></td>
                        <td><?php echo e((string) $row['created_at']); ?></td>
                        <td><?php echo e((string) $row['updated_at']); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php adminRenderFooter(); ?>

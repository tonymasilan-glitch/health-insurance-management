<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('customer');

$pdo = getDB();
$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$userId]);
    set_flash('success', 'All notifications marked as read.');
    redirect('customer/notifications.php');
}

$stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50');
$stmt->execute([$userId]);
$notifications = $stmt->fetchAll();

$pageTitle = 'Notifications';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-bell text-primary me-1"></i> My Notifications</span>
        <?php if ($notifications): ?>
            <form method="POST">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-primary btn-sm">Mark All as Read</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="list-group list-group-flush">
        <?php if (!$notifications): ?>
            <div class="p-4 text-center text-muted">You have no notifications.</div>
        <?php else: ?>
            <?php foreach ($notifications as $n): ?>
                <div class="list-group-item <?= (int)$n['is_read'] === 0 ? 'bg-light' : '' ?>">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="fw-semibold">
                            <?php if ((int)$n['is_read'] === 0): ?>
                                <span class="badge bg-primary me-1">New</span>
                            <?php endif; ?>
                            <?= e($n['title']) ?>
                        </div>
                        <small class="text-muted"><?= format_date($n['created_at'], 'd M Y, h:i A') ?></small>
                    </div>
                    <p class="small text-muted mb-0 mt-1"><?= e($n['message']) ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

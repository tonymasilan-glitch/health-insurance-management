<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('admin');

$pdo = getDB();
$logs = $pdo->query(
    'SELECT l.*, u.full_name AS admin_name
     FROM admin_activity_logs l
     INNER JOIN users u ON u.id = l.admin_id
     ORDER BY l.created_at DESC
     LIMIT 100'
)->fetchAll();

$pageTitle = 'System Activity Logs';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header"><i class="bi bi-journal-text text-primary me-1"></i> Administrator Activity Audit Trail (Latest 100)</div>
    <div class="table-responsive">
        <table class="table table-hover small">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Administrator</th>
                    <th>Action</th>
                    <th>Entity</th>
                    <th>Description</th>
                    <th>IP Address</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$logs): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No activity logs found.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $l): ?>
                        <tr>
                            <td><?= format_date($l['created_at'], 'd M Y, h:i A') ?></td>
                            <td class="fw-semibold"><?= e($l['admin_name']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= e($l['action']) ?></span></td>
                            <td><?= e($l['entity_type']) ?> #<?= (int)$l['entity_id'] ?></td>
                            <td><?= e($l['description']) ?></td>
                            <td class="text-muted"><?= e($l['ip_address']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

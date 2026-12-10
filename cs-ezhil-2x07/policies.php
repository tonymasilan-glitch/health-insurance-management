<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('admin');

$pdo = getDB();
sync_expired_policies($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $policyId  = (int)($_POST['policy_id'] ?? 0);
    $newStatus = trim((string)($_POST['status'] ?? ''));
    $reason    = trim((string)($_POST['cancellation_reason'] ?? ''));

    if (!in_array($newStatus, ['Pending', 'Active', 'Expired', 'Cancelled'], true)) {
        set_flash('danger', 'Invalid policy status.');
        redirect(ADMIN_DIR . '/policies.php');
    }

    $stmt = $pdo->prepare('SELECT * FROM policies WHERE id = ?');
    $stmt->execute([$policyId]);
    $pol = $stmt->fetch();

    if ($pol) {
        try {
            $pdo->beginTransaction();

            if ($newStatus === 'Active' && empty($pol['start_date'])) {
                $years = max(1, (int)$pol['policy_duration_years']);
                $start = date('Y-m-d');
                $expiry = date('Y-m-d', strtotime("+{$years} years -1 day"));
                $pdo->prepare(
                    "UPDATE policies SET status = 'Active', start_date = ?, expiry_date = ?, premium_due_date = ?, activated_at = NOW() WHERE id = ?"
                )->execute([$start, $expiry, $expiry, $policyId]);
            } else {
                $pdo->prepare('UPDATE policies SET status = ?, cancellation_reason = ? WHERE id = ?')
                    ->execute([$newStatus, $newStatus === 'Cancelled' ? $reason : $pol['cancellation_reason'], $policyId]);
            }

            create_notification(
                $pdo,
                (int)$pol['customer_id'],
                'Policy Status Updated: ' . $pol['policy_number'],
                "Your policy {$pol['policy_number']} status has been updated to {$newStatus}." . ($reason ? " Note: {$reason}" : ''),
                $newStatus === 'Active' ? 'success' : 'warning'
            );

            log_admin_activity(
                $pdo,
                current_user_id(),
                'UPDATE_POLICY_STATUS',
                'policies',
                $policyId,
                "Updated policy {$pol['policy_number']} status from {$pol['status']} to {$newStatus}."
            );

            $pdo->commit();
            set_flash('success', "Policy {$pol['policy_number']} status updated to {$newStatus}.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Failed to update policy.');
        }
    }
    redirect(ADMIN_DIR . '/policies.php');
}

$q = trim((string)($_GET['q'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));

$sql = 'SELECT p.*, ip.plan_name, u.full_name, u.email
        FROM policies p
        INNER JOIN insurance_plans ip ON ip.id = p.plan_id
        INNER JOIN users u ON u.id = p.customer_id
        WHERE 1=1';
$params = [];
if ($q !== '') {
    $sql .= ' AND (p.policy_number LIKE ? OR u.full_name LIKE ? OR ip.plan_name LIKE ?)';
    $like = "%{$q}%";
    $params = array_merge($params, [$like, $like, $like]);
}
if ($status !== '') {
    $sql .= ' AND p.status = ?';
    $params[] = $status;
}
$sql .= ' ORDER BY p.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$policies = $stmt->fetchAll();

$pageTitle = 'Policy Management';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Search Policy</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="Policy #, customer, or plan...">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <?php foreach (['Pending', 'Active', 'Expired', 'Cancelled'] as $st): ?>
                        <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= $st ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search"></i> Search</button>
                <a href="policies.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-file-medical text-primary me-1"></i> Issued Insurance Policies (<?= count($policies) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Policy #</th>
                    <th>Policyholder</th>
                    <th>Plan &amp; Cover</th>
                    <th>Premium</th>
                    <th>Validity</th>
                    <th>Status</th>
                    <th>Manage</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$policies): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No policies found.</td></tr>
                <?php else: ?>
                    <?php foreach ($policies as $pol): ?>
                        <tr>
                            <td class="fw-bold text-primary"><?= e($pol['policy_number']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($pol['full_name']) ?></div>
                                <small class="text-muted"><?= e($pol['email']) ?></small>
                            </td>
                            <td>
                                <div><?= e($pol['plan_name']) ?></div>
                                <small class="text-success"><?= format_currency($pol['coverage_amount']) ?></small>
                            </td>
                            <td><?= format_currency($pol['premium_amount']) ?></td>
                            <td class="small">
                                <?php if ($pol['start_date']): ?>
                                    <?= format_date($pol['start_date']) ?> &rarr; <?= format_date($pol['expiry_date']) ?>
                                <?php else: ?>
                                    Due: <?= format_date($pol['premium_due_date']) ?>
                                <?php endif; ?>
                            </td>
                            <td><?= status_badge($pol['status']) ?></td>
                            <td>
                                <form method="POST" class="d-flex gap-1 align-items-center">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="policy_id" value="<?= (int)$pol['id'] ?>">
                                    <select name="status" class="form-select form-select-sm" style="width:115px;">
                                        <?php foreach (['Pending', 'Active', 'Expired', 'Cancelled'] as $st): ?>
                                            <option value="<?= $st ?>" <?= $pol['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-primary btn-sm">Update</button>
                                    <a href="../customer/policy-document.php?portal=admin&id=<?= (int)$pol['id'] ?>" class="btn btn-outline-secondary btn-sm" title="Print Policy"><i class="bi bi-printer"></i></a>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

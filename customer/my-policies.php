<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('customer');

$pdo = getDB();
$userId = current_user_id();
sync_expired_policies($pdo);

// Issued Policies
$pStmt = $pdo->prepare(
    'SELECT p.*, ip.plan_name, ip.plan_category, ip.hospitalization_coverage, ip.room_rent_limit
     FROM policies p
     INNER JOIN insurance_plans ip ON ip.id = p.plan_id
     WHERE p.customer_id = ?
     ORDER BY p.created_at DESC'
);
$pStmt->execute([$userId]);
$policies = $pStmt->fetchAll();

// Policy Applications
$aStmt = $pdo->prepare(
    'SELECT a.*, ip.plan_name, ip.annual_premium, ip.coverage_amount
     FROM policy_applications a
     INNER JOIN insurance_plans ip ON ip.id = a.plan_id
     WHERE a.customer_id = ?
     ORDER BY a.application_date DESC'
);
$aStmt->execute([$userId]);
$applications = $aStmt->fetchAll();

$pageTitle = 'My Policies & Applications';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-folder-check text-primary me-1"></i> Issued Policies (<?= count($policies) ?>)</span>
        <a href="apply-policy.php" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Apply New Policy</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Policy Number</th>
                    <th>Plan</th>
                    <th>Sum Insured</th>
                    <th>Annual Premium</th>
                    <th>Validity</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$policies): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No issued policies yet. Once an application is approved, your policy will appear here.</td></tr>
                <?php else: ?>
                    <?php foreach ($policies as $pol): ?>
                        <tr>
                            <td class="fw-bold text-primary"><?= e($pol['policy_number']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($pol['plan_name']) ?></div>
                                <small class="text-muted"><?= e($pol['plan_category']) ?></small>
                            </td>
                            <td><?= format_currency($pol['coverage_amount']) ?></td>
                            <td><?= format_currency($pol['premium_amount']) ?></td>
                            <td class="small">
                                <?php if ($pol['start_date'] && $pol['expiry_date']): ?>
                                    <?= format_date($pol['start_date']) ?> &rarr; <?= format_date($pol['expiry_date']) ?>
                                <?php else: ?>
                                    <span class="text-warning fw-semibold">Due: <?= format_date($pol['premium_due_date']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= status_badge($pol['status']) ?></td>
                            <td class="text-nowrap">
                                <?php if ($pol['status'] === 'Pending'): ?>
                                    <a href="payments.php?policy_id=<?= (int)$pol['id'] ?>" class="btn btn-success btn-sm">
                                        <i class="bi bi-credit-card"></i> Pay to Activate
                                    </a>
                                <?php endif; ?>
                                <a href="policy-document.php?id=<?= (int)$pol['id'] ?>" class="btn btn-outline-primary btn-sm">
                                    <i class="bi bi-printer"></i> Document
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-file-earmark-text text-info me-1"></i> Policy Applications History (<?= count($applications) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Application #</th>
                    <th>Plan</th>
                    <th>Applied Date</th>
                    <th>Applicant Age</th>
                    <th>Status</th>
                    <th>Admin Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$applications): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No policy applications submitted yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($applications as $app): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($app['application_number']) ?></td>
                            <td><?= e($app['plan_name']) ?></td>
                            <td><?= format_date($app['application_date']) ?></td>
                            <td><?= (int)$app['applicant_age'] ?> yrs</td>
                            <td>
                                <?= status_badge($app['status']) ?>
                                <?php if ((int)$app['documents_requested'] === 1): ?>
                                    <span class="badge bg-warning text-dark">Docs Requested</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= e($app['admin_remarks'] ?: 'Awaiting review') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

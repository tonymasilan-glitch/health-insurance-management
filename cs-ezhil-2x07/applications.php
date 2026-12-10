<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('admin');

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $appId   = (int)($_POST['application_id'] ?? 0);
    $status  = trim((string)($_POST['status'] ?? ''));
    $remarks = trim((string)($_POST['admin_remarks'] ?? ''));
    $reqDocs = isset($_POST['documents_requested']) ? 1 : 0;

    $validStatuses = ['Pending', 'Under Review', 'Approved', 'Rejected'];
    if (!in_array($status, $validStatuses, true)) {
        set_flash('danger', 'Invalid application status.');
        redirect(ADMIN_DIR . '/applications.php');
    }

    $stmt = $pdo->prepare(
        'SELECT a.*, ip.plan_name, ip.annual_premium, ip.coverage_amount, ip.policy_duration_years
         FROM policy_applications a
         INNER JOIN insurance_plans ip ON ip.id = a.plan_id
         WHERE a.id = ?'
    );
    $stmt->execute([$appId]);
    $app = $stmt->fetch();

    if ($app) {
        try {
            $pdo->beginTransaction();

            $pdo->prepare(
                'UPDATE policy_applications
                 SET status = ?, admin_remarks = ?, documents_requested = ?, reviewed_by = ?, reviewed_at = NOW()
                 WHERE id = ?'
            )->execute([$status, $remarks, $reqDocs, current_user_id(), $appId]);

            $notifMsg = "Your application {$app['application_number']} ({$app['plan_name']}) status is now {$status}.";
            $notifType = 'info';

            // Auto-generate Pending Policy upon Approval if one does not already exist
            if ($status === 'Approved') {
                $chkPol = $pdo->prepare('SELECT id, policy_number FROM policies WHERE application_id = ?');
                $chkPol->execute([$appId]);
                $existingPol = $chkPol->fetch();

                if (!$existingPol) {
                    $policyNo = generate_unique_code($pdo, 'policies', 'policy_number', 'HIMS');
                    $dueDate = date('Y-m-d', strtotime('+15 days'));
                    $pdo->prepare(
                        "INSERT INTO policies
                         (policy_number, application_id, customer_id, plan_id, premium_amount, coverage_amount, policy_duration_years, premium_due_date, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')"
                    )->execute([
                        $policyNo,
                        $appId,
                        $app['customer_id'],
                        $app['plan_id'],
                        $app['annual_premium'],
                        $app['coverage_amount'],
                        $app['policy_duration_years'],
                        $dueDate,
                    ]);
                    $notifMsg = "Congratulations! Application {$app['application_number']} is Approved. Policy {$policyNo} has been issued. Please complete simulated premium payment by {$dueDate} to activate.";
                    $notifType = 'success';
                }
            } elseif ($status === 'Rejected') {
                $notifType = 'danger';
            }

            if ($remarks !== '') {
                $notifMsg .= ' Remarks: ' . $remarks;
            }

            create_notification($pdo, (int)$app['customer_id'], 'Application Update: ' . $app['application_number'], $notifMsg, $notifType);

            log_admin_activity(
                $pdo,
                current_user_id(),
                'REVIEW_APPLICATION_' . strtoupper(str_replace(' ', '_', $status)),
                'policy_applications',
                $appId,
                "Updated application {$app['application_number']} to {$status}. Remarks: {$remarks}"
            );

            $pdo->commit();
            set_flash('success', "Application {$app['application_number']} updated to {$status}.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('App review error: ' . $e->getMessage());
            set_flash('danger', 'Failed to update application.');
        }
    }
    redirect(ADMIN_DIR . '/applications.php');
}

$statusFilter = trim((string)($_GET['status'] ?? ''));
$sql = 'SELECT a.*, ip.plan_name, ip.annual_premium, ip.coverage_amount,
               n.nominee_name, n.relationship AS nominee_rel, n.nominee_contact
        FROM policy_applications a
        INNER JOIN insurance_plans ip ON ip.id = a.plan_id
        LEFT JOIN nominees n ON n.application_id = a.id';
$params = [];
if ($statusFilter !== '') {
    $sql .= ' WHERE a.status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY a.application_date DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$applications = $stmt->fetchAll();

// Documents per application
$docsByApp = [];
if ($applications) {
    $ids = array_column($applications, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $dStmt = $pdo->prepare("SELECT * FROM application_documents WHERE application_id IN ({$in})");
    $dStmt->execute($ids);
    foreach ($dStmt->fetchAll() as $d) {
        $docsByApp[(int)$d['application_id']][] = $d;
    }
}

$pageTitle = 'Application Management';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
    <?php foreach (['' => 'All', 'Pending' => 'Pending', 'Under Review' => 'Under Review', 'Approved' => 'Approved', 'Rejected' => 'Rejected'] as $val => $lbl): ?>
        <a href="applications.php<?= $val ? '?status=' . urlencode($val) : '' ?>" class="btn btn-sm <?= $statusFilter === $val ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <?= e($lbl) ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="d-grid gap-3">
    <?php if (!$applications): ?>
        <div class="card p-5 text-center text-muted">No policy applications found for this filter.</div>
    <?php else: ?>
        <?php foreach ($applications as $app): ?>
            <?php $aid = (int)$app['id']; ?>
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <span class="fw-bold text-primary"><?= e($app['application_number']) ?></span>
                        <span class="ms-2 fw-semibold"><?= e($app['applicant_name']) ?></span>
                        <span class="text-muted small ms-2">(Age: <?= (int)$app['applicant_age'] ?> | Applied: <?= format_date($app['application_date']) ?>)</span>
                    </div>
                    <div><?= status_badge($app['status']) ?></div>
                </div>
                <div class="card-body">
                    <div class="row g-3 small mb-3">
                        <div class="col-md-4">
                            <strong>Plan:</strong> <?= e($app['plan_name']) ?><br>
                            <strong>Premium / Cover:</strong> <?= format_currency($app['annual_premium']) ?> / <?= format_currency($app['coverage_amount']) ?>
                        </div>
                        <div class="col-md-4">
                            <strong>Contact:</strong> <?= e($app['contact_mobile']) ?> | <?= e($app['contact_email']) ?><br>
                            <strong>Nominee:</strong> <?= e($app['nominee_name'] ?: 'N/A') ?> (<?= e($app['nominee_rel'] ?: '-') ?>)
                        </div>
                        <div class="col-md-4">
                            <strong>Pre-Existing Condition:</strong> <?= (int)$app['has_pre_existing_conditions'] === 1 ? '<span class="text-danger fw-bold">Yes</span>' : 'No' ?><br>
                            <strong>Medical Info:</strong> <?= e($app['relevant_medical_info']) ?>
                        </div>
                    </div>

                    <?php if (!empty($docsByApp[$aid])): ?>
                        <div class="mb-3 small">
                            <strong>Uploaded Documents:</strong>
                            <?php foreach ($docsByApp[$aid] as $doc): ?>
                                <a href="<?= e(BASE_URL) ?>/download.php?portal=admin&type=application&id=<?= (int)$doc['id'] ?>" class="btn btn-outline-secondary btn-sm py-0 ms-1">
                                    <i class="bi bi-download"></i> <?= e($doc['original_filename']) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" class="row g-2 align-items-end border-top pt-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="application_id" value="<?= $aid ?>">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Update Status</label>
                            <select name="status" class="form-select form-select-sm">
                                <?php foreach (['Pending', 'Under Review', 'Approved', 'Rejected'] as $st): ?>
                                    <option value="<?= $st ?>" <?= $app['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Review Remarks</label>
                            <input type="text" name="admin_remarks" class="form-control form-control-sm" value="<?= e($app['admin_remarks']) ?>" placeholder="Add decision note or document request">
                        </div>
                        <div class="col-md-2">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="documents_requested" id="reqDoc<?= $aid ?>" <?= (int)$app['documents_requested'] === 1 ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="reqDoc<?= $aid ?>">Request Docs</label>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary btn-sm w-100">Save Decision</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

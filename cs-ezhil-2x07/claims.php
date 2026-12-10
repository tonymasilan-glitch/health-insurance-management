<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('admin');

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $claimId    = (int)($_POST['claim_id'] ?? 0);
    $newStatus  = trim((string)($_POST['status'] ?? ''));
    $approved   = $_POST['approved_amount'] !== '' ? (float)$_POST['approved_amount'] : null;
    $settled    = $_POST['settled_amount'] !== '' ? (float)$_POST['settled_amount'] : null;
    $remarks    = trim((string)($_POST['admin_remarks'] ?? ''));

    $validStatuses = ['Submitted', 'Under Review', 'Documents Required', 'Approved', 'Rejected', 'Settled'];
    if (!in_array($newStatus, $validStatuses, true)) {
        set_flash('danger', 'Invalid claim status.');
        redirect(ADMIN_DIR . '/claims.php');
    }

    $stmt = $pdo->prepare(
        'SELECT c.*, p.coverage_amount, p.policy_number
         FROM claims c
         INNER JOIN policies p ON p.id = c.policy_id
         WHERE c.id = ?'
    );
    $stmt->execute([$claimId]);
    $claim = $stmt->fetch();

    if ($claim) {
        $maxCover = (float)$claim['coverage_amount'];
        if (($approved !== null && ($approved < 0 || $approved > $maxCover)) || ($settled !== null && ($settled < 0 || $settled > $maxCover))) {
            set_flash('danger', 'Approved/Settled amount cannot be negative or exceed policy sum insured (' . format_currency($maxCover) . ').');
            redirect(ADMIN_DIR . '/claims.php');
        }

        if ($newStatus === 'Settled' && $settled === null) {
            $settled = $approved ?? (float)$claim['claim_amount'];
        }
        if ($newStatus === 'Approved' && $approved === null) {
            $approved = (float)$claim['claim_amount'];
        }
        if ($newStatus === 'Rejected') {
            $approved = 0.0;
            $settled = 0.0;
        }

        try {
            $pdo->beginTransaction();

            $pdo->prepare(
                'UPDATE claims
                 SET status = ?, approved_amount = ?, settled_amount = ?, admin_remarks = ?, reviewed_by = ?, reviewed_at = NOW()
                 WHERE id = ?'
            )->execute([$newStatus, $approved, $settled, $remarks, current_user_id(), $claimId]);

            $pdo->prepare(
                'INSERT INTO claim_status_history (claim_id, old_status, new_status, remarks, changed_by)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$claimId, $claim['status'], $newStatus, $remarks ?: "Status changed to {$newStatus}.", current_user_id()]);

            $notifType = in_array($newStatus, ['Approved', 'Settled'], true) ? 'success' : ($newStatus === 'Rejected' ? 'danger' : 'warning');
            $msg = "Your claim {$claim['claim_number']} status changed to {$newStatus}.";
            if ($settled !== null && $newStatus === 'Settled') {
                $msg .= ' Settled Amount: ' . format_currency($settled) . '.';
            }
            if ($remarks !== '') {
                $msg .= ' Remarks: ' . $remarks;
            }
            create_notification($pdo, (int)$claim['customer_id'], 'Claim Update: ' . $claim['claim_number'], $msg, $notifType);

            log_admin_activity(
                $pdo,
                current_user_id(),
                'CLAIM_' . strtoupper(str_replace(' ', '_', $newStatus)),
                'claims',
                $claimId,
                "Updated claim {$claim['claim_number']} from {$claim['status']} to {$newStatus}."
            );

            $pdo->commit();
            set_flash('success', "Claim {$claim['claim_number']} updated to {$newStatus}.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Failed to update claim.');
        }
    }
    redirect(ADMIN_DIR . '/claims.php');
}

$statusFilter = trim((string)($_GET['status'] ?? ''));
$sql = 'SELECT c.*, p.policy_number, p.coverage_amount, ip.plan_name, u.full_name, u.email
        FROM claims c
        INNER JOIN policies p ON p.id = c.policy_id
        INNER JOIN insurance_plans ip ON ip.id = p.plan_id
        INNER JOIN users u ON u.id = c.customer_id';
$params = [];
if ($statusFilter !== '') {
    $sql .= ' WHERE c.status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY c.created_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$claims = $stmt->fetchAll();

$docsByClaim = [];
$histByClaim = [];
if ($claims) {
    $ids = array_column($claims, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $dStmt = $pdo->prepare("SELECT * FROM claim_documents WHERE claim_id IN ({$in})");
    $dStmt->execute($ids);
    foreach ($dStmt->fetchAll() as $d) {
        $docsByClaim[(int)$d['claim_id']][] = $d;
    }

    $hStmt = $pdo->prepare(
        "SELECT h.*, COALESCE(u.full_name, 'System Reviewer') AS actor_name
         FROM claim_status_history h
         LEFT JOIN users u ON u.id = h.changed_by
         WHERE h.claim_id IN ({$in})
         ORDER BY h.changed_at ASC"
    );
    $hStmt->execute($ids);
    foreach ($hStmt->fetchAll() as $h) {
        $histByClaim[(int)$h['claim_id']][] = $h;
    }
}

$pageTitle = 'Claim Management';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
    <?php foreach (['' => 'All', 'Submitted' => 'Submitted', 'Under Review' => 'Under Review', 'Documents Required' => 'Docs Required', 'Approved' => 'Approved', 'Settled' => 'Settled', 'Rejected' => 'Rejected'] as $v => $l): ?>
        <a href="claims.php<?= $v ? '?status=' . urlencode($v) : '' ?>" class="btn btn-sm <?= $statusFilter === $v ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <?= e($l) ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="d-grid gap-3">
    <?php if (!$claims): ?>
        <div class="card p-5 text-center text-muted">No insurance claims found.</div>
    <?php else: ?>
        <?php foreach ($claims as $cl): ?>
            <?php $cid = (int)$cl['id']; ?>
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <span class="fw-bold text-primary"><?= e($cl['claim_number']) ?></span>
                        <span class="ms-2 fw-semibold"><?= e($cl['full_name']) ?></span>
                        <span class="small text-muted ms-2">Policy: <?= e($cl['policy_number']) ?> (<?= e($cl['plan_name']) ?>)</span>
                    </div>
                    <div><?= status_badge($cl['status']) ?></div>
                </div>
                <div class="card-body">
                    <div class="row g-2 small mb-2">
                        <div class="col-md-4"><strong>Hospital:</strong> <?= e($cl['hospital_name']) ?></div>
                        <div class="col-md-4"><strong>Category:</strong> <?= e($cl['claim_category']) ?></div>
                        <div class="col-md-4"><strong>Admission / Discharge:</strong> <?= format_date($cl['hospitalization_date']) ?> &rarr; <?= format_date($cl['discharge_date']) ?></div>
                        <div class="col-md-4"><strong>Claimed Amount:</strong> <span class="fw-bold text-primary"><?= format_currency($cl['claim_amount']) ?></span></div>
                        <div class="col-md-4"><strong>Policy Coverage Limit:</strong> <?= format_currency($cl['coverage_amount']) ?></div>
                        <div class="col-md-4"><strong>Approved / Settled:</strong> <?= $cl['approved_amount'] !== null ? format_currency($cl['approved_amount']) : '-' ?> / <?= $cl['settled_amount'] !== null ? format_currency($cl['settled_amount']) : '-' ?></div>
                    </div>
                    <div class="small mb-2"><strong>Treatment Summary:</strong> <?= e($cl['treatment_description']) ?></div>

                    <div class="mb-3 small">
                        <strong>Supporting Documents:</strong>
                        <?php if (empty($docsByClaim[$cid])): ?>
                            <span class="text-muted">None</span>
                        <?php else: ?>
                            <?php foreach ($docsByClaim[$cid] as $doc): ?>
                                <a href="<?= e(BASE_URL) ?>/download.php?portal=admin&type=claim&id=<?= (int)$doc['id'] ?>" class="btn btn-outline-secondary btn-sm py-0 ms-1">
                                    <i class="bi bi-download"></i> <?= e($doc['original_filename']) ?>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <form method="POST" class="row g-2 align-items-end border-top pt-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="claim_id" value="<?= $cid ?>">
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" class="form-select form-select-sm">
                                <?php foreach (['Submitted', 'Under Review', 'Documents Required', 'Approved', 'Rejected', 'Settled'] as $st): ?>
                                    <option value="<?= $st ?>" <?= $cl['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold">Approved (Rs.)</label>
                            <input type="number" step="0.01" min="0" name="approved_amount" class="form-control form-control-sm" value="<?= e((string)($cl['approved_amount'] ?? '')) ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold">Settled (Rs.)</label>
                            <input type="number" step="0.01" min="0" name="settled_amount" class="form-control form-control-sm" value="<?= e((string)($cl['settled_amount'] ?? '')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Admin Remarks</label>
                            <input type="text" name="admin_remarks" class="form-control form-control-sm" value="<?= e($cl['admin_remarks']) ?>" placeholder="Verification notes or document request">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary btn-sm w-100">Save Update</button>
                        </div>
                    </form>

                    <?php if (!empty($histByClaim[$cid])): ?>
                        <details class="small mt-3">
                            <summary class="fw-semibold text-muted" style="cursor:pointer;">Audit History (<?= count($histByClaim[$cid]) ?>)</summary>
                            <div class="timeline mt-2">
                                <?php foreach ($histByClaim[$cid] as $h): ?>
                                    <div class="timeline-item">
                                        <strong><?= e($h['new_status']) ?></strong> &bull; <?= format_date($h['changed_at'], 'd M Y, h:i A') ?> (<?= e($h['actor_name']) ?>)
                                        <?php if ($h['remarks']): ?><div class="text-muted"><?= e($h['remarks']) ?></div><?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

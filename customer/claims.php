<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/validation.php';
require_role('customer');

$pdo = getDB();
$userId = current_user_id();
sync_expired_policies($pdo);

// Active policies eligible for claims
$apStmt = $pdo->prepare(
    "SELECT p.*, ip.plan_name
     FROM policies p
     INNER JOIN insurance_plans ip ON ip.id = p.plan_id
     WHERE p.customer_id = ? AND p.status = 'Active'
     ORDER BY p.created_at DESC"
);
$apStmt->execute([$userId]);
$activePolicies = $apStmt->fetchAll();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'submit_claim';

    if ($action === 'upload_extra_doc') {
        $claimId = (int)($_POST['claim_id'] ?? 0);
        $chk = $pdo->prepare("SELECT id, claim_number FROM claims WHERE id = ? AND customer_id = ? AND status = 'Documents Required'");
        $chk->execute([$claimId, $userId]);
        $claimRow = $chk->fetch();

        if (!$claimRow) {
            set_flash('danger', 'Unable to upload additional document for this claim.');
            redirect('customer/claims.php');
        }

        $up = handle_secure_upload($_FILES['extra_document'] ?? [], CLAIM_UPLOAD_PATH);
        if (!$up['success']) {
            set_flash('danger', $up['error']);
            redirect('customer/claims.php');
        }

        try {
            $pdo->beginTransaction();
            $insDoc = $pdo->prepare(
                'INSERT INTO claim_documents (claim_id, document_label, original_filename, stored_filename, mime_type, file_size)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $insDoc->execute([
                $claimId,
                'Additional Requested Document',
                $up['data']['original_filename'],
                $up['data']['stored_filename'],
                $up['data']['mime_type'],
                $up['data']['file_size'],
            ]);

            $pdo->prepare("UPDATE claims SET status = 'Under Review' WHERE id = ?")->execute([$claimId]);
            $pdo->prepare(
                "INSERT INTO claim_status_history (claim_id, old_status, new_status, remarks, changed_by)
                 VALUES (?, 'Documents Required', 'Under Review', 'Customer uploaded requested additional document.', ?)"
            )->execute([$claimId, $userId]);

            $pdo->commit();
            set_flash('success', 'Additional document uploaded for claim ' . $claimRow['claim_number'] . '. Status updated to Under Review.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Failed to upload document.');
        }
        redirect('customer/claims.php');
    }

    // New Claim Submission
    $policyId    = (int)($_POST['policy_id'] ?? 0);
    $hospital    = trim((string)($_POST['hospital_name'] ?? ''));
    $hospDate    = trim((string)($_POST['hospitalization_date'] ?? ''));
    $dischDate   = trim((string)($_POST['discharge_date'] ?? ''));
    $category    = trim((string)($_POST['claim_category'] ?? ''));
    $claimAmount = (float)($_POST['claim_amount'] ?? 0);
    $treatment   = trim((string)($_POST['treatment_description'] ?? ''));

    $errors = validate_required([
        'hospital_name'         => $hospital,
        'hospitalization_date'  => $hospDate,
        'discharge_date'        => $dischDate,
        'claim_category'        => $category,
        'treatment_description' => $treatment,
    ], [
        'hospital_name'         => 'Hospital Name',
        'hospitalization_date'  => 'Hospitalization Date',
        'discharge_date'        => 'Discharge Date',
        'claim_category'        => 'Claim Category',
        'treatment_description' => 'Treatment Description',
    ]);

    $validCats = ['Hospitalization', 'Pre-hospitalization', 'Post-hospitalization', 'Daycare treatment'];
    if (!in_array($category, $validCats, true)) {
        $errors[] = 'Please choose a valid claim category.';
    }
    if (!validate_positive_number($claimAmount)) {
        $errors[] = 'Claim amount must be greater than zero.';
    }
    if ($hospDate !== '' && $dischDate !== '' && strtotime($dischDate) < strtotime($hospDate)) {
        $errors[] = 'Discharge date cannot be earlier than hospitalization date.';
    }

    // Verify policy is ACTIVE and belongs to customer
    $pChk = $pdo->prepare("SELECT * FROM policies WHERE id = ? AND customer_id = ? AND status = 'Active'");
    $pChk->execute([$policyId, $userId]);
    $policy = $pChk->fetch();
    if (!$policy) {
        $errors[] = 'Claims can only be submitted against your Active policies.';
    } else {
        // Validate against remaining coverage limit
        $usedStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(COALESCE(settled_amount, approved_amount, claim_amount)), 0)
             FROM claims
             WHERE policy_id = ? AND status NOT IN ('Rejected')"
        );
        $usedStmt->execute([$policyId]);
        $usedAmount = (float)$usedStmt->fetchColumn();
        $remaining = (float)$policy['coverage_amount'] - $usedAmount;

        if ($claimAmount > $remaining) {
            $errors[] = 'Claim amount (' . format_currency($claimAmount) . ') exceeds remaining coverage limit (' . format_currency(max(0, $remaining)) . ') for policy ' . $policy['policy_number'] . '.';
        }
    }

    // Validate supporting document upload
    $uploadedDoc = null;
    if (!$errors) {
        if (!isset($_FILES['claim_document']) || $_FILES['claim_document']['error'] === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'Please upload a supporting medical bill or discharge summary (PDF, JPG, or PNG).';
        } else {
            $up = handle_secure_upload($_FILES['claim_document'], CLAIM_UPLOAD_PATH);
            if (!$up['success']) {
                $errors[] = $up['error'];
            } else {
                $uploadedDoc = $up['data'];
            }
        }
    }

    if (!$errors && $policy && $uploadedDoc) {
        try {
            $pdo->beginTransaction();

            $claimNo = generate_unique_code($pdo, 'claims', 'claim_number', 'CLM');
            $ins = $pdo->prepare(
                "INSERT INTO claims
                 (claim_number, policy_id, customer_id, hospital_name, hospitalization_date, discharge_date,
                  claim_category, claim_amount, treatment_description, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Submitted')"
            );
            $ins->execute([
                $claimNo,
                $policyId,
                $userId,
                $hospital,
                $hospDate,
                $dischDate,
                $category,
                $claimAmount,
                $treatment,
            ]);
            $claimId = (int)$pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO claim_documents (claim_id, document_label, original_filename, stored_filename, mime_type, file_size)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                $claimId,
                'Medical Bill / Discharge Summary',
                $uploadedDoc['original_filename'],
                $uploadedDoc['stored_filename'],
                $uploadedDoc['mime_type'],
                $uploadedDoc['file_size'],
            ]);

            $pdo->prepare(
                "INSERT INTO claim_status_history (claim_id, old_status, new_status, remarks, changed_by)
                 VALUES (?, NULL, 'Submitted', 'Claim submitted by policyholder.', ?)"
            )->execute([$claimId, $userId]);

            create_notification(
                $pdo,
                $userId,
                'Claim Submitted: ' . $claimNo,
                'Your claim for ' . format_currency($claimAmount) . ' has been submitted and is awaiting review.',
                'info'
            );

            $pdo->commit();
            set_flash('success', "Claim {$claimNo} submitted successfully!");
            redirect('customer/claims.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Claim submit error: ' . $e->getMessage());
            $errors[] = 'Failed to submit claim due to a server error.';
        }
    }
}

// Fetch customer's claims
$cStmt = $pdo->prepare(
    'SELECT c.*, p.policy_number, ip.plan_name
     FROM claims c
     INNER JOIN policies p ON p.id = c.policy_id
     INNER JOIN insurance_plans ip ON ip.id = p.plan_id
     WHERE c.customer_id = ?
     ORDER BY c.created_at DESC'
);
$cStmt->execute([$userId]);
$claims = $cStmt->fetchAll();

// Fetch documents and history per claim
$docsByClaim = [];
$histByClaim = [];
if ($claims) {
    $cIds = array_column($claims, 'id');
    $in = implode(',', array_fill(0, count($cIds), '?'));

    $dStmt = $pdo->prepare("SELECT * FROM claim_documents WHERE claim_id IN ({$in}) ORDER BY uploaded_at DESC");
    $dStmt->execute($cIds);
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
    $hStmt->execute($cIds);
    foreach ($hStmt->fetchAll() as $h) {
        $histByClaim[(int)$h['claim_id']][] = $h;
    }
}

$pageTitle = 'Insurance Claims';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card mb-4">
    <div class="card-header"><i class="bi bi-heart-pulse text-primary me-1"></i> Submit New Insurance Claim</div>
    <div class="card-body">
        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (!$activePolicies): ?>
            <div class="alert alert-info mb-0">
                You currently have no <strong>Active</strong> policies. Only active policies are eligible for claim submission.
            </div>
        <?php else: ?>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="submit_claim">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Active Policy *</label>
                        <select name="policy_id" class="form-select" required>
                            <option value="">-- Select Active Policy --</option>
                            <?php foreach ($activePolicies as $ap): ?>
                                <option value="<?= (int)$ap['id'] ?>">
                                    <?= e($ap['policy_number']) ?> &mdash; <?= e($ap['plan_name']) ?> (Coverage: <?= format_currency($ap['coverage_amount']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Claim Category *</label>
                        <select name="claim_category" class="form-select" required>
                            <option value="Hospitalization">Hospitalization</option>
                            <option value="Pre-hospitalization">Pre-hospitalization</option>
                            <option value="Post-hospitalization">Post-hospitalization</option>
                            <option value="Daycare treatment">Daycare treatment</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Hospital Name *</label>
                        <input type="text" name="hospital_name" class="form-control" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Hospitalization Date *</label>
                        <input type="date" name="hospitalization_date" class="form-control" max="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Discharge Date *</label>
                        <input type="date" name="discharge_date" class="form-control" max="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Claim Amount (Rs.) *</label>
                        <input type="number" step="0.01" min="1" name="claim_amount" class="form-control" required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label">Treatment Description *</label>
                        <textarea name="treatment_description" class="form-control" rows="2" placeholder="Diagnosis, procedures performed, and clinical summary" required></textarea>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label">Supporting Document (PDF/JPG/PNG, max 5 MB) *</label>
                        <input type="file" name="claim_document" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required>
                    </div>
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-send"></i> Submit Claim</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-list-check text-success me-1"></i> My Submitted Claims &amp; Tracking</div>
    <div class="card-body">
        <?php if (!$claims): ?>
            <p class="text-muted text-center py-3 mb-0">No insurance claims submitted yet.</p>
        <?php else: ?>
            <div class="d-grid gap-3">
                <?php foreach ($claims as $cl): ?>
                    <?php $cid = (int)$cl['id']; ?>
                    <div class="border rounded p-3 bg-light-subtle">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <span class="fw-bold text-primary fs-6"><?= e($cl['claim_number']) ?></span>
                                <span class="text-muted small ms-2">Policy: <strong><?= e($cl['policy_number']) ?></strong> (<?= e($cl['plan_name']) ?>)</span>
                            </div>
                            <div><?= status_badge($cl['status']) ?></div>
                        </div>

                        <div class="row g-2 small mb-2">
                            <div class="col-md-4"><strong>Hospital:</strong> <?= e($cl['hospital_name']) ?></div>
                            <div class="col-md-4"><strong>Category:</strong> <?= e($cl['claim_category']) ?></div>
                            <div class="col-md-4"><strong>Dates:</strong> <?= format_date($cl['hospitalization_date']) ?> &rarr; <?= format_date($cl['discharge_date']) ?></div>
                            <div class="col-md-4"><strong>Claimed:</strong> <?= format_currency($cl['claim_amount']) ?></div>
                            <div class="col-md-4"><strong>Approved:</strong> <?= $cl['approved_amount'] !== null ? format_currency($cl['approved_amount']) : 'Pending' ?></div>
                            <div class="col-md-4"><strong>Settled:</strong> <?= $cl['settled_amount'] !== null ? format_currency($cl['settled_amount']) : 'Pending' ?></div>
                        </div>

                        <div class="small mb-2"><strong>Treatment:</strong> <?= e($cl['treatment_description']) ?></div>
                        <?php if ($cl['admin_remarks']): ?>
                            <div class="alert alert-secondary py-2 px-3 small mb-2">
                                <strong>Administrator Remarks:</strong> <?= e($cl['admin_remarks']) ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($cl['status'] === 'Documents Required'): ?>
                            <form method="POST" enctype="multipart/form-data" class="d-flex flex-wrap gap-2 align-items-center bg-warning-subtle p-2 rounded mb-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="upload_extra_doc">
                                <input type="hidden" name="claim_id" value="<?= $cid ?>">
                                <input type="file" name="extra_document" class="form-control form-control-sm" style="max-width:300px;" accept=".pdf,.jpg,.jpeg,.png" required>
                                <button type="submit" class="btn btn-warning btn-sm">Upload Additional Document</button>
                            </form>
                        <?php endif; ?>

                        <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                            <span class="small fw-semibold">Documents:</span>
                            <?php if (empty($docsByClaim[$cid])): ?>
                                <span class="small text-muted">None</span>
                            <?php else: ?>
                                <?php foreach ($docsByClaim[$cid] as $doc): ?>
                                    <a href="<?= e(BASE_URL) ?>/download.php?type=claim&id=<?= (int)$doc['id'] ?>" class="btn btn-outline-secondary btn-sm py-0">
                                        <i class="bi bi-paperclip"></i> <?= e($doc['original_filename']) ?>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($histByClaim[$cid])): ?>
                            <details class="small">
                                <summary class="fw-semibold text-primary" style="cursor:pointer;">View Claim Status Audit Timeline (<?= count($histByClaim[$cid]) ?>)</summary>
                                <div class="timeline mt-2">
                                    <?php foreach ($histByClaim[$cid] as $h): ?>
                                        <div class="timeline-item">
                                            <div><strong><?= e($h['new_status']) ?></strong> <span class="text-muted">&bull; <?= format_date($h['changed_at'], 'd M Y, h:i A') ?> by <?= e($h['actor_name']) ?></span></div>
                                            <?php if ($h['remarks']): ?>
                                                <div class="text-muted"><?= e($h['remarks']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </details>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

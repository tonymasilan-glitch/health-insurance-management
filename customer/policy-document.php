<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = getDB();
$policyId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT p.*, ip.plan_name, ip.plan_code, ip.plan_category, ip.hospitalization_coverage,
            ip.room_rent_limit, ip.waiting_period, ip.pre_existing_disease_coverage,
            ip.maternity_benefits, ip.exclusions, ip.terms_and_conditions,
            u.full_name, u.email, cp.mobile, cp.address, cp.date_of_birth,
            a.application_number, n.nominee_name, n.relationship AS nominee_relationship
     FROM policies p
     INNER JOIN insurance_plans ip ON ip.id = p.plan_id
     INNER JOIN users u ON u.id = p.customer_id
     LEFT JOIN customer_profiles cp ON cp.user_id = u.id
     INNER JOIN policy_applications a ON a.id = p.application_id
     LEFT JOIN nominees n ON n.application_id = a.id
     WHERE p.id = ?'
);
$stmt->execute([$policyId]);
$policy = $stmt->fetch();

if (!$policy || (current_user_role() !== 'admin' && (int)$policy['customer_id'] !== current_user_id())) {
    set_flash('danger', 'Policy document not found or access denied.');
    redirect(current_user_role() === 'admin' ? ADMIN_DIR . '/policies.php' : 'customer/my-policies.php');
}

$pageTitle = 'Policy Document - ' . $policy['policy_number'];
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="<?= current_user_role() === 'admin' ? '../' . ADMIN_DIR . '/policies.php' : 'my-policies.php' ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left"></i> Back
    </a>
    <button onclick="window.print()" class="btn btn-primary btn-sm">
        <i class="bi bi-printer"></i> Print / Save as PDF
    </button>
</div>

<div class="printable-sheet">
    <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-4">
        <div class="d-flex align-items-center gap-3">
            <img src="<?= e(BASE_URL) ?>/assets/images/logo.svg" alt="Logo" width="48" height="48">
            <div>
                <h4 class="fw-bold text-primary mb-0"><?= e(APP_NAME) ?></h4>
                <div class="small text-muted">Certificate of Health Insurance (Academic Demonstration)</div>
            </div>
        </div>
        <div class="text-end">
            <div class="fw-bold fs-5"><?= e($policy['policy_number']) ?></div>
            <div><?= status_badge($policy['status']) ?></div>
        </div>
    </div>

    <div class="row g-3 mb-4 small">
        <div class="col-md-6">
            <h6 class="fw-bold text-primary">Policyholder Details</h6>
            <div><strong>Name:</strong> <?= e($policy['full_name']) ?></div>
            <div><strong>Email:</strong> <?= e($policy['email']) ?></div>
            <div><strong>Mobile:</strong> <?= e($policy['mobile'] ?: 'N/A') ?></div>
            <div><strong>Date of Birth:</strong> <?= format_date($policy['date_of_birth']) ?></div>
            <div><strong>Address:</strong> <?= e($policy['address'] ?: 'N/A') ?></div>
            <div><strong>Nominee:</strong> <?= e($policy['nominee_name'] ?: 'N/A') ?> (<?= e($policy['nominee_relationship'] ?: '-') ?>)</div>
        </div>
        <div class="col-md-6">
            <h6 class="fw-bold text-primary">Policy Schedule</h6>
            <div><strong>Plan Name:</strong> <?= e($policy['plan_name']) ?> (<?= e($policy['plan_code']) ?>)</div>
            <div><strong>Category:</strong> <?= e($policy['plan_category']) ?></div>
            <div><strong>Sum Insured:</strong> <?= format_currency($policy['coverage_amount']) ?></div>
            <div><strong>Annual Premium:</strong> <?= format_currency($policy['premium_amount']) ?></div>
            <div><strong>Policy Term:</strong> <?= (int)$policy['policy_duration_years'] ?> Year(s)</div>
            <div><strong>Start Date:</strong> <?= format_date($policy['start_date']) ?></div>
            <div><strong>Expiry Date:</strong> <?= format_date($policy['expiry_date']) ?></div>
        </div>
    </div>

    <h6 class="fw-bold text-primary border-bottom pb-1 mb-2">Coverage Benefits &amp; Limits</h6>
    <table class="table table-sm table-bordered small mb-4">
        <tbody>
            <tr><th style="width:30%">Hospitalization Coverage</th><td><?= e($policy['hospitalization_coverage']) ?></td></tr>
            <tr><th>Room Rent Limit</th><td><?= e($policy['room_rent_limit']) ?></td></tr>
            <tr><th>Waiting Period</th><td><?= e($policy['waiting_period']) ?></td></tr>
            <tr><th>Pre-Existing Diseases</th><td><?= e($policy['pre_existing_disease_coverage']) ?></td></tr>
            <tr><th>Maternity Benefits</th><td><?= e($policy['maternity_benefits']) ?></td></tr>
            <tr><th>Key Exclusions</th><td><?= e($policy['exclusions']) ?></td></tr>
        </tbody>
    </table>

    <div class="small text-muted border-top pt-3">
        <p class="mb-1"><strong>Terms &amp; Conditions:</strong> <?= e($policy['terms_and_conditions']) ?></p>
        <p class="mb-0 fst-italic"><?= e(DEMO_DISCLAIMER) ?></p>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

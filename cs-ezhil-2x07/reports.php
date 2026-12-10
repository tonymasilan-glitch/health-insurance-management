<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('admin');

$pdo = getDB();
sync_expired_policies($pdo);

$reportType = trim((string)($_GET['type'] ?? 'active_policies'));
$exportCsv  = ($_GET['export'] ?? '') === 'csv';

$reportMap = [
    'customers' => [
        'title'   => 'Customer Registrations Report',
        'headers' => ['ID', 'Full Name', 'Email', 'Mobile', 'Gender', 'DOB', 'Status', 'Registered At'],
        'sql'     => "SELECT u.id, u.full_name, u.email, COALESCE(cp.mobile,''), COALESCE(cp.gender,''), COALESCE(cp.date_of_birth,''), u.status, u.created_at
                      FROM users u LEFT JOIN customer_profiles cp ON cp.user_id = u.id
                      WHERE u.role = 'customer' ORDER BY u.created_at DESC",
    ],
    'applications' => [
        'title'   => 'Insurance Applications Report',
        'headers' => ['App Number', 'Applicant', 'Plan', 'Age', 'Status', 'Applied Date', 'Remarks'],
        'sql'     => "SELECT a.application_number, a.applicant_name, ip.plan_name, a.applicant_age, a.status, a.application_date, COALESCE(a.admin_remarks,'')
                      FROM policy_applications a INNER JOIN insurance_plans ip ON ip.id = a.plan_id
                      ORDER BY a.application_date DESC",
    ],
    'active_policies' => [
        'title'   => 'Active Policies Report',
        'headers' => ['Policy Number', 'Customer', 'Plan', 'Premium (Rs.)', 'Coverage (Rs.)', 'Start Date', 'Expiry Date'],
        'sql'     => "SELECT p.policy_number, u.full_name, ip.plan_name, p.premium_amount, p.coverage_amount, p.start_date, p.expiry_date
                      FROM policies p INNER JOIN users u ON u.id = p.customer_id INNER JOIN insurance_plans ip ON ip.id = p.plan_id
                      WHERE p.status = 'Active' ORDER BY p.expiry_date ASC",
    ],
    'expired_policies' => [
        'title'   => 'Expired Policies Report',
        'headers' => ['Policy Number', 'Customer', 'Plan', 'Premium (Rs.)', 'Start Date', 'Expiry Date', 'Status'],
        'sql'     => "SELECT p.policy_number, u.full_name, ip.plan_name, p.premium_amount, p.start_date, p.expiry_date, p.status
                      FROM policies p INNER JOIN users u ON u.id = p.customer_id INNER JOIN insurance_plans ip ON ip.id = p.plan_id
                      WHERE p.status = 'Expired' ORDER BY p.expiry_date DESC",
    ],
    'payments' => [
        'title'   => 'Premium Payments Report',
        'headers' => ['Transaction ID', 'Policy Number', 'Customer', 'Amount (Rs.)', 'Method', 'Status', 'Payment Date'],
        'sql'     => "SELECT py.transaction_id, p.policy_number, u.full_name, py.amount, py.payment_method, py.payment_status, py.payment_date
                      FROM payments py INNER JOIN policies p ON p.id = py.policy_id INNER JOIN users u ON u.id = py.customer_id
                      ORDER BY py.payment_date DESC",
    ],
    'claims' => [
        'title'   => 'Insurance Claims Report',
        'headers' => ['Claim Number', 'Policy Number', 'Customer', 'Hospital', 'Category', 'Claimed (Rs.)', 'Status', 'Submitted At'],
        'sql'     => "SELECT c.claim_number, p.policy_number, u.full_name, c.hospital_name, c.claim_category, c.claim_amount, c.status, c.created_at
                      FROM claims c INNER JOIN policies p ON p.id = c.policy_id INNER JOIN users u ON u.id = c.customer_id
                      ORDER BY c.created_at DESC",
    ],
    'settlements' => [
        'title'   => 'Claim Settlements Report',
        'headers' => ['Claim Number', 'Policy Number', 'Customer', 'Claimed (Rs.)', 'Approved (Rs.)', 'Settled (Rs.)', 'Reviewed At'],
        'sql'     => "SELECT c.claim_number, p.policy_number, u.full_name, c.claim_amount, COALESCE(c.approved_amount,0), COALESCE(c.settled_amount,0), c.reviewed_at
                      FROM claims c INNER JOIN policies p ON p.id = c.policy_id INNER JOIN users u ON u.id = c.customer_id
                      WHERE c.status IN ('Approved', 'Settled') ORDER BY c.reviewed_at DESC",
    ],
];

if (!isset($reportMap[$reportType])) {
    $reportType = 'active_policies';
}

$currentReport = $reportMap[$reportType];
$rows = $pdo->query($currentReport['sql'])->fetchAll(PDO::FETCH_NUM);

if ($exportCsv) {
    $filename = 'hims_' . $reportType . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $currentReport['headers']);
    foreach ($rows as $r) {
        fputcsv($out, $r);
    }
    fclose($out);
    exit;
}

$pageTitle = 'Reports & Analytics';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card mb-4 no-print">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($reportMap as $key => $meta): ?>
                <a href="reports.php?type=<?= e($key) ?>" class="btn btn-sm <?= $reportType === $key ? 'btn-primary' : 'btn-outline-secondary' ?>">
                    <?= e(str_replace(' Report', '', $meta['title'])) ?>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="d-flex gap-2">
            <a href="reports.php?type=<?= e($reportType) ?>&export=csv" class="btn btn-success btn-sm">
                <i class="bi bi-filetype-csv"></i> Export CSV
            </a>
            <button onclick="window.print()" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-printer"></i> Print Report
            </button>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-table text-primary me-1"></i> <?= e($currentReport['title']) ?> (<?= count($rows) ?> record(s))</span>
        <small class="text-muted">Generated: <?= date('d M Y, h:i A') ?></small>
    </div>
    <div class="table-responsive">
        <table class="table table-striped table-bordered small">
            <thead>
                <tr>
                    <?php foreach ($currentReport['headers'] as $h): ?>
                        <th><?= e($h) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="<?= count($currentReport['headers']) ?>" class="text-center text-muted py-4">No records available for this report.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <?php foreach ($r as $cell): ?>
                                <td><?= e((string)$cell) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

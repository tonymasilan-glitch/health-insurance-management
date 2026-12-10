<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = getDB();
$paymentId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT py.*, p.policy_number, p.start_date, p.expiry_date, ip.plan_name,
            u.full_name, u.email, cp.mobile, cp.address
     FROM payments py
     INNER JOIN policies p ON p.id = py.policy_id
     INNER JOIN insurance_plans ip ON ip.id = p.plan_id
     INNER JOIN users u ON u.id = py.customer_id
     LEFT JOIN customer_profiles cp ON cp.user_id = u.id
     WHERE py.id = ?'
);
$stmt->execute([$paymentId]);
$payment = $stmt->fetch();

if (!$payment || (current_user_role() !== 'admin' && (int)$payment['customer_id'] !== current_user_id())) {
    set_flash('danger', 'Payment receipt not found or access denied.');
    redirect(current_user_role() === 'admin' ? ADMIN_DIR . '/payments.php' : 'customer/payment-history.php');
}

$pageTitle = 'Payment Receipt - ' . $payment['transaction_id'];
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="<?= current_user_role() === 'admin' ? '../' . ADMIN_DIR . '/payments.php' : 'payment-history.php' ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left"></i> Back
    </a>
    <button onclick="window.print()" class="btn btn-primary btn-sm">
        <i class="bi bi-printer"></i> Print Receipt
    </button>
</div>

<div class="printable-sheet">
    <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-4">
        <div class="d-flex align-items-center gap-3">
            <img src="<?= e(BASE_URL) ?>/assets/images/logo.svg" alt="Logo" width="44" height="44">
            <div>
                <h4 class="fw-bold text-primary mb-0"><?= e(APP_NAME) ?></h4>
                <div class="small text-muted">Simulated Premium Payment Receipt</div>
            </div>
        </div>
        <div class="text-end">
            <div class="fw-bold"><?= e($payment['transaction_id']) ?></div>
            <div><?= status_badge($payment['payment_status']) ?></div>
        </div>
    </div>

    <div class="row g-3 small mb-4">
        <div class="col-md-6">
            <h6 class="fw-bold text-primary">Received From</h6>
            <div><strong><?= e($payment['full_name']) ?></strong></div>
            <div><?= e($payment['email']) ?></div>
            <div><?= e($payment['mobile'] ?: '') ?></div>
            <div><?= e($payment['address'] ?: '') ?></div>
        </div>
        <div class="col-md-6 text-md-end">
            <h6 class="fw-bold text-primary">Transaction Summary</h6>
            <div><strong>Payment Date:</strong> <?= format_date($payment['payment_date'], 'd M Y, h:i A') ?></div>
            <div><strong>Reference:</strong> <?= e($payment['payment_reference'] ?: 'N/A') ?></div>
            <div><strong>Method:</strong> <?= e($payment['payment_method']) ?></div>
        </div>
    </div>

    <table class="table table-bordered small mb-4">
        <thead class="table-light">
            <tr>
                <th>Policy Number</th>
                <th>Insurance Plan</th>
                <th>Policy Validity</th>
                <th class="text-end">Amount Paid</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="fw-bold"><?= e($payment['policy_number']) ?></td>
                <td><?= e($payment['plan_name']) ?></td>
                <td><?= format_date($payment['start_date']) ?> to <?= format_date($payment['expiry_date']) ?></td>
                <td class="text-end fw-bold fs-6"><?= format_currency($payment['amount']) ?></td>
            </tr>
        </tbody>
    </table>

    <div class="alert alert-light border small text-muted mb-0">
        <strong>Notice:</strong> This is a computer-generated receipt from a simulated payment system built for academic demonstration. No real financial transaction occurred.
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

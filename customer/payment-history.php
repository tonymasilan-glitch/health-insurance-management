<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('customer');

$pdo = getDB();
$stmt = $pdo->prepare(
    'SELECT py.*, p.policy_number, ip.plan_name
     FROM payments py
     INNER JOIN policies p ON p.id = py.policy_id
     INNER JOIN insurance_plans ip ON ip.id = p.plan_id
     WHERE py.customer_id = ?
     ORDER BY py.payment_date DESC'
);
$stmt->execute([current_user_id()]);
$payments = $stmt->fetchAll();

$pageTitle = 'Payment History';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-receipt text-primary me-1"></i> My Premium Payment History</span>
        <a href="payments.php" class="btn btn-success btn-sm"><i class="bi bi-credit-card"></i> Make Payment</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Transaction ID</th>
                    <th>Policy Number</th>
                    <th>Plan</th>
                    <th>Payment Date</th>
                    <th>Amount</th>
                    <th>Method</th>
                    <th>Status</th>
                    <th>Receipt</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$payments): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No payments found yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($payments as $py): ?>
                        <tr>
                            <td class="fw-semibold small"><?= e($py['transaction_id']) ?></td>
                            <td><?= e($py['policy_number']) ?></td>
                            <td><?= e($py['plan_name']) ?></td>
                            <td><?= format_date($py['payment_date'], 'd M Y, h:i A') ?></td>
                            <td class="fw-semibold"><?= format_currency($py['amount']) ?></td>
                            <td class="small"><?= e($py['payment_method']) ?></td>
                            <td><?= status_badge($py['payment_status']) ?></td>
                            <td>
                                <a href="payment-receipt.php?id=<?= (int)$py['id'] ?>" class="btn btn-outline-primary btn-sm">
                                    <i class="bi bi-printer"></i> Receipt
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

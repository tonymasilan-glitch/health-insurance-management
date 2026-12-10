<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('admin');

$pdo = getDB();

$q = trim((string)($_GET['q'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));

$sql = 'SELECT py.*, p.policy_number, ip.plan_name, u.full_name, u.email
        FROM payments py
        INNER JOIN policies p ON p.id = py.policy_id
        INNER JOIN insurance_plans ip ON ip.id = p.plan_id
        INNER JOIN users u ON u.id = py.customer_id
        WHERE 1=1';
$params = [];
if ($q !== '') {
    $sql .= ' AND (py.transaction_id LIKE ? OR p.policy_number LIKE ? OR u.full_name LIKE ?)';
    $like = "%{$q}%";
    $params = array_merge($params, [$like, $like, $like]);
}
if ($status !== '') {
    $sql .= ' AND py.payment_status = ?';
    $params[] = $status;
}
$sql .= ' ORDER BY py.payment_date DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$totalSuccessful = 0.0;
foreach ($payments as $row) {
    if ($row['payment_status'] === 'Successful') {
        $totalSuccessful += (float)$row['amount'];
    }
}

$pageTitle = 'Payment Management';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Search Transaction</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="Transaction ID, policy #, or customer...">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Payment Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <?php foreach (['Successful', 'Pending', 'Failed'] as $st): ?>
                        <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= $st ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search"></i> Filter</button>
                <a href="payments.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                <a href="reports.php?type=payments&export=csv" class="btn btn-success btn-sm ms-auto"><i class="bi bi-filetype-csv"></i> Export CSV</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-cash-stack text-primary me-1"></i> Simulated Payment Records (<?= count($payments) ?>)</span>
        <span class="badge bg-success-subtle text-success fs-6">Successful Total: <?= format_currency($totalSuccessful) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Transaction ID</th>
                    <th>Customer</th>
                    <th>Policy / Plan</th>
                    <th>Date</th>
                    <th>Method</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Receipt</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$payments): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No payment records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($payments as $py): ?>
                        <tr>
                            <td class="small fw-semibold"><?= e($py['transaction_id']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($py['full_name']) ?></div>
                                <small class="text-muted"><?= e($py['email']) ?></small>
                            </td>
                            <td>
                                <div><?= e($py['policy_number']) ?></div>
                                <small class="text-muted"><?= e($py['plan_name']) ?></small>
                            </td>
                            <td class="small"><?= format_date($py['payment_date'], 'd M Y, h:i A') ?></td>
                            <td class="small"><?= e($py['payment_method']) ?></td>
                            <td class="fw-semibold"><?= format_currency($py['amount']) ?></td>
                            <td><?= status_badge($py['payment_status']) ?></td>
                            <td>
                                <a href="../customer/payment-receipt.php?portal=admin&id=<?= (int)$py['id'] ?>" class="btn btn-outline-primary btn-sm">
                                    <i class="bi bi-printer"></i>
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

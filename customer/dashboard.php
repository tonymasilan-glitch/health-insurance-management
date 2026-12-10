<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('customer');

$pdo = getDB();
$userId = current_user_id();
sync_expired_policies($pdo);

// KPI Metrics
$stmt = $pdo->prepare('SELECT COUNT(*) FROM policies WHERE customer_id = ?');
$stmt->execute([$userId]);
$totalPolicies = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM policies WHERE customer_id = ? AND status = 'Active'");
$stmt->execute([$userId]);
$activePolicies = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM policy_applications WHERE customer_id = ? AND status IN ('Pending', 'Under Review')");
$stmt->execute([$userId]);
$pendingApplications = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM claims WHERE customer_id = ?');
$stmt->execute([$userId]);
$totalClaims = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM claims WHERE customer_id = ? AND status IN ('Submitted', 'Under Review', 'Documents Required')");
$stmt->execute([$userId]);
$pendingClaims = (int)$stmt->fetchColumn();

// Upcoming Premium Due Dates
$stmt = $pdo->prepare(
    "SELECT p.id, p.policy_number, p.premium_amount, p.premium_due_date, p.status, ip.plan_name
     FROM policies p
     INNER JOIN insurance_plans ip ON ip.id = p.plan_id
     WHERE p.customer_id = ? AND p.status IN ('Pending', 'Active')
     ORDER BY p.premium_due_date ASC
     LIMIT 5"
);
$stmt->execute([$userId]);
$upcomingDues = $stmt->fetchAll();

// Recent Transactions
$stmt = $pdo->prepare(
    "SELECT py.*, p.policy_number
     FROM payments py
     INNER JOIN policies p ON p.id = py.policy_id
     WHERE py.customer_id = ?
     ORDER BY py.payment_date DESC
     LIMIT 5"
);
$stmt->execute([$userId]);
$recentPayments = $stmt->fetchAll();

// Chart Data: Claims by Status
$stmt = $pdo->prepare('SELECT status, COUNT(*) AS cnt FROM claims WHERE customer_id = ? GROUP BY status');
$stmt->execute([$userId]);
$claimStats = $stmt->fetchAll();
$claimLabels = $claimStats ? array_column($claimStats, 'status') : ['No Claims Yet'];
$claimCounts = $claimStats ? array_map('intval', array_column($claimStats, 'cnt')) : [0];

// Chart Data: Policy Status Distribution
$stmt = $pdo->prepare('SELECT status, COUNT(*) AS cnt FROM policies WHERE customer_id = ? GROUP BY status');
$stmt->execute([$userId]);
$policyStats = $stmt->fetchAll();
$policyLabels = $policyStats ? array_column($policyStats, 'status') : ['No Policies Yet'];
$policyCounts = $policyStats ? array_map('intval', array_column($policyStats, 'cnt')) : [0];

$pageTitle = 'Customer Dashboard';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h4 class="fw-bold mb-1">Welcome back, <?= e(current_user_name()) ?>!</h4>
        <p class="text-muted mb-0 small">Monitor your active health coverage, upcoming premiums, and claim statuses.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="plans.php" class="btn btn-primary btn-sm"><i class="bi bi-shield-check"></i> Explore Plans</a>
        <a href="compare-plans.php" class="btn btn-outline-primary btn-sm"><i class="bi bi-columns-gap"></i> Compare Plans</a>
        <a href="payments.php" class="btn btn-success btn-sm"><i class="bi bi-credit-card"></i> Pay Premium</a>
        <a href="claims.php" class="btn btn-outline-dark btn-sm"><i class="bi bi-heart-pulse"></i> Submit Claim</a>
    </div>
</div>

<!-- KPI Row -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl">
        <div class="kpi-card">
            <div>
                <div class="kpi-label">Total Policies</div>
                <div class="kpi-value"><?= $totalPolicies ?></div>
            </div>
            <div class="kpi-icon kpi-blue"><i class="bi bi-folder-check"></i></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="kpi-card">
            <div>
                <div class="kpi-label">Active Policies</div>
                <div class="kpi-value"><?= $activePolicies ?></div>
            </div>
            <div class="kpi-icon kpi-teal"><i class="bi bi-shield-check"></i></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="kpi-card">
            <div>
                <div class="kpi-label">Pending Apps</div>
                <div class="kpi-value"><?= $pendingApplications ?></div>
            </div>
            <div class="kpi-icon kpi-amber"><i class="bi bi-hourglass-split"></i></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="kpi-card">
            <div>
                <div class="kpi-label">Total Claims</div>
                <div class="kpi-value"><?= $totalClaims ?></div>
            </div>
            <div class="kpi-icon kpi-indigo"><i class="bi bi-heart-pulse"></i></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="kpi-card">
            <div>
                <div class="kpi-label">Pending Claims</div>
                <div class="kpi-value"><?= $pendingClaims ?></div>
            </div>
            <div class="kpi-icon kpi-red"><i class="bi bi-exclamation-circle"></i></div>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-pie-chart text-primary me-1"></i> Policy Status Overview</div>
            <div class="card-body" style="height: 270px;">
                <canvas id="customerPolicyChart"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-bar-chart text-success me-1"></i> Claim Status Breakdown</div>
            <div class="card-body" style="height: 270px;">
                <canvas id="customerClaimChart"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Tables Row -->
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-calendar-event text-warning me-1"></i> Upcoming Premium Due Dates</span>
                <a href="payments.php" class="small text-decoration-none">Pay Now &rarr;</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Policy #</th>
                            <th>Plan</th>
                            <th>Due Date</th>
                            <th>Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$upcomingDues): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No upcoming premium dues.</td></tr>
                        <?php else: ?>
                            <?php foreach ($upcomingDues as $d): ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($d['policy_number']) ?></td>
                                    <td><?= e($d['plan_name']) ?></td>
                                    <td><?= format_date($d['premium_due_date']) ?></td>
                                    <td><?= format_currency($d['premium_amount']) ?></td>
                                    <td><?= status_badge($d['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-receipt text-primary me-1"></i> Recent Transactions</span>
                <a href="payment-history.php" class="small text-decoration-none">View All &rarr;</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Transaction ID</th>
                            <th>Policy #</th>
                            <th>Date</th>
                            <th>Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$recentPayments): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No transactions recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentPayments as $t): ?>
                                <tr>
                                    <td class="small fw-semibold"><?= e($t['transaction_id']) ?></td>
                                    <td><?= e($t['policy_number']) ?></td>
                                    <td><?= format_date($t['payment_date']) ?></td>
                                    <td><?= format_currency($t['amount']) ?></td>
                                    <td><?= status_badge($t['payment_status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    window.renderAppChart(
        'customerPolicyChart',
        'doughnut',
        <?= json_encode($policyLabels) ?>,
        <?= json_encode($policyCounts) ?>,
        'Policies'
    );
    window.renderAppChart(
        'customerClaimChart',
        'bar',
        <?= json_encode($claimLabels) ?>,
        <?= json_encode($claimCounts) ?>,
        'Claims'
    );
});
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

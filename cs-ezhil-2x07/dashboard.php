<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('admin');

$pdo = getDB();
sync_expired_policies($pdo);

// KPI Metrics
$totalCustomers  = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
$totalPlans      = (int)$pdo->query('SELECT COUNT(*) FROM insurance_plans')->fetchColumn();
$totalApps       = (int)$pdo->query('SELECT COUNT(*) FROM policy_applications')->fetchColumn();
$pendingApps     = (int)$pdo->query("SELECT COUNT(*) FROM policy_applications WHERE status IN ('Pending', 'Under Review')")->fetchColumn();
$activePolicies  = (int)$pdo->query("SELECT COUNT(*) FROM policies WHERE status = 'Active'")->fetchColumn();
$expiredPolicies = (int)$pdo->query("SELECT COUNT(*) FROM policies WHERE status = 'Expired'")->fetchColumn();
$totalPayments   = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE payment_status = 'Successful'")->fetchColumn();
$pendingClaims   = (int)$pdo->query("SELECT COUNT(*) FROM claims WHERE status IN ('Submitted', 'Under Review', 'Documents Required')")->fetchColumn();
$approvedClaims  = (int)$pdo->query("SELECT COUNT(*) FROM claims WHERE status IN ('Approved', 'Settled')")->fetchColumn();
$rejectedClaims  = (int)$pdo->query("SELECT COUNT(*) FROM claims WHERE status = 'Rejected'")->fetchColumn();

// Chart 1: Monthly Payment Statistics
$monthlyRows = $pdo->query(
    "SELECT DATE_FORMAT(payment_date, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total
     FROM payments
     WHERE payment_status = 'Successful'
     GROUP BY ym
     ORDER BY ym ASC
     LIMIT 12"
)->fetchAll();
$monthLabels = $monthlyRows ? array_column($monthlyRows, 'ym') : [date('Y-m')];
$monthTotals = $monthlyRows ? array_map('floatval', array_column($monthlyRows, 'total')) : [0];

// Chart 2: Policy Distribution
$polRows = $pdo->query('SELECT status, COUNT(*) AS cnt FROM policies GROUP BY status')->fetchAll();
$polLabels = $polRows ? array_column($polRows, 'status') : ['None'];
$polCounts = $polRows ? array_map('intval', array_column($polRows, 'cnt')) : [0];

// Chart 3: Claim Statistics
$clmRows = $pdo->query('SELECT status, COUNT(*) AS cnt FROM claims GROUP BY status')->fetchAll();
$clmLabels = $clmRows ? array_column($clmRows, 'status') : ['None'];
$clmCounts = $clmRows ? array_map('intval', array_column($clmRows, 'cnt')) : [0];

// Chart 4: Application Statistics
$appRows = $pdo->query('SELECT status, COUNT(*) AS cnt FROM policy_applications GROUP BY status')->fetchAll();
$appLabels = $appRows ? array_column($appRows, 'status') : ['None'];
$appCounts = $appRows ? array_map('intval', array_column($appRows, 'cnt')) : [0];

// Recent Activity Logs
$logs = $pdo->query(
    'SELECT l.*, u.full_name AS admin_name
     FROM admin_activity_logs l
     INNER JOIN users u ON u.id = l.admin_id
     ORDER BY l.created_at DESC
     LIMIT 6'
)->fetchAll();

$pageTitle = 'Administrator Dashboard';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card">
            <div>
                <div class="kpi-label">Registered Customers</div>
                <div class="kpi-value"><?= $totalCustomers ?></div>
            </div>
            <div class="kpi-icon kpi-blue"><i class="bi bi-people"></i></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card">
            <div>
                <div class="kpi-label">Insurance Plans</div>
                <div class="kpi-value"><?= $totalPlans ?></div>
            </div>
            <div class="kpi-icon kpi-indigo"><i class="bi bi-shield-check"></i></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card">
            <div>
                <div class="kpi-label">Applications (Pending)</div>
                <div class="kpi-value"><?= $totalApps ?> <small class="fs-6 text-warning">(<?= $pendingApps ?>)</small></div>
            </div>
            <div class="kpi-icon kpi-amber"><i class="bi bi-file-earmark-text"></i></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card">
            <div>
                <div class="kpi-label">Active / Expired Policies</div>
                <div class="kpi-value"><?= $activePolicies ?> <small class="fs-6 text-muted">/ <?= $expiredPolicies ?></small></div>
            </div>
            <div class="kpi-icon kpi-teal"><i class="bi bi-file-medical"></i></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="kpi-card">
            <div>
                <div class="kpi-label">Total Successful Payments</div>
                <div class="kpi-value fs-4"><?= format_currency($totalPayments) ?></div>
            </div>
            <div class="kpi-icon kpi-teal"><i class="bi bi-cash-stack"></i></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="kpi-card">
            <div>
                <div class="kpi-label">Pending Claims</div>
                <div class="kpi-value"><?= $pendingClaims ?></div>
            </div>
            <div class="kpi-icon kpi-amber"><i class="bi bi-clipboard2-pulse"></i></div>
        </div>
    </div>
    <div class="col-sm-12 col-xl-4">
        <div class="kpi-card">
            <div>
                <div class="kpi-label">Approved / Rejected Claims</div>
                <div class="kpi-value"><?= $approvedClaims ?> <small class="fs-6 text-danger">/ <?= $rejectedClaims ?></small></div>
            </div>
            <div class="kpi-icon kpi-red"><i class="bi bi-check2-circle"></i></div>
        </div>
    </div>
</div>

<!-- 4 Analytics Charts -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-graph-up text-primary me-1"></i> Monthly Payment Statistics (Rs.)</div>
            <div class="card-body" style="height:260px;"><canvas id="adminMonthlyPayChart"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-pie-chart text-success me-1"></i> Policy Distribution</div>
            <div class="card-body" style="height:260px;"><canvas id="adminPolicyChart"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-bar-chart text-warning me-1"></i> Claim Statistics</div>
            <div class="card-body" style="height:260px;"><canvas id="adminClaimChart"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-clipboard-data text-info me-1"></i> Application Statistics</div>
            <div class="card-body" style="height:260px;"><canvas id="adminAppChart"></canvas></div>
        </div>
    </div>
</div>

<!-- Recent Activity Logs -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-journal-text text-primary me-1"></i> Recent System Activity Logs</span>
        <a href="activity-logs.php" class="small text-decoration-none">View All Logs &rarr;</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover small">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Administrator</th>
                    <th>Action</th>
                    <th>Description</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$logs): ?>
                    <tr><td colspan="5" class="text-center text-muted py-3">No activity logs recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $l): ?>
                        <tr>
                            <td><?= format_date($l['created_at'], 'd M Y, h:i A') ?></td>
                            <td class="fw-semibold"><?= e($l['admin_name']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= e($l['action']) ?></span></td>
                            <td><?= e($l['description']) ?></td>
                            <td class="text-muted"><?= e($l['ip_address']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    window.renderAppChart('adminMonthlyPayChart', 'line', <?= json_encode($monthLabels) ?>, <?= json_encode($monthTotals) ?>, 'Premium Collected (Rs.)');
    window.renderAppChart('adminPolicyChart', 'doughnut', <?= json_encode($polLabels) ?>, <?= json_encode($polCounts) ?>, 'Policies');
    window.renderAppChart('adminClaimChart', 'bar', <?= json_encode($clmLabels) ?>, <?= json_encode($clmCounts) ?>, 'Claims');
    window.renderAppChart('adminAppChart', 'bar', <?= json_encode($appLabels) ?>, <?= json_encode($appCounts) ?>, 'Applications');
});
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

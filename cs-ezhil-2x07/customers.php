<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('admin');

$pdo = getDB();

// Toggle customer active/inactive status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_status') {
    verify_csrf();
    $custId = (int)($_POST['customer_id'] ?? 0);
    $newStatus = ($_POST['new_status'] ?? '') === 'active' ? 'active' : 'inactive';

    $stmt = $pdo->prepare("SELECT full_name FROM users WHERE id = ? AND role = 'customer'");
    $stmt->execute([$custId]);
    $cust = $stmt->fetch();

    if ($cust) {
        $pdo->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'customer'")->execute([$newStatus, $custId]);
        log_admin_activity(
            $pdo,
            current_user_id(),
            $newStatus === 'active' ? 'ACTIVATE_CUSTOMER' : 'DEACTIVATE_CUSTOMER',
            'users',
            $custId,
            "Changed customer {$cust['full_name']} account status to {$newStatus}."
        );
        set_flash('success', "Customer account status updated to {$newStatus}.");
    }
    redirect(ADMIN_DIR . '/customers.php');
}

// Search & Filter
$search = trim((string)($_GET['q'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$viewId = (int)($_GET['view'] ?? 0);

$sql = "SELECT u.id, u.full_name, u.email, u.status, u.created_at, cp.mobile, cp.date_of_birth, cp.gender, cp.city,
               (SELECT COUNT(*) FROM policies p WHERE p.customer_id = u.id) AS policy_count,
               (SELECT COUNT(*) FROM claims c WHERE c.customer_id = u.id) AS claim_count
        FROM users u
        LEFT JOIN customer_profiles cp ON cp.user_id = u.id
        WHERE u.role = 'customer'";
$params = [];

if ($search !== '') {
    $sql .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR cp.mobile LIKE ?)';
    $like = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if (in_array($statusFilter, ['active', 'inactive'], true)) {
    $sql .= ' AND u.status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY u.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

// Optional customer detail drawer
$detailCustomer = null;
$detailPolicies = [];
$detailClaims   = [];
if ($viewId > 0) {
    $dStmt = $pdo->prepare(
        "SELECT u.*, cp.mobile, cp.date_of_birth, cp.gender, cp.address, cp.city, cp.state, cp.blood_group
         FROM users u
         LEFT JOIN customer_profiles cp ON cp.user_id = u.id
         WHERE u.id = ? AND u.role = 'customer'"
    );
    $dStmt->execute([$viewId]);
    $detailCustomer = $dStmt->fetch();

    if ($detailCustomer) {
        $pStmt = $pdo->prepare(
            'SELECT p.*, ip.plan_name FROM policies p INNER JOIN insurance_plans ip ON ip.id = p.plan_id WHERE p.customer_id = ? ORDER BY p.created_at DESC'
        );
        $pStmt->execute([$viewId]);
        $detailPolicies = $pStmt->fetchAll();

        $cStmt = $pdo->prepare(
            'SELECT c.*, p.policy_number FROM claims c INNER JOIN policies p ON p.id = c.policy_id WHERE c.customer_id = ? ORDER BY c.created_at DESC'
        );
        $cStmt->execute([$viewId]);
        $detailClaims = $cStmt->fetchAll();
    }
}

$pageTitle = 'Customer Management';
require dirname(__DIR__) . '/includes/header.php';
?>
<?php if ($detailCustomer): ?>
    <div class="card mb-4 border-primary">
        <div class="card-header d-flex justify-content-between align-items-center bg-primary-subtle">
            <span><i class="bi bi-person-badge me-1"></i> Customer Profile: <?= e($detailCustomer['full_name']) ?></span>
            <a href="customers.php" class="btn btn-sm btn-outline-secondary">Close Details</a>
        </div>
        <div class="card-body">
            <div class="row g-3 small mb-3">
                <div class="col-md-4"><strong>Email:</strong> <?= e($detailCustomer['email']) ?></div>
                <div class="col-md-4"><strong>Mobile:</strong> <?= e($detailCustomer['mobile']) ?></div>
                <div class="col-md-4"><strong>DOB / Gender:</strong> <?= format_date($detailCustomer['date_of_birth']) ?> (<?= e($detailCustomer['gender']) ?>)</div>
                <div class="col-md-8"><strong>Address:</strong> <?= e($detailCustomer['address']) ?> <?= e($detailCustomer['city']) ?> <?= e($detailCustomer['state']) ?></div>
                <div class="col-md-4"><strong>Registered:</strong> <?= format_date($detailCustomer['created_at']) ?></div>
            </div>

            <div class="row g-3">
                <div class="col-md-6">
                    <h6 class="fw-bold">Policy History (<?= count($detailPolicies) ?>)</h6>
                    <?php if (!$detailPolicies): ?>
                        <p class="small text-muted">No policies issued.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush small">
                            <?php foreach ($detailPolicies as $dp): ?>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span><strong><?= e($dp['policy_number']) ?></strong> &mdash; <?= e($dp['plan_name']) ?></span>
                                    <?= status_badge($dp['status']) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <div class="col-md-6">
                    <h6 class="fw-bold">Claim History (<?= count($detailClaims) ?>)</h6>
                    <?php if (!$detailClaims): ?>
                        <p class="small text-muted">No claims submitted.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush small">
                            <?php foreach ($detailClaims as $dc): ?>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span><strong><?= e($dc['claim_number']) ?></strong> (<?= format_currency($dc['claim_amount']) ?>)</span>
                                    <?= status_badge($dc['status']) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Search Customer</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Name, email, or mobile...">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Account Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search"></i> Filter</button>
                <a href="customers.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-people text-primary me-1"></i> Registered Customers (<?= count($customers) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Mobile</th>
                    <th>Age / Gender</th>
                    <th>Policies</th>
                    <th>Claims</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$customers): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No customers found.</td></tr>
                <?php else: ?>
                    <?php foreach ($customers as $c): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($c['full_name']) ?></div>
                                <small class="text-muted"><?= e($c['email']) ?></small>
                            </td>
                            <td><?= e($c['mobile'] ?: 'N/A') ?></td>
                            <td class="small"><?= $c['date_of_birth'] ? calculate_age($c['date_of_birth']) . ' yrs' : '-' ?> / <?= e($c['gender'] ?: '-') ?></td>
                            <td><?= (int)$c['policy_count'] ?></td>
                            <td><?= (int)$c['claim_count'] ?></td>
                            <td><?= status_badge($c['status']) ?></td>
                            <td class="text-nowrap">
                                <a href="customers.php?view=<?= (int)$c['id'] ?>" class="btn btn-outline-primary btn-sm">Details</a>
                                <form method="POST" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="customer_id" value="<?= (int)$c['id'] ?>">
                                    <?php if ($c['status'] === 'active'): ?>
                                        <input type="hidden" name="new_status" value="inactive">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" onclick="return confirm('Deactivate this customer account?');">Deactivate</button>
                                    <?php else: ?>
                                        <input type="hidden" name="new_status" value="active">
                                        <button type="submit" class="btn btn-outline-success btn-sm">Activate</button>
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

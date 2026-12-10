<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('customer');

$pdo = getDB();

// Filter inputs
$maxPremium  = isset($_GET['max_premium']) && $_GET['max_premium'] !== '' ? (float)$_GET['max_premium'] : null;
$minCoverage = isset($_GET['min_coverage']) && $_GET['min_coverage'] !== '' ? (float)$_GET['min_coverage'] : null;
$ageFilter   = isset($_GET['age']) && $_GET['age'] !== '' ? (int)$_GET['age'] : null;
$duration    = isset($_GET['duration']) && $_GET['duration'] !== '' ? (int)$_GET['duration'] : null;
$category    = trim((string)($_GET['category'] ?? ''));

$sql = 'SELECT * FROM insurance_plans WHERE is_active = 1';
$params = [];

if ($maxPremium !== null) {
    $sql .= ' AND annual_premium <= ?';
    $params[] = $maxPremium;
}
if ($minCoverage !== null) {
    $sql .= ' AND coverage_amount >= ?';
    $params[] = $minCoverage;
}
if ($ageFilter !== null) {
    $sql .= ' AND min_entry_age <= ? AND max_entry_age >= ?';
    $params[] = $ageFilter;
    $params[] = $ageFilter;
}
if ($duration !== null) {
    $sql .= ' AND policy_duration_years = ?';
    $params[] = $duration;
}
if ($category !== '') {
    $sql .= ' AND plan_category = ?';
    $params[] = $category;
}

$sql .= ' ORDER BY annual_premium ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$plans = $stmt->fetchAll();

// Fetch itemized benefits for all returned plans
$benefitsByPlan = [];
if ($plans) {
    $ids = array_column($plans, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $bStmt = $pdo->prepare("SELECT * FROM plan_benefits WHERE plan_id IN ({$in}) ORDER BY is_highlighted DESC, id ASC");
    $bStmt->execute($ids);
    foreach ($bStmt->fetchAll() as $b) {
        $benefitsByPlan[(int)$b['plan_id']][] = $b;
    }
}

$pageTitle = 'Explore Health Insurance Plans';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Category</label>
                <select name="category" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    <?php foreach (['Individual', 'Family Floater', 'Senior Citizen', 'Critical Illness'] as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= $category === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Max Premium (Rs.)</label>
                <input type="number" name="max_premium" class="form-control form-control-sm" value="<?= e((string)($_GET['max_premium'] ?? '')) ?>" placeholder="e.g. 20000">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Min Coverage (Rs.)</label>
                <input type="number" name="min_coverage" class="form-control form-control-sm" value="<?= e((string)($_GET['min_coverage'] ?? '')) ?>" placeholder="e.g. 500000">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Your Age</label>
                <input type="number" name="age" class="form-control form-control-sm" value="<?= e((string)($_GET['age'] ?? '')) ?>" min="18" max="90" placeholder="e.g. 30">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Duration (Years)</label>
                <select name="duration" class="form-select form-select-sm">
                    <option value="">Any</option>
                    <option value="1" <?= $duration === 1 ? 'selected' : '' ?>>1 Year</option>
                    <option value="2" <?= $duration === 2 ? 'selected' : '' ?>>2 Years</option>
                    <option value="3" <?= $duration === 3 ? 'selected' : '' ?>>3 Years</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="bi bi-funnel"></i> Filter</button>
                <a href="plans.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<?php if (!$plans): ?>
    <div class="card p-5 text-center text-muted">
        <i class="bi bi-search fs-1 mb-2"></i>
        <h5>No insurance plans matched your filter criteria.</h5>
        <a href="plans.php" class="btn btn-outline-primary btn-sm mt-2">View All Active Plans</a>
    </div>
<?php else: ?>
    <form method="GET" action="compare-plans.php">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <span class="text-muted small">Showing <strong><?= count($plans) ?></strong> active plan(s). Select up to 3 plans to compare side-by-side.</span>
            <button type="submit" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-columns-gap"></i> Compare Selected Plans
            </button>
        </div>

        <div class="row g-4">
            <?php foreach ($plans as $plan): ?>
                <?php $pid = (int)$plan['id']; ?>
                <div class="col-lg-6">
                    <div class="card plan-card h-100">
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    <span class="badge bg-primary-subtle text-primary me-1"><?= e($plan['plan_category']) ?></span>
                                    <span class="badge bg-light text-dark border"><?= e($plan['plan_code']) ?></span>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input compare-plan-checkbox" type="checkbox" name="plans[]" value="<?= $pid ?>" id="cmp_<?= $pid ?>">
                                    <label class="form-check-label small" for="cmp_<?= $pid ?>">Compare</label>
                                </div>
                            </div>

                            <h5 class="fw-bold mb-1"><?= e($plan['plan_name']) ?></h5>
                            <p class="text-muted small mb-3"><?= e($plan['description']) ?></p>

                            <div class="row g-2 bg-light rounded p-3 mb-3 text-center">
                                <div class="col-4">
                                    <div class="small text-muted">Annual Premium</div>
                                    <div class="fw-bold text-primary"><?= format_currency($plan['annual_premium']) ?></div>
                                </div>
                                <div class="col-4 border-start border-end">
                                    <div class="small text-muted">Sum Insured</div>
                                    <div class="fw-bold text-success"><?= format_currency($plan['coverage_amount']) ?></div>
                                </div>
                                <div class="col-4">
                                    <div class="small text-muted">Entry Age / Term</div>
                                    <div class="fw-semibold"><?= (int)$plan['min_entry_age'] ?>-<?= (int)$plan['max_entry_age'] ?> yrs / <?= (int)$plan['policy_duration_years'] ?> yr</div>
                                </div>
                            </div>

                            <dl class="row small mb-3">
                                <dt class="col-sm-5 text-muted">Hospitalization</dt>
                                <dd class="col-sm-7"><?= e($plan['hospitalization_coverage']) ?></dd>
                                <dt class="col-sm-5 text-muted">Room Rent Limit</dt>
                                <dd class="col-sm-7"><?= e($plan['room_rent_limit']) ?></dd>
                                <dt class="col-sm-5 text-muted">Waiting Period</dt>
                                <dd class="col-sm-7"><?= e($plan['waiting_period']) ?></dd>
                                <dt class="col-sm-5 text-muted">Pre-Existing Disease</dt>
                                <dd class="col-sm-7"><?= e($plan['pre_existing_disease_coverage']) ?></dd>
                                <dt class="col-sm-5 text-muted">Maternity Benefits</dt>
                                <dd class="col-sm-7"><?= e($plan['maternity_benefits']) ?></dd>
                            </dl>

                            <?php if (!empty($benefitsByPlan[$pid])): ?>
                                <div class="mb-3">
                                    <div class="small fw-semibold text-dark mb-1">Key Plan Benefits:</div>
                                    <ul class="small ps-3 mb-0">
                                        <?php foreach ($benefitsByPlan[$pid] as $b): ?>
                                            <li><strong><?= e($b['benefit_title']) ?>:</strong> <?= e($b['benefit_description']) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>

                            <details class="small text-muted mb-3">
                                <summary class="fw-semibold text-dark" style="cursor:pointer;">Additional Benefits, Exclusions &amp; Terms</summary>
                                <div class="mt-2 ps-2 border-start">
                                    <p class="mb-1"><strong>Additional Benefits:</strong> <?= e($plan['additional_benefits'] ?: 'None') ?></p>
                                    <p class="mb-1"><strong>Exclusions:</strong> <?= e($plan['exclusions']) ?></p>
                                    <p class="mb-0"><strong>Terms &amp; Conditions:</strong> <?= e($plan['terms_and_conditions']) ?></p>
                                </div>
                            </details>

                            <div class="mt-auto d-flex gap-2">
                                <a href="apply-policy.php?plan_id=<?= $pid ?>" class="btn btn-primary flex-grow-1">
                                    <i class="bi bi-file-earmark-plus"></i> Apply for Plan
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </form>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

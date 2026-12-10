<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('customer');

$pdo = getDB();
$allPlans = $pdo->query('SELECT * FROM insurance_plans WHERE is_active = 1 ORDER BY annual_premium ASC')->fetchAll();

$selectedIds = [];
if (!empty($_GET['plans']) && is_array($_GET['plans'])) {
    foreach ($_GET['plans'] as $id) {
        $id = (int)$id;
        if ($id > 0 && !in_array($id, $selectedIds, true)) {
            $selectedIds[] = $id;
        }
        if (count($selectedIds) >= 3) {
            break;
        }
    }
}

// Default to first 2 plans if none chosen
if (!$selectedIds && count($allPlans) >= 2) {
    $selectedIds = [(int)$allPlans[0]['id'], (int)$allPlans[1]['id']];
}

$comparedPlans = [];
if ($selectedIds) {
    $in = implode(',', array_fill(0, count($selectedIds), '?'));
    $stmt = $pdo->prepare("SELECT * FROM insurance_plans WHERE is_active = 1 AND id IN ({$in})");
    $stmt->execute($selectedIds);
    $comparedPlans = $stmt->fetchAll();
}

$rows = [
    ['label' => 'Plan Category',               'key' => 'plan_category',                 'fmt' => 'text'],
    ['label' => 'Annual Premium',              'key' => 'annual_premium',                'fmt' => 'currency'],
    ['label' => 'Sum Insured (Coverage)',      'key' => 'coverage_amount',               'fmt' => 'currency'],
    ['label' => 'Policy Duration',             'key' => 'policy_duration_years',         'fmt' => 'years'],
    ['label' => 'Entry Age Range',             'key' => 'age_range',                     'fmt' => 'age'],
    ['label' => 'Hospitalization Benefits',    'key' => 'hospitalization_coverage',      'fmt' => 'text'],
    ['label' => 'Waiting Period',              'key' => 'waiting_period',                'fmt' => 'text'],
    ['label' => 'Pre-Existing Disease Cover',  'key' => 'pre_existing_disease_coverage', 'fmt' => 'text'],
    ['label' => 'Room Rent Limits',            'key' => 'room_rent_limit',               'fmt' => 'text'],
    ['label' => 'Maternity Coverage',          'key' => 'maternity_benefits',            'fmt' => 'text'],
    ['label' => 'Additional Benefits',         'key' => 'additional_benefits',           'fmt' => 'text'],
    ['label' => 'Exclusions',                  'key' => 'exclusions',                    'fmt' => 'text'],
];

$pageTitle = 'Compare Insurance Plans';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card mb-4">
    <div class="card-header"><i class="bi bi-columns-gap text-primary me-1"></i> Select Up to 3 Plans to Compare</div>
    <div class="card-body">
        <form method="GET" class="row g-3 align-items-center">
            <div class="col-12 d-flex flex-wrap gap-3">
                <?php foreach ($allPlans as $p): ?>
                    <?php $checked = in_array((int)$p['id'], $selectedIds, true); ?>
                    <label class="border rounded px-3 py-2 d-flex align-items-center gap-2 bg-light" style="cursor:pointer;">
                        <input class="form-check-input compare-plan-checkbox m-0" type="checkbox" name="plans[]" value="<?= (int)$p['id'] ?>" <?= $checked ? 'checked' : '' ?>>
                        <span><strong><?= e($p['plan_name']) ?></strong> <small class="text-muted">(<?= format_currency($p['annual_premium']) ?>)</small></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-arrow-repeat"></i> Update Comparison</button>
                <span class="small text-muted ms-2">Highlighted rows indicate differences across the selected plans.</span>
            </div>
        </form>
    </div>
</div>

<?php if (count($comparedPlans) < 2): ?>
    <div class="alert alert-info">Please select at least 2 insurance plans above to view a side-by-side comparison.</div>
<?php else: ?>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th style="width: 22%;">Feature / Benefit</th>
                        <?php foreach ($comparedPlans as $cp): ?>
                            <th>
                                <div class="fs-6 fw-bold text-primary"><?= e($cp['plan_name']) ?></div>
                                <div class="small text-muted"><?= e($cp['plan_code']) ?></div>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                            $values = [];
                            foreach ($comparedPlans as $cp) {
                                if ($row['fmt'] === 'currency') {
                                    $values[] = format_currency($cp[$row['key']]);
                                } elseif ($row['fmt'] === 'years') {
                                    $values[] = (int)$cp[$row['key']] . ' Year(s)';
                                } elseif ($row['fmt'] === 'age') {
                                    $values[] = (int)$cp['min_entry_age'] . ' - ' . (int)$cp['max_entry_age'] . ' years';
                                } else {
                                    $values[] = (string)($cp[$row['key']] ?? 'N/A');
                                }
                            }
                            $isDiff = count(array_unique($values)) > 1;
                        ?>
                        <tr class="<?= $isDiff ? 'compare-diff' : '' ?>">
                            <th class="bg-light"><?= e($row['label']) ?></th>
                            <?php foreach ($values as $v): ?>
                                <td><?= e($v) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <th class="bg-light">Action</th>
                        <?php foreach ($comparedPlans as $cp): ?>
                            <td>
                                <a href="apply-policy.php?plan_id=<?= (int)$cp['id'] ?>" class="btn btn-primary btn-sm w-100">
                                    <i class="bi bi-file-earmark-plus"></i> Apply Now
                                </a>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

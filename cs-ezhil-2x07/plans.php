<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/validation.php';
require_role('admin');

$pdo = getDB();
$editId = (int)($_GET['edit'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_active') {
        $planId = (int)($_POST['plan_id'] ?? 0);
        $newState = (int)($_POST['is_active'] ?? 0) === 1 ? 1 : 0;
        $pdo->prepare('UPDATE insurance_plans SET is_active = ? WHERE id = ?')->execute([$newState, $planId]);
        log_admin_activity(
            $pdo,
            current_user_id(),
            $newState ? 'ACTIVATE_PLAN' : 'DEACTIVATE_PLAN',
            'insurance_plans',
            $planId,
            'Updated insurance plan #' . $planId . ' active state to ' . ($newState ? 'Active' : 'Archived/Inactive') . '.'
        );
        set_flash('success', 'Insurance plan status updated.');
        redirect(ADMIN_DIR . '/plans.php');
    }

    if ($action === 'delete_plan') {
        $planId = (int)($_POST['plan_id'] ?? 0);
        // Prevent deletion if linked to any policy or application
        $chkPol = $pdo->prepare('SELECT COUNT(*) FROM policies WHERE plan_id = ?');
        $chkPol->execute([$planId]);
        $chkApp = $pdo->prepare('SELECT COUNT(*) FROM policy_applications WHERE plan_id = ?');
        $chkApp->execute([$planId]);

        if ((int)$chkPol->fetchColumn() > 0 || (int)$chkApp->fetchColumn() > 0) {
            set_flash('warning', 'Cannot delete this plan because it is associated with existing policies or applications. Deactivate/archive it instead.');
        } else {
            $pdo->prepare('DELETE FROM insurance_plans WHERE id = ?')->execute([$planId]);
            log_admin_activity($pdo, current_user_id(), 'DELETE_PLAN', 'insurance_plans', $planId, 'Deleted unused insurance plan #' . $planId);
            set_flash('success', 'Unused insurance plan deleted.');
        }
        redirect(ADMIN_DIR . '/plans.php');
    }

    if ($action === 'save_plan') {
        $planId       = (int)($_POST['plan_id'] ?? 0);
        $planCode     = strtoupper(trim((string)($_POST['plan_code'] ?? '')));
        $planName     = trim((string)($_POST['plan_name'] ?? ''));
        $category     = trim((string)($_POST['plan_category'] ?? 'Individual'));
        $description  = trim((string)($_POST['description'] ?? ''));
        $premium      = (float)($_POST['annual_premium'] ?? 0);
        $coverage     = (float)($_POST['coverage_amount'] ?? 0);
        $duration     = max(1, (int)($_POST['policy_duration_years'] ?? 1));
        $minAge       = max(0, (int)($_POST['min_entry_age'] ?? 18));
        $maxAge       = max($minAge, (int)($_POST['max_entry_age'] ?? 65));
        $hospCov      = trim((string)($_POST['hospitalization_coverage'] ?? ''));
        $roomRent     = trim((string)($_POST['room_rent_limit'] ?? ''));
        $waiting      = trim((string)($_POST['waiting_period'] ?? ''));
        $ped          = trim((string)($_POST['pre_existing_disease_coverage'] ?? ''));
        $maternity    = trim((string)($_POST['maternity_benefits'] ?? 'Not Covered'));
        $addBenefits  = trim((string)($_POST['additional_benefits'] ?? ''));
        $exclusions   = trim((string)($_POST['exclusions'] ?? ''));
        $terms        = trim((string)($_POST['terms_and_conditions'] ?? ''));
        $benefitLines = trim((string)($_POST['benefit_lines'] ?? ''));

        if ($planCode === '' || $planName === '' || $premium <= 0 || $coverage <= 0) {
            set_flash('danger', 'Plan code, plan name, positive annual premium, and coverage amount are required.');
            redirect(ADMIN_DIR . '/plans.php' . ($planId ? '?edit=' . $planId : ''));
        }

        try {
            $pdo->beginTransaction();

            if ($planId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE insurance_plans
                     SET plan_code=?, plan_name=?, plan_category=?, description=?, annual_premium=?, coverage_amount=?,
                         policy_duration_years=?, min_entry_age=?, max_entry_age=?, hospitalization_coverage=?,
                         room_rent_limit=?, waiting_period=?, pre_existing_disease_coverage=?, maternity_benefits=?,
                         additional_benefits=?, exclusions=?, terms_and_conditions=?
                     WHERE id=?'
                );
                $stmt->execute([
                    $planCode, $planName, $category, $description, $premium, $coverage,
                    $duration, $minAge, $maxAge, $hospCov, $roomRent, $waiting, $ped,
                    $maternity, $addBenefits, $exclusions, $terms, $planId
                ]);
                $savedId = $planId;
                $logAct = 'UPDATE_PLAN';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO insurance_plans
                     (plan_code, plan_name, plan_category, description, annual_premium, coverage_amount,
                      policy_duration_years, min_entry_age, max_entry_age, hospitalization_coverage,
                      room_rent_limit, waiting_period, pre_existing_disease_coverage, maternity_benefits,
                      additional_benefits, exclusions, terms_and_conditions, is_active, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?)'
                );
                $stmt->execute([
                    $planCode, $planName, $category, $description, $premium, $coverage,
                    $duration, $minAge, $maxAge, $hospCov, $roomRent, $waiting, $ped,
                    $maternity, $addBenefits, $exclusions, $terms, current_user_id()
                ]);
                $savedId = (int)$pdo->lastInsertId();
                $logAct = 'CREATE_PLAN';
            }

            // Sync structured plan_benefits (format: Title | Description per line)
            if ($benefitLines !== '') {
                $pdo->prepare('DELETE FROM plan_benefits WHERE plan_id = ?')->execute([$savedId]);
                $insB = $pdo->prepare('INSERT INTO plan_benefits (plan_id, benefit_title, benefit_description, is_highlighted) VALUES (?, ?, ?, 1)');
                foreach (preg_split('/\r\n|\r|\n/', $benefitLines) as $line) {
                    $line = trim($line);
                    if ($line === '') continue;
                    $parts = array_map('trim', explode('|', $line, 2));
                    $insB->execute([$savedId, $parts[0], $parts[1] ?? $parts[0]]);
                }
            }

            log_admin_activity($pdo, current_user_id(), $logAct, 'insurance_plans', $savedId, "{$logAct}: {$planName} ({$planCode}).");
            $pdo->commit();
            set_flash('success', 'Insurance plan saved successfully.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Failed to save plan. Ensure Plan Code is unique.');
        }
        redirect(ADMIN_DIR . '/plans.php');
    }
}

$editPlan = null;
$editBenefitText = '';
if ($editId > 0) {
    $s = $pdo->prepare('SELECT * FROM insurance_plans WHERE id = ?');
    $s->execute([$editId]);
    $editPlan = $s->fetch();
    if ($editPlan) {
        $bs = $pdo->prepare('SELECT benefit_title, benefit_description FROM plan_benefits WHERE plan_id = ?');
        $bs->execute([$editId]);
        $lines = [];
        foreach ($bs->fetchAll() as $b) {
            $lines[] = $b['benefit_title'] . ' | ' . $b['benefit_description'];
        }
        $editBenefitText = implode("\n", $lines);
    }
}

$plans = $pdo->query(
    'SELECT ip.*, (SELECT COUNT(*) FROM policies p WHERE p.plan_id = ip.id) AS linked_policies
     FROM insurance_plans ip
     ORDER BY ip.is_active DESC, ip.id DESC'
)->fetchAll();

$pageTitle = 'Insurance Plan Management';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-shield-plus text-primary me-1"></i> <?= $editPlan ? 'Edit Plan: ' . e($editPlan['plan_name']) : 'Add New Insurance Plan' ?></span>
        <?php if ($editPlan): ?>
            <a href="plans.php" class="btn btn-outline-secondary btn-sm">Cancel Edit</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_plan">
            <input type="hidden" name="plan_id" value="<?= (int)($editPlan['id'] ?? 0) ?>">

            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Plan Code *</label>
                    <input type="text" name="plan_code" class="form-control" value="<?= e($editPlan['plan_code'] ?? '') ?>" placeholder="HIMS-NEW-06" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label">Plan Name *</label>
                    <input type="text" name="plan_name" class="form-control" value="<?= e($editPlan['plan_name'] ?? '') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Category *</label>
                    <select name="plan_category" class="form-select">
                        <?php foreach (['Individual', 'Family Floater', 'Senior Citizen', 'Critical Illness'] as $cat): ?>
                            <option value="<?= $cat ?>" <?= ($editPlan['plan_category'] ?? '') === $cat ? 'selected' : '' ?>><?= $cat ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Description *</label>
                    <textarea name="description" class="form-control" rows="2" required><?= e($editPlan['description'] ?? '') ?></textarea>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Annual Premium (Rs.) *</label>
                    <input type="number" step="0.01" name="annual_premium" class="form-control" value="<?= e((string)($editPlan['annual_premium'] ?? '')) ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Coverage Amount (Rs.) *</label>
                    <input type="number" step="0.01" name="coverage_amount" class="form-control" value="<?= e((string)($editPlan['coverage_amount'] ?? '')) ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Duration (Yrs) *</label>
                    <input type="number" min="1" max="5" name="policy_duration_years" class="form-control" value="<?= e((string)($editPlan['policy_duration_years'] ?? '1')) ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Min Age *</label>
                    <input type="number" min="0" max="90" name="min_entry_age" class="form-control" value="<?= e((string)($editPlan['min_entry_age'] ?? '18')) ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Max Age *</label>
                    <input type="number" min="18" max="100" name="max_entry_age" class="form-control" value="<?= e((string)($editPlan['max_entry_age'] ?? '65')) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Hospitalization Coverage *</label>
                    <input type="text" name="hospitalization_coverage" class="form-control" value="<?= e($editPlan['hospitalization_coverage'] ?? '') ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Room Rent Limit *</label>
                    <input type="text" name="room_rent_limit" class="form-control" value="<?= e($editPlan['room_rent_limit'] ?? '') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Waiting Period *</label>
                    <input type="text" name="waiting_period" class="form-control" value="<?= e($editPlan['waiting_period'] ?? '30 days initial waiting period') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Pre-Existing Disease Cover *</label>
                    <input type="text" name="pre_existing_disease_coverage" class="form-control" value="<?= e($editPlan['pre_existing_disease_coverage'] ?? 'Covered after 24 months') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Maternity Benefits</label>
                    <input type="text" name="maternity_benefits" class="form-control" value="<?= e($editPlan['maternity_benefits'] ?? 'Not Covered') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Additional Benefits</label>
                    <textarea name="additional_benefits" class="form-control" rows="2"><?= e($editPlan['additional_benefits'] ?? '') ?></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Exclusions *</label>
                    <textarea name="exclusions" class="form-control" rows="2" required><?= e($editPlan['exclusions'] ?? '') ?></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Terms &amp; Conditions *</label>
                    <textarea name="terms_and_conditions" class="form-control" rows="2" required><?= e($editPlan['terms_and_conditions'] ?? '') ?></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Itemized Plan Benefits (One per line: <code>Title | Description</code>)</label>
                    <textarea name="benefit_lines" class="form-control" rows="2" placeholder="Cashless Care | 4500+ network hospitals"><?= e($editBenefitText) ?></textarea>
                </div>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> <?= $editPlan ? 'Update Plan' : 'Create Plan' ?></button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-list-ul text-primary me-1"></i> Configured Insurance Plans (<?= count($plans) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Code / Plan</th>
                    <th>Premium</th>
                    <th>Coverage</th>
                    <th>Age / Term</th>
                    <th>Policies</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($plans as $p): ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= e($p['plan_name']) ?></div>
                            <small class="text-muted"><?= e($p['plan_code']) ?> &bull; <?= e($p['plan_category']) ?></small>
                        </td>
                        <td><?= format_currency($p['annual_premium']) ?></td>
                        <td><?= format_currency($p['coverage_amount']) ?></td>
                        <td class="small"><?= (int)$p['min_entry_age'] ?>-<?= (int)$p['max_entry_age'] ?> yrs / <?= (int)$p['policy_duration_years'] ?> yr</td>
                        <td><?= (int)$p['linked_policies'] ?></td>
                        <td><?= (int)$p['is_active'] === 1 ? status_badge('Active') : status_badge('inactive') ?></td>
                        <td class="text-nowrap">
                            <a href="plans.php?edit=<?= (int)$p['id'] ?>" class="btn btn-outline-primary btn-sm">Edit</a>
                            <form method="POST" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_active">
                                <input type="hidden" name="plan_id" value="<?= (int)$p['id'] ?>">
                                <input type="hidden" name="is_active" value="<?= (int)$p['is_active'] === 1 ? 0 : 1 ?>">
                                <button type="submit" class="btn btn-outline-warning btn-sm">
                                    <?= (int)$p['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                            <?php if ((int)$p['linked_policies'] === 0): ?>
                                <form method="POST" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_plan">
                                    <input type="hidden" name="plan_id" value="<?= (int)$p['id'] ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm" onclick="return confirm('Delete this unused plan permanently?');">Delete</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

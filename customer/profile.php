<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/validation.php';
require_role('customer');

$pdo = getDB();
$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'update_profile';

    if ($action === 'update_profile') {
        $fullName  = trim((string)($_POST['full_name'] ?? ''));
        $mobile    = trim((string)($_POST['mobile'] ?? ''));
        $dob       = trim((string)($_POST['date_of_birth'] ?? ''));
        $gender    = trim((string)($_POST['gender'] ?? ''));
        $address   = trim((string)($_POST['address'] ?? ''));
        $city      = trim((string)($_POST['city'] ?? ''));
        $state     = trim((string)($_POST['state'] ?? ''));
        $postal    = trim((string)($_POST['postal_code'] ?? ''));
        $blood     = trim((string)($_POST['blood_group'] ?? ''));
        $emergency = trim((string)($_POST['emergency_contact'] ?? ''));

        $errs = validate_required([
            'full_name'     => $fullName,
            'mobile'        => $mobile,
            'date_of_birth' => $dob,
            'address'       => $address,
        ], [
            'full_name'     => 'Full Name',
            'mobile'        => 'Mobile Number',
            'date_of_birth' => 'Date of Birth',
            'address'       => 'Address',
        ]);

        if (!validate_mobile($mobile)) {
            $errs[] = 'Invalid mobile number format.';
        }

        if ($errs) {
            set_flash('danger', implode(' ', $errs));
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE users SET full_name = ? WHERE id = ?')->execute([$fullName, $userId]);
                $pdo->prepare(
                    'UPDATE customer_profiles
                     SET mobile = ?, date_of_birth = ?, gender = ?, address = ?, city = ?, state = ?, postal_code = ?, blood_group = ?, emergency_contact = ?
                     WHERE user_id = ?'
                )->execute([$mobile, $dob, $gender, $address, $city, $state, $postal, $blood, $emergency, $userId]);
                $pdo->commit();
                $_SESSION['user_name'] = $fullName;
                set_flash('success', 'Profile updated successfully.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('danger', 'Failed to update profile.');
            }
        }
        redirect('customer/profile.php');
    }

    if ($action === 'change_password') {
        $currentPw = (string)($_POST['current_password'] ?? '');
        $newPw     = (string)($_POST['new_password'] ?? '');
        $confirmPw = (string)($_POST['confirm_password'] ?? '');

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $hash = (string)$stmt->fetchColumn();

        if (!password_verify($currentPw, $hash)) {
            set_flash('danger', 'Current password is incorrect.');
        } elseif ($pwErr = validate_password_strength($newPw)) {
            set_flash('danger', $pwErr);
        } elseif ($newPw !== $confirmPw) {
            set_flash('danger', 'New password and confirmation do not match.');
        } else {
            $newHash = password_hash($newPw, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, $userId]);
            set_flash('success', 'Password changed successfully.');
        }
        redirect('customer/profile.php');
    }
}

$stmt = $pdo->prepare(
    'SELECT u.full_name, u.email, u.created_at, u.last_login_at, cp.*
     FROM users u
     LEFT JOIN customer_profiles cp ON cp.user_id = u.id
     WHERE u.id = ?'
);
$stmt->execute([$userId]);
$profile = $stmt->fetch();

$pageTitle = 'My Profile';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header"><i class="bi bi-person-circle text-primary me-1"></i> Personal &amp; Contact Information</div>
            <div class="card-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_profile">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Full Name *</label>
                            <input type="text" name="full_name" class="form-control" value="<?= e($profile['full_name']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email Address (Read-only)</label>
                            <input type="email" class="form-control" value="<?= e($profile['email']) ?>" disabled>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Mobile Number *</label>
                            <input type="text" name="mobile" class="form-control" value="<?= e($profile['mobile']) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Date of Birth *</label>
                            <input type="date" name="date_of_birth" class="form-control" value="<?= e($profile['date_of_birth']) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Gender *</label>
                            <select name="gender" class="form-select">
                                <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                                    <option value="<?= $g ?>" <?= ($profile['gender'] ?? '') === $g ? 'selected' : '' ?>><?= $g ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address *</label>
                            <textarea name="address" class="form-control" rows="2" required><?= e($profile['address']) ?></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">City</label>
                            <input type="text" name="city" class="form-control" value="<?= e($profile['city']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">State</label>
                            <input type="text" name="state" class="form-control" value="<?= e($profile['state']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Postal Code</label>
                            <input type="text" name="postal_code" class="form-control" value="<?= e($profile['postal_code']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Blood Group</label>
                            <input type="text" name="blood_group" class="form-control" value="<?= e($profile['blood_group']) ?>" placeholder="e.g. O+">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Emergency Contact</label>
                            <input type="text" name="emergency_contact" class="form-control" value="<?= e($profile['emergency_contact']) ?>">
                        </div>
                    </div>
                    <div class="mt-3">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Save Profile</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-info-circle text-info me-1"></i> Account Details</div>
            <div class="card-body small">
                <div class="mb-2"><strong>Account Created:</strong> <?= format_date($profile['created_at'], 'd M Y, h:i A') ?></div>
                <div><strong>Last Login:</strong> <?= format_date($profile['last_login_at'], 'd M Y, h:i A') ?></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-key text-warning me-1"></i> Change Password</div>
            <div class="card-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">
                    <div class="mb-3">
                        <label class="form-label">Current Password *</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New Password *</label>
                        <input type="password" name="new_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirm New Password *</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-warning w-100"><i class="bi bi-shield-lock"></i> Update Password</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

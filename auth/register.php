<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/validation.php';

if (is_logged_in()) {
    redirect(current_user_role() === 'admin' ? ADMIN_DIR . '/dashboard.php' : 'customer/dashboard.php');
}

$errors = [];
$old = [
    'full_name'     => '',
    'email'         => '',
    'mobile'        => '',
    'date_of_birth' => '',
    'gender'        => 'Male',
    'address'       => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $old['full_name']     = trim((string)($_POST['full_name'] ?? ''));
    $old['email']         = strtolower(trim((string)($_POST['email'] ?? '')));
    $old['mobile']        = trim((string)($_POST['mobile'] ?? ''));
    $old['date_of_birth'] = trim((string)($_POST['date_of_birth'] ?? ''));
    $old['gender']        = trim((string)($_POST['gender'] ?? ''));
    $old['address']       = trim((string)($_POST['address'] ?? ''));
    $password             = (string)($_POST['password'] ?? '');
    $confirmPassword      = (string)($_POST['confirm_password'] ?? '');

    $errors = validate_required($old, [
        'full_name'     => 'Full Name',
        'email'         => 'Email Address',
        'mobile'        => 'Mobile Number',
        'date_of_birth' => 'Date of Birth',
        'gender'        => 'Gender',
        'address'       => 'Address',
    ]);

    if ($old['email'] !== '' && !validate_email($old['email'])) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($old['mobile'] !== '' && !validate_mobile($old['mobile'])) {
        $errors[] = 'Please enter a valid 10-15 digit mobile number.';
    }
    if ($old['date_of_birth'] !== '' && !validate_date_string($old['date_of_birth'])) {
        $errors[] = 'Please enter a valid date of birth.';
    } elseif ($old['date_of_birth'] !== '' && calculate_age($old['date_of_birth']) < 18) {
        $errors[] = 'You must be at least 18 years old to register as a policyholder.';
    }
    if (!in_array($old['gender'], ['Male', 'Female', 'Other'], true)) {
        $errors[] = 'Please select a valid gender.';
    }
    if ($pwErr = validate_password_strength($password)) {
        $errors[] = $pwErr;
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Password and Confirm Password do not match.';
    }

    if (!$errors) {
        $pdo = getDB();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$old['email']]);
        if ($stmt->fetch()) {
            $errors[] = 'An account with this email address already exists.';
        } else {
            try {
                $pdo->beginTransaction();

                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmtUser = $pdo->prepare(
                    "INSERT INTO users (full_name, email, password_hash, role, status) VALUES (?, ?, ?, 'customer', 'active')"
                );
                $stmtUser->execute([$old['full_name'], $old['email'], $hash]);
                $newUserId = (int)$pdo->lastInsertId();

                $stmtProfile = $pdo->prepare(
                    'INSERT INTO customer_profiles (user_id, mobile, date_of_birth, gender, address)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $stmtProfile->execute([
                    $newUserId,
                    $old['mobile'],
                    $old['date_of_birth'],
                    $old['gender'],
                    $old['address'],
                ]);

                create_notification(
                    $pdo,
                    $newUserId,
                    'Welcome to ' . APP_NAME,
                    'Your policyholder account has been created. Explore and compare our health insurance plans today.',
                    'success'
                );

                $pdo->commit();

                set_flash('success', 'Registration successful! Please log in with your credentials.');
                redirect('auth/login.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Registration error: ' . $e->getMessage());
                $errors[] = 'Unable to complete registration due to a server error. Please try again.';
            }
        }
    }
}

$pageTitle = 'Customer Registration';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <div class="card p-4 p-md-5">
                <div class="text-center mb-4">
                    <h3 class="fw-bold text-primary">Create Policyholder Account</h3>
                    <p class="text-muted small mb-0">Register to explore plans, apply for policies, and manage claims</p>
                </div>

                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" novalidate>
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Full Name *</label>
                            <input type="text" name="full_name" class="form-control" value="<?= e($old['full_name']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email Address *</label>
                            <input type="email" name="email" class="form-control" value="<?= e($old['email']) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Mobile Number *</label>
                            <input type="text" name="mobile" class="form-control" value="<?= e($old['mobile']) ?>" placeholder="10-digit number" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Date of Birth *</label>
                            <input type="date" name="date_of_birth" class="form-control" value="<?= e($old['date_of_birth']) ?>" max="<?= date('Y-m-d', strtotime('-18 years')) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Gender *</label>
                            <select name="gender" class="form-select" required>
                                <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                                    <option value="<?= $g ?>" <?= $old['gender'] === $g ? 'selected' : '' ?>><?= $g ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Residential Address *</label>
                            <textarea name="address" class="form-control" rows="2" required><?= e($old['address']) ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Password *</label>
                            <input type="password" name="password" class="form-control" required>
                            <div class="form-text">Min 8 chars, uppercase, lowercase &amp; number.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Confirm Password *</label>
                            <input type="password" name="confirm_password" class="form-control" required>
                        </div>
                    </div>

                    <div class="d-grid mt-4">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="bi bi-person-check"></i> Register Account
                        </button>
                    </div>
                </form>

                <p class="text-center text-muted small mt-4 mb-0">
                    Already have an account? <a href="<?= e(BASE_URL) ?>/auth/login.php" class="fw-semibold">Sign in here</a>
                </p>
            </div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

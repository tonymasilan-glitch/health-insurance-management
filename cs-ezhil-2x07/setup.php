<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/validation.php';

send_security_headers(true);
enforce_admin_ip_restriction();

$pdo = getDB();

// Permanently lock setup once an administrator account exists
if (has_any_admin($pdo)) {
    http_response_code(403);
    set_flash('warning', 'Administrator setup is permanently locked because an admin account already exists.');
    redirect(ADMIN_DIR . '/login.php');
}

$errors = [];
$fullName = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $setupKey  = trim((string)($_POST['setup_key'] ?? ''));
    $fullName  = trim((string)($_POST['full_name'] ?? ''));
    $email     = strtolower(trim((string)($_POST['email'] ?? '')));
    $password  = (string)($_POST['password'] ?? '');
    $confirmPw = (string)($_POST['confirm_password'] ?? '');

    if (!hash_equals(ADMIN_SETUP_KEY, $setupKey)) {
        $errors[] = 'Invalid Administrator Setup Key. Check ADMIN_SETUP_KEY in config/app.php.';
    }
    if ($fullName === '') {
        $errors[] = 'Administrator full name is required.';
    }
    if (!validate_email($email)) {
        $errors[] = 'A valid administrator email address is required.';
    }
    if (strlen($password) < 10 || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'Admin password must be at least 10 characters and include uppercase, lowercase, number, and special character.';
    }
    if ($password !== $confirmPw) {
        $errors[] = 'Password and Confirm Password do not match.';
    }

    if (!$errors) {
        $chk = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $chk->execute([$email]);
        if ($chk->fetch()) {
            $errors[] = 'This email address is already registered.';
        } else {
            try {
                $pdo->beginTransaction();

                // Re-verify inside transaction to prevent race condition
                if (has_any_admin($pdo)) {
                    $pdo->rollBack();
                    set_flash('warning', 'An administrator account already exists.');
                    redirect(ADMIN_DIR . '/login.php');
                }

                $hash = password_hash($password, PASSWORD_DEFAULT);
                $ins = $pdo->prepare(
                    "INSERT INTO users (full_name, email, password_hash, role, status) VALUES (?, ?, ?, 'admin', 'active')"
                );
                $ins->execute([$fullName, $email, $hash]);
                $adminId = (int)$pdo->lastInsertId();

                log_admin_activity(
                    $pdo,
                    $adminId,
                    'INITIAL_ADMIN_SETUP',
                    'users',
                    $adminId,
                    'Created initial administrator account via one-time protected setup.'
                );

                $pdo->commit();
                set_flash('success', 'Administrator account created! Setup is now permanently locked. Please sign in using your password and Admin Security PIN.');
                redirect(ADMIN_DIR . '/login.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Admin setup error: ' . $e->getMessage());
                $errors[] = 'Failed to create administrator account.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>One-Time Admin Setup | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css">
</head>
<body class="bg-dark d-flex align-items-center min-vh-100 py-5">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card shadow-lg border-0 p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary mb-2" style="width:56px;height:56px;">
                        <i class="bi bi-shield-lock-fill fs-3"></i>
                    </div>
                    <h4 class="fw-bold mb-1">One-Time Administrator Setup</h4>
                    <p class="text-muted small mb-0">No administrator exists yet. Create your private admin account to permanently lock this page.</p>
                </div>

                <?php if ($errors): ?>
                    <div class="alert alert-danger small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" autocomplete="off">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Setup Secret Key *</label>
                        <input type="password" name="setup_key" class="form-control" placeholder="Defined in config/app.php" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Administrator Full Name *</label>
                        <input type="text" name="full_name" class="form-control" value="<?= e($fullName) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Administrator Email *</label>
                        <input type="email" name="email" class="form-control" value="<?= e($email) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Strong Password *</label>
                        <input type="password" name="password" class="form-control" required>
                        <div class="form-text">Min 10 chars with uppercase, lowercase, number &amp; symbol.</div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Confirm Password *</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="bi bi-check-shield"></i> Create Admin &amp; Lock Setup
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
</body>
</html>

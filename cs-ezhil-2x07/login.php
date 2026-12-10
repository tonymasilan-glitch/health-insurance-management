<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

send_security_headers(true);
enforce_admin_ip_restriction();

$pdo = getDB();

// Redirect to one-time setup if no admin account has been created yet
if (!has_any_admin($pdo)) {
    redirect(ADMIN_DIR . '/setup.php');
}

if (is_logged_in() && current_user_role() === 'admin' && !empty($_SESSION['admin_verified'])) {
    redirect(ADMIN_DIR . '/dashboard.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email     = strtolower(trim((string)($_POST['email'] ?? '')));
    $password  = (string)($_POST['password'] ?? '');
    $accessPin = trim((string)($_POST['access_pin'] ?? ''));

    if ($email === '' || $password === '' || $accessPin === '') {
        $error = 'Email, password, and Admin Security PIN are all required.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role = 'admin' LIMIT 1");
        $stmt->execute([$email]);
        $admin = $stmt->fetch();

        if (!$admin) {
            $error = 'Invalid administrator credentials.';
        } elseif ($admin['status'] !== 'active') {
            $error = 'Administrator account is inactive.';
        } elseif (!empty($admin['locked_until']) && strtotime($admin['locked_until']) > time()) {
            $mins = (int)ceil((strtotime($admin['locked_until']) - time()) / 60);
            $error = "Administrator login locked due to failed attempts. Try again in {$mins} minute(s).";
        } elseif (!password_verify($password, $admin['password_hash']) || !hash_equals(ADMIN_ACCESS_PIN, $accessPin)) {
            $attempts = (int)$admin['failed_login_attempts'] + 1;
            $lockedUntil = null;
            if ($attempts >= ADMIN_MAX_LOGIN_ATTEMPTS) {
                $lockedUntil = date('Y-m-d H:i:s', time() + (ADMIN_LOCKOUT_MINUTES * 60));
                $attempts = 0;
                $error = 'Too many failed attempts. Admin account locked for ' . ADMIN_LOCKOUT_MINUTES . ' minutes.';
            } else {
                $remaining = ADMIN_MAX_LOGIN_ATTEMPTS - $attempts;
                $error = "Invalid administrator credentials or Security PIN. ({$remaining} attempt(s) remaining)";
            }
            $pdo->prepare('UPDATE users SET failed_login_attempts = ?, locked_until = ? WHERE id = ?')
                ->execute([$attempts, $lockedUntil, $admin['id']]);
        } else {
            $pdo->prepare('UPDATE users SET failed_login_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?')
                ->execute([$admin['id']]);

            login_user($admin, true);
            sync_expired_policies($pdo);

            log_admin_activity(
                $pdo,
                (int)$admin['id'],
                'ADMIN_LOGIN',
                'users',
                (int)$admin['id'],
                'Administrator signed in via hardened admin portal.'
            );

            set_flash('success', 'Welcome to the Administrator Portal, ' . $admin['full_name'] . '.');
            redirect(ADMIN_DIR . '/dashboard.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Restricted Admin Login | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css">
</head>
<body class="bg-dark d-flex align-items-center min-vh-100 py-5">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5 col-lg-4">
            <div class="card shadow-lg border-0 p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-danger-subtle text-danger mb-2" style="width:54px;height:54px;">
                        <i class="bi bi-shield-exclamation fs-3"></i>
                    </div>
                    <h4 class="fw-bold mb-1">Administrator Portal</h4>
                    <p class="text-muted small mb-0">Authorized personnel only &bull; Protected access</p>
                </div>

                <?php foreach (get_flashes() as $flash): ?>
                    <div class="alert alert-<?= e($flash['type']) ?> small"><?= e($flash['message']) ?></div>
                <?php endforeach; ?>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger small"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="POST" autocomplete="off">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Admin Email</label>
                        <input type="email" name="email" class="form-control" value="<?= e($email) ?>" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Admin Security PIN</label>
                        <input type="password" name="access_pin" class="form-control" placeholder="6-digit Security PIN" required>
                    </div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-dark btn-lg">
                            <i class="bi bi-lock-fill"></i> Authenticate
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
</body>
</html>

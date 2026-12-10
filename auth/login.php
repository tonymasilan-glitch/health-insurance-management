<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/validation.php';

if (is_logged_in()) {
    redirect(current_user_role() === 'admin' ? ADMIN_DIR . '/dashboard.php' : 'customer/dashboard.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter both email address and password.';
    } else {
        $pdo = getDB();
        // Strictly allow only customer accounts on the public login page
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role = 'customer' LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user) {
            $error = 'Invalid email address or password.';
        } elseif ($user['status'] !== 'active') {
            $error = 'Your account has been deactivated. Please contact support.';
        } elseif (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
            $mins = (int)ceil((strtotime($user['locked_until']) - time()) / 60);
            $error = "Account temporarily locked due to multiple failed login attempts. Try again in {$mins} minute(s).";
        } elseif (!password_verify($password, $user['password_hash'])) {
            $attempts = (int)$user['failed_login_attempts'] + 1;
            $lockedUntil = null;
            if ($attempts >= MAX_LOGIN_ATTEMPTS) {
                $lockedUntil = date('Y-m-d H:i:s', time() + (LOCKOUT_MINUTES * 60));
                $attempts = 0;
                $error = 'Too many failed attempts. Account locked for ' . LOCKOUT_MINUTES . ' minutes.';
            } else {
                $remaining = MAX_LOGIN_ATTEMPTS - $attempts;
                $error = "Invalid email address or password. ({$remaining} attempt(s) remaining)";
            }
            $upd = $pdo->prepare('UPDATE users SET failed_login_attempts = ?, locked_until = ? WHERE id = ?');
            $upd->execute([$attempts, $lockedUntil, $user['id']]);
        } else {
            $upd = $pdo->prepare('UPDATE users SET failed_login_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?');
            $upd->execute([$user['id']]);

            login_user($user, false);
            sync_expired_policies($pdo);

            set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
            redirect('customer/dashboard.php');
        }
    }
}

$pageTitle = 'Policyholder Sign In';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card p-4 p-md-5">
                <div class="text-center mb-4">
                    <img src="<?= e(BASE_URL) ?>/assets/images/logo.svg" alt="Logo" width="44" height="44" class="mb-2">
                    <h3 class="fw-bold text-primary">Policyholder Login</h3>
                    <p class="text-muted small mb-0">Sign in to manage your policies, premiums &amp; claims</p>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="POST" novalidate>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" class="form-control" value="<?= e($email) ?>" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="d-grid mt-4">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="bi bi-box-arrow-in-right"></i> Login
                        </button>
                    </div>
                </form>

                <div class="bg-light border rounded p-3 mt-4 small">
                    <div class="fw-bold text-dark mb-1"><i class="bi bi-info-circle text-primary"></i> Sample Customer Account</div>
                    <div><strong>Email:</strong> <code>aarav.sharma@example.com</code></div>
                    <div><strong>Password:</strong> <code>Customer@123</code></div>
                </div>

                <p class="text-center text-muted small mt-3 mb-0">
                    New policyholder? <a href="<?= e(BASE_URL) ?>/auth/register.php" class="fw-semibold">Create an account</a>
                </p>
            </div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

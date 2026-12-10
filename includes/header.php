<?php
declare(strict_types=1);

$pageTitle = $pageTitle ?? APP_NAME;
$isLoggedIn = is_logged_in();
$userRole = current_user_role();
$unreadNotifications = 0;

if ($isLoggedIn) {
    $unreadNotifications = get_unread_notification_count(getDB(), current_user_id());
}

$localBootstrapCss = ROOT_PATH . '/assets/vendor/bootstrap/css/bootstrap.min.css';
$localIconsCss     = ROOT_PATH . '/assets/vendor/bootstrap-icons/bootstrap-icons.min.css';
$localChartJs      = ROOT_PATH . '/assets/vendor/chartjs/chart.umd.min.js';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <?php if (file_exists($localBootstrapCss)): ?>
        <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/vendor/bootstrap/css/bootstrap.min.css">
    <?php else: ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <?php endif; ?>
    <?php if (file_exists($localIconsCss)): ?>
        <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <?php else: ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css">
    <?php if (file_exists($localChartJs)): ?>
        <script src="<?= e(BASE_URL) ?>/assets/vendor/chartjs/chart.umd.min.js" defer></script>
    <?php else: ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" defer></script>
    <?php endif; ?>
</head>
<body class="<?= $isLoggedIn ? 'app-body' : 'public-body' ?>">
<?php if ($isLoggedIn): ?>
<div class="app-wrapper">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="app-main">
        <header class="app-topbar">
            <div class="topbar-left">
                <button class="btn btn-icon sidebar-toggle" id="sidebarToggle" type="button" aria-label="Toggle navigation">
                    <i class="bi bi-list"></i>
                </button>
                <h1 class="topbar-title mb-0"><?= e($pageTitle) ?></h1>
            </div>
            <div class="topbar-right">
                <?php if ($userRole === 'customer'): ?>
                    <a href="<?= e(BASE_URL) ?>/customer/notifications.php" class="btn btn-light btn-sm position-relative me-2" title="Notifications">
                        <i class="bi bi-bell"></i>
                        <?php if ($unreadNotifications > 0): ?>
                            <span class="badge bg-danger rounded-pill notification-dot"><?= $unreadNotifications ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
                <div class="user-pill">
                    <span class="user-avatar"><?= e(strtoupper(substr(current_user_name(), 0, 1))) ?></span>
                    <div class="user-meta">
                        <span class="user-name"><?= e(current_user_name()) ?></span>
                        <span class="user-role"><?= e(ucfirst($userRole)) ?></span>
                    </div>
                </div>
                <a href="<?= e(BASE_URL) ?>/<?= $userRole === 'admin' ? e(ADMIN_DIR) . '/logout.php' : 'auth/logout.php' ?>" class="btn btn-outline-danger btn-sm ms-2" onclick="return confirm('Are you sure you want to log out?');">
                    <i class="bi bi-box-arrow-right"></i> <span class="d-none d-md-inline">Logout</span>
                </a>
            </div>
        </header>
        <main class="app-content">
            <?php foreach (get_flashes() as $flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
                    <?= e($flash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" onclick="this.parentElement.remove()"></button>
                </div>
            <?php endforeach; ?>
<?php else: ?>
<nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom sticky-top">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold text-primary" href="<?= e(BASE_URL) ?>/index.php">
            <img src="<?= e(BASE_URL) ?>/assets/images/logo.svg" alt="Logo" width="32" height="32">
            <span><?= e(APP_NAME) ?></span>
        </a>
        <div class="ms-auto d-flex gap-2">
            <a href="<?= e(BASE_URL) ?>/auth/login.php" class="btn btn-outline-primary btn-sm">Login</a>
            <a href="<?= e(BASE_URL) ?>/auth/register.php" class="btn btn-primary btn-sm">Register</a>
        </div>
    </div>
</nav>
<div class="container mt-3">
    <?php foreach (get_flashes() as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
            <?= e($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" onclick="this.parentElement.remove()"></button>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

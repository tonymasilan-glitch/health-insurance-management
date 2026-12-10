<?php
declare(strict_types=1);

$currentScript = basename($_SERVER['PHP_SELF'] ?? '');
$role = current_user_role();

$customerMenu = [
    ['file' => 'dashboard.php',       'icon' => 'bi-speedometer2',      'label' => 'Dashboard'],
    ['file' => 'plans.php',           'icon' => 'bi-shield-check',      'label' => 'Insurance Plans'],
    ['file' => 'compare-plans.php',   'icon' => 'bi-columns-gap',       'label' => 'Compare Plans'],
    ['file' => 'apply-policy.php',    'icon' => 'bi-file-earmark-plus', 'label' => 'Apply for Policy'],
    ['file' => 'my-policies.php',     'icon' => 'bi-folder-check',      'label' => 'My Policies'],
    ['file' => 'payments.php',        'icon' => 'bi-credit-card',       'label' => 'Premium Payment'],
    ['file' => 'payment-history.php', 'icon' => 'bi-receipt',           'label' => 'Payment History'],
    ['file' => 'claims.php',          'icon' => 'bi-heart-pulse',       'label' => 'Insurance Claims'],
    ['file' => 'notifications.php',   'icon' => 'bi-bell',              'label' => 'Notifications'],
    ['file' => 'profile.php',         'icon' => 'bi-person-circle',     'label' => 'My Profile'],
];

$adminMenu = [
    ['file' => 'dashboard.php',     'icon' => 'bi-speedometer2',       'label' => 'Admin Dashboard'],
    ['file' => 'customers.php',     'icon' => 'bi-people',             'label' => 'Customers'],
    ['file' => 'plans.php',         'icon' => 'bi-shield-plus',        'label' => 'Insurance Plans'],
    ['file' => 'applications.php',  'icon' => 'bi-file-earmark-text',  'label' => 'Applications'],
    ['file' => 'policies.php',      'icon' => 'bi-file-medical',       'label' => 'Policies'],
    ['file' => 'payments.php',      'icon' => 'bi-cash-stack',         'label' => 'Payments'],
    ['file' => 'claims.php',        'icon' => 'bi-clipboard2-pulse',   'label' => 'Claims'],
    ['file' => 'reports.php',       'icon' => 'bi-bar-chart-line',     'label' => 'Reports & CSV'],
    ['file' => 'activity-logs.php', 'icon' => 'bi-journal-text',       'label' => 'Activity Logs'],
];

$menu = ($role === 'admin') ? $adminMenu : $customerMenu;
$prefix = ($role === 'admin') ? ADMIN_DIR : 'customer';
?>
<aside class="app-sidebar" id="appSidebar">
    <div class="sidebar-brand">
        <img src="<?= e(BASE_URL) ?>/assets/images/logo.svg" alt="CareShield Logo" width="34" height="34">
        <div>
            <div class="brand-title"><?= e(APP_NAME) ?></div>
            <div class="brand-sub"><?= $role === 'admin' ? 'Admin Portal' : 'Policyholder Portal' ?></div>
        </div>
    </div>
    <nav class="sidebar-nav">
        <?php foreach ($menu as $item): ?>
            <?php $active = ($currentScript === $item['file']) ? 'active' : ''; ?>
            <a class="sidebar-link <?= $active ?>" href="<?= e(BASE_URL . '/' . $prefix . '/' . $item['file']) ?>">
                <i class="bi <?= e($item['icon']) ?>"></i>
                <span><?= e($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer">
        <small class="text-white-50 d-block">Academic Demo v<?= e(APP_VERSION) ?></small>
        <small class="text-white-50">PHP 8 &bull; MySQL 8</small>
    </div>
</aside>

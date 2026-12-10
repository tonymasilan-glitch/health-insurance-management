<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

logout_user();
session_name('HIMS_ADMIN_SESS');
session_start();
set_flash('info', 'You have been logged out of the Administrator Portal.');
redirect(ADMIN_DIR . '/login.php');

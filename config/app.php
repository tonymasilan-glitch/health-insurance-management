<?php
declare(strict_types=1);

/**
 * Application Configuration
 * Health Insurance Management System (HIMS)
 */

date_default_timezone_set('Asia/Kolkata');

define('APP_NAME', 'CareShield HIMS');
define('APP_FULL_NAME', 'Health Insurance Management System');
define('APP_VERSION', '2.2.0');
define('ADMIN_DIR', 'cs-ezhil-2x07');
define('APP_CURRENCY', 'Rs. ');

// Detect base URL automatically for XAMPP htdocs subfolder or virtual host
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = preg_replace('#/(' . preg_quote(ADMIN_DIR, '#') . '|customer|auth)(/.*)?$#', '', $scriptDir);
$basePath = rtrim($basePath, '/');
define('BASE_URL', $basePath);

// Filesystem paths
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('CLAIM_UPLOAD_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'claims');
define('APP_UPLOAD_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'applications');

// Upload constraints
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5 MB
define('ALLOWED_UPLOAD_MIMES', [
    'application/pdf' => 'pdf',
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
]);

// Customer login security settings
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_MINUTES', 15);

// ============================================================================
// HARDENED ADMIN PORTAL PROTECTION SETTINGS
// Change ADMIN_SETUP_KEY and ADMIN_ACCESS_PIN before deploying.
// ============================================================================
define('ADMIN_SETUP_KEY', 'HIMS-SETUP-2026');   // Required once in /cs-ezhil-2x07/setup.php when 0 admins exist
define('ADMIN_ACCESS_PIN', '482910');           // Required second factor on /cs-ezhil-2x07/login.php
define('ADMIN_LOCALHOST_ONLY', true);           // Set to false only if accessing admin from another IP
define('ADMIN_ALLOWED_IPS', ['127.0.0.1', '::1']);
define('ADMIN_MAX_LOGIN_ATTEMPTS', 3);          // Stricter brute-force threshold for admin
define('ADMIN_LOCKOUT_MINUTES', 30);            // 30-minute lockout after 3 failed admin attempts
define('ADMIN_SESSION_TIMEOUT', 900);           // 15 minutes inactivity timeout for admin sessions

// Academic demonstration disclaimer
define(
    'DEMO_DISCLAIMER',
    'Academic Demonstration System: All insurance plans, underwriting rules, and payment transactions are simulated for educational purposes only.'
);

// Error reporting (log errors instead of leaking sensitive stack traces)
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

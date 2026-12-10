<?php
declare(strict_types=1);

/**
 * Authentication, Session Security, CSRF & Hardened Admin RBAC
 */

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/functions.php';

function send_security_headers(bool $isAdmin = false): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    if ($isAdmin) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
    }
}

send_security_headers(false);

function is_admin_portal_request(): bool
{
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (str_contains($script, '/' . ADMIN_DIR . '/')) {
        return true;
    }
    return (($_GET['portal'] ?? '') === 'admin');
}

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $isAdminPortal = is_admin_portal_request();

    // Separate session cookie names allow Admin and Customer portals to run in parallel tabs
    session_name($isAdminPortal ? 'HIMS_ADMIN_SESS' : 'HIMS_CUST_SESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => $isAdminPortal ? 'Strict' : 'Lax',
    ]);
    session_start();
}

function enforce_admin_ip_restriction(): void
{
    if (!ADMIN_LOCALHOST_ONLY) {
        return;
    }
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($clientIp, ADMIN_ALLOWED_IPS, true)) {
        http_response_code(403);
        exit(
            '<div style="font-family:sans-serif;max-width:520px;margin:80px auto;padding:24px;border:1px solid #dc3545;border-radius:10px;background:#fff5f5;color:#842029;">'
            . '<h3>403 Forbidden</h3>'
            . '<p>Administrator portal access is restricted to authorized local addresses only.</p>'
            . '</div>'
        );
    }
}

function has_any_admin(PDO $pdo): bool
{
    return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        set_flash('danger', 'Security token mismatch (CSRF validation failed). Please try again.');
        $back = $_SERVER['HTTP_REFERER'] ?? BASE_URL . '/index.php';
        header('Location: ' . $back);
        exit;
    }
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['user_role']);
}

function current_user_id(): int
{
    return (int)($_SESSION['user_id'] ?? 0);
}

function current_user_role(): string
{
    return (string)($_SESSION['user_role'] ?? '');
}

function current_user_name(): string
{
    return (string)($_SESSION['user_name'] ?? 'Guest');
}

function require_login(bool $isAdminPortal = false): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Please log in to continue.');
        redirect($isAdminPortal ? ADMIN_DIR . '/login.php' : 'auth/login.php');
    }

    // Verify account is still active in DB
    $pdo = getDB();
    $stmt = $pdo->prepare('SELECT status, role, full_name FROM users WHERE id = ?');
    $stmt->execute([current_user_id()]);
    $user = $stmt->fetch();

    if (!$user || $user['status'] !== 'active') {
        $wasAdmin = (current_user_role() === 'admin');
        logout_user();
        session_start();
        set_flash('danger', 'Your account is inactive or unavailable.');
        redirect($wasAdmin ? ADMIN_DIR . '/login.php' : 'auth/login.php');
    }

    $_SESSION['user_name'] = $user['full_name'];
    $_SESSION['user_role'] = $user['role'];
}

function require_role(string $requiredRole): void
{
    if ($requiredRole === 'admin') {
        send_security_headers(true);
        enforce_admin_ip_restriction();
        require_login(true);

        if (current_user_role() !== 'admin') {
            http_response_code(403);
            set_flash('danger', 'Access denied: Unauthorized area.');
            redirect('customer/dashboard.php');
        }

        // Verify admin session fingerprint (User-Agent + IP) to prevent session hijacking
        $currentUaHash = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $currentIp     = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        if (
            empty($_SESSION['admin_verified']) ||
            ($_SESSION['session_ua'] ?? '') !== $currentUaHash ||
            ($_SESSION['session_ip'] ?? '') !== $currentIp
        ) {
            logout_user();
            session_start();
            set_flash('danger', 'Admin session security check failed. Please sign in again.');
            redirect(ADMIN_DIR . '/login.php');
        }

        // Enforce strict admin inactivity timeout
        $lastActive = (int)($_SESSION['last_activity'] ?? 0);
        if ($lastActive > 0 && (time() - $lastActive) > ADMIN_SESSION_TIMEOUT) {
            logout_user();
            session_start();
            set_flash('warning', 'Your administrator session expired due to inactivity. Please log in again.');
            redirect(ADMIN_DIR . '/login.php');
        }

        $_SESSION['last_activity'] = time();
        return;
    }

    require_login(false);
    if (current_user_role() !== $requiredRole) {
        http_response_code(403);
        set_flash('danger', 'Access denied: You do not have permission to view that section.');
        if (current_user_role() === 'admin') {
            redirect(ADMIN_DIR . '/dashboard.php');
        }
        redirect('customer/dashboard.php');
    }
}

function login_user(array $user, bool $adminVerified = false): void
{
    session_regenerate_id(true);
    $_SESSION['user_id']        = (int)$user['id'];
    $_SESSION['user_name']      = $user['full_name'];
    $_SESSION['user_email']     = $user['email'];
    $_SESSION['user_role']      = $user['role'];
    $_SESSION['logged_in_at']   = time();
    $_SESSION['last_activity']  = time();
    $_SESSION['session_ip']     = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $_SESSION['session_ua']     = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $_SESSION['admin_verified'] = ($user['role'] === 'admin' && $adminVerified);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

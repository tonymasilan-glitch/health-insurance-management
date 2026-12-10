<?php
declare(strict_types=1);

/**
 * Shared Utility & Business Helper Functions
 */

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function format_currency(float|int|string|null $amount): string
{
    $num = (float)($amount ?? 0);
    return APP_CURRENCY . number_format($num, 2);
}

function format_date(?string $date, string $format = 'd M Y'): string
{
    if (empty($date)) {
        return 'N/A';
    }
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : 'N/A';
}

function calculate_age(string $dob): int
{
    try {
        $birth = new DateTime($dob);
        $today = new DateTime('today');
        return (int)$birth->diff($today)->y;
    } catch (Exception $e) {
        return 0;
    }
}

function redirect(string $path): never
{
    $url = str_starts_with($path, 'http') ? $path : BASE_URL . '/' . ltrim($path, '/');
    header('Location: ' . $url);
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function generate_unique_code(PDO $pdo, string $table, string $column, string $prefix): string
{
    for ($i = 0; $i < 10; $i++) {
        $code = $prefix . '-' . date('Y') . '-' . str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = ?");
        $stmt->execute([$code]);
        if ((int)$stmt->fetchColumn() === 0) {
            return $code;
        }
    }
    return $prefix . '-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
}

function generate_transaction_id(PDO $pdo): string
{
    for ($i = 0; $i < 10; $i++) {
        $txn = 'TXN-' . date('Ymd') . '-' . str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM payments WHERE transaction_id = ?');
        $stmt->execute([$txn]);
        if ((int)$stmt->fetchColumn() === 0) {
            return $txn;
        }
    }
    return 'TXN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
}

function create_notification(PDO $pdo, int $userId, string $title, string $message, string $type = 'info'): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $title, $message, $type]);
}

function log_admin_activity(PDO $pdo, int $adminId, string $action, string $entityType, ?int $entityId, string $description): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $stmt = $pdo->prepare(
        'INSERT INTO admin_activity_logs (admin_id, action, entity_type, entity_id, description, ip_address)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$adminId, $action, $entityType, $entityId, $description, $ip]);
}

function get_unread_notification_count(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

function status_badge(string $status): string
{
    $map = [
        'Active'             => 'success',
        'Approved'           => 'success',
        'Successful'         => 'success',
        'Settled'            => 'success',
        'active'             => 'success',
        'Pending'            => 'warning',
        'Submitted'          => 'info',
        'Under Review'       => 'primary',
        'Documents Required' => 'warning',
        'Rejected'           => 'danger',
        'Failed'             => 'danger',
        'Cancelled'          => 'secondary',
        'Expired'            => 'dark',
        'inactive'           => 'secondary',
    ];
    $color = $map[$status] ?? 'secondary';
    return '<span class="badge bg-' . $color . '">' . e(ucfirst($status)) . '</span>';
}

/**
 * Automatically mark active policies whose expiry_date has passed as Expired
 * and notify affected customers once.
 */
function sync_expired_policies(PDO $pdo): void
{
    $stmt = $pdo->query(
        "SELECT id, customer_id, policy_number, expiry_date
         FROM policies
         WHERE status = 'Active' AND expiry_date IS NOT NULL AND expiry_date < CURDATE()"
    );
    $expired = $stmt->fetchAll();

    if (!$expired) {
        return;
    }

    $update = $pdo->prepare("UPDATE policies SET status = 'Expired' WHERE id = ?");
    foreach ($expired as $p) {
        $update->execute([$p['id']]);
        create_notification(
            $pdo,
            (int)$p['customer_id'],
            'Policy Expired: ' . $p['policy_number'],
            'Your policy ' . $p['policy_number'] . ' expired on ' . format_date($p['expiry_date']) . '. Please apply for renewal.',
            'danger'
        );
    }
}

/**
 * Securely handle file uploads with strict MIME, extension, and size validation.
 * Returns ['success' => bool, 'error' => string|null, 'data' => array|null]
 */
function handle_secure_upload(array $file, string $targetDir): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'error' => 'Invalid file upload parameters.'];
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => false, 'error' => 'No file selected.'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'File upload failed with error code ' . $file['error'] . '.'];
    }

    if ($file['size'] > MAX_UPLOAD_SIZE) {
        return ['success' => false, 'error' => 'File exceeds maximum allowed size of 5 MB.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);
    $allowed = ALLOWED_UPLOAD_MIMES;

    if (!isset($allowed[$mimeType])) {
        return ['success' => false, 'error' => 'Unsupported file type. Only PDF, JPG, and PNG files are allowed.'];
    }

    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        return ['success' => false, 'error' => 'Unable to prepare upload directory.'];
    }

    $ext = $allowed[$mimeType];
    $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
    $destination = rtrim($targetDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $storedName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['success' => false, 'error' => 'Failed to save uploaded file securely.'];
    }

    return [
        'success' => true,
        'error'   => null,
        'data'    => [
            'original_filename' => basename((string)$file['name']),
            'stored_filename'   => $storedName,
            'mime_type'         => $mimeType,
            'file_size'         => (int)$file['size'],
        ],
    ];
}

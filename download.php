<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$type = $_GET['type'] ?? '';
$id = (int)($_GET['id'] ?? 0);

if ($id <= 0 || !in_array($type, ['claim', 'application'], true)) {
    http_response_code(400);
    exit('Invalid document request.');
}

$pdo = getDB();
$userId = current_user_id();
$role = current_user_role();

if ($type === 'claim') {
    $stmt = $pdo->prepare(
        'SELECT d.original_filename, d.stored_filename, d.mime_type, c.customer_id
         FROM claim_documents d
         INNER JOIN claims c ON c.id = d.claim_id
         WHERE d.id = ?'
    );
    $stmt->execute([$id]);
    $doc = $stmt->fetch();
    $baseDir = CLAIM_UPLOAD_PATH;
} else {
    $stmt = $pdo->prepare(
        'SELECT d.original_filename, d.stored_filename, d.mime_type, a.customer_id
         FROM application_documents d
         INNER JOIN policy_applications a ON a.id = d.application_id
         WHERE d.id = ?'
    );
    $stmt->execute([$id]);
    $doc = $stmt->fetch();
    $baseDir = APP_UPLOAD_PATH;
}

if (!$doc) {
    http_response_code(404);
    exit('Document not found.');
}

if ($role !== 'admin' && (int)$doc['customer_id'] !== $userId) {
    http_response_code(403);
    exit('Access denied: You are not authorized to download this document.');
}

$filePath = $baseDir . DIRECTORY_SEPARATOR . basename($doc['stored_filename']);
if (!is_file($filePath)) {
    http_response_code(404);
    exit('File missing on server.');
}

header('Content-Description: File Transfer');
header('Content-Type: ' . $doc['mime_type']);
header('Content-Disposition: attachment; filename="' . str_replace('"', '', basename($doc['original_filename'])) . '"');
header('Content-Length: ' . filesize($filePath));
header('X-Content-Type-Options: nosniff');
readfile($filePath);
exit;

<?php
declare(strict_types=1);

/**
 * Proxy Aman untuk Menampilkan File Tanda Tangan Digital Pengguna
 */

require_once __DIR__ . '/includes/auth.php';
require_login();

$userId = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);
if (!$userId || $userId <= 0) {
    http_response_code(400);
    exit('Parameter tidak valid.');
}

$pdo = get_db();
$stmt = $pdo->prepare('SELECT signature_path FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $userId]);
$row = $stmt->fetch();

if (!$row || empty($row['signature_path'])) {
    http_response_code(404);
    exit('Tanda tangan tidak ditemukan.');
}

$safeFile = basename((string) $row['signature_path']);
$fullPath = UPLOAD_SIG_PATH . DIRECTORY_SEPARATOR . $safeFile;

if (!is_file($fullPath)) {
    http_response_code(404);
    exit('File tanda tangan tidak ditemukan.');
}

$ext = strtolower(pathinfo($safeFile, PATHINFO_EXTENSION));
$mimeMap = [
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'webp' => 'image/webp',
];
if (!isset($mimeMap[$ext])) {
    http_response_code(403);
    exit('Format file tidak diizinkan.');
}

header('Content-Type: ' . $mimeMap[$ext]);
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=120');
header('Content-Disposition: inline; filename="' . $safeFile . '"');

readfile($fullPath);
exit;

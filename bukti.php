<?php
declare(strict_types=1);

/**
 * Proxy Aman untuk Menampilkan / Mengunduh Bukti Transaksi
 * Hanya dapat diakses oleh pengguna yang sudah login.
 */

require_once __DIR__ . '/includes/auth.php';
require_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$download = isset($_GET['download']) && $_GET['download'] === '1';

if (!$id || $id <= 0) {
    http_response_code(400);
    exit('ID transaksi tidak valid.');
}

$pdo = get_db();
$stmt = $pdo->prepare('SELECT proof_path, proof_original_name, proof_mime FROM transactions WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$row = $stmt->fetch();

if (!$row || empty($row['proof_path'])) {
    http_response_code(404);
    exit('Bukti transaksi tidak ditemukan.');
}

$safeFile = basename((string) $row['proof_path']);
$fullPath = UPLOAD_BUKTI_PATH . DIRECTORY_SEPARATOR . $safeFile;

if (!is_file($fullPath)) {
    http_response_code(404);
    exit('File bukti tidak ditemukan di server.');
}

$allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
$mime = (string) ($row['proof_mime'] ?? '');
if (!in_array($mime, $allowedMimes, true)) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string) finfo_file($finfo, $fullPath) : 'application/octet-stream';
    if (!in_array($mime, $allowedMimes, true)) {
        http_response_code(403);
        exit('Jenis file tidak diizinkan.');
    }
}

$downloadName = preg_replace('/[^A-Za-z0-9._\- ]/', '_', (string) ($row['proof_original_name'] ?: $safeFile));
if ($downloadName === '' || $downloadName === null) {
    $downloadName = $safeFile;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $downloadName . '"');

readfile($fullPath);
exit;

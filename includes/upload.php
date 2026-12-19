<?php
declare(strict_types=1);

/**
 * Penanganan Unggahan File Aman (Bukti Transaksi, Tanda Tangan Digital, Logo Organisasi)
 */

function upload_error_message(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas maksimum server.',
        UPLOAD_ERR_PARTIAL   => 'File hanya terunggah sebagian. Silakan coba lagi.',
        UPLOAD_ERR_NO_FILE   => 'Tidak ada file yang dipilih.',
        UPLOAD_ERR_NO_TMP_DIR => 'Folder sementara server tidak ditemukan.',
        UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file ke disk.',
        UPLOAD_ERR_EXTENSION => 'Unggahan file dihentikan oleh ekstensi PHP.',
        default              => 'Terjadi kesalahan saat mengunggah file.',
    };
}

function detect_mime_type(string $tmpPath): string
{
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = finfo_file($finfo, $tmpPath);
            if (is_string($mime) && $mime !== '') {
                return $mime;
            }
        }
    }
    return '';
}

/**
 * Unggah bukti transaksi (JPG, JPEG, PNG, WEBP, PDF)
 */
function handle_proof_upload(array $file): array
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'skipped' => true];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => upload_error_message($error)];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if (!is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'File unggahan tidak valid.'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > MAX_PROOF_SIZE) {
        return ['ok' => false, 'error' => 'Ukuran bukti transaksi maksimal 5 MB.'];
    }

    $origName = basename((string) ($file['name'] ?? 'bukti'));
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    $allowed = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'pdf'  => 'application/pdf',
    ];

    if (!isset($allowed[$ext])) {
        return ['ok' => false, 'error' => 'Format bukti harus JPG, PNG, WEBP, atau PDF.'];
    }

    $mime = detect_mime_type($tmpPath);
    $validMimes = [
        'jpg'  => ['image/jpeg', 'image/pjpeg'],
        'jpeg' => ['image/jpeg', 'image/pjpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
        'pdf'  => ['application/pdf'],
    ];

    if (!in_array($mime, $validMimes[$ext], true)) {
        return ['ok' => false, 'error' => 'Isi file tidak sesuai dengan ekstensi yang dipilih.'];
    }

    if ($ext !== 'pdf') {
        $imgInfo = @getimagesize($tmpPath);
        if ($imgInfo === false) {
            return ['ok' => false, 'error' => 'File gambar rusak atau tidak valid.'];
        }
    } else {
        // Cek header PDF (%PDF-)
        $fh = @fopen($tmpPath, 'rb');
        $head = $fh ? fread($fh, 5) : '';
        if ($fh) {
            fclose($fh);
        }
        if ($head !== '%PDF-') {
            return ['ok' => false, 'error' => 'File PDF tidak valid.'];
        }
    }

    $filename = 'bukti_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $destPath = UPLOAD_BUKTI_PATH . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file bukti ke server.'];
    }

    $cleanOriginal = mb_substr(preg_replace('/[^\w.\- ]/u', '_', $origName) ?: $filename, 0, 200);

    return [
        'ok'            => true,
        'skipped'       => false,
        'filename'      => $filename,
        'original_name' => $cleanOriginal,
        'mime'          => $allowed[$ext],
    ];
}

function delete_proof_file(?string $filename): void
{
    if (!$filename) {
        return;
    }
    $safe = basename($filename);
    $path = UPLOAD_BUKTI_PATH . DIRECTORY_SEPARATOR . $safe;
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Simpan tanda tangan digital dari canvas base64 (data:image/png;base64,...)
 */
function save_signature_canvas(string $dataUrl, int $userId): array
{
    if (!preg_match('#^data:image/png;base64,(.+)$#', trim($dataUrl), $matches)) {
        return ['ok' => false, 'error' => 'Format tanda tangan canvas tidak valid.'];
    }

    $binary = base64_decode($matches[1], true);
    if ($binary === false || strlen($binary) < 100) {
        return ['ok' => false, 'error' => 'Data tanda tangan kosong atau rusak.'];
    }
    if (strlen($binary) > MAX_SIGNATURE_SIZE) {
        return ['ok' => false, 'error' => 'Ukuran tanda tangan maksimal 2 MB.'];
    }

    // Validasi signature header PNG
    if (substr($binary, 0, 8) !== "\x89PNG\r\n\x1a\n") {
        return ['ok' => false, 'error' => 'Tanda tangan harus berupa gambar PNG yang valid.'];
    }

    $imgInfo = @getimagesizefromstring($binary);
    if ($imgInfo === false || ($imgInfo['mime'] ?? '') !== 'image/png') {
        return ['ok' => false, 'error' => 'File gambar tanda tangan tidak valid.'];
    }

    $filename = 'ttd_u' . $userId . '_' . bin2hex(random_bytes(8)) . '.png';
    $destPath = UPLOAD_SIG_PATH . DIRECTORY_SEPARATOR . $filename;

    if (file_put_contents($destPath, $binary) === false) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file tanda tangan ke server.'];
    }

    return ['ok' => true, 'filename' => $filename];
}

/**
 * Unggah file gambar tanda tangan (PNG, JPG, WEBP)
 */
function handle_signature_upload(array $file, int $userId): array
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'skipped' => true];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => upload_error_message($error)];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if (!is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'File tanda tangan tidak valid.'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > MAX_SIGNATURE_SIZE) {
        return ['ok' => false, 'error' => 'Ukuran file tanda tangan maksimal 2 MB.'];
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $validMimes = [
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg', 'image/pjpeg'],
        'jpeg' => ['image/jpeg', 'image/pjpeg'],
        'webp' => ['image/webp'],
    ];

    if (!isset($validMimes[$ext])) {
        return ['ok' => false, 'error' => 'Format tanda tangan harus PNG, JPG, atau WEBP.'];
    }

    $mime = detect_mime_type($tmpPath);
    if (!in_array($mime, $validMimes[$ext], true) || @getimagesize($tmpPath) === false) {
        return ['ok' => false, 'error' => 'File gambar tanda tangan tidak valid atau rusak.'];
    }

    $filename = 'ttd_u' . $userId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $destPath = UPLOAD_SIG_PATH . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file tanda tangan.'];
    }

    return ['ok' => true, 'skipped' => false, 'filename' => $filename];
}

function delete_signature_file(?string $filename): void
{
    if (!$filename) {
        return;
    }
    $safe = basename($filename);
    $path = UPLOAD_SIG_PATH . DIRECTORY_SEPARATOR . $safe;
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Unggah logo organisasi (PNG, JPG, WEBP — tidak menerima SVG untuk menghindari stored XSS)
 */
function handle_logo_upload(array $file): array
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'skipped' => true];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => upload_error_message($error)];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if (!is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'File logo tidak valid.'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > MAX_LOGO_SIZE) {
        return ['ok' => false, 'error' => 'Ukuran file logo maksimal 2 MB.'];
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $validMimes = [
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg', 'image/pjpeg'],
        'jpeg' => ['image/jpeg', 'image/pjpeg'],
        'webp' => ['image/webp'],
    ];

    if (!isset($validMimes[$ext])) {
        return ['ok' => false, 'error' => 'Format logo harus PNG, JPG, atau WEBP.'];
    }

    $mime = detect_mime_type($tmpPath);
    if (!in_array($mime, $validMimes[$ext], true) || @getimagesize($tmpPath) === false) {
        return ['ok' => false, 'error' => 'File gambar logo tidak valid atau rusak.'];
    }

    $filename = 'logo_pacnu_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $destPath = UPLOAD_LOGO_PATH . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file logo.'];
    }

    return ['ok' => true, 'skipped' => false, 'filename' => $filename];
}

function delete_logo_file(?string $filename): void
{
    if (!$filename) {
        return;
    }
    $safe = basename($filename);
    $path = UPLOAD_LOGO_PATH . DIRECTORY_SEPARATOR . $safe;
    if (is_file($path)) {
        @unlink($path);
    }
}

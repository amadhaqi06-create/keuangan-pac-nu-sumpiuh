<?php
declare(strict_types=1);

/**
 * Konfigurasi Utama Aplikasi
 * Sistem Pencatatan Keuangan PAC Nahdlatul Ulama Kecamatan Sumpiuh
 */

// Zona waktu Indonesia Barat (WIB)
date_default_timezone_set('Asia/Jakarta');

// Mode debug (ubah ke false saat produksi)
define('APP_DEBUG', false);

if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

// Konfigurasi Database MySQL (default XAMPP)
define('DB_HOST', getenv('NU_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('NU_DB_PORT') ?: '3306');
define('DB_NAME', getenv('NU_DB_NAME') ?: 'keuangan_pac_nu_sumpiuh');
define('DB_USER', getenv('NU_DB_USER') ?: 'root');
define('DB_PASS', getenv('NU_DB_PASS') !== false ? getenv('NU_DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

// Identitas Aplikasi
define('APP_NAME', 'Sistem Keuangan PAC NU Sumpiuh');
define('APP_ORG_DEFAULT', 'PAC Nahdlatul Ulama Kecamatan Sumpiuh');
define('APP_VERSION', '1.0.0');

// Path Direktori Server
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('UPLOAD_BUKTI_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'bukti');
define('UPLOAD_SIG_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'signatures');
define('UPLOAD_LOGO_PATH', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'logo');

// Batas Unggahan
define('MAX_PROOF_SIZE', 5 * 1024 * 1024);     // 5 MB
define('MAX_SIGNATURE_SIZE', 2 * 1024 * 1024); // 2 MB
define('MAX_LOGO_SIZE', 2 * 1024 * 1024);      // 2 MB

// Konfigurasi Session & Keamanan
define('SESSION_TIMEOUT', 3600); // 60 menit tidak aktif
define('LOGIN_MAX_ATTEMPTS', 5); // Maks gagal login per jendela waktu
define('LOGIN_LOCK_MINUTES', 15);

/**
 * Hitung BASE_URL otomatis agar bekerja di subdirektori XAMPP mana pun
 * misalnya: /xampp/keuangan-pac-nu-sumpiuh atau /keuangan-pac-nu-sumpiuh atau /
 */
function detect_base_url(): string
{
    $rootReal = str_replace('\\', '/', realpath(ROOT_PATH) ?: ROOT_PATH);
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']) : '';

    if ($docRoot !== '' && stripos($rootReal, $docRoot) === 0) {
        $relative = substr($rootReal, strlen($docRoot));
        return rtrim('/' . ltrim($relative, '/'), '/');
    }

    // Fallback menggunakan SCRIPT_NAME
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $dir = rtrim(dirname($scriptName), '/');
    return ($dir === '' || $dir === '.') ? '' : $dir;
}

define('BASE_URL', detect_base_url());

/**
 * Mulai session PHP dengan atribut keamanan optimal
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name('PACNU_SUMPIUH_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => BASE_URL !== '' ? BASE_URL . '/' : '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Kirim header keamanan HTTP dasar
 */
function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

// Pastikan folder unggahan ada
foreach ([UPLOAD_PATH, UPLOAD_BUKTI_PATH, UPLOAD_SIG_PATH, UPLOAD_LOGO_PATH] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

start_secure_session();
send_security_headers();

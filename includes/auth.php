<?php
declare(strict_types=1);

/**
 * Autentikasi, Manajemen Session, Otorisasi Peran (Bendahara & Ketua),
 * dan Perlindungan Brute-Force Login
 */

require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['user_role']);
}

function current_user(): ?array
{
    static $cached = null;
    if (!is_logged_in()) {
        return null;
    }
    if ($cached !== null && (int) $cached['id'] === (int) $_SESSION['user_id']) {
        return $cached;
    }

    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT id, username, full_name, role, position_title, nia_number, email, phone, signature_path, is_active, last_login_at
         FROM users
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => (int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || (int) $user['is_active'] !== 1) {
        logout_user(false);
        return null;
    }

    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_name'] = $user['full_name'];
    $cached = $user;
    return $cached;
}

function is_bendahara(): bool
{
    return is_logged_in() && ($_SESSION['user_role'] ?? '') === 'bendahara';
}

function is_ketua(): bool
{
    return is_logged_in() && ($_SESSION['user_role'] ?? '') === 'ketua';
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Silakan login terlebih dahulu untuk mengakses sistem.');
        redirect('login.php');
    }

    // Cek batas waktu tidak aktif (inactivity timeout)
    $now = time();
    $lastActivity = (int) ($_SESSION['_last_activity'] ?? $now);
    if (($now - $lastActivity) > SESSION_TIMEOUT) {
        logout_user(false);
        start_secure_session();
        set_flash('warning', 'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan login kembali.');
        redirect('login.php');
    }
    $_SESSION['_last_activity'] = $now;

    // Pastikan akun masih aktif di database
    if (current_user() === null) {
        start_secure_session();
        set_flash('error', 'Akun Anda tidak aktif atau telah dihapus.');
        redirect('login.php');
    }
}

function require_role(string ...$allowedRoles): void
{
    require_login();
    $role = $_SESSION['user_role'] ?? '';
    if (!in_array($role, $allowedRoles, true)) {
        http_response_code(403);
        set_flash('error', 'Akses ditolak. Fitur ini hanya tersedia untuk peran: ' . implode(', ', array_map('label_role', $allowedRoles)) . '.');
        redirect('index.php');
    }
}

function check_login_rate_limit(string $username, string $ip): array
{
    $pdo = get_db();
    $window = date('Y-m-d H:i:s', time() - (LOGIN_LOCK_MINUTES * 60));

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE username = :u AND ip_address = :ip AND is_success = 0 AND attempted_at >= :win'
    );
    $stmt->execute([
        ':u'   => $username,
        ':ip'  => $ip,
        ':win' => $window,
    ]);
    $failed = (int) $stmt->fetchColumn();

    if ($failed >= LOGIN_MAX_ATTEMPTS) {
        return ['locked' => true, 'remaining' => 0, 'minutes' => LOGIN_LOCK_MINUTES];
    }
    return ['locked' => false, 'remaining' => LOGIN_MAX_ATTEMPTS - $failed, 'minutes' => 0];
}

function record_login_attempt(string $username, string $ip, bool $success): void
{
    try {
        $pdo = get_db();
        $stmt = $pdo->prepare(
            'INSERT INTO login_attempts (username, ip_address, is_success) VALUES (:u, :ip, :s)'
        );
        $stmt->execute([
            ':u'  => substr($username, 0, 50),
            ':ip' => substr($ip, 0, 45),
            ':s'  => $success ? 1 : 0,
        ]);
    } catch (Throwable $e) {
        error_log('[Login Attempt Error] ' . $e->getMessage());
    }
}

function attempt_login(string $username, string $password): array
{
    $username = trim($username);
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

    if ($username === '' || $password === '') {
        return ['ok' => false, 'error' => 'Username dan password wajib diisi.'];
    }

    $limit = check_login_rate_limit($username, $ip);
    if ($limit['locked']) {
        return [
            'ok'    => false,
            'error' => 'Terlalu banyak percobaan login gagal. Silakan coba lagi dalam ' . $limit['minutes'] . ' menit.',
        ];
    }

    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT id, username, full_name, role, password_hash, is_active
         FROM users
         WHERE username = :u
         LIMIT 1'
    );
    $stmt->execute([':u' => $username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        record_login_attempt($username, $ip, false);
        return ['ok' => false, 'error' => 'Username atau password tidak sesuai.'];
    }

    if ((int) $user['is_active'] !== 1) {
        record_login_attempt($username, $ip, false);
        return ['ok' => false, 'error' => 'Akun Anda sedang dinonaktifkan. Hubungi Bendahara.'];
    }

    // Rehash otomatis bila algoritma/cost default berubah
    if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
            ->execute([':h' => $newHash, ':id' => $user['id']]);
    }

    // Regenerasi session ID untuk mencegah session fixation
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['user_role'] = (string) $user['role'];
    $_SESSION['user_name'] = (string) $user['full_name'];
    $_SESSION['_last_activity'] = time();
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

    // Bersihkan percobaan gagal lama untuk user+ip ini
    $pdo->prepare('DELETE FROM login_attempts WHERE username = :u AND ip_address = :ip AND is_success = 0')
        ->execute([':u' => $username, ':ip' => $ip]);

    record_login_attempt($username, $ip, true);
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')
        ->execute([':id' => $user['id']]);

    log_activity('LOGIN', 'Pengguna ' . $user['username'] . ' (' . label_role($user['role']) . ') berhasil login.', 'user', (int) $user['id'], (int) $user['id']);

    return ['ok' => true, 'user' => $user];
}

function logout_user(bool $recordLog = true): void
{
    if ($recordLog && !empty($_SESSION['user_id'])) {
        log_activity('LOGOUT', 'Pengguna keluar dari sistem.', 'user', (int) $_SESSION['user_id'], (int) $_SESSION['user_id']);
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

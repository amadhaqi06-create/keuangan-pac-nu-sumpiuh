<?php
declare(strict_types=1);

/**
 * Kumpulan Helper Umum, Format Rupiah, Terbilang, Tanggal Indonesia,
 * Flash Message, Pengaturan Organisasi, Nomor Kuitansi Otomatis, & Audit Log
 */

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return BASE_URL . ($clean !== '' ? '/' . $clean : '');
}

function redirect(string $path): never
{
    $target = (preg_match('#^https?://#i', $path)) ? $path : base_url($path);
    header('Location: ' . $target);
    exit;
}

function is_post(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function active_nav(string ...$pages): string
{
    $current = basename($_SERVER['SCRIPT_NAME'] ?? '');
    return in_array($current, $pages, true) ? 'active' : '';
}

/* --------------------------------------------------------------------------
 * Flash Messages
 * -------------------------------------------------------------------------- */
function set_flash(string $type, string $message): void
{
    $_SESSION['_flashes'][] = [
        'type'    => $type, // success | error | warning | info
        'message' => $message,
    ];
}

function get_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($flashes) ? $flashes : [];
}

/* --------------------------------------------------------------------------
 * Format Mata Uang Rupiah & Parsing Angka
 * -------------------------------------------------------------------------- */
function format_rupiah(float|int|string $amount, bool $withSymbol = true): string
{
    $num = (float) $amount;
    $abs = abs($num);
    $formatted = number_format($abs, 0, ',', '.');
    $prefix = $num < 0 ? '-' : '';
    return $withSymbol ? ($prefix . 'Rp ' . $formatted) : ($prefix . $formatted);
}

function parse_amount(string $raw): float
{
    $cleaned = trim($raw);
    $cleaned = str_ireplace(['rp', ' '], '', $cleaned);
    // Jika format Indonesia (mis. 1.250.000,50)
    if (strpos($cleaned, ',') !== false && strpos($cleaned, '.') !== false) {
        $cleaned = str_replace('.', '', $cleaned);
        $cleaned = str_replace(',', '.', $cleaned);
    } elseif (strpos($cleaned, '.') !== false) {
        // Jika titik berulang atau diikuti 3 digit, anggap pemisah ribuan
        $parts = explode('.', $cleaned);
        if (count($parts) > 2 || (count($parts) === 2 && strlen($parts[1]) === 3)) {
            $cleaned = str_replace('.', '', $cleaned);
        }
    } elseif (strpos($cleaned, ',') !== false) {
        $parts = explode(',', $cleaned);
        if (count($parts) === 2 && strlen($parts[1]) <= 2) {
            $cleaned = str_replace(',', '.', $cleaned);
        } else {
            $cleaned = str_replace(',', '', $cleaned);
        }
    }
    if (!is_numeric($cleaned)) {
        return -1.0;
    }
    return round((float) $cleaned, 2);
}

/* --------------------------------------------------------------------------
 * Terbilang Bahasa Indonesia (untuk Kuitansi & Laporan LPJ)
 * -------------------------------------------------------------------------- */
function terbilang_angka(int $angka): string
{
    $angka = abs($angka);
    $huruf = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];

    if ($angka < 12) {
        return ' ' . $huruf[$angka];
    }
    if ($angka < 20) {
        return terbilang_angka($angka - 10) . ' Belas';
    }
    if ($angka < 100) {
        return terbilang_angka(intdiv($angka, 10)) . ' Puluh' . terbilang_angka($angka % 10);
    }
    if ($angka < 200) {
        return ' Seratus' . terbilang_angka($angka - 100);
    }
    if ($angka < 1000) {
        return terbilang_angka(intdiv($angka, 100)) . ' Ratus' . terbilang_angka($angka % 100);
    }
    if ($angka < 2000) {
        return ' Seribu' . terbilang_angka($angka - 1000);
    }
    if ($angka < 1000000) {
        return terbilang_angka(intdiv($angka, 1000)) . ' Ribu' . terbilang_angka($angka % 1000);
    }
    if ($angka < 1000000000) {
        return terbilang_angka(intdiv($angka, 1000000)) . ' Juta' . terbilang_angka($angka % 1000000);
    }
    if ($angka < 1000000000000) {
        return terbilang_angka(intdiv($angka, 1000000000)) . ' Miliar' . terbilang_angka($angka % 1000000000);
    }
    return terbilang_angka(intdiv($angka, 1000000000000)) . ' Triliun' . terbilang_angka($angka % 1000000000000);
}

function terbilang_rupiah(float|int|string $amount): string
{
    $num = (int) round((float) $amount);
    if ($num === 0) {
        return 'Nol Rupiah';
    }
    $prefix = $num < 0 ? 'Minus ' : '';
    $words = trim(preg_replace('/\s+/', ' ', terbilang_angka(abs($num))) ?? '');
    return $prefix . $words . ' Rupiah';
}

/* --------------------------------------------------------------------------
 * Format Tanggal Indonesia
 * -------------------------------------------------------------------------- */
function bulan_indonesia(int $month): string
{
    $map = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    return $map[$month] ?? '';
}

function bulan_pendek(int $month): string
{
    $map = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    return $map[$month] ?? '';
}

function tanggal_indo(?string $date, bool $shortMonth = false): string
{
    if (!$date) {
        return '-';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return e($date);
    }
    $d = (int) date('j', $ts);
    $m = (int) date('n', $ts);
    $y = date('Y', $ts);
    $monthName = $shortMonth ? bulan_pendek($m) : bulan_indonesia($m);
    return sprintf('%02d %s %s', $d, $monthName, $y);
}

function datetime_indo(?string $datetime): string
{
    if (!$datetime) {
        return '-';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return e($datetime);
    }
    return sprintf(
        '%02d %s %s, %s WIB',
        (int) date('j', $ts),
        bulan_pendek((int) date('n', $ts)),
        date('Y', $ts),
        date('H:i', $ts)
    );
}

function is_valid_date(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    return checkdate($m, $d, $y);
}

function label_payment_method(string $method): string
{
    return match ($method) {
        'tunai'    => 'Tunai',
        'transfer' => 'Transfer Bank',
        'qris'     => 'QRIS',
        default    => 'Lainnya',
    };
}

function label_role(string $role): string
{
    return match ($role) {
        'bendahara' => 'Bendahara',
        'ketua'     => 'Ketua',
        default     => ucfirst($role),
    };
}

/* --------------------------------------------------------------------------
 * Pengaturan Organisasi (tabel `settings`)
 * -------------------------------------------------------------------------- */
function get_settings(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }

    $defaults = [
        'org_name'             => 'PAC Nahdlatul Ulama Kecamatan Sumpiuh',
        'org_short_name'       => 'PAC NU Sumpiuh',
        'org_header_line1'     => 'PENGURUS ANAK CABANG NAHDLATUL ULAMA',
        'org_header_line2'     => 'KECAMATAN SUMPIUH — KABUPATEN BANYUMAS',
        'org_address'          => 'Jl. Raya Sumpiuh No. 01, Kecamatan Sumpiuh, Kabupaten Banyumas, Jawa Tengah',
        'org_email'            => 'sekretariat@pacnu-sumpiuh.or.id',
        'org_phone'            => '',
        'org_city'             => 'Sumpiuh',
        'org_period'           => 'Masa Khidmat 2024–2029',
        'org_logo_path'        => '',
        'opening_balance'      => '0',
        'opening_balance_date' => '2026-01-01',
        'receipt_prefix_in'    => 'KM/NU-SMP',
        'receipt_prefix_out'   => 'KK/NU-SMP',
        'chairman_name'        => 'Ketua PAC NU Sumpiuh',
        'chairman_title'       => 'Ketua',
        'treasurer_name'       => 'Bendahara PAC NU Sumpiuh',
        'treasurer_title'      => 'Bendahara',
    ];

    $pdo = get_db();
    $rows = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
    foreach ($rows as $row) {
        $defaults[$row['setting_key']] = (string) ($row['setting_value'] ?? '');
    }

    $cache = $defaults;
    return $cache;
}

function get_setting(string $key, string $default = ''): string
{
    $all = get_settings();
    return $all[$key] ?? $default;
}

function update_setting(string $key, string $value): void
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value)
         VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([':k' => $key, ':v' => $value]);
}

function get_logo_url(): string
{
    $custom = get_setting('org_logo_path', '');
    if ($custom !== '') {
        $safe = basename($custom);
        $fullPath = UPLOAD_LOGO_PATH . DIRECTORY_SEPARATOR . $safe;
        if (is_file($fullPath)) {
            return base_url('uploads/logo/' . rawurlencode($safe));
        }
    }
    return base_url('assets/img/logo-nu-pac.svg');
}

/* --------------------------------------------------------------------------
 * Pejabat Penandatangan (untuk Laporan LPJ & Kuitansi)
 * -------------------------------------------------------------------------- */
function get_signatories(): array
{
    $pdo = get_db();
    $settings = get_settings();

    $stmt = $pdo->prepare(
        "SELECT id, full_name, role, position_title, nia_number, signature_path
         FROM users
         WHERE role IN ('ketua', 'bendahara') AND is_active = 1
         ORDER BY id ASC"
    );
    $stmt->execute();
    $users = $stmt->fetchAll();

    $ketua = null;
    $bendahara = null;
    foreach ($users as $u) {
        if ($u['role'] === 'ketua' && $ketua === null) {
            $ketua = $u;
        } elseif ($u['role'] === 'bendahara' && $bendahara === null) {
            $bendahara = $u;
        }
    }

    return [
        'ketua' => [
            'user_id'        => $ketua['id'] ?? null,
            'name'           => $settings['chairman_name'] !== '' ? $settings['chairman_name'] : ($ketua['full_name'] ?? 'Ketua PAC NU Sumpiuh'),
            'title'          => $settings['chairman_title'] !== '' ? $settings['chairman_title'] : ($ketua['position_title'] ?: 'Ketua'),
            'nia'            => $ketua['nia_number'] ?? '',
            'signature_path' => $ketua['signature_path'] ?? '',
        ],
        'bendahara' => [
            'user_id'        => $bendahara['id'] ?? null,
            'name'           => $settings['treasurer_name'] !== '' ? $settings['treasurer_name'] : ($bendahara['full_name'] ?? 'Bendahara PAC NU Sumpiuh'),
            'title'          => $settings['treasurer_title'] !== '' ? $settings['treasurer_title'] : ($bendahara['position_title'] ?: 'Bendahara'),
            'nia'            => $bendahara['nia_number'] ?? '',
            'signature_path' => $bendahara['signature_path'] ?? '',
        ],
    ];
}

/* --------------------------------------------------------------------------
 * Nomor Kuitansi Otomatis (Atomik di dalam transaksi DB)
 * Format: KM/NU-SMP/2026/12/0001 atau KK/NU-SMP/2026/12/0001
 * -------------------------------------------------------------------------- */
function peek_next_receipt_number(string $type, string $date): string
{
    $pdo = get_db();
    $prefix = $type === 'pemasukan'
        ? get_setting('receipt_prefix_in', 'KM/NU-SMP')
        : get_setting('receipt_prefix_out', 'KK/NU-SMP');

    $ts = strtotime($date) ?: time();
    $ym = date('Ym', $ts);
    $year = date('Y', $ts);
    $month = date('m', $ts);

    $stmt = $pdo->prepare('SELECT last_number FROM receipt_sequences WHERE prefix = :p AND period_ym = :ym');
    $stmt->execute([':p' => $prefix, ':ym' => $ym]);
    $row = $stmt->fetch();
    $next = ($row ? (int) $row['last_number'] : 0) + 1;

    return sprintf('%s/%s/%s/%04d', $prefix, $year, $month, $next);
}

function generate_receipt_number(PDO $pdo, string $type, string $date): string
{
    $prefix = $type === 'pemasukan'
        ? get_setting('receipt_prefix_in', 'KM/NU-SMP')
        : get_setting('receipt_prefix_out', 'KK/NU-SMP');

    $ts = strtotime($date) ?: time();
    $ym = date('Ym', $ts);
    $year = date('Y', $ts);
    $month = date('m', $ts);

    // Pastikan baris sequence ada, lalu kunci FOR UPDATE
    $initStmt = $pdo->prepare(
        'INSERT INTO receipt_sequences (prefix, period_ym, last_number)
         VALUES (:p, :ym, 0)
         ON DUPLICATE KEY UPDATE prefix = VALUES(prefix)'
    );
    $initStmt->execute([':p' => $prefix, ':ym' => $ym]);

    $lockStmt = $pdo->prepare(
        'SELECT last_number FROM receipt_sequences WHERE prefix = :p AND period_ym = :ym FOR UPDATE'
    );
    $lockStmt->execute([':p' => $prefix, ':ym' => $ym]);
    $current = (int) $lockStmt->fetchColumn();

    // Sinkronkan dengan nomor terbesar di tabel transaksi apabila ada data impor manual
    $likePattern = sprintf('%s/%s/%s/%%', $prefix, $year, $month);
    $maxStmt = $pdo->prepare('SELECT MAX(receipt_number) FROM transactions WHERE receipt_number LIKE :pat');
    $maxStmt->execute([':pat' => $likePattern]);
    $maxReceipt = (string) ($maxStmt->fetchColumn() ?: '');
    if ($maxReceipt !== '') {
        $parts = explode('/', $maxReceipt);
        $lastSeg = (int) end($parts);
        if ($lastSeg > $current) {
            $current = $lastSeg;
        }
    }

    $next = $current + 1;
    $updStmt = $pdo->prepare(
        'UPDATE receipt_sequences SET last_number = :n WHERE prefix = :p AND period_ym = :ym'
    );
    $updStmt->execute([':n' => $next, ':p' => $prefix, ':ym' => $ym]);

    return sprintf('%s/%s/%s/%04d', $prefix, $year, $month, $next);
}

/* --------------------------------------------------------------------------
 * Perhitungan Saldo Otomatis
 * -------------------------------------------------------------------------- */
function get_opening_balance(): float
{
    return (float) get_setting('opening_balance', '0');
}

function get_balance_before(string $date, ?int $categoryId = null): float
{
    $pdo = get_db();
    $baseOpening = $categoryId === null ? get_opening_balance() : 0.0;

    if ($categoryId !== null) {
        $stmt = $pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN type = 'pemasukan' THEN amount ELSE 0 END), 0) AS total_in,
                COALESCE(SUM(CASE WHEN type = 'pengeluaran' THEN amount ELSE 0 END), 0) AS total_out
             FROM transactions
             WHERE transaction_date < :d AND category_id = :cat"
        );
        $stmt->execute([':d' => $date, ':cat' => $categoryId]);
    } else {
        $stmt = $pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN type = 'pemasukan' THEN amount ELSE 0 END), 0) AS total_in,
                COALESCE(SUM(CASE WHEN type = 'pengeluaran' THEN amount ELSE 0 END), 0) AS total_out
             FROM transactions
             WHERE transaction_date < :d"
        );
        $stmt->execute([':d' => $date]);
    }

    $row = $stmt->fetch();
    return $baseOpening + (float) $row['total_in'] - (float) $row['total_out'];
}

function get_total_balance_all(): array
{
    $pdo = get_db();
    $row = $pdo->query(
        "SELECT
            COALESCE(SUM(CASE WHEN type = 'pemasukan' THEN amount ELSE 0 END), 0) AS total_in,
            COALESCE(SUM(CASE WHEN type = 'pengeluaran' THEN amount ELSE 0 END), 0) AS total_out,
            COUNT(*) AS total_count
         FROM transactions"
    )->fetch();

    $opening = get_opening_balance();
    $in = (float) $row['total_in'];
    $out = (float) $row['total_out'];

    return [
        'opening_balance' => $opening,
        'total_in'        => $in,
        'total_out'       => $out,
        'current_balance' => $opening + $in - $out,
        'total_count'     => (int) $row['total_count'],
    ];
}

/* --------------------------------------------------------------------------
 * Perlindungan CSV Formula Injection
 * -------------------------------------------------------------------------- */
function csv_safe(string|int|float|null $value): string
{
    $str = (string) ($value ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

/* --------------------------------------------------------------------------
 * Jejak Audit (activity_logs)
 * -------------------------------------------------------------------------- */
function log_activity(string $action, string $description, ?string $entityType = null, ?int $entityId = null, ?int $overrideUserId = null): void
{
    try {
        $pdo = get_db();
        $userId = $overrideUserId ?? ($_SESSION['user_id'] ?? null);
        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        $stmt = $pdo->prepare(
            'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address, user_agent)
             VALUES (:uid, :action, :etype, :eid, :desc, :ip, :ua)'
        );
        $stmt->execute([
            ':uid'    => $userId,
            ':action' => substr($action, 0, 60),
            ':etype'  => $entityType !== null ? substr($entityType, 0, 60) : null,
            ':eid'    => $entityId,
            ':desc'   => mb_substr($description, 0, 500),
            ':ip'     => $ip,
            ':ua'     => $ua,
        ]);
    } catch (Throwable $e) {
        error_log('[Audit Log Error] ' . $e->getMessage());
    }
}

/* --------------------------------------------------------------------------
 * Paginasi URL Builder
 * -------------------------------------------------------------------------- */
function build_query_url(string $page, array $overrides = []): string
{
    $params = $_GET;
    foreach ($overrides as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    $qs = http_build_query($params);
    return base_url($page . ($qs !== '' ? '?' . $qs : ''));
}

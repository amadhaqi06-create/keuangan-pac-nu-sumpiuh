<?php
declare(strict_types=1);

/**
 * Ekspor Laporan Keuangan / Buku Kas Umum ke CSV (UTF-8 BOM untuk Excel)
 * Dilengkapi proteksi CSV Formula Injection
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/report_data.php';
require_login();

$filter = resolve_report_period($_GET);
$report = build_lpj_report($filter);
$settings = get_settings();

log_activity('EXPORT_CSV', 'Mengekspor laporan CSV periode ' . $filter['label'], 'report', null);

$safeSlug = preg_replace('/[^A-Za-z0-9\-]/', '_', $filter['start_date'] . '_sd_' . $filter['end_date']);
$filename = 'LPJ_Keuangan_PAC_NU_Sumpiuh_' . $safeSlug . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');
if ($out === false) {
    exit('Gagal membuka stream ekspor CSV.');
}

// UTF-8 BOM agar Excel membaca karakter Indonesia dengan benar
fwrite($out, "\xEF\xBB\xBF");

// Header metadata laporan
fputcsv($out, [csv_safe('LAPORAN PERTANGGUNGJAWABAN (LPJ) KEUANGAN')]);
fputcsv($out, [csv_safe($settings['org_name'])]);
fputcsv($out, [csv_safe('Periode'), csv_safe($filter['label'])]);
fputcsv($out, [csv_safe('Rentang Tanggal'), csv_safe($filter['start_date'] . ' s.d. ' . $filter['end_date'])]);
fputcsv($out, [csv_safe('Diekspor Pada'), csv_safe(datetime_indo(date('Y-m-d H:i:s')))]);
fputcsv($out, []);

// Ringkasan saldo
fputcsv($out, ['RINGKASAN SALDO', 'Nominal (Rp)']);
fputcsv($out, ['Saldo Awal Periode', number_format($report['opening_balance'], 2, '.', '')]);
fputcsv($out, ['Total Pemasukan', number_format($report['total_in'], 2, '.', '')]);
fputcsv($out, ['Total Pengeluaran', number_format($report['total_out'], 2, '.', '')]);
fputcsv($out, ['Surplus / Defisit', number_format($report['surplus_defisit'], 2, '.', '')]);
fputcsv($out, ['Saldo Akhir Periode', number_format($report['closing_balance'], 2, '.', '')]);
fputcsv($out, []);

// Header tabel Buku Kas Umum
fputcsv($out, [
    'No',
    'Tanggal',
    'No. Kuitansi',
    'Jenis',
    'Kode Kategori',
    'Kategori',
    'Uraian',
    'Pihak Terkait',
    'Metode Pembayaran',
    'Pemasukan (Rp)',
    'Pengeluaran (Rp)',
    'Saldo Berjalan (Rp)',
    'Catatan',
]);

// Baris saldo awal
fputcsv($out, [
    '',
    $filter['start_date'],
    '',
    '',
    '',
    'Saldo Awal',
    'Saldo Awal Periode',
    '',
    '',
    '0.00',
    '0.00',
    number_format($report['opening_balance'], 2, '.', ''),
    '',
]);

foreach ($report['transactions'] as $i => $t) {
    $inAmt = $t['type'] === 'pemasukan' ? number_format((float) $t['amount'], 2, '.', '') : '0.00';
    $outAmt = $t['type'] === 'pengeluaran' ? number_format((float) $t['amount'], 2, '.', '') : '0.00';

    fputcsv($out, [
        $i + 1,
        csv_safe($t['transaction_date']),
        csv_safe($t['receipt_number']),
        csv_safe($t['type'] === 'pemasukan' ? 'Pemasukan' : 'Pengeluaran'),
        csv_safe($t['category_code']),
        csv_safe($t['category_name']),
        csv_safe($t['title']),
        csv_safe($t['counterparty']),
        csv_safe(label_payment_method($t['payment_method'])),
        $inAmt,
        $outAmt,
        number_format((float) $t['running_balance'], 2, '.', ''),
        csv_safe($t['notes'] ?? ''),
    ]);
}

fputcsv($out, [
    '',
    '',
    '',
    '',
    '',
    '',
    'TOTAL MUTASI & SALDO AKHIR',
    '',
    '',
    number_format($report['total_in'], 2, '.', ''),
    number_format($report['total_out'], 2, '.', ''),
    number_format($report['closing_balance'], 2, '.', ''),
    '',
]);

fclose($out);
exit;

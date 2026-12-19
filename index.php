<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = get_db();

// Filter periode dashboard
$period = (string) ($_GET['period'] ?? 'month');
$allowedPeriods = ['month', 'last_month', 'year', 'all'];
if (!in_array($period, $allowedPeriods, true)) {
    $period = 'month';
}

$today = date('Y-m-d');
switch ($period) {
    case 'last_month':
        $startDate = date('Y-m-01', strtotime('first day of last month'));
        $endDate = date('Y-m-t', strtotime('last day of last month'));
        $periodLabel = bulan_indonesia((int) date('n', strtotime($startDate))) . ' ' . date('Y', strtotime($startDate));
        break;
    case 'year':
        $startDate = date('Y-01-01');
        $endDate = date('Y-12-31');
        $periodLabel = 'Tahun ' . date('Y');
        break;
    case 'all':
        $startDate = null;
        $endDate = null;
        $periodLabel = 'Semua Periode';
        break;
    case 'month':
    default:
        $startDate = date('Y-m-01');
        $endDate = date('Y-m-t');
        $periodLabel = bulan_indonesia((int) date('n')) . ' ' . date('Y');
        break;
}

// 1. Saldo keseluruhan (real-time dari seluruh transaksi + saldo awal)
$balanceAll = get_total_balance_all();

// 2. Ringkasan periode terpilih
if ($startDate !== null && $endDate !== null) {
    $sumStmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN type = 'pemasukan' THEN amount ELSE 0 END), 0) AS total_in,
            COALESCE(SUM(CASE WHEN type = 'pengeluaran' THEN amount ELSE 0 END), 0) AS total_out,
            COUNT(*) AS total_count,
            SUM(CASE WHEN proof_path IS NOT NULL AND proof_path <> '' THEN 1 ELSE 0 END) AS with_proof
         FROM transactions
         WHERE transaction_date BETWEEN :s AND :e"
    );
    $sumStmt->execute([':s' => $startDate, ':e' => $endDate]);
    $periodSummary = $sumStmt->fetch();
} else {
    $periodSummary = $pdo->query(
        "SELECT
            COALESCE(SUM(CASE WHEN type = 'pemasukan' THEN amount ELSE 0 END), 0) AS total_in,
            COALESCE(SUM(CASE WHEN type = 'pengeluaran' THEN amount ELSE 0 END), 0) AS total_out,
            COUNT(*) AS total_count,
            SUM(CASE WHEN proof_path IS NOT NULL AND proof_path <> '' THEN 1 ELSE 0 END) AS with_proof
         FROM transactions"
    )->fetch();
}

$periodIn = (float) $periodSummary['total_in'];
$periodOut = (float) $periodSummary['total_out'];
$periodNet = $periodIn - $periodOut;
$periodCount = (int) $periodSummary['total_count'];
$periodProofCount = (int) ($periodSummary['with_proof'] ?? 0);

// 3. Data Grafik Arus Kas 6 Bulan Terakhir (selalu dari MySQL)
$months = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime("first day of -$i month");
    $ym = date('Y-m', $ts);
    $months[$ym] = [
        'ym'         => $ym,
        'label'      => bulan_pendek((int) date('n', $ts)) . ' ' . date('y', $ts),
        'full_label' => bulan_indonesia((int) date('n', $ts)) . ' ' . date('Y', $ts),
        'income'     => 0.0,
        'expense'    => 0.0,
    ];
}
$firstMonthStart = array_key_first($months) . '-01';
$chartStmt = $pdo->prepare(
    "SELECT
        DATE_FORMAT(transaction_date, '%Y-%m') AS ym,
        type,
        COALESCE(SUM(amount), 0) AS total
     FROM transactions
     WHERE transaction_date >= :start_date
     GROUP BY ym, type
     ORDER BY ym ASC"
);
$chartStmt->execute([':start_date' => $firstMonthStart]);
foreach ($chartStmt->fetchAll() as $row) {
    $ym = (string) $row['ym'];
    if (!isset($months[$ym])) {
        continue;
    }
    if ($row['type'] === 'pemasukan') {
        $months[$ym]['income'] = (float) $row['total'];
    } else {
        $months[$ym]['expense'] = (float) $row['total'];
    }
}
$cashflowSeries = array_values($months);

// 4. Proporsi Pengeluaran & Pemasukan per Kategori (periode aktif)
$donutType = (string) ($_GET['cat_type'] ?? 'pengeluaran');
if (!in_array($donutType, ['pemasukan', 'pengeluaran'], true)) {
    $donutType = 'pengeluaran';
}

if ($startDate !== null && $endDate !== null) {
    $catChartStmt = $pdo->prepare(
        "SELECT c.name, COALESCE(SUM(t.amount), 0) AS total
         FROM transactions t
         INNER JOIN categories c ON c.id = t.category_id
         WHERE t.type = :type AND t.transaction_date BETWEEN :s AND :e
         GROUP BY c.id, c.name
         ORDER BY total DESC
         LIMIT 6"
    );
    $catChartStmt->execute([':type' => $donutType, ':s' => $startDate, ':e' => $endDate]);
} else {
    $catChartStmt = $pdo->prepare(
        "SELECT c.name, COALESCE(SUM(t.amount), 0) AS total
         FROM transactions t
         INNER JOIN categories c ON c.id = t.category_id
         WHERE t.type = :type
         GROUP BY c.id, c.name
         ORDER BY total DESC
         LIMIT 6"
    );
    $catChartStmt->execute([':type' => $donutType]);
}

$palette = ['#0d5c34', '#1b8a51', '#c99a2e', '#1a659e', '#c0392b', '#6c7a72'];
$catBreakdown = [];
$catTotalAll = 0.0;
foreach ($catChartStmt->fetchAll() as $idx => $row) {
    $val = (float) $row['total'];
    $catTotalAll += $val;
    $catBreakdown[] = [
        'label' => $row['name'],
        'value' => $val,
        'color' => $palette[$idx % count($palette)],
    ];
}

// 5. Transaksi Terbaru (8 terakhir)
$recentStmt = $pdo->query(
    "SELECT t.id, t.receipt_number, t.transaction_date, t.type, t.title, t.counterparty, t.payment_method, t.amount, t.proof_path,
            c.name AS category_name
     FROM transactions t
     INNER JOIN categories c ON c.id = t.category_id
     ORDER BY t.transaction_date DESC, t.id DESC
     LIMIT 8"
);
$recentTransactions = $recentStmt->fetchAll();

// 6. Status kelengkapan tanda tangan digital
$signatories = get_signatories();
$hasKetuaSig = !empty($signatories['ketua']['signature_path']);
$hasBendaharaSig = !empty($signatories['bendahara']['signature_path']);

$pageTitle = 'Dashboard Keuangan';
$pageSubtitle = 'Ringkasan kas & aktivitas ' . get_setting('org_name');
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-toolbar">
    <div class="toolbar-group">
        <div class="period-pills" role="group" aria-label="Pilih periode dashboard">
            <a href="<?= e(build_query_url('index.php', ['period' => 'month'])) ?>" class="period-pill <?= $period === 'month' ? 'active' : '' ?>">Bulan Ini</a>
            <a href="<?= e(build_query_url('index.php', ['period' => 'last_month'])) ?>" class="period-pill <?= $period === 'last_month' ? 'active' : '' ?>">Bulan Lalu</a>
            <a href="<?= e(build_query_url('index.php', ['period' => 'year'])) ?>" class="period-pill <?= $period === 'year' ? 'active' : '' ?>">Tahun Ini</a>
            <a href="<?= e(build_query_url('index.php', ['period' => 'all'])) ?>" class="period-pill <?= $period === 'all' ? 'active' : '' ?>">Semua</a>
        </div>
        <span class="badge badge-neutral">Periode: <?= e($periodLabel) ?></span>
    </div>

    <div class="toolbar-group">
        <a href="<?= e(base_url('laporan.php')) ?>" class="btn btn-outline">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
            Laporan LPJ
        </a>
        <?php if (is_bendahara()): ?>
        <a href="<?= e(base_url('transaksi_form.php')) ?>" class="btn btn-primary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Catat Transaksi
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- KPI Cards -->
<section class="grid-kpi">
    <div class="kpi-card kpi-balance">
        <div class="kpi-top">
            <span class="kpi-label">Saldo Kas Saat Ini</span>
            <span class="kpi-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/></svg>
            </span>
        </div>
        <div class="kpi-value"><?= e(format_rupiah($balanceAll['current_balance'])) ?></div>
        <div class="kpi-note">Saldo awal: <?= e(format_rupiah($balanceAll['opening_balance'])) ?> &bull; Seluruh waktu</div>
    </div>

    <div class="kpi-card kpi-income">
        <div class="kpi-top">
            <span class="kpi-label">Pemasukan (<?= e($periodLabel) ?>)</span>
            <span class="kpi-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
            </span>
        </div>
        <div class="kpi-value text-success"><?= e(format_rupiah($periodIn)) ?></div>
        <div class="kpi-note">Total kumulatif: <?= e(format_rupiah($balanceAll['total_in'])) ?></div>
    </div>

    <div class="kpi-card kpi-expense">
        <div class="kpi-top">
            <span class="kpi-label">Pengeluaran (<?= e($periodLabel) ?>)</span>
            <span class="kpi-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 18 13.5 8.5 8.5 13.5 1 6"/><polyline points="17 18 23 18 23 12"/></svg>
            </span>
        </div>
        <div class="kpi-value text-danger"><?= e(format_rupiah($periodOut)) ?></div>
        <div class="kpi-note">Total kumulatif: <?= e(format_rupiah($balanceAll['total_out'])) ?></div>
    </div>

    <div class="kpi-card kpi-count">
        <div class="kpi-top">
            <span class="kpi-label">Surplus / Defisit Periode</span>
            <span class="kpi-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/></svg>
            </span>
        </div>
        <div class="kpi-value <?= $periodNet < 0 ? 'text-danger' : 'text-success' ?>">
            <?= e(format_rupiah($periodNet)) ?>
        </div>
        <div class="kpi-note"><?= $periodCount ?> transaksi &bull; <?= $periodProofCount ?> dengan bukti</div>
    </div>
</section>

<?php if (!$hasKetuaSig || !$hasBendaharaSig): ?>
<div class="alert alert-info">
    <div>
        <strong>Info Tanda Tangan Digital:</strong>
        Status tanda tangan untuk laporan LPJ —
        Ketua: <strong><?= $hasKetuaSig ? 'Sudah tersedia' : 'Belum diunggah' ?></strong>,
        Bendahara: <strong><?= $hasBendaharaSig ? 'Sudah tersedia' : 'Belum diunggah' ?></strong>.
        Atur tanda tangan Anda di menu <a href="<?= e(base_url('profil.php')) ?>" style="font-weight:700;text-decoration:underline;">Profil &amp; Tanda Tangan</a>.
    </div>
    <button type="button" class="alert-close" aria-label="Tutup">&times;</button>
</div>
<?php endif; ?>

<!-- Grafik Arus Kas & Proporsi Kategori -->
<section class="grid-2-1">
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Arus Kas 6 Bulan Terakhir</h2>
                <p class="card-desc">Perbandingan total pemasukan dan pengeluaran berdasarkan data MySQL</p>
            </div>
            <div class="chart-legend" style="margin-top:0;">
                <span class="legend-item"><span class="legend-dot" style="background:#0e7a43;"></span>Pemasukan</span>
                <span class="legend-item"><span class="legend-dot" style="background:#c0392b;"></span>Pengeluaran</span>
            </div>
        </div>
        <div class="card-body">
            <div class="chart-container">
                <canvas id="cashflowCanvas"></canvas>
                <div class="chart-tooltip" id="cashflowTooltip"></div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Proporsi Kategori</h2>
                <p class="card-desc"><?= e($periodLabel) ?></p>
            </div>
            <div class="period-pills">
                <a href="<?= e(build_query_url('index.php', ['cat_type' => 'pengeluaran'])) ?>" class="period-pill <?= $donutType === 'pengeluaran' ? 'active' : '' ?>" style="padding:4px 9px;font-size:11.5px;">Keluar</a>
                <a href="<?= e(build_query_url('index.php', ['cat_type' => 'pemasukan'])) ?>" class="period-pill <?= $donutType === 'pemasukan' ? 'active' : '' ?>" style="padding:4px 9px;font-size:11.5px;">Masuk</a>
            </div>
        </div>
        <div class="card-body">
            <div class="donut-wrap">
                <canvas id="categoryDonutCanvas"></canvas>

                <?php if (empty($catBreakdown)): ?>
                    <div class="text-muted" style="font-size:13px;text-align:center;">
                        Belum ada transaksi <?= e($donutType) ?> pada periode ini.
                    </div>
                <?php else: ?>
                    <div class="cat-breakdown-list">
                        <?php foreach ($catBreakdown as $item): ?>
                            <?php $pct = $catTotalAll > 0 ? ($item['value'] / $catTotalAll) * 100 : 0; ?>
                            <div class="cat-breakdown-item">
                                <span class="cat-breakdown-name">
                                    <span class="legend-dot" style="background:<?= e($item['color']) ?>;"></span>
                                    <span title="<?= e($item['label']) ?>"><?= e($item['label']) ?></span>
                                </span>
                                <span class="nowrap">
                                    <strong><?= e(format_rupiah($item['value'])) ?></strong>
                                    <span class="text-muted">(<?= number_format($pct, 1, ',', '.') ?>%)</span>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Transaksi Terbaru -->
<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Transaksi Terbaru</h2>
            <p class="card-desc">8 catatan kas terakhir yang tersimpan di database</p>
        </div>
        <a href="<?= e(base_url('transaksi.php')) ?>" class="btn btn-outline btn-sm">Lihat Semua Transaksi &rarr;</a>
    </div>

    <?php if (empty($recentTransactions)): ?>
        <div class="empty-state">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/><line x1="8" y1="15" x2="12" y2="15"/></svg>
            <h3>Belum Ada Data Transaksi</h3>
            <p>Database siap digunakan. Semua angka di dashboard dan laporan akan terhitung otomatis begitu transaksi pertama dicatat.</p>
            <?php if (is_bendahara()): ?>
                <a href="<?= e(base_url('transaksi_form.php')) ?>" class="btn btn-primary">+ Catat Transaksi Pertama</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>No. Kuitansi</th>
                        <th>Jenis</th>
                        <th>Kategori</th>
                        <th>Uraian</th>
                        <th>Bukti</th>
                        <th class="text-right">Nominal</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentTransactions as $t): ?>
                    <tr>
                        <td class="nowrap"><?= e(tanggal_indo($t['transaction_date'], true)) ?></td>
                        <td class="font-mono nowrap"><?= e($t['receipt_number']) ?></td>
                        <td>
                            <?php if ($t['type'] === 'pemasukan'): ?>
                                <span class="badge badge-in">&darr; Masuk</span>
                            <?php else: ?>
                                <span class="badge badge-out">&uarr; Keluar</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($t['category_name']) ?></td>
                        <td>
                            <div style="font-weight:600;"><?= e($t['title']) ?></div>
                            <?php if ($t['counterparty'] !== ''): ?>
                                <div class="text-muted" style="font-size:12px;"><?= e($t['counterparty']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if (!empty($t['proof_path'])): ?>
                                <a href="<?= e(base_url('bukti.php?id=' . (int) $t['id'])) ?>" target="_blank" rel="noopener" class="badge badge-info">Ada</a>
                            <?php else: ?>
                                <span class="text-muted" style="font-size:12px;">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right <?= $t['type'] === 'pemasukan' ? 'amount-in' : 'amount-out' ?>">
                            <?= $t['type'] === 'pemasukan' ? '+' : '-' ?><?= e(format_rupiah($t['amount'])) ?>
                        </td>
                        <td class="text-center nowrap">
                            <a href="<?= e(base_url('transaksi_detail.php?id=' . (int) $t['id'])) ?>" class="btn btn-outline btn-xs">Detail</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php
$cashflowJson = json_encode($cashflowSeries, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$donutJson = json_encode($catBreakdown, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$donutTitle = $donutType === 'pemasukan' ? 'Masuk' : 'Keluar';
$extraScripts = '<script src="' . e(base_url('assets/js/charts.js')) . '"></script>'
    . '<script>'
    . 'renderCashflowChart("cashflowCanvas", "cashflowTooltip", ' . $cashflowJson . ');'
    . 'renderDonutChart("categoryDonutCanvas", ' . $donutJson . ', "' . e($donutTitle) . '");'
    . '</script>';
require_once __DIR__ . '/includes/footer.php';
?>

<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/report_data.php';
require_login();

$pdo = get_db();
$filter = resolve_report_period($_GET);
$report = build_lpj_report($filter);

$categories = $pdo->query('SELECT id, code, name, type FROM categories ORDER BY type ASC, name ASC')->fetchAll();

// Tahun tersedia berdasarkan transaksi + tahun sekarang
$minYear = (int) ($pdo->query('SELECT MIN(YEAR(transaction_date)) FROM transactions')->fetchColumn() ?: date('Y'));
$maxYear = max((int) date('Y'), (int) ($pdo->query('SELECT MAX(YEAR(transaction_date)) FROM transactions')->fetchColumn() ?: date('Y')));
$yearStart = min($minYear, (int) date('Y') - 2);
$yearEnd = $maxYear + 1;

$printParams = http_build_query([
    'mode'        => $filter['mode'],
    'year'        => $filter['year'],
    'month'       => $filter['month'],
    'quarter'     => $filter['quarter'],
    'semester'    => $filter['semester'],
    'start_date'  => $filter['start_date'],
    'end_date'    => $filter['end_date'],
    'type'        => $filter['type'],
    'category_id' => $filter['category_id'] ?: '',
    'q'           => $filter['q'],
]);
$printUrl = base_url('laporan_cetak.php?' . $printParams);
$printLandscapeUrl = base_url('laporan_cetak.php?' . $printParams . '&orient=landscape');
$csvUrl = base_url('export_csv.php?' . $printParams);

$signatories = get_signatories();

$pageTitle = 'Laporan Pertanggungjawaban (LPJ)';
$pageSubtitle = 'Periode: ' . $filter['label'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-toolbar">
    <div class="toolbar-group">
        <span class="badge badge-gold">Periode: <?= e($filter['label']) ?></span>
        <?php if ($report['is_filtered_subset']): ?>
            <span class="badge badge-info">Filter Aktif</span>
        <?php endif; ?>
    </div>
    <div class="toolbar-group">
        <a href="<?= e($csvUrl) ?>" class="btn btn-outline btn-sm">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            Ekspor CSV
        </a>
        <a href="<?= e($printLandscapeUrl) ?>" target="_blank" class="btn btn-outline btn-sm">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/></svg>
            Cetak A4 Landscape
        </a>
        <a href="<?= e($printUrl) ?>" target="_blank" class="btn btn-primary btn-sm">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            Cetak Laporan A4
        </a>
    </div>
</div>

<!-- Filter Periode Laporan -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:16px 18px;">
        <form method="get" action="<?= e(base_url('laporan.php')) ?>" id="lpjFilterForm">
            <div class="form-grid-4" style="margin-bottom:12px;">
                <div class="form-group">
                    <label for="lpjMode" class="form-label">Jenis Periode</label>
                    <select id="lpjMode" name="mode" class="form-select">
                        <option value="month" <?= $filter['mode'] === 'month' ? 'selected' : '' ?>>Bulanan</option>
                        <option value="quarter" <?= $filter['mode'] === 'quarter' ? 'selected' : '' ?>>Triwulan</option>
                        <option value="semester" <?= $filter['mode'] === 'semester' ? 'selected' : '' ?>>Semester</option>
                        <option value="year" <?= $filter['mode'] === 'year' ? 'selected' : '' ?>>Tahunan</option>
                        <option value="custom" <?= $filter['mode'] === 'custom' ? 'selected' : '' ?>>Rentang Tanggal Kustom</option>
                    </select>
                </div>

                <div class="form-group" data-period-field="month quarter semester year">
                    <label for="lpjYear" class="form-label">Tahun</label>
                    <select id="lpjYear" name="year" class="form-select">
                        <?php for ($y = $yearEnd; $y >= $yearStart; $y--): ?>
                            <option value="<?= $y ?>" <?= $filter['year'] === $y ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="form-group" data-period-field="month">
                    <label for="lpjMonth" class="form-label">Bulan</label>
                    <select id="lpjMonth" name="month" class="form-select">
                        <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= $m ?>" <?= $filter['month'] === $m ? 'selected' : '' ?>><?= e(bulan_indonesia($m)) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="form-group" data-period-field="quarter">
                    <label for="lpjQuarter" class="form-label">Triwulan</label>
                    <select id="lpjQuarter" name="quarter" class="form-select">
                        <option value="1" <?= $filter['quarter'] === 1 ? 'selected' : '' ?>>Triwulan I (Jan–Mar)</option>
                        <option value="2" <?= $filter['quarter'] === 2 ? 'selected' : '' ?>>Triwulan II (Apr–Jun)</option>
                        <option value="3" <?= $filter['quarter'] === 3 ? 'selected' : '' ?>>Triwulan III (Jul–Sep)</option>
                        <option value="4" <?= $filter['quarter'] === 4 ? 'selected' : '' ?>>Triwulan IV (Okt–Des)</option>
                    </select>
                </div>

                <div class="form-group" data-period-field="semester">
                    <label for="lpjSemester" class="form-label">Semester</label>
                    <select id="lpjSemester" name="semester" class="form-select">
                        <option value="1" <?= $filter['semester'] === 1 ? 'selected' : '' ?>>Semester 1 (Jan–Jun)</option>
                        <option value="2" <?= $filter['semester'] === 2 ? 'selected' : '' ?>>Semester 2 (Jul–Des)</option>
                    </select>
                </div>

                <div class="form-group" data-period-field="custom">
                    <label for="start_date" class="form-label">Dari Tanggal</label>
                    <input type="date" id="start_date" name="start_date" class="form-control" value="<?= e($filter['start_date']) ?>">
                </div>

                <div class="form-group" data-period-field="custom">
                    <label for="end_date" class="form-label">Sampai Tanggal</label>
                    <input type="date" id="end_date" name="end_date" class="form-control" value="<?= e($filter['end_date']) ?>">
                </div>
            </div>

            <div class="form-grid-4" style="align-items:end;">
                <div class="form-group">
                    <label for="repType" class="form-label">Filter Jenis</label>
                    <select id="repType" name="type" class="form-select">
                        <option value="">Semua (Masuk &amp; Keluar)</option>
                        <option value="pemasukan" <?= $filter['type'] === 'pemasukan' ? 'selected' : '' ?>>Hanya Pemasukan</option>
                        <option value="pengeluaran" <?= $filter['type'] === 'pengeluaran' ? 'selected' : '' ?>>Hanya Pengeluaran</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="repCat" class="form-label">Filter Kategori</label>
                    <select id="repCat" name="category_id" class="form-select">
                        <option value="">Semua Kategori</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $filter['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                                [<?= $cat['type'] === 'pemasukan' ? 'IN' : 'OUT' ?>] <?= e($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="repQ" class="form-label">Kata Kunci</label>
                    <input type="text" id="repQ" name="q" class="form-control" value="<?= e($filter['q']) ?>" placeholder="Cari uraian / pihak...">
                </div>
                <div class="toolbar-group" style="justify-content:flex-end;">
                    <a href="<?= e(base_url('laporan.php')) ?>" class="btn btn-outline">Reset</a>
                    <button type="submit" class="btn btn-primary">Tampilkan Laporan</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Ringkasan Saldo Otomatis -->
<section class="grid-kpi">
    <div class="kpi-card">
        <div class="kpi-label">Saldo Awal Periode</div>
        <div class="kpi-value" style="color:#0d5c34;"><?= e(format_rupiah($report['opening_balance'])) ?></div>
        <div class="kpi-note">Per sebelum <?= e(tanggal_indo($filter['start_date'], true)) ?></div>
    </div>
    <div class="kpi-card kpi-income">
        <div class="kpi-label">Total Pemasukan</div>
        <div class="kpi-value text-success"><?= e(format_rupiah($report['total_in'])) ?></div>
        <div class="kpi-note"><?= count($report['recap_in']) ?> kategori aktif</div>
    </div>
    <div class="kpi-card kpi-expense">
        <div class="kpi-label">Total Pengeluaran</div>
        <div class="kpi-value text-danger"><?= e(format_rupiah($report['total_out'])) ?></div>
        <div class="kpi-note"><?= count($report['recap_out']) ?> kategori aktif</div>
    </div>
    <div class="kpi-card kpi-balance">
        <div class="kpi-label">Saldo Akhir Periode</div>
        <div class="kpi-value"><?= e(format_rupiah($report['closing_balance'])) ?></div>
        <div class="kpi-note">Surplus/Defisit: <?= e(format_rupiah($report['surplus_defisit'])) ?></div>
    </div>
</section>

<!-- Rekapitulasi per Kategori -->
<div class="grid-2" style="margin-bottom:18px;">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Rekapitulasi Pemasukan per Kategori</h2>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Kategori</th>
                        <th class="text-center">Jml</th>
                        <th class="text-right">Nominal</th>
                        <th class="text-right">%</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($report['recap_in'])): ?>
                        <tr><td colspan="5" class="text-center text-muted" style="padding:20px;">Tidak ada pemasukan pada periode ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($report['recap_in'] as $item): ?>
                            <?php $pct = $report['total_in'] > 0 ? ($item['total'] / $report['total_in']) * 100 : 0; ?>
                            <tr>
                                <td class="font-mono nowrap"><?= e($item['code']) ?></td>
                                <td><?= e($item['name']) ?></td>
                                <td class="text-center"><?= (int) $item['count'] ?></td>
                                <td class="text-right amount-in"><?= e(format_rupiah($item['total'])) ?></td>
                                <td class="text-right nowrap"><?= number_format($pct, 1, ',', '.') ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3">Total Pemasukan</td>
                        <td class="text-right text-success"><?= e(format_rupiah($report['total_in'])) ?></td>
                        <td class="text-right">100%</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Rekapitulasi Pengeluaran per Kategori</h2>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Kategori</th>
                        <th class="text-center">Jml</th>
                        <th class="text-right">Nominal</th>
                        <th class="text-right">%</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($report['recap_out'])): ?>
                        <tr><td colspan="5" class="text-center text-muted" style="padding:20px;">Tidak ada pengeluaran pada periode ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($report['recap_out'] as $item): ?>
                            <?php $pct = $report['total_out'] > 0 ? ($item['total'] / $report['total_out']) * 100 : 0; ?>
                            <tr>
                                <td class="font-mono nowrap"><?= e($item['code']) ?></td>
                                <td><?= e($item['name']) ?></td>
                                <td class="text-center"><?= (int) $item['count'] ?></td>
                                <td class="text-right amount-out"><?= e(format_rupiah($item['total'])) ?></td>
                                <td class="text-right nowrap"><?= number_format($pct, 1, ',', '.') ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3">Total Pengeluaran</td>
                        <td class="text-right text-danger"><?= e(format_rupiah($report['total_out'])) ?></td>
                        <td class="text-right">100%</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<!-- Rincian Buku Kas Umum (BKU) dengan Saldo Berjalan -->
<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Buku Kas Umum (Rincian Transaksi &amp; Saldo Berjalan)</h2>
            <p class="card-desc"><?= count($report['transactions']) ?> transaksi pada periode <?= e($filter['label']) ?></p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="text-center">No</th>
                    <th>Tanggal</th>
                    <th>No. Kuitansi</th>
                    <th>Kategori</th>
                    <th>Uraian &amp; Pihak</th>
                    <th class="text-right">Pemasukan</th>
                    <th class="text-right">Pengeluaran</th>
                    <th class="text-right">Saldo</th>
                </tr>
            </thead>
            <tbody>
                <tr style="background:#f2f9f5;">
                    <td class="text-center">-</td>
                    <td class="nowrap"><?= e(tanggal_indo($filter['start_date'], true)) ?></td>
                    <td class="font-mono">-</td>
                    <td>Saldo Awal</td>
                    <td class="fw-bold">Saldo Awal Periode</td>
                    <td class="text-right">-</td>
                    <td class="text-right">-</td>
                    <td class="text-right fw-bold nowrap"><?= e(format_rupiah($report['opening_balance'])) ?></td>
                </tr>

                <?php if (empty($report['transactions'])): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted" style="padding:26px;">
                            Tidak ada transaksi pada periode ini.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($report['transactions'] as $idx => $t): ?>
                    <tr>
                        <td class="text-center"><?= $idx + 1 ?></td>
                        <td class="nowrap"><?= e(tanggal_indo($t['transaction_date'], true)) ?></td>
                        <td class="font-mono nowrap">
                            <a href="<?= e(base_url('transaksi_detail.php?id=' . (int) $t['id'])) ?>"><?= e($t['receipt_number']) ?></a>
                        </td>
                        <td><?= e($t['category_name']) ?></td>
                        <td>
                            <div style="font-weight:600;"><?= e($t['title']) ?></div>
                            <?php if ($t['counterparty'] !== ''): ?>
                                <div class="text-muted" style="font-size:12px;"><?= e($t['counterparty']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-right <?= $t['type'] === 'pemasukan' ? 'amount-in' : '' ?>">
                            <?= $t['type'] === 'pemasukan' ? e(format_rupiah($t['amount'])) : '-' ?>
                        </td>
                        <td class="text-right <?= $t['type'] === 'pengeluaran' ? 'amount-out' : '' ?>">
                            <?= $t['type'] === 'pengeluaran' ? e(format_rupiah($t['amount'])) : '-' ?>
                        </td>
                        <td class="text-right fw-bold nowrap"><?= e(format_rupiah($t['running_balance'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5">Total Mutasi &amp; Saldo Akhir Periode</td>
                    <td class="text-right text-success"><?= e(format_rupiah($report['total_in'])) ?></td>
                    <td class="text-right text-danger"><?= e(format_rupiah($report['total_out'])) ?></td>
                    <td class="text-right" style="color:#0d5c34;"><?= e(format_rupiah($report['closing_balance'])) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Pratinjau Pengesahan Tanda Tangan -->
<div class="card" style="margin-top:18px;">
    <div class="card-header">
        <h2 class="card-title">Status Tanda Tangan Pengesahan LPJ</h2>
        <a href="<?= e(base_url('profil.php')) ?>" class="btn btn-outline btn-xs">Atur Tanda Tangan Saya</a>
    </div>
    <div class="card-body">
        <div class="grid-2">
            <div>
                <div class="detail-item-label">Mengetahui — <?= e($signatories['ketua']['title']) ?></div>
                <div style="font-weight:700;margin-bottom:8px;"><?= e($signatories['ketua']['name']) ?></div>
                <div class="sig-preview-frame">
                    <?php if (!empty($signatories['ketua']['signature_path']) && !empty($signatories['ketua']['user_id'])): ?>
                        <img src="<?= e(base_url('signature_file.php?user_id=' . (int) $signatories['ketua']['user_id'])) ?>" alt="Tanda Tangan Ketua">
                    <?php else: ?>
                        <span class="text-muted" style="font-size:13px;">Belum ada tanda tangan digital Ketua</span>
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <div class="detail-item-label">Dibuat oleh — <?= e($signatories['bendahara']['title']) ?></div>
                <div style="font-weight:700;margin-bottom:8px;"><?= e($signatories['bendahara']['name']) ?></div>
                <div class="sig-preview-frame">
                    <?php if (!empty($signatories['bendahara']['signature_path']) && !empty($signatories['bendahara']['user_id'])): ?>
                        <img src="<?= e(base_url('signature_file.php?user_id=' . (int) $signatories['bendahara']['user_id'])) ?>" alt="Tanda Tangan Bendahara">
                    <?php else: ?>
                        <span class="text-muted" style="font-size:13px;">Belum ada tanda tangan digital Bendahara</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
(function () {
  const modeSelect = document.getElementById('lpjMode');
  const fields = document.querySelectorAll('[data-period-field]');
  function syncPeriodFields() {
    const m = modeSelect ? modeSelect.value : 'month';
    fields.forEach((el) => {
      const allowed = (el.getAttribute('data-period-field') || '').split(/\s+/);
      const show = allowed.includes(m);
      el.style.display = show ? '' : 'none';
    });
  }
  if (modeSelect) {
    modeSelect.addEventListener('change', syncPeriodFields);
    syncPeriodFields();
  }
})();
</script>
HTML;
require_once __DIR__ . '/includes/footer.php';
?>

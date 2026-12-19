<?php
declare(strict_types=1);

/**
 * Cetak Laporan LPJ A4 dengan Kop Organisasi & Tanda Tangan Digital Ketua & Bendahara
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/report_data.php';
require_login();

$filter = resolve_report_period($_GET);
$report = build_lpj_report($filter);
$settings = get_settings();
$logoUrl = get_logo_url();
$signatories = get_signatories();

$orient = ($_GET['orient'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';
$printDate = trim((string) ($_GET['print_date'] ?? date('Y-m-d')));
if (!is_valid_date($printDate)) {
    $printDate = date('Y-m-d');
}

log_activity('PRINT_LPJ', 'Mencetak Laporan LPJ periode ' . $filter['label'], 'report', null);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan LPJ — <?= e($filter['label']) ?></title>
    <link rel="stylesheet" href="<?= e(base_url('assets/css/print.css')) ?>">
    <style>
        @page {
            size: A4 <?= $orient ?>;
            margin: 12mm 13mm;
        }
    </style>
</head>
<body>
    <div class="print-toolbar" style="max-width:<?= $orient === 'landscape' ? '297mm' : '210mm' ?>;">
        <div class="print-toolbar-title">
            Pratinjau Cetak A4 (<?= ucfirst($orient) ?>) — <?= e($filter['label']) ?>
        </div>
        <div class="print-toolbar-actions">
            <a href="<?= e(base_url('laporan.php?' . http_build_query($_GET))) ?>" class="pt-btn">&larr; Kembali</a>
            <?php if ($orient === 'portrait'): ?>
                <a href="<?= e(build_query_url('laporan_cetak.php', ['orient' => 'landscape'])) ?>" class="pt-btn">Mode Landscape</a>
            <?php else: ?>
                <a href="<?= e(build_query_url('laporan_cetak.php', ['orient' => 'portrait'])) ?>" class="pt-btn">Mode Portrait</a>
            <?php endif; ?>
            <button type="button" class="pt-btn pt-btn-gold" onclick="window.print()">Cetak / Simpan PDF</button>
        </div>
    </div>

    <div class="paper <?= $orient === 'landscape' ? 'landscape' : '' ?>">
        <!-- Kop Organisasi -->
        <header class="kop-surat">
            <div class="kop-logo">
                <img src="<?= e($logoUrl) ?>" alt="Logo PAC NU Sumpiuh">
            </div>
            <div class="kop-text">
                <p class="kop-line1"><?= e($settings['org_header_line1']) ?></p>
                <p class="kop-line2"><?= e($settings['org_header_line2']) ?></p>
                <?php if ($settings['org_period'] !== ''): ?>
                    <div class="kop-period"><?= e($settings['org_period']) ?></div>
                <?php endif; ?>
                <p class="kop-contact">
                    <?= e($settings['org_address']) ?>
                    <?php if ($settings['org_phone'] !== '' || $settings['org_email'] !== ''): ?>
                        <br>
                        <?php if ($settings['org_phone'] !== ''): ?>Telp: <?= e($settings['org_phone']) ?><?php endif; ?>
                        <?php if ($settings['org_phone'] !== '' && $settings['org_email'] !== ''): ?> &bull; <?php endif; ?>
                        <?php if ($settings['org_email'] !== ''): ?>Email: <?= e($settings['org_email']) ?><?php endif; ?>
                    <?php endif; ?>
                </p>
            </div>
        </header>

        <!-- Judul Laporan -->
        <div class="doc-title">
            <h1>Laporan Pertanggungjawaban (LPJ) Keuangan</h1>
            <p>Periode: <strong><?= e($filter['label']) ?></strong> (<?= e(tanggal_indo($filter['start_date'])) ?> s.d. <?= e(tanggal_indo($filter['end_date'])) ?>)</p>
        </div>

        <!-- Ringkasan Saldo Otomatis -->
        <table class="balance-grid">
            <tr>
                <td>
                    <div class="bal-label">Saldo Awal Periode</div>
                    <div class="bal-value"><?= e(format_rupiah($report['opening_balance'])) ?></div>
                </td>
                <td>
                    <div class="bal-label">Total Pemasukan</div>
                    <div class="bal-value in"><?= e(format_rupiah($report['total_in'])) ?></div>
                </td>
                <td>
                    <div class="bal-label">Total Pengeluaran</div>
                    <div class="bal-value out"><?= e(format_rupiah($report['total_out'])) ?></div>
                </td>
                <td>
                    <div class="bal-label">Saldo Akhir Periode</div>
                    <div class="bal-value"><?= e(format_rupiah($report['closing_balance'])) ?></div>
                </td>
            </tr>
        </table>

        <div class="terbilang-box">
            <strong>Surplus / Defisit Periode:</strong> <?= e(format_rupiah($report['surplus_defisit'])) ?>
            &nbsp;|&nbsp;
            <strong>Terbilang Saldo Akhir:</strong> <em><?= e(terbilang_rupiah($report['closing_balance'])) ?></em>
        </div>

        <!-- Bagian I: Rekapitulasi per Kategori -->
        <div class="section-heading">I. Rekapitulasi Per Kategori</div>
        <div class="two-col-recap">
            <div>
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Pemasukan</th>
                            <th class="center" style="width:36px;">Jml</th>
                            <th class="num">Total (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($report['recap_in'])): ?>
                            <tr><td colspan="3" class="center">Tidak ada data pemasukan</td></tr>
                        <?php else: ?>
                            <?php foreach ($report['recap_in'] as $item): ?>
                                <tr>
                                    <td><?= e($item['name']) ?></td>
                                    <td class="center"><?= (int) $item['count'] ?></td>
                                    <td class="num"><?= e(format_rupiah($item['total'], false)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2">Jumlah Pemasukan</td>
                            <td class="num"><?= e(format_rupiah($report['total_in'], false)) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div>
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Pengeluaran</th>
                            <th class="center" style="width:36px;">Jml</th>
                            <th class="num">Total (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($report['recap_out'])): ?>
                            <tr><td colspan="3" class="center">Tidak ada data pengeluaran</td></tr>
                        <?php else: ?>
                            <?php foreach ($report['recap_out'] as $item): ?>
                                <tr>
                                    <td><?= e($item['name']) ?></td>
                                    <td class="center"><?= (int) $item['count'] ?></td>
                                    <td class="num"><?= e(format_rupiah($item['total'], false)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2">Jumlah Pengeluaran</td>
                            <td class="num"><?= e(format_rupiah($report['total_out'], false)) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Bagian II: Buku Kas Umum -->
        <div class="section-heading">II. Rincian Transaksi (Buku Kas Umum)</div>
        <table class="report-table">
            <thead>
                <tr>
                    <th class="center" style="width:28px;">No</th>
                    <th style="width:68px;">Tanggal</th>
                    <th style="width:105px;">No. Kuitansi</th>
                    <th>Kategori</th>
                    <th>Uraian &amp; Pihak Terkait</th>
                    <th class="num" style="width:82px;">Masuk (Rp)</th>
                    <th class="num" style="width:82px;">Keluar (Rp)</th>
                    <th class="num" style="width:86px;">Saldo (Rp)</th>
                </tr>
            </thead>
            <tbody>
                <tr style="background:#f3f9f5;">
                    <td class="center">-</td>
                    <td><?= e(date('d/m/Y', strtotime($filter['start_date']))) ?></td>
                    <td>-</td>
                    <td>Saldo Awal</td>
                    <td><strong>Saldo Awal Periode</strong></td>
                    <td class="num">-</td>
                    <td class="num">-</td>
                    <td class="num"><strong><?= e(format_rupiah($report['opening_balance'], false)) ?></strong></td>
                </tr>

                <?php if (empty($report['transactions'])): ?>
                    <tr>
                        <td colspan="8" class="center" style="padding:14px;">Belum ada transaksi tercatat pada periode ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($report['transactions'] as $i => $t): ?>
                    <tr>
                        <td class="center"><?= $i + 1 ?></td>
                        <td style="white-space:nowrap;"><?= e(date('d/m/Y', strtotime($t['transaction_date']))) ?></td>
                        <td style="white-space:nowrap;font-family:Consolas,monospace;font-size:7.8pt;"><?= e($t['receipt_number']) ?></td>
                        <td><?= e($t['category_name']) ?></td>
                        <td>
                            <strong><?= e($t['title']) ?></strong>
                            <?php if ($t['counterparty'] !== ''): ?>
                                <br><span style="color:#444;font-size:8pt;"><?= e($t['counterparty']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= $t['type'] === 'pemasukan' ? e(format_rupiah($t['amount'], false)) : '-' ?></td>
                        <td class="num"><?= $t['type'] === 'pengeluaran' ? e(format_rupiah($t['amount'], false)) : '-' ?></td>
                        <td class="num"><?= e(format_rupiah($t['running_balance'], false)) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5">Total Mutasi &amp; Saldo Akhir Periode</td>
                    <td class="num"><?= e(format_rupiah($report['total_in'], false)) ?></td>
                    <td class="num"><?= e(format_rupiah($report['total_out'], false)) ?></td>
                    <td class="num"><?= e(format_rupiah($report['closing_balance'], false)) ?></td>
                </tr>
            </tfoot>
        </table>

        <!-- Bagian Tanda Tangan Digital Ketua dan Bendahara -->
        <div class="sign-section">
            <div class="sign-date">
                <?= e($settings['org_city']) ?>, <?= e(tanggal_indo($printDate)) ?>
            </div>
            <table class="sign-grid">
                <tr>
                    <td>
                        <p class="sign-role">Mengetahui,</p>
                        <p class="sign-title"><?= e($signatories['ketua']['title']) ?> <?= e($settings['org_short_name']) ?></p>
                        <div class="sign-image-box">
                            <?php if (!empty($signatories['ketua']['signature_path']) && !empty($signatories['ketua']['user_id'])): ?>
                                <img src="<?= e(base_url('signature_file.php?user_id=' . (int) $signatories['ketua']['user_id'])) ?>" alt="Tanda Tangan Ketua">
                            <?php endif; ?>
                        </div>
                        <p class="sign-name"><?= e($signatories['ketua']['name']) ?></p>
                        <?php if (!empty($signatories['ketua']['nia'])): ?>
                            <p class="sign-nia">NIA: <?= e($signatories['ketua']['nia']) ?></p>
                        <?php endif; ?>
                    </td>
                    <td>
                        <p class="sign-role">Dibuat oleh,</p>
                        <p class="sign-title"><?= e($signatories['bendahara']['title']) ?> <?= e($settings['org_short_name']) ?></p>
                        <div class="sign-image-box">
                            <?php if (!empty($signatories['bendahara']['signature_path']) && !empty($signatories['bendahara']['user_id'])): ?>
                                <img src="<?= e(base_url('signature_file.php?user_id=' . (int) $signatories['bendahara']['user_id'])) ?>" alt="Tanda Tangan Bendahara">
                            <?php endif; ?>
                        </div>
                        <p class="sign-name"><?= e($signatories['bendahara']['name']) ?></p>
                        <?php if (!empty($signatories['bendahara']['nia'])): ?>
                            <p class="sign-nia">NIA: <?= e($signatories['bendahara']['nia']) ?></p>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>
        </div>

        <div class="doc-meta-foot">
            <span><?= e($settings['org_name']) ?> &mdash; <?= e(APP_NAME) ?></span>
            <span>Dicetak pada: <?= e(datetime_indo(date('Y-m-d H:i:s'))) ?> oleh <?= e(current_user()['full_name'] ?? '') ?></span>
        </div>
    </div>
</body>
</html>

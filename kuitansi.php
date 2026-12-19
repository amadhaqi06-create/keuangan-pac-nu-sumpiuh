<?php
declare(strict_types=1);

/**
 * Halaman Cetak Kuitansi Satuan dengan Kop Organisasi, Terbilang Otomatis,
 * dan Tanda Tangan Digital Ketua & Bendahara
 */

require_once __DIR__ . '/includes/auth.php';
require_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    http_response_code(400);
    exit('ID transaksi tidak valid.');
}

$pdo = get_db();
$stmt = $pdo->prepare(
    'SELECT t.*, c.name AS category_name, c.code AS category_code
     FROM transactions t
     INNER JOIN categories c ON c.id = t.category_id
     WHERE t.id = :id
     LIMIT 1'
);
$stmt->execute([':id' => $id]);
$tx = $stmt->fetch();

if (!$tx) {
    http_response_code(404);
    exit('Transaksi tidak ditemukan.');
}

$settings = get_settings();
$logoUrl = get_logo_url();
$signatories = get_signatories();
$isIn = $tx['type'] === 'pemasukan';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kuitansi <?= e($tx['receipt_number']) ?></title>
    <link rel="stylesheet" href="<?= e(base_url('assets/css/print.css')) ?>">
    <style>@page { size: A4 portrait; margin: 12mm; }</style>
</head>
<body>
    <div class="print-toolbar">
        <div class="print-toolbar-title">Kuitansi: <?= e($tx['receipt_number']) ?></div>
        <div class="print-toolbar-actions">
            <a href="<?= e(base_url('transaksi_detail.php?id=' . (int) $tx['id'])) ?>" class="pt-btn">&larr; Kembali</a>
            <button type="button" class="pt-btn pt-btn-gold" onclick="window.print()">Cetak Kuitansi</button>
        </div>
    </div>

    <div class="paper kuitansi-paper">
        <header class="kop-surat">
            <div class="kop-logo">
                <img src="<?= e($logoUrl) ?>" alt="Logo">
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

        <div class="kuitansi-meta">
            <div>
                <div style="font-size:13.5pt;font-weight:700;text-transform:uppercase;">
                    <?= $isIn ? 'KUITANSI BUKTI PENERIMAAN KAS' : 'KUITANSI BUKTI PENGELUARAN KAS' ?>
                </div>
                <div style="font-family:Consolas,monospace;font-size:10.5pt;margin-top:2px;">
                    Nomor: <strong><?= e($tx['receipt_number']) ?></strong>
                </div>
            </div>
            <span class="kuitansi-badge <?= $isIn ? '' : 'out' ?>">
                <?= $isIn ? 'KAS MASUK' : 'KAS KELUAR' ?>
            </span>
        </div>

        <table class="kuitansi-table">
            <tr>
                <td class="label"><?= $isIn ? 'Sudah Terima Dari' : 'Dibayarkan Kepada' ?></td>
                <td class="sep">:</td>
                <td><strong><?= e($tx['counterparty'] !== '' ? $tx['counterparty'] : '-') ?></strong></td>
            </tr>
            <tr>
                <td class="label">Uang Sejumlah</td>
                <td class="sep">:</td>
                <td style="background:#f4f9f6;padding:6px 10px;border:1px solid #b6ccbe;font-style:italic;font-weight:700;">
                    <?= e(terbilang_rupiah($tx['amount'])) ?>
                </td>
            </tr>
            <tr>
                <td class="label">Untuk Pembayaran / Keperluan</td>
                <td class="sep">:</td>
                <td>
                    <strong><?= e($tx['title']) ?></strong>
                    <?php if (!empty($tx['notes'])): ?>
                        <div style="font-size:9.5pt;color:#333;margin-top:2px;"><?= e($tx['notes']) ?></div>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td class="label">Kategori Akun</td>
                <td class="sep">:</td>
                <td><?= e($tx['category_code'] . ' — ' . $tx['category_name']) ?></td>
            </tr>
            <tr>
                <td class="label">Metode Pembayaran</td>
                <td class="sep">:</td>
                <td><?= e(label_payment_method($tx['payment_method'])) ?></td>
            </tr>
            <tr>
                <td class="label">Tanggal Transaksi</td>
                <td class="sep">:</td>
                <td><?= e(tanggal_indo($tx['transaction_date'])) ?></td>
            </tr>
        </table>

        <div style="margin:6px 0 12px;">
            <div class="kuitansi-amount-box <?= $isIn ? '' : 'out' ?>">
                <span><?= e(format_rupiah($tx['amount'])) ?></span>
            </div>
        </div>

        <div class="sign-section" style="margin-top:16px;">
            <div class="sign-date">
                <?= e($settings['org_city']) ?>, <?= e(tanggal_indo($tx['transaction_date'])) ?>
            </div>
            <table class="sign-grid">
                <tr>
                    <td>
                        <p class="sign-role">Mengetahui,</p>
                        <p class="sign-title"><?= e($signatories['ketua']['title']) ?> <?= e($settings['org_short_name']) ?></p>
                        <div class="sign-image-box">
                            <?php if (!empty($signatories['ketua']['signature_path']) && !empty($signatories['ketua']['user_id'])): ?>
                                <img src="<?= e(base_url('signature_file.php?user_id=' . (int) $signatories['ketua']['user_id'])) ?>" alt="TTD Ketua">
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
                                <img src="<?= e(base_url('signature_file.php?user_id=' . (int) $signatories['bendahara']['user_id'])) ?>" alt="TTD Bendahara">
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
            <span>Dicetak melalui <?= e(APP_NAME) ?></span>
            <span>Waktu cetak: <?= e(datetime_indo(date('Y-m-d H:i:s'))) ?></span>
        </div>
    </div>
</body>
</html>

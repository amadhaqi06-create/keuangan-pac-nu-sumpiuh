<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    set_flash('error', 'ID transaksi tidak valid.');
    redirect('transaksi.php');
}

$pdo = get_db();
$stmt = $pdo->prepare(
    "SELECT t.*, c.name AS category_name, c.code AS category_code,
            u1.full_name AS created_by_name, u2.full_name AS updated_by_name
     FROM transactions t
     INNER JOIN categories c ON c.id = t.category_id
     LEFT JOIN users u1 ON u1.id = t.created_by
     LEFT JOIN users u2 ON u2.id = t.updated_by
     WHERE t.id = :id
     LIMIT 1"
);
$stmt->execute([':id' => $id]);
$tx = $stmt->fetch();

if (!$tx) {
    set_flash('error', 'Data transaksi tidak ditemukan.');
    redirect('transaksi.php');
}

$isPdf = ($tx['proof_mime'] ?? '') === 'application/pdf'
    || strtolower(pathinfo((string) ($tx['proof_path'] ?? ''), PATHINFO_EXTENSION)) === 'pdf';

$pageTitle = 'Detail Transaksi';
$pageSubtitle = $tx['receipt_number'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-toolbar">
    <a href="<?= e(base_url('transaksi.php')) ?>" class="btn btn-outline btn-sm">&larr; Kembali ke Daftar</a>
    <div class="toolbar-group">
        <a href="<?= e(base_url('kuitansi.php?id=' . (int) $tx['id'])) ?>" target="_blank" class="btn btn-gold btn-sm">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            Cetak Kuitansi
        </a>
        <?php if (is_bendahara()): ?>
            <a href="<?= e(base_url('transaksi_form.php?id=' . (int) $tx['id'])) ?>" class="btn btn-outline btn-sm">Edit</a>
            <button
                type="button"
                class="btn btn-danger-outline btn-sm"
                data-confirm-delete
                data-action="<?= e(base_url('transaksi.php')) ?>"
                data-id="<?= (int) $tx['id'] ?>"
                data-form-action="delete"
                data-message="Hapus transaksi <?= e($tx['receipt_number']) ?> (<?= e($tx['title']) ?>)?"
            >Hapus</button>
        <?php endif; ?>
    </div>
</div>

<div class="grid-2-1">
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Rincian Transaksi</h2>
                <p class="card-desc font-mono"><?= e($tx['receipt_number']) ?></p>
            </div>
            <?php if ($tx['type'] === 'pemasukan'): ?>
                <span class="badge badge-in" style="font-size:12.5px;padding:5px 12px;">&darr; Pemasukan</span>
            <?php else: ?>
                <span class="badge badge-out" style="font-size:12.5px;padding:5px 12px;">&uarr; Pengeluaran</span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div style="padding:14px 16px;border-radius:10px;background:<?= $tx['type'] === 'pemasukan' ? '#e6f5ec' : '#fdecea' ?>;margin-bottom:18px;">
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;color:<?= $tx['type'] === 'pemasukan' ? '#0e7a43' : '#c0392b' ?>;">Nominal Transaksi</div>
                <div style="font-size:26px;font-weight:800;color:<?= $tx['type'] === 'pemasukan' ? '#0b5c32' : '#92261b' ?>;margin-top:2px;">
                    <?= e(format_rupiah($tx['amount'])) ?>
                </div>
                <div style="font-size:13px;font-style:italic;color:#384d41;margin-top:3px;">
                    Terbilang: <?= e(terbilang_rupiah($tx['amount'])) ?>
                </div>
            </div>

            <div class="detail-grid">
                <div>
                    <div class="detail-item-label">Tanggal Transaksi</div>
                    <div class="detail-item-val"><?= e(tanggal_indo($tx['transaction_date'])) ?></div>
                </div>
                <div>
                    <div class="detail-item-label">Kategori</div>
                    <div class="detail-item-val"><?= e($tx['category_code'] . ' — ' . $tx['category_name']) ?></div>
                </div>
                <div class="col-span-2" style="grid-column: span 2;">
                    <div class="detail-item-label">Uraian / Keperluan</div>
                    <div class="detail-item-val"><?= e($tx['title']) ?></div>
                </div>
                <div>
                    <div class="detail-item-label"><?= $tx['type'] === 'pemasukan' ? 'Diterima Dari' : 'Dibayarkan Kepada' ?></div>
                    <div class="detail-item-val"><?= e($tx['counterparty'] !== '' ? $tx['counterparty'] : '-') ?></div>
                </div>
                <div>
                    <div class="detail-item-label">Metode Pembayaran</div>
                    <div class="detail-item-val"><?= e(label_payment_method($tx['payment_method'])) ?></div>
                </div>
                <div class="col-span-2" style="grid-column: span 2;">
                    <div class="detail-item-label">Catatan / Keterangan</div>
                    <div class="detail-item-val" style="font-weight:400;white-space:pre-line;"><?= e($tx['notes'] ?: '-') ?></div>
                </div>
                <div>
                    <div class="detail-item-label">Dicatat Oleh</div>
                    <div class="detail-item-val" style="font-size:13px;font-weight:600;"><?= e($tx['created_by_name'] ?: '-') ?></div>
                    <div class="text-muted" style="font-size:12px;"><?= e(datetime_indo($tx['created_at'])) ?></div>
                </div>
                <div>
                    <div class="detail-item-label">Terakhir Diperbarui</div>
                    <div class="detail-item-val" style="font-size:13px;font-weight:600;"><?= e($tx['updated_by_name'] ?: '-') ?></div>
                    <div class="text-muted" style="font-size:12px;"><?= e(datetime_indo($tx['updated_at'])) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Bukti Transaksi</h2>
            <?php if (!empty($tx['proof_path'])): ?>
                <a href="<?= e(base_url('bukti.php?id=' . (int) $tx['id'] . '&download=1')) ?>" class="btn btn-outline btn-xs">Unduh</a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <?php if (empty($tx['proof_path'])): ?>
                <div class="empty-state" style="padding:28px 12px;">
                    <p style="margin:0;">Tidak ada file bukti yang dilampirkan pada transaksi ini.</p>
                </div>
            <?php else: ?>
                <div class="proof-viewer">
                    <?php if ($isPdf): ?>
                        <iframe src="<?= e(base_url('bukti.php?id=' . (int) $tx['id'])) ?>" title="Bukti PDF"></iframe>
                    <?php else: ?>
                        <a href="<?= e(base_url('bukti.php?id=' . (int) $tx['id'])) ?>" target="_blank" rel="noopener">
                            <img src="<?= e(base_url('bukti.php?id=' . (int) $tx['id'])) ?>" alt="Bukti Transaksi">
                        </a>
                    <?php endif; ?>
                </div>
                <div class="text-muted" style="font-size:12px;margin-top:8px;word-break:break-all;">
                    File: <?= e($tx['proof_original_name'] ?: $tx['proof_path']) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

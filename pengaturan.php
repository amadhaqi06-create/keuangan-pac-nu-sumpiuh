<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/upload.php';
require_role('bendahara');

$settings = get_settings(true);
$errors = [];

if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'reset_logo') {
        $oldLogo = $settings['org_logo_path'] ?? '';
        update_setting('org_logo_path', '');
        if ($oldLogo !== '') {
            delete_logo_file($oldLogo);
        }
        log_activity('RESET_LOGO', 'Mengembalikan logo organisasi ke logo default.', 'settings', null);
        set_flash('success', 'Logo organisasi dikembalikan ke logo default.');
        redirect('pengaturan.php');
    }

    $fields = [
        'org_name'             => trim((string) ($_POST['org_name'] ?? '')),
        'org_short_name'       => trim((string) ($_POST['org_short_name'] ?? '')),
        'org_header_line1'     => trim((string) ($_POST['org_header_line1'] ?? '')),
        'org_header_line2'     => trim((string) ($_POST['org_header_line2'] ?? '')),
        'org_address'          => trim((string) ($_POST['org_address'] ?? '')),
        'org_email'            => trim((string) ($_POST['org_email'] ?? '')),
        'org_phone'            => trim((string) ($_POST['org_phone'] ?? '')),
        'org_city'             => trim((string) ($_POST['org_city'] ?? '')),
        'org_period'           => trim((string) ($_POST['org_period'] ?? '')),
        'opening_balance_date' => trim((string) ($_POST['opening_balance_date'] ?? '')),
        'receipt_prefix_in'    => strtoupper(trim((string) ($_POST['receipt_prefix_in'] ?? 'KM/NU-SMP'))),
        'receipt_prefix_out'   => strtoupper(trim((string) ($_POST['receipt_prefix_out'] ?? 'KK/NU-SMP'))),
        'chairman_name'        => trim((string) ($_POST['chairman_name'] ?? '')),
        'chairman_title'       => trim((string) ($_POST['chairman_title'] ?? 'Ketua')),
        'treasurer_name'       => trim((string) ($_POST['treasurer_name'] ?? '')),
        'treasurer_title'      => trim((string) ($_POST['treasurer_title'] ?? 'Bendahara')),
    ];

    $openingRaw = trim((string) ($_POST['opening_balance'] ?? '0'));
    $openingVal = parse_amount($openingRaw === '' ? '0' : $openingRaw);

    if ($fields['org_name'] === '') {
        $errors[] = 'Nama organisasi wajib diisi.';
    }
    if ($fields['org_email'] !== '' && !filter_var($fields['org_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email organisasi tidak valid.';
    }
    if ($fields['opening_balance_date'] !== '' && !is_valid_date($fields['opening_balance_date'])) {
        $errors[] = 'Tanggal saldo awal tidak valid.';
    }
    if ($openingVal < 0) {
        $errors[] = 'Saldo awal kas tidak boleh bernilai negatif.';
    }
    if (!preg_match('/^[A-Z0-9\/\-]{2,25}$/', $fields['receipt_prefix_in'])) {
        $errors[] = 'Prefix kuitansi pemasukan hanya boleh huruf besar, angka, garis miring, dan tanda hubung.';
    }
    if (!preg_match('/^[A-Z0-9\/\-]{2,25}$/', $fields['receipt_prefix_out'])) {
        $errors[] = 'Prefix kuitansi pengeluaran hanya boleh huruf besar, angka, garis miring, dan tanda hubung.';
    }

    $logoUpload = ['ok' => true, 'skipped' => true];
    if (empty($errors) && isset($_FILES['org_logo'])) {
        $logoUpload = handle_logo_upload($_FILES['org_logo']);
        if (!$logoUpload['ok']) {
            $errors[] = $logoUpload['error'];
        }
    }

    if (empty($errors)) {
        $fields['opening_balance'] = number_format($openingVal, 2, '.', '');
        foreach ($fields as $key => $val) {
            update_setting($key, $val);
        }

        if (empty($logoUpload['skipped']) && !empty($logoUpload['filename'])) {
            $oldLogo = $settings['org_logo_path'] ?? '';
            update_setting('org_logo_path', $logoUpload['filename']);
            if ($oldLogo !== '') {
                delete_logo_file($oldLogo);
            }
        }

        log_activity('UPDATE_SETTINGS', 'Memperbarui pengaturan organisasi, kop surat, dan saldo awal.', 'settings', null);
        set_flash('success', 'Pengaturan organisasi & kop surat berhasil disimpan.');
        redirect('pengaturan.php');
    }
}

$logoUrl = get_logo_url();
$pageTitle = 'Kop Surat & Pengaturan';
$pageSubtitle = 'Konfigurasi profil organisasi, saldo awal kas, prefix kuitansi, dan penandatangan';
require_once __DIR__ . '/includes/header.php';
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
        <div>
            <ul style="margin:0;padding-left:18px;">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="<?= e(base_url('pengaturan.php')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Identitas &amp; Kop Surat Organisasi</h2>
        </div>
        <div class="card-body">
            <div class="form-grid">
                <div class="form-group">
                    <label for="org_name" class="form-label">Nama Lengkap Organisasi <span class="req">*</span></label>
                    <input type="text" id="org_name" name="org_name" class="form-control" value="<?= e($settings['org_name']) ?>" required>
                </div>
                <div class="form-group">
                    <label for="org_short_name" class="form-label">Nama Singkat</label>
                    <input type="text" id="org_short_name" name="org_short_name" class="form-control" value="<?= e($settings['org_short_name']) ?>">
                </div>
                <div class="form-group">
                    <label for="org_header_line1" class="form-label">Baris 1 Kop Surat</label>
                    <input type="text" id="org_header_line1" name="org_header_line1" class="form-control" value="<?= e($settings['org_header_line1']) ?>">
                </div>
                <div class="form-group">
                    <label for="org_header_line2" class="form-label">Baris 2 Kop Surat</label>
                    <input type="text" id="org_header_line2" name="org_header_line2" class="form-control" value="<?= e($settings['org_header_line2']) ?>">
                </div>
                <div class="form-group col-span-2">
                    <label for="org_address" class="form-label">Alamat Sekretariat</label>
                    <input type="text" id="org_address" name="org_address" class="form-control" value="<?= e($settings['org_address']) ?>">
                </div>
                <div class="form-group">
                    <label for="org_email" class="form-label">Email Organisasi</label>
                    <input type="email" id="org_email" name="org_email" class="form-control" value="<?= e($settings['org_email']) ?>">
                </div>
                <div class="form-group">
                    <label for="org_phone" class="form-label">Telepon / WhatsApp</label>
                    <input type="text" id="org_phone" name="org_phone" class="form-control" value="<?= e($settings['org_phone']) ?>">
                </div>
                <div class="form-group">
                    <label for="org_city" class="form-label">Kota Pengesahan Laporan</label>
                    <input type="text" id="org_city" name="org_city" class="form-control" value="<?= e($settings['org_city']) ?>" placeholder="Sumpiuh">
                </div>
                <div class="form-group">
                    <label for="org_period" class="form-label">Masa Khidmat</label>
                    <input type="text" id="org_period" name="org_period" class="form-control" value="<?= e($settings['org_period']) ?>" placeholder="Masa Khidmat 2024–2029">
                </div>

                <div class="form-group col-span-2">
                    <label for="org_logo" class="form-label">Logo Organisasi</label>
                    <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                        <img src="<?= e($logoUrl) ?>" alt="Logo" style="width:68px;height:68px;border-radius:50%;object-fit:contain;border:1px solid #dce5df;padding:4px;background:#fff;">
                        <div style="flex:1;min-width:220px;">
                            <input type="file" id="org_logo" name="org_logo" class="form-control" accept=".png,.jpg,.jpeg,.webp">
                            <span class="form-hint">Format PNG, JPG, atau WEBP (maks. 2 MB). Jika tidak diunggah, sistem memakai logo vektor default.</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Saldo Awal Kas &amp; Format Nomor Kuitansi</h2>
        </div>
        <div class="card-body">
            <div class="form-grid">
                <div class="form-group">
                    <label for="opening_balance" class="form-label">Saldo Awal Kas (Sebelum Sistem Digunakan)</label>
                    <div class="input-group">
                        <span class="input-prefix">Rp</span>
                        <input type="text" id="opening_balance" name="opening_balance" class="form-control" inputmode="numeric" data-rupiah-input value="<?= e(format_rupiah($settings['opening_balance'], false)) ?>">
                    </div>
                    <span class="form-hint">Nilai ini otomatis ditambahkan ke perhitungan Saldo Kas Dashboard &amp; LPJ.</span>
                </div>
                <div class="form-group">
                    <label for="opening_balance_date" class="form-label">Tanggal Mulai Pembukuan</label>
                    <input type="date" id="opening_balance_date" name="opening_balance_date" class="form-control" value="<?= e($settings['opening_balance_date']) ?>">
                </div>
                <div class="form-group">
                    <label for="receipt_prefix_in" class="form-label">Prefix Kuitansi Kas Masuk</label>
                    <input type="text" id="receipt_prefix_in" name="receipt_prefix_in" class="form-control font-mono" value="<?= e($settings['receipt_prefix_in']) ?>" style="text-transform:uppercase;">
                    <span class="form-hint">Contoh hasil: <span class="font-mono"><?= e($settings['receipt_prefix_in']) ?>/<?= date('Y/m') ?>/0001</span></span>
                </div>
                <div class="form-group">
                    <label for="receipt_prefix_out" class="form-label">Prefix Kuitansi Kas Keluar</label>
                    <input type="text" id="receipt_prefix_out" name="receipt_prefix_out" class="form-control font-mono" value="<?= e($settings['receipt_prefix_out']) ?>" style="text-transform:uppercase;">
                    <span class="form-hint">Contoh hasil: <span class="font-mono"><?= e($settings['receipt_prefix_out']) ?>/<?= date('Y/m') ?>/0001</span></span>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Pejabat Penandatangan Laporan LPJ &amp; Kuitansi</h2>
        </div>
        <div class="card-body">
            <div class="form-grid">
                <div class="form-group">
                    <label for="chairman_name" class="form-label">Nama Ketua (di Laporan Cetak)</label>
                    <input type="text" id="chairman_name" name="chairman_name" class="form-control" value="<?= e($settings['chairman_name']) ?>">
                </div>
                <div class="form-group">
                    <label for="chairman_title" class="form-label">Sebutan Jabatan Ketua</label>
                    <input type="text" id="chairman_title" name="chairman_title" class="form-control" value="<?= e($settings['chairman_title']) ?>">
                </div>
                <div class="form-group">
                    <label for="treasurer_name" class="form-label">Nama Bendahara (di Laporan Cetak)</label>
                    <input type="text" id="treasurer_name" name="treasurer_name" class="form-control" value="<?= e($settings['treasurer_name']) ?>">
                </div>
                <div class="form-group">
                    <label for="treasurer_title" class="form-label">Sebutan Jabatan Bendahara</label>
                    <input type="text" id="treasurer_title" name="treasurer_title" class="form-control" value="<?= e($settings['treasurer_title']) ?>">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Simpan Semua Pengaturan</button>
            </div>
        </div>
    </div>
</form>

<?php if (!empty($settings['org_logo_path'])): ?>
<div class="card" style="margin-top:14px;">
    <div class="card-body" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <span style="font-size:13.5px;color:#586e61;">Ingin kembali menggunakan logo vektor default PAC NU Sumpiuh?</span>
        <form method="post" action="<?= e(base_url('pengaturan.php')) ?>" style="margin:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset_logo">
            <button type="submit" class="btn btn-outline btn-sm">Reset ke Logo Default</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

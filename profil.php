<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/upload.php';
require_login();

$pdo = get_db();
$user = current_user();
$userId = (int) $user['id'];
$errors = [];

if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $position = trim((string) ($_POST['position_title'] ?? ''));
        $nia = trim((string) ($_POST['nia_number'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));

        if ($fullName === '' || mb_strlen($fullName) > 120) {
            $errors[] = 'Nama lengkap wajib diisi (maksimal 120 karakter).';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare(
                'UPDATE users SET full_name = :fn, position_title = :pos, nia_number = :nia, email = :em, phone = :ph WHERE id = :id'
            );
            $stmt->execute([
                ':fn'  => $fullName,
                ':pos' => $position,
                ':nia' => $nia,
                ':em'  => $email,
                ':ph'  => $phone,
                ':id'  => $userId,
            ]);
            $_SESSION['user_name'] = $fullName;
            log_activity('UPDATE_PROFIL', 'Memperbarui data profil pribadi.', 'user', $userId);
            set_flash('success', 'Profil berhasil diperbarui.');
            redirect('profil.php');
        }
    } elseif ($action === 'change_password') {
        $currentPass = (string) ($_POST['current_password'] ?? '');
        $newPass = (string) ($_POST['new_password'] ?? '');
        $confirmPass = (string) ($_POST['confirm_password'] ?? '');

        $pwStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $pwStmt->execute([':id' => $userId]);
        $currentHash = (string) $pwStmt->fetchColumn();

        if (!password_verify($currentPass, $currentHash)) {
            $errors[] = 'Password saat ini tidak sesuai.';
        }
        if (strlen($newPass) < 8) {
            $errors[] = 'Password baru minimal 8 karakter.';
        }
        if ($newPass !== $confirmPass) {
            $errors[] = 'Konfirmasi password baru tidak cocok.';
        }

        if (empty($errors)) {
            $newHash = password_hash($newPass, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')->execute([':h' => $newHash, ':id' => $userId]);
            session_regenerate_id(true);
            log_activity('CHANGE_PASSWORD', 'Mengganti password akun pribadi.', 'user', $userId);
            set_flash('success', 'Password berhasil diganti.');
            redirect('profil.php');
        }
    } elseif ($action === 'save_signature_canvas') {
        $dataUrl = (string) ($_POST['signature_data'] ?? '');
        $res = save_signature_canvas($dataUrl, $userId);
        if (!$res['ok']) {
            $errors[] = $res['error'];
        } else {
            $oldSig = $user['signature_path'] ?? null;
            $pdo->prepare('UPDATE users SET signature_path = :p WHERE id = :id')
                ->execute([':p' => $res['filename'], ':id' => $userId]);
            if ($oldSig) {
                delete_signature_file($oldSig);
            }
            log_activity('UPDATE_SIGNATURE', 'Menyimpan tanda tangan digital (canvas).', 'user', $userId);
            set_flash('success', 'Tanda tangan digital berhasil disimpan dan akan otomatis tampil pada Laporan LPJ & Kuitansi.');
            redirect('profil.php');
        }
    } elseif ($action === 'upload_signature') {
        $res = handle_signature_upload($_FILES['signature_file'] ?? [], $userId);
        if (!$res['ok']) {
            $errors[] = $res['error'];
        } elseif (!empty($res['skipped'])) {
            $errors[] = 'Silakan pilih file gambar tanda tangan terlebih dahulu.';
        } else {
            $oldSig = $user['signature_path'] ?? null;
            $pdo->prepare('UPDATE users SET signature_path = :p WHERE id = :id')
                ->execute([':p' => $res['filename'], ':id' => $userId]);
            if ($oldSig) {
                delete_signature_file($oldSig);
            }
            log_activity('UPDATE_SIGNATURE', 'Mengunggah file tanda tangan digital.', 'user', $userId);
            set_flash('success', 'File tanda tangan digital berhasil diunggah.');
            redirect('profil.php');
        }
    } elseif ($action === 'delete_signature') {
        $oldSig = $user['signature_path'] ?? null;
        if ($oldSig) {
            $pdo->prepare('UPDATE users SET signature_path = NULL WHERE id = :id')->execute([':id' => $userId]);
            delete_signature_file($oldSig);
            log_activity('DELETE_SIGNATURE', 'Menghapus tanda tangan digital pribadi.', 'user', $userId);
            set_flash('success', 'Tanda tangan digital berhasil dihapus.');
        }
        redirect('profil.php');
    }

    // Refresh data user jika ada error
    $ref = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $ref->execute([':id' => $userId]);
    $user = $ref->fetch() ?: $user;
}

$pageTitle = 'Profil & Tanda Tangan Digital';
$pageSubtitle = 'Kelola identitas akun, password, dan tanda tangan pengesahan laporan';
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

<div class="grid-2" style="align-items:start;">
    <!-- Kolom Kiri: Profil & Ganti Password -->
    <div>
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Data Profil Pengguna</h2>
                    <p class="card-desc">Username: <strong class="font-mono"><?= e($user['username']) ?></strong> &bull; Peran: <strong><?= e(label_role($user['role'])) ?></strong></p>
                </div>
            </div>
            <div class="card-body">
                <form method="post" action="<?= e(base_url('profil.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_profile">

                    <div class="form-group" style="margin-bottom:13px;">
                        <label for="full_name" class="form-label">Nama Lengkap <span class="req">*</span></label>
                        <input type="text" id="full_name" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required maxlength="120">
                    </div>

                    <div class="form-grid" style="margin-bottom:13px;">
                        <div class="form-group">
                            <label for="position_title" class="form-label">Jabatan</label>
                            <input type="text" id="position_title" name="position_title" class="form-control" value="<?= e($user['position_title']) ?>" maxlength="120">
                        </div>
                        <div class="form-group">
                            <label for="nia_number" class="form-label">No. NIA / KartaNU</label>
                            <input type="text" id="nia_number" name="nia_number" class="form-control" value="<?= e($user['nia_number'] ?? '') ?>" maxlength="60">
                        </div>
                    </div>

                    <div class="form-grid" style="margin-bottom:16px;">
                        <div class="form-group">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" id="email" name="email" class="form-control" value="<?= e($user['email'] ?? '') ?>" maxlength="120">
                        </div>
                        <div class="form-group">
                            <label for="phone" class="form-label">No. Telepon / WA</label>
                            <input type="text" id="phone" name="phone" class="form-control" value="<?= e($user['phone'] ?? '') ?>" maxlength="30">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">Simpan Profil</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Ubah Password</h2>
            </div>
            <div class="card-body">
                <form method="post" action="<?= e(base_url('profil.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">

                    <div class="form-group" style="margin-bottom:13px;">
                        <label for="current_password" class="form-label">Password Saat Ini <span class="req">*</span></label>
                        <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password">
                    </div>
                    <div class="form-group" style="margin-bottom:13px;">
                        <label for="new_password" class="form-label">Password Baru <span class="req">*</span></label>
                        <input type="password" id="new_password" name="new_password" class="form-control" required minlength="8" autocomplete="new-password">
                        <span class="form-hint">Minimal 8 karakter, disarankan kombinasi huruf, angka, dan simbol.</span>
                    </div>
                    <div class="form-group" style="margin-bottom:16px;">
                        <label for="confirm_password" class="form-label">Konfirmasi Password Baru <span class="req">*</span></label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="8" autocomplete="new-password">
                    </div>
                    <button type="submit" class="btn btn-outline">Perbarui Password</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Kolom Kanan: Tanda Tangan Digital -->
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Tanda Tangan Digital (<?= e(label_role($user['role'])) ?>)</h2>
                <p class="card-desc">Otomatis digunakan pada dokumen Laporan LPJ A4 &amp; Kuitansi</p>
            </div>
        </div>
        <div class="card-body">
            <div style="margin-bottom:18px;">
                <div class="form-label" style="margin-bottom:6px;">Tanda Tangan Tersimpan Saat Ini</div>
                <div class="sig-preview-frame">
                    <?php if (!empty($user['signature_path'])): ?>
                        <img src="<?= e(base_url('signature_file.php?user_id=' . $userId . '&t=' . time())) ?>" alt="Tanda Tangan Digital">
                    <?php else: ?>
                        <span class="text-muted" style="font-size:13px;">Belum ada tanda tangan digital tersimpan.</span>
                    <?php endif; ?>
                </div>
                <?php if (!empty($user['signature_path'])): ?>
                    <form method="post" action="<?= e(base_url('profil.php')) ?>" style="margin-top:8px;text-align:right;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_signature">
                        <button type="submit" class="btn btn-danger-outline btn-xs">Hapus Tanda Tangan</button>
                    </form>
                <?php endif; ?>
            </div>

            <div data-tabs>
                <div class="tab-bar">
                    <button type="button" class="tab-btn active" data-tab-target="tabCanvasSig">Gambar Langsung</button>
                    <button type="button" class="tab-btn" data-tab-target="tabUploadSig">Unggah File Gambar</button>
                </div>

                <div class="tab-pane active" id="tabCanvasSig">
                    <form method="post" action="<?= e(base_url('profil.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_signature_canvas">
                        <input type="hidden" name="signature_data" id="signatureDataInput" value="">

                        <div class="sig-pad-wrap">
                            <canvas id="signatureCanvas" class="sig-pad-canvas"></canvas>
                            <div class="sig-pad-toolbar">
                                <label style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:#405549;">
                                    Warna Tinta:
                                    <select id="signatureColor" class="form-select" style="width:auto;padding:4px 8px;font-size:12.5px;">
                                        <option value="#111827">Hitam</option>
                                        <option value="#0f3d91">Biru Tua</option>
                                    </select>
                                </label>
                                <button type="button" id="clearSignatureBtn" class="btn btn-outline btn-xs">Bersihkan</button>
                            </div>
                        </div>
                        <p class="form-hint" style="margin:8px 0 14px;">Gunakan mouse atau layar sentuh untuk menggambar tanda tangan Anda di kotak atas.</p>
                        <button type="submit" class="btn btn-primary">Simpan Tanda Tangan</button>
                    </form>
                </div>

                <div class="tab-pane" id="tabUploadSig">
                    <form method="post" action="<?= e(base_url('profil.php')) ?>" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="upload_signature">
                        <div class="form-group" style="margin-bottom:14px;">
                            <label for="signature_file" class="form-label">Pilih Gambar Tanda Tangan</label>
                            <input type="file" id="signature_file" name="signature_file" class="form-control" accept=".png,.jpg,.jpeg,.webp" required>
                            <span class="form-hint">Disarankan format PNG dengan latar belakang transparan. Maksimal 2 MB.</span>
                        </div>
                        <button type="submit" class="btn btn-primary">Unggah Tanda Tangan</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script src="' . e(base_url('assets/js/signature.js')) . '"></script>'
    . '<script>initSignaturePad({canvasId:"signatureCanvas",inputId:"signatureDataInput",clearBtnId:"clearSignatureBtn",colorInputId:"signatureColor",requireInk:true});</script>';
require_once __DIR__ . '/includes/footer.php';
?>

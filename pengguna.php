<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_role('bendahara');

$pdo = get_db();
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);
$errors = [];

if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $username = strtolower(trim((string) ($_POST['username'] ?? '')));
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $role = (string) ($_POST['role'] ?? 'ketua');
        $position = trim((string) ($_POST['position_title'] ?? ''));
        $nia = trim((string) ($_POST['nia_number'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if (!preg_match('/^[a-z0-9._\-]{3,50}$/', $username)) {
            $errors[] = 'Username harus 3-50 karakter huruf kecil, angka, titik, atau garis bawah.';
        }
        if ($fullName === '' || mb_strlen($fullName) > 120) {
            $errors[] = 'Nama lengkap wajib diisi.';
        }
        if (!in_array($role, ['bendahara', 'ketua'], true)) {
            $errors[] = 'Peran pengguna harus Bendahara atau Ketua.';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        }
        if ($id === 0 && strlen($password) < 8) {
            $errors[] = 'Password untuk akun baru minimal 8 karakter.';
        }
        if ($id > 0 && $password !== '' && strlen($password) < 8) {
            $errors[] = 'Password baru minimal 8 karakter.';
        }
        if ($id === $currentUserId && $isActive === 0) {
            $errors[] = 'Anda tidak dapat menonaktifkan akun yang sedang digunakan.';
        }
        if ($id === $currentUserId && $role !== 'bendahara') {
            $errors[] = 'Anda tidak dapat menurunkan peran akun Bendahara yang sedang digunakan.';
        }

        if (empty($errors)) {
            $dup = $pdo->prepare('SELECT id FROM users WHERE username = :u AND id <> :id LIMIT 1');
            $dup->execute([':u' => $username, ':id' => $id]);
            if ($dup->fetch()) {
                $errors[] = 'Username "' . $username . '" sudah digunakan.';
            }
        }

        if (empty($errors)) {
            if ($id > 0) {
                if ($password !== '') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $upd = $pdo->prepare(
                        'UPDATE users SET username=:u, full_name=:fn, role=:r, position_title=:pos, nia_number=:nia, email=:em, is_active=:a, password_hash=:ph WHERE id=:id'
                    );
                    $upd->execute([
                        ':u' => $username, ':fn' => $fullName, ':r' => $role, ':pos' => $position,
                        ':nia' => $nia, ':em' => $email, ':a' => $isActive, ':ph' => $hash, ':id' => $id,
                    ]);
                } else {
                    $upd = $pdo->prepare(
                        'UPDATE users SET username=:u, full_name=:fn, role=:r, position_title=:pos, nia_number=:nia, email=:em, is_active=:a WHERE id=:id'
                    );
                    $upd->execute([
                        ':u' => $username, ':fn' => $fullName, ':r' => $role, ':pos' => $position,
                        ':nia' => $nia, ':em' => $email, ':a' => $isActive, ':id' => $id,
                    ]);
                }
                log_activity('UPDATE_USER', 'Memperbarui akun pengguna ' . $username . ' (' . label_role($role) . ')', 'user', $id);
                set_flash('success', 'Data pengguna "' . $username . '" berhasil diperbarui.');
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $ins = $pdo->prepare(
                    'INSERT INTO users (username, full_name, role, position_title, nia_number, email, password_hash, is_active)
                     VALUES (:u, :fn, :r, :pos, :nia, :em, :ph, :a)'
                );
                $ins->execute([
                    ':u' => $username, ':fn' => $fullName, ':r' => $role, ':pos' => $position,
                    ':nia' => $nia, ':em' => $email, ':ph' => $hash, ':a' => $isActive,
                ]);
                $newId = (int) $pdo->lastInsertId();
                log_activity('CREATE_USER', 'Menambahkan akun pengguna ' . $username . ' (' . label_role($role) . ')', 'user', $newId);
                set_flash('success', 'Akun pengguna "' . $username . '" berhasil dibuat.');
            }
            redirect('pengguna.php');
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id === $currentUserId) {
            set_flash('error', 'Anda tidak dapat menghapus akun yang sedang aktif digunakan.');
        } elseif ($id > 0) {
            $uStmt = $pdo->prepare('SELECT username, signature_path FROM users WHERE id = :id LIMIT 1');
            $uStmt->execute([':id' => $id]);
            $uRow = $uStmt->fetch();
            if ($uRow) {
                require_once __DIR__ . '/includes/upload.php';
                $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $id]);
                if (!empty($uRow['signature_path'])) {
                    delete_signature_file((string) $uRow['signature_path']);
                }
                log_activity('DELETE_USER', 'Menghapus akun pengguna ' . $uRow['username'], 'user', $id);
                set_flash('success', 'Akun "' . $uRow['username'] . '" berhasil dihapus.');
            }
        }
        redirect('pengguna.php');
    }
}

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
$editUser = null;
if ($editId > 0) {
    $es = $pdo->prepare('SELECT id, username, full_name, role, position_title, nia_number, email, is_active FROM users WHERE id = :id LIMIT 1');
    $es->execute([':id' => $editId]);
    $editUser = $es->fetch() ?: null;
}

$users = $pdo->query(
    'SELECT id, username, full_name, role, position_title, nia_number, email, signature_path, is_active, last_login_at
     FROM users
     ORDER BY role ASC, id ASC'
)->fetchAll();

$pageTitle = 'Kelola Pengguna';
$pageSubtitle = 'Manajemen akun Bendahara dan Ketua';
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

<div class="grid-2-1" style="align-items:start;">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Daftar Akun Pengguna (<?= count($users) ?>)</h2>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Pengguna</th>
                        <th>Peran</th>
                        <th class="text-center">TTD</th>
                        <th class="text-center">Status</th>
                        <th>Login Terakhir</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <div style="font-weight:700;"><?= e($u['full_name']) ?></div>
                            <div class="font-mono text-muted" style="font-size:12px;">@<?= e($u['username']) ?></div>
                        </td>
                        <td>
                            <span class="badge <?= $u['role'] === 'bendahara' ? 'badge-in' : 'badge-gold' ?>">
                                <?= e(label_role($u['role'])) ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <?php if (!empty($u['signature_path'])): ?>
                                <span class="badge badge-info">Ada</span>
                            <?php else: ?>
                                <span class="text-muted" style="font-size:12px;">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="badge <?= (int) $u['is_active'] === 1 ? 'badge-active' : 'badge-inactive' ?>">
                                <?= (int) $u['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </td>
                        <td class="nowrap" style="font-size:12.5px;"><?= e(datetime_indo($u['last_login_at'])) ?></td>
                        <td class="text-center nowrap">
                            <div class="row-actions">
                                <a href="<?= e(base_url('pengguna.php?edit=' . (int) $u['id'])) ?>" class="btn btn-outline btn-xs">Edit</a>
                                <?php if ((int) $u['id'] !== $currentUserId): ?>
                                    <button
                                        type="button"
                                        class="btn btn-danger-outline btn-xs"
                                        data-confirm-delete
                                        data-action="<?= e(base_url('pengguna.php')) ?>"
                                        data-id="<?= (int) $u['id'] ?>"
                                        data-form-action="delete"
                                        data-message="Hapus akun pengguna @<?= e($u['username']) ?> (<?= e($u['full_name']) ?>)?"
                                    >Hapus</button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title"><?= $editUser ? 'Edit Pengguna' : 'Tambah Pengguna Baru' ?></h2>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e(base_url('pengguna.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) ($editUser['id'] ?? 0) ?>">

                <div class="form-group" style="margin-bottom:12px;">
                    <label for="username" class="form-label">Username <span class="req">*</span></label>
                    <input type="text" id="username" name="username" class="form-control font-mono" value="<?= e($editUser['username'] ?? '') ?>" required maxlength="50">
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label for="u_full_name" class="form-label">Nama Lengkap <span class="req">*</span></label>
                    <input type="text" id="u_full_name" name="full_name" class="form-control" value="<?= e($editUser['full_name'] ?? '') ?>" required maxlength="120">
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label for="role" class="form-label">Peran <span class="req">*</span></label>
                    <select id="role" name="role" class="form-select" required>
                        <option value="bendahara" <?= ($editUser['role'] ?? '') === 'bendahara' ? 'selected' : '' ?>>Bendahara (Akses Penuh)</option>
                        <option value="ketua" <?= ($editUser['role'] ?? 'ketua') === 'ketua' ? 'selected' : '' ?>>Ketua (Lihat, Laporan, Cetak, Ekspor)</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label for="u_position" class="form-label">Jabatan</label>
                    <input type="text" id="u_position" name="position_title" class="form-control" value="<?= e($editUser['position_title'] ?? '') ?>" maxlength="120">
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label for="u_nia" class="form-label">NIA / KartaNU</label>
                    <input type="text" id="u_nia" name="nia_number" class="form-control" value="<?= e($editUser['nia_number'] ?? '') ?>" maxlength="60">
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label for="u_email" class="form-label">Email</label>
                    <input type="email" id="u_email" name="email" class="form-control" value="<?= e($editUser['email'] ?? '') ?>" maxlength="120">
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label for="u_password" class="form-label">Password <?= $editUser ? '(kosongkan jika tetap)' : '<span class="req">*</span>' ?></label>
                    <input type="password" id="u_password" name="password" class="form-control" <?= $editUser ? '' : 'required' ?> minlength="8" autocomplete="new-password">
                </div>

                <div class="form-group" style="margin-bottom:16px;">
                    <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;font-size:13.5px;font-weight:600;">
                        <input type="checkbox" name="is_active" value="1" <?= (!$editUser || (int) $editUser['is_active'] === 1) ? 'checked' : '' ?>>
                        Akun Aktif
                    </label>
                </div>

                <div class="toolbar-group" style="justify-content:flex-end;">
                    <?php if ($editUser): ?>
                        <a href="<?= e(base_url('pengguna.php')) ?>" class="btn btn-outline">Batal</a>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary"><?= $editUser ? 'Simpan Perubahan' : '+ Tambah Akun' ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

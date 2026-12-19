<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = get_db();
$errors = [];

// Handle aksi POST (hanya Bendahara)
if (is_post()) {
    require_role('bendahara');
    require_csrf();

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $name = trim((string) ($_POST['name'] ?? ''));
        $type = (string) ($_POST['type'] ?? '');
        $description = trim((string) ($_POST['description'] ?? ''));
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($code === '' || !preg_match('/^[A-Z0-9\-]{2,20}$/', $code)) {
            $errors[] = 'Kode kategori harus 2-20 karakter huruf besar, angka, atau tanda hubung (contoh: IN-08).';
        }
        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = 'Nama kategori wajib diisi (maksimal 100 karakter).';
        }
        if (!in_array($type, ['pemasukan', 'pengeluaran'], true)) {
            $errors[] = 'Jenis kategori tidak valid.';
        }
        if (mb_strlen($description) > 255) {
            $errors[] = 'Deskripsi maksimal 255 karakter.';
        }

        if (empty($errors)) {
            // Cek duplikasi kode
            $dupStmt = $pdo->prepare('SELECT id FROM categories WHERE code = :code AND id <> :id LIMIT 1');
            $dupStmt->execute([':code' => $code, ':id' => $id]);
            if ($dupStmt->fetch()) {
                $errors[] = 'Kode kategori "' . $code . '" sudah digunakan.';
            }
        }

        if (empty($errors)) {
            // Cek duplikasi nama + jenis
            $dupName = $pdo->prepare('SELECT id FROM categories WHERE name = :name AND type = :type AND id <> :id LIMIT 1');
            $dupName->execute([':name' => $name, ':type' => $type, ':id' => $id]);
            if ($dupName->fetch()) {
                $errors[] = 'Kategori "' . $name . '" untuk jenis ' . $type . ' sudah ada.';
            }
        }

        if (empty($errors)) {
            if ($id > 0) {
                // Pastikan jika sudah ada transaksi, jenis kategori tidak diubah
                $usedStmt = $pdo->prepare('SELECT COUNT(*) FROM transactions WHERE category_id = :id');
                $usedStmt->execute([':id' => $id]);
                $usedCount = (int) $usedStmt->fetchColumn();

                $oldStmt = $pdo->prepare('SELECT type FROM categories WHERE id = :id LIMIT 1');
                $oldStmt->execute([':id' => $id]);
                $oldType = (string) $oldStmt->fetchColumn();

                if ($usedCount > 0 && $oldType !== $type) {
                    $errors[] = 'Jenis kategori tidak dapat diubah karena sudah digunakan oleh ' . $usedCount . ' transaksi.';
                } else {
                    $upd = $pdo->prepare(
                        'UPDATE categories SET code = :code, name = :name, type = :type, description = :desc, is_active = :active WHERE id = :id'
                    );
                    $upd->execute([
                        ':code'   => $code,
                        ':name'   => $name,
                        ':type'   => $type,
                        ':desc'   => $description !== '' ? $description : null,
                        ':active' => $isActive,
                        ':id'     => $id,
                    ]);
                    log_activity('UPDATE_KATEGORI', 'Memperbarui kategori ' . $code . ' - ' . $name, 'category', $id);
                    set_flash('success', 'Kategori "' . $name . '" berhasil diperbarui.');
                    redirect('kategori.php');
                }
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO categories (code, name, type, description, is_active) VALUES (:code, :name, :type, :desc, :active)'
                );
                $ins->execute([
                    ':code'   => $code,
                    ':name'   => $name,
                    ':type'   => $type,
                    ':desc'   => $description !== '' ? $description : null,
                    ':active' => $isActive,
                ]);
                $newId = (int) $pdo->lastInsertId();
                log_activity('CREATE_KATEGORI', 'Menambah kategori ' . $code . ' - ' . $name . ' (' . $type . ')', 'category', $newId);
                set_flash('success', 'Kategori "' . $name . '" berhasil ditambahkan.');
                redirect('kategori.php');
            }
        }
    } elseif ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT id, name, is_active FROM categories WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $id]);
            $cat = $stmt->fetch();
            if ($cat) {
                $newState = (int) $cat['is_active'] === 1 ? 0 : 1;
                $pdo->prepare('UPDATE categories SET is_active = :s WHERE id = :id')->execute([':s' => $newState, ':id' => $id]);
                log_activity('TOGGLE_KATEGORI', ($newState ? 'Mengaktifkan' : 'Menonaktifkan') . ' kategori ' . $cat['name'], 'category', $id);
                set_flash('success', 'Status kategori "' . $cat['name'] . '" berhasil diubah.');
            }
        }
        redirect('kategori.php');
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $usedStmt = $pdo->prepare('SELECT COUNT(*) FROM transactions WHERE category_id = :id');
            $usedStmt->execute([':id' => $id]);
            $usedCount = (int) $usedStmt->fetchColumn();

            if ($usedCount > 0) {
                set_flash('error', 'Kategori tidak dapat dihapus karena masih digunakan oleh ' . $usedCount . ' transaksi. Nonaktifkan saja bila tidak lagi dipakai.');
            } else {
                $catStmt = $pdo->prepare('SELECT code, name FROM categories WHERE id = :id LIMIT 1');
                $catStmt->execute([':id' => $id]);
                $cat = $catStmt->fetch();
                if ($cat) {
                    $pdo->prepare('DELETE FROM categories WHERE id = :id')->execute([':id' => $id]);
                    log_activity('DELETE_KATEGORI', 'Menghapus kategori ' . $cat['code'] . ' - ' . $cat['name'], 'category', $id);
                    set_flash('success', 'Kategori "' . $cat['name'] . '" berhasil dihapus.');
                }
            }
        }
        redirect('kategori.php');
    }
}

$filterType = (string) ($_GET['type'] ?? '');
if (!in_array($filterType, ['pemasukan', 'pengeluaran'], true)) {
    $filterType = '';
}

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
$editCat = null;
if ($editId > 0 && is_bendahara()) {
    $es = $pdo->prepare('SELECT * FROM categories WHERE id = :id LIMIT 1');
    $es->execute([':id' => $editId]);
    $editCat = $es->fetch() ?: null;
}

// Ambil seluruh kategori beserta jumlah pemakaian & total nominal dari MySQL
$sql = "SELECT c.*,
               COUNT(t.id) AS tx_count,
               COALESCE(SUM(t.amount), 0) AS tx_total
        FROM categories c
        LEFT JOIN transactions t ON t.category_id = c.id";
$params = [];
if ($filterType !== '') {
    $sql .= ' WHERE c.type = :type';
    $params[':type'] = $filterType;
}
$sql .= ' GROUP BY c.id ORDER BY c.type ASC, c.code ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$categories = $stmt->fetchAll();

$pageTitle = 'Kategori Keuangan';
$pageSubtitle = 'Kelola pos pemasukan dan pengeluaran PAC NU Sumpiuh';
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

<div class="page-toolbar">
    <div class="period-pills">
        <a href="<?= e(base_url('kategori.php')) ?>" class="period-pill <?= $filterType === '' ? 'active' : '' ?>">Semua Kategori</a>
        <a href="<?= e(base_url('kategori.php?type=pemasukan')) ?>" class="period-pill <?= $filterType === 'pemasukan' ? 'active' : '' ?>">Pemasukan</a>
        <a href="<?= e(base_url('kategori.php?type=pengeluaran')) ?>" class="period-pill <?= $filterType === 'pengeluaran' ? 'active' : '' ?>">Pengeluaran</a>
    </div>
    <?php if (is_ketua()): ?>
        <span class="badge badge-gold">Mode Baca Saja (Ketua)</span>
    <?php endif; ?>
</div>

<div class="<?= is_bendahara() ? 'grid-2-1' : '' ?>" style="<?= is_bendahara() ? 'align-items:start;' : '' ?>">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Daftar Kategori (<?= count($categories) ?>)</h2>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama Kategori</th>
                        <th>Jenis</th>
                        <th class="text-center">Transaksi</th>
                        <th class="text-right">Total Akumulasi</th>
                        <th class="text-center">Status</th>
                        <?php if (is_bendahara()): ?>
                            <th class="text-center">Aksi</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($categories)): ?>
                        <tr>
                            <td colspan="<?= is_bendahara() ? 7 : 6 ?>" class="text-center text-muted" style="padding:28px;">Belum ada kategori.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td class="font-mono nowrap fw-bold"><?= e($cat['code']) ?></td>
                            <td>
                                <div style="font-weight:600;"><?= e($cat['name']) ?></div>
                                <?php if (!empty($cat['description'])): ?>
                                    <div class="text-muted" style="font-size:12px;"><?= e($cat['description']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($cat['type'] === 'pemasukan'): ?>
                                    <span class="badge badge-in">Pemasukan</span>
                                <?php else: ?>
                                    <span class="badge badge-out">Pengeluaran</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center"><?= (int) $cat['tx_count'] ?></td>
                            <td class="text-right nowrap"><?= e(format_rupiah($cat['tx_total'])) ?></td>
                            <td class="text-center">
                                <?php if ((int) $cat['is_active'] === 1): ?>
                                    <span class="badge badge-active">Aktif</span>
                                <?php else: ?>
                                    <span class="badge badge-inactive">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <?php if (is_bendahara()): ?>
                            <td class="text-center nowrap">
                                <div class="row-actions">
                                    <a href="<?= e(base_url('kategori.php?edit=' . (int) $cat['id'])) ?>" class="btn btn-outline btn-xs">Edit</a>
                                    <form method="post" action="<?= e(base_url('kategori.php')) ?>" style="margin:0;display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                        <button type="submit" class="btn btn-outline btn-xs">
                                            <?= (int) $cat['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    </form>
                                    <?php if ((int) $cat['tx_count'] === 0): ?>
                                        <button
                                            type="button"
                                            class="btn btn-danger-outline btn-xs"
                                            data-confirm-delete
                                            data-action="<?= e(base_url('kategori.php')) ?>"
                                            data-id="<?= (int) $cat['id'] ?>"
                                            data-form-action="delete"
                                            data-message="Hapus kategori <?= e($cat['code'] . ' - ' . $cat['name']) ?>?"
                                        >Hapus</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if (is_bendahara()): ?>
    <div class="card">
        <div class="card-header">
            <h2 class="card-title"><?= $editCat ? 'Edit Kategori' : 'Tambah Kategori Baru' ?></h2>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e(base_url('kategori.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) ($editCat['id'] ?? 0) ?>">

                <div class="form-group" style="margin-bottom:13px;">
                    <label for="code" class="form-label">Kode Kategori <span class="req">*</span></label>
                    <input type="text" id="code" name="code" class="form-control font-mono" maxlength="20" placeholder="IN-08 atau OUT-10" value="<?= e($editCat['code'] ?? '') ?>" required style="text-transform:uppercase;">
                </div>

                <div class="form-group" style="margin-bottom:13px;">
                    <label for="name" class="form-label">Nama Kategori <span class="req">*</span></label>
                    <input type="text" id="name" name="name" class="form-control" maxlength="100" placeholder="Contoh: Dana Harlah NU" value="<?= e($editCat['name'] ?? '') ?>" required>
                </div>

                <div class="form-group" style="margin-bottom:13px;">
                    <label for="cat_type" class="form-label">Jenis <span class="req">*</span></label>
                    <select id="cat_type" name="type" class="form-select" required>
                        <option value="pemasukan" <?= ($editCat['type'] ?? 'pemasukan') === 'pemasukan' ? 'selected' : '' ?>>Pemasukan</option>
                        <option value="pengeluaran" <?= ($editCat['type'] ?? '') === 'pengeluaran' ? 'selected' : '' ?>>Pengeluaran</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom:13px;">
                    <label for="description" class="form-label">Keterangan</label>
                    <textarea id="description" name="description" class="form-textarea" maxlength="255" placeholder="Penjelasan singkat penggunaan kategori..."><?= e($editCat['description'] ?? '') ?></textarea>
                </div>

                <div class="form-group" style="margin-bottom:16px;">
                    <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;font-size:13.5px;font-weight:600;">
                        <input type="checkbox" name="is_active" value="1" <?= (!$editCat || (int) $editCat['is_active'] === 1) ? 'checked' : '' ?>>
                        Kategori Aktif
                    </label>
                </div>

                <div class="toolbar-group" style="justify-content:flex-end;">
                    <?php if ($editCat): ?>
                        <a href="<?= e(base_url('kategori.php')) ?>" class="btn btn-outline">Batal</a>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary"><?= $editCat ? 'Simpan Perubahan' : '+ Tambah Kategori' ?></button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

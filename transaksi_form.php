<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/upload.php';
require_role('bendahara');

$pdo = get_db();

$editId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
if (is_post()) {
    $editId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: $editId;
}
$isEdit = $editId > 0;
$existing = null;

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM transactions WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        set_flash('error', 'Data transaksi tidak ditemukan.');
        redirect('transaksi.php');
    }
}

$categories = $pdo->query(
    'SELECT id, code, name, type, is_active FROM categories ORDER BY type ASC, name ASC'
)->fetchAll();

$errors = [];
$form = [
    'type'             => $existing['type'] ?? (in_array($_GET['type'] ?? '', ['pemasukan', 'pengeluaran'], true) ? $_GET['type'] : 'pemasukan'),
    'transaction_date' => $existing['transaction_date'] ?? date('Y-m-d'),
    'category_id'      => (int) ($existing['category_id'] ?? 0),
    'title'            => $existing['title'] ?? '',
    'counterparty'     => $existing['counterparty'] ?? '',
    'payment_method'   => $existing['payment_method'] ?? 'tunai',
    'amount'           => $existing ? format_rupiah($existing['amount'], false) : '',
    'notes'            => $existing['notes'] ?? '',
    'remove_proof'     => false,
];

if (is_post()) {
    require_csrf();

    $form['type'] = (string) ($_POST['type'] ?? '');
    $form['transaction_date'] = trim((string) ($_POST['transaction_date'] ?? ''));
    $form['category_id'] = (int) ($_POST['category_id'] ?? 0);
    $form['title'] = trim((string) ($_POST['title'] ?? ''));
    $form['counterparty'] = trim((string) ($_POST['counterparty'] ?? ''));
    $form['payment_method'] = (string) ($_POST['payment_method'] ?? 'tunai');
    $rawAmount = trim((string) ($_POST['amount'] ?? ''));
    $form['amount'] = $rawAmount;
    $form['notes'] = trim((string) ($_POST['notes'] ?? ''));
    $form['remove_proof'] = isset($_POST['remove_proof']) && $_POST['remove_proof'] === '1';

    if (!in_array($form['type'], ['pemasukan', 'pengeluaran'], true)) {
        $errors[] = 'Jenis transaksi wajib dipilih (Pemasukan atau Pengeluaran).';
    }
    if (!is_valid_date($form['transaction_date'])) {
        $errors[] = 'Tanggal transaksi tidak valid.';
    }
    if ($form['title'] === '' || mb_strlen($form['title']) > 180) {
        $errors[] = 'Uraian/judul transaksi wajib diisi (maksimal 180 karakter).';
    }
    if (mb_strlen($form['counterparty']) > 150) {
        $errors[] = 'Nama pihak terkait maksimal 150 karakter.';
    }
    if (!in_array($form['payment_method'], ['tunai', 'transfer', 'qris', 'lainnya'], true)) {
        $errors[] = 'Metode pembayaran tidak valid.';
    }

    $amountVal = parse_amount($rawAmount);
    if ($amountVal <= 0 || $amountVal > 999999999999.99) {
        $errors[] = 'Nominal transaksi harus lebih besar dari Rp 0.';
    }

    // Validasi kategori sesuai jenis transaksi
    $catStmt = $pdo->prepare('SELECT id, name, type, is_active FROM categories WHERE id = :id LIMIT 1');
    $catStmt->execute([':id' => $form['category_id']]);
    $catRow = $catStmt->fetch();
    if (!$catRow) {
        $errors[] = 'Kategori transaksi wajib dipilih.';
    } elseif ($catRow['type'] !== $form['type']) {
        $errors[] = 'Kategori yang dipilih tidak sesuai dengan jenis transaksi (' . $form['type'] . ').';
    } elseif ((int) $catRow['is_active'] !== 1 && (!$isEdit || (int) $existing['category_id'] !== (int) $catRow['id'])) {
        $errors[] = 'Kategori yang dipilih sedang nonaktif.';
    }

    // Unggah bukti transaksi bila ada file baru
    $uploadRes = ['ok' => true, 'skipped' => true];
    if (empty($errors) && isset($_FILES['proof'])) {
        $uploadRes = handle_proof_upload($_FILES['proof']);
        if (!$uploadRes['ok']) {
            $errors[] = $uploadRes['error'];
        }
    }

    if (empty($errors)) {
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        $proofPath = $existing['proof_path'] ?? null;
        $proofOrig = $existing['proof_original_name'] ?? null;
        $proofMime = $existing['proof_mime'] ?? null;
        $oldProofToDelete = null;

        if ($form['remove_proof'] && $isEdit && $proofPath) {
            $oldProofToDelete = $proofPath;
            $proofPath = null;
            $proofOrig = null;
            $proofMime = null;
        }

        if (empty($uploadRes['skipped'])) {
            if ($proofPath) {
                $oldProofToDelete = $proofPath;
            }
            $proofPath = $uploadRes['filename'];
            $proofOrig = $uploadRes['original_name'];
            $proofMime = $uploadRes['mime'];
        }

        try {
            $pdo->beginTransaction();

            if ($isEdit) {
                $upd = $pdo->prepare(
                    'UPDATE transactions
                     SET transaction_date = :tdate,
                         type = :type,
                         category_id = :cat,
                         title = :title,
                         counterparty = :cp,
                         payment_method = :method,
                         amount = :amount,
                         notes = :notes,
                         proof_path = :ppath,
                         proof_original_name = :porig,
                         proof_mime = :pmime,
                         updated_by = :uid
                     WHERE id = :id'
                );
                $upd->execute([
                    ':tdate'  => $form['transaction_date'],
                    ':type'   => $form['type'],
                    ':cat'    => $form['category_id'],
                    ':title'  => $form['title'],
                    ':cp'     => $form['counterparty'],
                    ':method' => $form['payment_method'],
                    ':amount' => $amountVal,
                    ':notes'  => $form['notes'] !== '' ? $form['notes'] : null,
                    ':ppath'  => $proofPath,
                    ':porig'  => $proofOrig,
                    ':pmime'  => $proofMime,
                    ':uid'    => $userId ?: null,
                    ':id'     => $editId,
                ]);
                $savedId = $editId;
                $receiptNo = (string) $existing['receipt_number'];
                $pdo->commit();

                if ($oldProofToDelete) {
                    delete_proof_file($oldProofToDelete);
                }

                log_activity(
                    'UPDATE_TRANSAKSI',
                    sprintf('Memperbarui transaksi %s (%s) sebesar %s', $receiptNo, $form['title'], format_rupiah($amountVal)),
                    'transaction',
                    $savedId
                );

                set_flash('success', 'Transaksi ' . $receiptNo . ' berhasil diperbarui.');
            } else {
                $receiptNo = generate_receipt_number($pdo, $form['type'], $form['transaction_date']);

                $ins = $pdo->prepare(
                    'INSERT INTO transactions
                        (receipt_number, transaction_date, type, category_id, title, counterparty, payment_method, amount, notes, proof_path, proof_original_name, proof_mime, created_by, updated_by)
                     VALUES
                        (:rno, :tdate, :type, :cat, :title, :cp, :method, :amount, :notes, :ppath, :porig, :pmime, :cby, :uby)'
                );
                $ins->execute([
                    ':rno'    => $receiptNo,
                    ':tdate'  => $form['transaction_date'],
                    ':type'   => $form['type'],
                    ':cat'    => $form['category_id'],
                    ':title'  => $form['title'],
                    ':cp'     => $form['counterparty'],
                    ':method' => $form['payment_method'],
                    ':amount' => $amountVal,
                    ':notes'  => $form['notes'] !== '' ? $form['notes'] : null,
                    ':ppath'  => $proofPath,
                    ':porig'  => $proofOrig,
                    ':pmime'  => $proofMime,
                    ':cby'    => $userId ?: null,
                    ':uby'    => $userId ?: null,
                ]);
                $savedId = (int) $pdo->lastInsertId();
                $pdo->commit();

                log_activity(
                    'CREATE_TRANSAKSI',
                    sprintf('Mencatat %s %s (%s) sebesar %s', $form['type'], $receiptNo, $form['title'], format_rupiah($amountVal)),
                    'transaction',
                    $savedId
                );

                set_flash('success', 'Transaksi berhasil dicatat dengan nomor kuitansi ' . $receiptNo . '.');
            }

            redirect('transaksi_detail.php?id=' . $savedId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (empty($uploadRes['skipped']) && !empty($uploadRes['filename'])) {
                delete_proof_file($uploadRes['filename']);
            }
            error_log('[Save Transaction Error] ' . $e->getMessage());
            $errors[] = 'Gagal menyimpan transaksi ke database. Silakan coba lagi.';
        }
    } else {
        // Jika validasi lain gagal tapi file terlanjur terunggah, bersihkan file
        if (empty($uploadRes['skipped']) && !empty($uploadRes['filename'])) {
            delete_proof_file($uploadRes['filename']);
        }
    }
}

$nextReceiptIn = peek_next_receipt_number('pemasukan', $form['transaction_date'] ?: date('Y-m-d'));
$nextReceiptOut = peek_next_receipt_number('pengeluaran', $form['transaction_date'] ?: date('Y-m-d'));

$pageTitle = $isEdit ? 'Edit Transaksi' : 'Catat Transaksi Baru';
$pageSubtitle = $isEdit ? 'Perbarui data transaksi ' . $existing['receipt_number'] : 'Nomor kuitansi dibuat otomatis oleh sistem';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-toolbar">
    <a href="<?= e(base_url($isEdit ? 'transaksi_detail.php?id=' . $editId : 'transaksi.php')) ?>" class="btn btn-outline btn-sm">&larr; Kembali</a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
        <div>
            <strong>Periksa kembali isian formulir:</strong>
            <ul style="margin:6px 0 0;padding-left:18px;">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?= $isEdit ? 'Formulir Edit Transaksi' : 'Formulir Pencatatan Kas' ?></h2>
            <p class="card-desc">Kolom bertanda <span style="color:#c0392b;">*</span> wajib diisi</p>
        </div>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(base_url('transaksi_form.php' . ($isEdit ? '?id=' . $editId : ''))) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= $editId ?>">
            <?php endif; ?>

            <div class="form-grid">
                <!-- Jenis Transaksi -->
                <div class="form-group col-span-2">
                    <span class="form-label">Jenis Transaksi <span class="req">*</span></span>
                    <div class="type-selector">
                        <div class="type-option">
                            <input type="radio" id="type_in" name="type" value="pemasukan" data-category-filter <?= $form['type'] === 'pemasukan' ? 'checked' : '' ?>>
                            <label for="type_in">&darr; Pemasukan (Kas Masuk)</label>
                        </div>
                        <div class="type-option">
                            <input type="radio" id="type_out" name="type" value="pengeluaran" data-category-filter <?= $form['type'] === 'pengeluaran' ? 'checked' : '' ?>>
                            <label for="type_out">&uarr; Pengeluaran (Kas Keluar)</label>
                        </div>
                    </div>
                </div>

                <!-- Nomor Kuitansi Otomatis -->
                <div class="form-group">
                    <label for="receiptNumberPreview" class="form-label">Nomor Kuitansi (Otomatis)</label>
                    <input
                        type="text"
                        id="receiptNumberPreview"
                        class="form-control font-mono"
                        readonly
                        data-is-edit="<?= $isEdit ? '1' : '0' ?>"
                        data-next-in="<?= e($nextReceiptIn) ?>"
                        data-next-out="<?= e($nextReceiptOut) ?>"
                        value="<?= e($isEdit ? $existing['receipt_number'] : ($form['type'] === 'pemasukan' ? $nextReceiptIn : $nextReceiptOut)) ?>"
                    >
                    <span class="form-hint"><?= $isEdit ? 'Nomor kuitansi bersifat permanen.' : 'Nomor final ditetapkan otomatis saat disimpan.' ?></span>
                </div>

                <!-- Tanggal Transaksi -->
                <div class="form-group">
                    <label for="transaction_date" class="form-label">Tanggal Transaksi <span class="req">*</span></label>
                    <input type="date" id="transaction_date" name="transaction_date" class="form-control" value="<?= e($form['transaction_date']) ?>" required>
                </div>

                <!-- Kategori -->
                <div class="form-group">
                    <label for="category_id" class="form-label">Kategori <span class="req">*</span></label>
                    <select id="category_id" name="category_id" class="form-select" required>
                        <option value="">-- Pilih Kategori --</option>
                        <?php foreach ($categories as $cat): ?>
                            <?php
                                $showInactive = ((int) $cat['is_active'] !== 1);
                                $isSelected = ($form['category_id'] === (int) $cat['id']);
                                if ($showInactive && !$isSelected) {
                                    continue;
                                }
                            ?>
                            <option
                                value="<?= (int) $cat['id'] ?>"
                                data-type="<?= e($cat['type']) ?>"
                                <?= $isSelected ? 'selected' : '' ?>
                            >
                                <?= e($cat['code'] . ' — ' . $cat['name']) ?><?= $showInactive ? ' (Nonaktif)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Nominal -->
                <div class="form-group">
                    <label for="amount" class="form-label">Nominal (Rupiah) <span class="req">*</span></label>
                    <div class="input-group">
                        <span class="input-prefix">Rp</span>
                        <input
                            type="text"
                            id="amount"
                            name="amount"
                            class="form-control"
                            inputmode="numeric"
                            data-rupiah-input
                            placeholder="0"
                            value="<?= e($form['amount']) ?>"
                            required
                        >
                    </div>
                </div>

                <!-- Uraian -->
                <div class="form-group col-span-2">
                    <label for="title" class="form-label">Uraian / Keperluan Transaksi <span class="req">*</span></label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        class="form-control"
                        maxlength="180"
                        placeholder="Contoh: Infaq pengajian rutin Lailatul Ijtima bulan Desember"
                        value="<?= e($form['title']) ?>"
                        required
                    >
                </div>

                <!-- Pihak Terkait -->
                <div class="form-group">
                    <label for="counterparty" class="form-label" id="counterpartyLabel">
                        <?= $form['type'] === 'pemasukan' ? 'Diterima Dari' : 'Dibayarkan Kepada' ?>
                    </label>
                    <input
                        type="text"
                        id="counterparty"
                        name="counterparty"
                        class="form-control"
                        maxlength="150"
                        placeholder="Nama orang, ranting, lembaga, atau toko"
                        value="<?= e($form['counterparty']) ?>"
                    >
                </div>

                <!-- Metode Pembayaran -->
                <div class="form-group">
                    <label for="payment_method" class="form-label">Metode Pembayaran <span class="req">*</span></label>
                    <select id="payment_method" name="payment_method" class="form-select" required>
                        <option value="tunai" <?= $form['payment_method'] === 'tunai' ? 'selected' : '' ?>>Tunai</option>
                        <option value="transfer" <?= $form['payment_method'] === 'transfer' ? 'selected' : '' ?>>Transfer Bank</option>
                        <option value="qris" <?= $form['payment_method'] === 'qris' ? 'selected' : '' ?>>QRIS</option>
                        <option value="lainnya" <?= $form['payment_method'] === 'lainnya' ? 'selected' : '' ?>>Lainnya</option>
                    </select>
                </div>

                <!-- Keterangan Tambahan -->
                <div class="form-group col-span-2">
                    <label for="notes" class="form-label">Catatan / Keterangan Tambahan</label>
                    <textarea id="notes" name="notes" class="form-textarea" placeholder="Detail opsional, nomor rekening tujuan, atau referensi rapat..."><?= e($form['notes']) ?></textarea>
                </div>

                <!-- Unggah Bukti Transaksi -->
                <div class="form-group col-span-2">
                    <span class="form-label">Unggah Bukti Transaksi (Nota / Struk / Bukti Transfer)</span>
                    <div class="dropzone" data-dropzone data-preview="proofPreview">
                        <input type="file" name="proof" id="proof" accept=".jpg,.jpeg,.png,.webp,.pdf">
                        <div class="dropzone-icon">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        </div>
                        <div class="dropzone-text">Klik untuk memilih file atau seret file ke sini</div>
                        <div class="dropzone-sub">Format: JPG, PNG, WEBP, PDF &bull; Maksimal 5 MB</div>
                    </div>
                    <div class="file-preview-box" id="proofPreview"></div>

                    <?php if ($isEdit && !empty($existing['proof_path'])): ?>
                        <div style="margin-top:10px;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 12px;border:1px solid #dce5df;border-radius:8px;background:#f8faf9;flex-wrap:wrap;">
                            <div>
                                <div style="font-size:12.5px;font-weight:600;">Bukti saat ini:
                                    <a href="<?= e(base_url('bukti.php?id=' . $editId)) ?>" target="_blank" rel="noopener">
                                        <?= e($existing['proof_original_name'] ?: $existing['proof_path']) ?>
                                    </a>
                                </div>
                                <div class="form-hint">Mengunggah file baru akan menggantikan bukti lama.</div>
                            </div>
                            <label style="display:inline-flex;align-items:center;gap:6px;font-size:12.8px;color:#c0392b;cursor:pointer;font-weight:600;">
                                <input type="checkbox" name="remove_proof" value="1">
                                Hapus bukti ini
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= e(base_url($isEdit ? 'transaksi_detail.php?id=' . $editId : 'transaksi.php')) ?>" class="btn btn-outline">Batal</a>
                <button type="submit" class="btn btn-primary">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                    <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Transaksi' ?>
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

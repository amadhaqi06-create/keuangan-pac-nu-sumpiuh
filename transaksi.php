<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = get_db();

// Handle hapus transaksi (Bendahara only, POST + CSRF)
if (is_post() && ($_POST['action'] ?? '') === 'delete') {
    require_role('bendahara');
    require_csrf();

    $delId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$delId || $delId <= 0) {
        set_flash('error', 'ID transaksi tidak valid.');
        redirect('transaksi.php');
    }

    $findStmt = $pdo->prepare('SELECT id, receipt_number, title, amount, type, proof_path FROM transactions WHERE id = :id LIMIT 1');
    $findStmt->execute([':id' => $delId]);
    $tx = $findStmt->fetch();

    if (!$tx) {
        set_flash('error', 'Transaksi tidak ditemukan.');
        redirect('transaksi.php');
    }

    $delStmt = $pdo->prepare('DELETE FROM transactions WHERE id = :id');
    $delStmt->execute([':id' => $delId]);

    if (!empty($tx['proof_path'])) {
        delete_proof_file((string) $tx['proof_path']);
    }

    log_activity(
        'DELETE_TRANSAKSI',
        sprintf('Menghapus transaksi %s (%s - %s) sebesar %s', $tx['receipt_number'], $tx['type'], $tx['title'], format_rupiah($tx['amount'])),
        'transaction',
        (int) $tx['id']
    );

    set_flash('success', 'Transaksi ' . $tx['receipt_number'] . ' berhasil dihapus.');
    redirect('transaksi.php');
}

// Parameter pencarian & filter
$q = trim((string) ($_GET['q'] ?? ''));
$type = (string) ($_GET['type'] ?? '');
if (!in_array($type, ['pemasukan', 'pengeluaran'], true)) {
    $type = '';
}
$categoryId = filter_input(INPUT_GET, 'category_id', FILTER_VALIDATE_INT) ?: 0;
$method = (string) ($_GET['method'] ?? '');
if (!in_array($method, ['tunai', 'transfer', 'qris', 'lainnya'], true)) {
    $method = '';
}
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));
if ($dateFrom !== '' && !is_valid_date($dateFrom)) {
    $dateFrom = '';
}
if ($dateTo !== '' && !is_valid_date($dateTo)) {
    $dateTo = '';
}
$sort = (string) ($_GET['sort'] ?? 'date_desc');
$sortMap = [
    'date_desc'   => 't.transaction_date DESC, t.id DESC',
    'date_asc'    => 't.transaction_date ASC, t.id ASC',
    'amount_desc' => 't.amount DESC, t.id DESC',
    'amount_asc'  => 't.amount ASC, t.id ASC',
];
$orderBy = $sortMap[$sort] ?? $sortMap['date_desc'];

$perPage = 15;
$page = max(1, (int) ($_GET['page'] ?? 1));

// Bangun klausa WHERE dengan prepared statement
$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(t.receipt_number LIKE :q1 OR t.title LIKE :q2 OR t.counterparty LIKE :q3 OR t.notes LIKE :q4)';
    $like = '%' . $q . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
    $params[':q4'] = $like;
}
if ($type !== '') {
    $where[] = 't.type = :type';
    $params[':type'] = $type;
}
if ($categoryId > 0) {
    $where[] = 't.category_id = :cat';
    $params[':cat'] = $categoryId;
}
if ($method !== '') {
    $where[] = 't.payment_method = :method';
    $params[':method'] = $method;
}
if ($dateFrom !== '') {
    $where[] = 't.transaction_date >= :dfrom';
    $params[':dfrom'] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 't.transaction_date <= :dto';
    $params[':dto'] = $dateTo;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Hitung ringkasan hasil filter
$sumStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS cnt,
        COALESCE(SUM(CASE WHEN t.type = 'pemasukan' THEN t.amount ELSE 0 END), 0) AS total_in,
        COALESCE(SUM(CASE WHEN t.type = 'pengeluaran' THEN t.amount ELSE 0 END), 0) AS total_out
     FROM transactions t
     $whereSql"
);
$sumStmt->execute($params);
$summary = $sumStmt->fetch();

$totalRows = (int) $summary['cnt'];
$totalIn = (float) $summary['total_in'];
$totalOut = (float) $summary['total_out'];
$net = $totalIn - $totalOut;

$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// Ambil baris data terpaginasi
$listSql = "SELECT t.id, t.receipt_number, t.transaction_date, t.type, t.title, t.counterparty,
                   t.payment_method, t.amount, t.proof_path, c.name AS category_name, c.code AS category_code
            FROM transactions t
            INNER JOIN categories c ON c.id = t.category_id
            $whereSql
            ORDER BY $orderBy
            LIMIT :lim OFFSET :off";
$listStmt = $pdo->prepare($listSql);
foreach ($params as $k => $v) {
    $listStmt->bindValue($k, $v);
}
$listStmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$listStmt->bindValue(':off', $offset, PDO::PARAM_INT);
$listStmt->execute();
$rows = $listStmt->fetchAll();

// Daftar kategori untuk dropdown filter
$categories = $pdo->query('SELECT id, code, name, type FROM categories ORDER BY type ASC, name ASC')->fetchAll();

$exportUrl = base_url('export_csv.php?' . http_build_query([
    'start_date'  => $dateFrom !== '' ? $dateFrom : date('Y-01-01'),
    'end_date'    => $dateTo !== '' ? $dateTo : date('Y-m-d'),
    'type'        => $type,
    'category_id' => $categoryId ?: '',
    'q'           => $q,
]));

$pageTitle = 'Transaksi Kas';
$pageSubtitle = 'Pencatatan, pencarian, dan filter seluruh pemasukan & pengeluaran';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-toolbar">
    <div class="toolbar-group">
        <span class="badge badge-neutral">Menampilkan <?= $totalRows ?> transaksi sesuai filter</span>
    </div>
    <div class="toolbar-group">
        <a href="<?= e($exportUrl) ?>" class="btn btn-outline btn-sm">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            Ekspor CSV
        </a>
        <?php if (is_bendahara()): ?>
        <a href="<?= e(base_url('transaksi_form.php')) ?>" class="btn btn-primary btn-sm">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Tambah Transaksi
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- Ringkasan Filter -->
<div class="summary-strip">
    <div class="summary-box">
        <div class="summary-box-label">Jumlah Transaksi</div>
        <div class="summary-box-val"><?= $totalRows ?></div>
    </div>
    <div class="summary-box">
        <div class="summary-box-label">Total Pemasukan</div>
        <div class="summary-box-val text-success"><?= e(format_rupiah($totalIn)) ?></div>
    </div>
    <div class="summary-box">
        <div class="summary-box-label">Total Pengeluaran</div>
        <div class="summary-box-val text-danger"><?= e(format_rupiah($totalOut)) ?></div>
    </div>
    <div class="summary-box">
        <div class="summary-box-label">Selisih (Masuk - Keluar)</div>
        <div class="summary-box-val <?= $net < 0 ? 'text-danger' : 'text-success' ?>"><?= e(format_rupiah($net)) ?></div>
    </div>
</div>

<!-- Form Pencarian & Filter -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-body" style="padding:16px 18px;">
        <form method="get" action="<?= e(base_url('transaksi.php')) ?>">
            <div class="form-grid-4" style="margin-bottom:12px;">
                <div class="form-group">
                    <label for="q" class="form-label">Pencarian</label>
                    <input type="text" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="No. kuitansi, uraian, pihak...">
                </div>
                <div class="form-group">
                    <label for="type" class="form-label">Jenis Kas</label>
                    <select id="type" name="type" class="form-select">
                        <option value="">Semua Jenis</option>
                        <option value="pemasukan" <?= $type === 'pemasukan' ? 'selected' : '' ?>>Pemasukan</option>
                        <option value="pengeluaran" <?= $type === 'pengeluaran' ? 'selected' : '' ?>>Pengeluaran</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="category_id" class="form-label">Kategori</label>
                    <select id="category_id" name="category_id" class="form-select">
                        <option value="">Semua Kategori</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $categoryId === (int) $cat['id'] ? 'selected' : '' ?>>
                                [<?= $cat['type'] === 'pemasukan' ? 'IN' : 'OUT' ?>] <?= e($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="method" class="form-label">Metode</label>
                    <select id="method" name="method" class="form-select">
                        <option value="">Semua Metode</option>
                        <option value="tunai" <?= $method === 'tunai' ? 'selected' : '' ?>>Tunai</option>
                        <option value="transfer" <?= $method === 'transfer' ? 'selected' : '' ?>>Transfer Bank</option>
                        <option value="qris" <?= $method === 'qris' ? 'selected' : '' ?>>QRIS</option>
                        <option value="lainnya" <?= $method === 'lainnya' ? 'selected' : '' ?>>Lainnya</option>
                    </select>
                </div>
            </div>

            <div class="form-grid-4" style="align-items:end;">
                <div class="form-group">
                    <label for="date_from" class="form-label">Dari Tanggal</label>
                    <input type="date" id="date_from" name="date_from" class="form-control" value="<?= e($dateFrom) ?>">
                </div>
                <div class="form-group">
                    <label for="date_to" class="form-label">Sampai Tanggal</label>
                    <input type="date" id="date_to" name="date_to" class="form-control" value="<?= e($dateTo) ?>">
                </div>
                <div class="form-group">
                    <label for="sort" class="form-label">Urutkan</label>
                    <select id="sort" name="sort" class="form-select">
                        <option value="date_desc" <?= $sort === 'date_desc' ? 'selected' : '' ?>>Tanggal Terbaru</option>
                        <option value="date_asc" <?= $sort === 'date_asc' ? 'selected' : '' ?>>Tanggal Terlama</option>
                        <option value="amount_desc" <?= $sort === 'amount_desc' ? 'selected' : '' ?>>Nominal Terbesar</option>
                        <option value="amount_asc" <?= $sort === 'amount_asc' ? 'selected' : '' ?>>Nominal Terkecil</option>
                    </select>
                </div>
                <div class="toolbar-group" style="justify-content:flex-end;">
                    <a href="<?= e(base_url('transaksi.php')) ?>" class="btn btn-outline">Reset</a>
                    <button type="submit" class="btn btn-primary">Terapkan Filter</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Tabel Transaksi -->
<div class="card">
    <?php if (empty($rows)): ?>
        <div class="empty-state">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <h3>Tidak Ada Transaksi Ditemukan</h3>
            <p>Belum ada data yang sesuai dengan kriteria pencarian atau filter saat ini.</p>
            <?php if (is_bendahara()): ?>
                <a href="<?= e(base_url('transaksi_form.php')) ?>" class="btn btn-primary">+ Catat Transaksi Baru</a>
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
                        <th>Uraian &amp; Pihak</th>
                        <th>Metode</th>
                        <th class="text-center">Bukti</th>
                        <th class="text-right">Nominal</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                    <tr>
                        <td class="nowrap"><?= e(tanggal_indo($row['transaction_date'], true)) ?></td>
                        <td class="font-mono nowrap">
                            <a href="<?= e(base_url('transaksi_detail.php?id=' . (int) $row['id'])) ?>" style="font-weight:700;">
                                <?= e($row['receipt_number']) ?>
                            </a>
                        </td>
                        <td>
                            <?php if ($row['type'] === 'pemasukan'): ?>
                                <span class="badge badge-in">&darr; Masuk</span>
                            <?php else: ?>
                                <span class="badge badge-out">&uarr; Keluar</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($row['category_name']) ?></td>
                        <td>
                            <div style="font-weight:600;"><?= e($row['title']) ?></div>
                            <?php if ($row['counterparty'] !== ''): ?>
                                <div class="text-muted" style="font-size:12px;">
                                    <?= $row['type'] === 'pemasukan' ? 'Dari: ' : 'Kepada: ' ?><?= e($row['counterparty']) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="nowrap"><?= e(label_payment_method($row['payment_method'])) ?></td>
                        <td class="text-center">
                            <?php if (!empty($row['proof_path'])): ?>
                                <a href="<?= e(base_url('bukti.php?id=' . (int) $row['id'])) ?>" target="_blank" rel="noopener" class="badge badge-info">Lihat</a>
                            <?php else: ?>
                                <span class="text-muted" style="font-size:12px;">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right <?= $row['type'] === 'pemasukan' ? 'amount-in' : 'amount-out' ?>">
                            <?= $row['type'] === 'pemasukan' ? '+' : '-' ?><?= e(format_rupiah($row['amount'])) ?>
                        </td>
                        <td class="text-center nowrap">
                            <div class="row-actions">
                                <a href="<?= e(base_url('transaksi_detail.php?id=' . (int) $row['id'])) ?>" class="btn btn-outline btn-xs" title="Lihat Detail">Detail</a>
                                <a href="<?= e(base_url('kuitansi.php?id=' . (int) $row['id'])) ?>" target="_blank" class="btn btn-outline btn-xs" title="Cetak Kuitansi">Kuitansi</a>
                                <?php if (is_bendahara()): ?>
                                    <a href="<?= e(base_url('transaksi_form.php?id=' . (int) $row['id'])) ?>" class="btn btn-outline btn-xs" title="Edit">Edit</a>
                                    <button
                                        type="button"
                                        class="btn btn-danger-outline btn-xs"
                                        data-confirm-delete
                                        data-action="<?= e(base_url('transaksi.php')) ?>"
                                        data-id="<?= (int) $row['id'] ?>"
                                        data-form-action="delete"
                                        data-message="Hapus transaksi <?= e($row['receipt_number']) ?> (<?= e($row['title']) ?>) sebesar <?= e(format_rupiah($row['amount'])) ?>? Bukti terkait juga akan dihapus."
                                    >Hapus</button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <div class="pagination-info">
                Halaman <?= $page ?> dari <?= $totalPages ?> (total <?= $totalRows ?> data)
            </div>
            <div class="pagination-links">
                <?php if ($page > 1): ?>
                    <a href="<?= e(build_query_url('transaksi.php', ['page' => $page - 1])) ?>" class="page-btn">&laquo;</a>
                <?php endif; ?>
                <?php
                    $startP = max(1, $page - 2);
                    $endP = min($totalPages, $page + 2);
                    for ($p = $startP; $p <= $endP; $p++):
                ?>
                    <a href="<?= e(build_query_url('transaksi.php', ['page' => $p])) ?>" class="page-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
                <?php endfor; ?>
                <?php if ($page < $totalPages): ?>
                    <a href="<?= e(build_query_url('transaksi.php', ['page' => $page + 1])) ?>" class="page-btn">&raquo;</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

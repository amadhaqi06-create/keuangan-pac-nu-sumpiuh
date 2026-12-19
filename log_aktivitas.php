<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_role('bendahara');

$pdo = get_db();

$actionFilter = trim((string) ($_GET['action'] ?? ''));
$perPage = 25;
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = '';
$params = [];
if ($actionFilter !== '') {
    $where = 'WHERE l.action = :act';
    $params[':act'] = $actionFilter;
}

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs l $where");
$cntStmt->execute($params);
$totalRows = (int) $cntStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$sql = "SELECT l.*, u.username, u.full_name, u.role
        FROM activity_logs l
        LEFT JOIN users u ON u.id = l.user_id
        $where
        ORDER BY l.created_at DESC, l.id DESC
        LIMIT :lim OFFSET :off";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $offset, PDO::PARAM_INT);
$stmt->execute();
$logs = $stmt->fetchAll();

$actions = $pdo->query('SELECT DISTINCT action FROM activity_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Log Aktivitas';
$pageSubtitle = 'Jejak audit tindakan pengguna di dalam sistem';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-toolbar">
    <form method="get" action="<?= e(base_url('log_aktivitas.php')) ?>" class="toolbar-group">
        <select name="action" class="form-select" style="width:auto;">
            <option value="">Semua Aktivitas</option>
            <?php foreach ($actions as $act): ?>
                <option value="<?= e($act) ?>" <?= $actionFilter === $act ? 'selected' : '' ?>><?= e($act) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <?php if ($actionFilter !== ''): ?>
            <a href="<?= e(base_url('log_aktivitas.php')) ?>" class="btn btn-outline btn-sm">Reset</a>
        <?php endif; ?>
    </form>
    <span class="badge badge-neutral">Total <?= $totalRows ?> catatan</span>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Pengguna</th>
                    <th>Aksi</th>
                    <th>Keterangan</th>
                    <th>IP Address</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="5" class="text-center text-muted" style="padding:28px;">Belum ada catatan aktivitas.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                    <tr>
                        <td class="nowrap" style="font-size:12.5px;"><?= e(datetime_indo($log['created_at'])) ?></td>
                        <td class="nowrap">
                            <?php if (!empty($log['full_name'])): ?>
                                <div style="font-weight:600;"><?= e($log['full_name']) ?></div>
                                <div class="text-muted" style="font-size:11.5px;"><?= e(label_role($log['role'] ?? '')) ?></div>
                            <?php else: ?>
                                <span class="text-muted">Sistem</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-neutral font-mono"><?= e($log['action']) ?></span></td>
                        <td><?= e($log['description']) ?></td>
                        <td class="font-mono text-muted" style="font-size:12px;"><?= e($log['ip_address'] ?: '-') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <div class="pagination-info">Halaman <?= $page ?> dari <?= $totalPages ?></div>
        <div class="pagination-links">
            <?php if ($page > 1): ?>
                <a href="<?= e(build_query_url('log_aktivitas.php', ['page' => $page - 1])) ?>" class="page-btn">&laquo;</a>
            <?php endif; ?>
            <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                <a href="<?= e(build_query_url('log_aktivitas.php', ['page' => $p])) ?>" class="page-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
            <?php endfor; ?>
            <?php if ($page < $totalPages): ?>
                <a href="<?= e(build_query_url('log_aktivitas.php', ['page' => $page + 1])) ?>" class="page-btn">&raquo;</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

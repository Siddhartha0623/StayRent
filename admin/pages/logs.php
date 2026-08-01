<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$actionFilter = $_GET['action_filter'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = "WHERE 1=1";
$params = [];

if ($actionFilter !== '') {
    $where .= " AND al.action = :action";
    $params[':action'] = $actionFilter;
}
if ($dateFrom !== '') {
    $where .= " AND al.created_at >= :date_from";
    $params[':date_from'] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where .= " AND al.created_at <= :date_to";
    $params[':date_to'] = $dateTo . ' 23:59:59';
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM admin_logs al {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT al.id, al.action, al.target_type, al.target_id, al.details, al.ip_address, al.created_at,
           u.full_name AS admin_name
    FROM admin_logs al
    LEFT JOIN users u ON al.admin_id = u.id
    {$where}
    ORDER BY al.created_at DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$logs = $stmt->fetchAll();

$actionTypes = $pdo->query("SELECT DISTINCT action FROM admin_logs ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-list me-2 text-primary"></i>Admin Activity Logs (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <select class="form-select" style="max-width:160px" name="action_filter">
                    <option value="">All Actions</option>
                    <?php foreach ($actionTypes as $at): ?>
                        <option value="<?= htmlspecialchars($at) ?>" <?= $actionFilter === $at ? 'selected' : '' ?>><?= htmlspecialchars(ucfirst($at)) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="date" class="form-control" style="max-width:160px" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>">
                <input type="date" class="form-control" style="max-width:160px" name="date_to" value="<?= htmlspecialchars($dateTo) ?>">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="logs.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>ID</th><th>Admin</th><th>Action</th><th>Target</th><th>Details</th><th>IP Address</th><th>Timestamp</th></tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No logs found</td></tr>
                <?php else: foreach ($logs as $l): ?>
                    <tr>
                        <td>#<?= $l['id'] ?></td>
                        <td><strong><?= htmlspecialchars($l['admin_name'] ?? 'System') ?></strong></td>
                        <td>
                            <?php
                            $actionBadge = 'badge-pending';
                            if ($l['action'] === 'login') $actionBadge = 'badge-approved';
                            elseif ($l['action'] === 'delete') $actionBadge = 'badge-rejected';
                            elseif ($l['action'] === 'update' || $l['action'] === 'update_status') $actionBadge = 'badge-active';
                            elseif ($l['action'] === 'verify') $actionBadge = 'badge-verified';
                            ?>
                            <span class="badge-status <?= $actionBadge ?>"><?= htmlspecialchars(ucfirst($l['action'])) ?></span>
                        </td>
                        <td><?= htmlspecialchars(($l['target_type'] ?? '') . ($l['target_id'] ? '#' . $l['target_id'] : '')) ?: 'N/A' ?></td>
                        <td><?= htmlspecialchars(mb_substr($l['details'] ?? '', 0, 50)) ?></td>
                        <td><code><?= htmlspecialchars($l['ip_address'] ?? 'N/A') ?></code></td>
                        <td><?= date('d M Y H:i:s', strtotime($l['created_at'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
    <div class="table-footer">
        <span class="pagination-info">Showing <?= $offset + 1 ?>-<?= min($offset + $perPage, $total) ?> of <?= $total ?></span>
        <nav><ul class="pagination mb-0">
            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="javascript:void(0)" onclick="paginate(<?= $page - 1 ?>, 'filterForm')">&laquo;</a></li>
            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="javascript:void(0)" onclick="paginate(<?= $i ?>, 'filterForm')"><?= $i ?></a></li>
            <?php endfor; ?>
            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="javascript:void(0)" onclick="paginate(<?= $page + 1 ?>, 'filterForm')">&raquo;</a></li>
        </ul></nav>
    </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

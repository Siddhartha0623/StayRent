<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$search = $_GET['search'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$stats = $pdo->query("SELECT
    COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) AS active_count,
    COALESCE(SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END), 0) AS expired_count,
    COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled_count,
    COALESCE(SUM(payment_amount), 0) AS total_revenue
    FROM owner_subscriptions")->fetch();

$where = "WHERE 1=1";
$params = [];
if ($search !== '') {
    $where .= " AND (u.full_name LIKE :search OR u.email LIKE :search2 OR sp.name LIKE :search3)";
    $params[':search'] = "%{$search}%";
    $params[':search2'] = "%{$search}%";
    $params[':search3'] = "%{$search}%";
}
if ($statusFilter !== '') {
    $where .= " AND sub.status = :status";
    $params[':status'] = $statusFilter;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM owner_subscriptions sub {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT sub.id, sp.name AS plan_name, sub.payment_amount, sub.start_date, sub.end_date, sub.status, sub.created_at,
           u.full_name AS owner_name, u.email AS owner_email
    FROM owner_subscriptions sub
    LEFT JOIN users u ON sub.owner_id = u.id
    LEFT JOIN subscription_plans sp ON sub.plan_id = sp.id
    {$where}
    ORDER BY sub.id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$subscriptions = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-success"><i class="fas fa-check-circle"></i></div>
            <div class="stat-value"><?= number_format($stats['active_count']) ?></div>
            <div class="stat-label">Active Subscriptions</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-danger"><i class="fas fa-times-circle"></i></div>
            <div class="stat-value"><?= number_format($stats['expired_count']) ?></div>
            <div class="stat-label">Expired</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-warning"><i class="fas fa-ban"></i></div>
            <div class="stat-value"><?= number_format($stats['cancelled_count']) ?></div>
            <div class="stat-label">Cancelled</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-primary"><i class="fas fa-rupee-sign"></i></div>
            <div class="stat-value">&#8377;<?= number_format($stats['total_revenue']) ?></div>
            <div class="stat-label">Total Revenue</div>
        </div>
    </div>
</div>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-credit-card me-2" style="color:var(--primary)"></i>All Subscriptions (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <input type="text" class="form-control" style="max-width:250px" name="search" placeholder="Search owner name, email, plan..." value="<?= htmlspecialchars($search) ?>">
                <select class="form-select" style="max-width:160px" name="status">
                    <option value="">All Status</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="expired" <?= $statusFilter === 'expired' ? 'selected' : '' ?>>Expired</option>
                    <option value="cancelled" <?= $statusFilter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="subscriptions.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>ID</th><th>Owner</th><th>Plan</th><th>Amount</th><th>Start Date</th><th>End Date</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($subscriptions)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No subscriptions found</td></tr>
                <?php else: foreach ($subscriptions as $sub): ?>
                    <tr>
                        <td>#<?= $sub['id'] ?></td>
                        <td><strong><?= htmlspecialchars($sub['owner_name'] ?? 'N/A') ?></strong><br><small class="text-muted"><?= htmlspecialchars($sub['owner_email'] ?? '') ?></small></td>
                        <td><span class="badge-status badge-approved"><?= htmlspecialchars($sub['plan_name'] ?? 'N/A') ?></span></td>
                        <td>&#8377;<?= number_format($sub['payment_amount']) ?></td>
                        <td><?= date('d M Y', strtotime($sub['start_date'])) ?></td>
                        <td><?= date('d M Y', strtotime($sub['end_date'])) ?></td>
                        <td><span class="badge-status badge-<?= $sub['status'] ?>"><?= ucfirst($sub['status']) ?></span></td>
                        <td>
                            <button class="btn btn-sm btn-outline-info btn-action" onclick="viewSubscription(<?= $sub['id'] ?>)" title="View"><i class="fas fa-eye"></i></button>
                        </td>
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

<div class="modal fade" id="subscriptionModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Subscription Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="subscriptionModalBody">
                <div class="text-center py-4"><div class="spinner-grow"></div></div>
            </div>
        </div>
    </div>
</div>

<script>
function viewSubscription(id) {
    const modal = new bootstrap.Modal(document.getElementById('subscriptionModal'));
    document.getElementById('subscriptionModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/subscription_detail.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const s = data.data;
                document.getElementById('subscriptionModalBody').innerHTML = `
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">ID</span><span class="detail-value">#${s.id}</span></div>
                        <div class="detail-item"><span class="detail-label">Status</span><span class="detail-value"><span class="badge-status badge-${s.status}">${escapeHtml(s.status)}</span></span></div>
                        <div class="detail-item"><span class="detail-label">Plan</span><span class="detail-value">${escapeHtml(s.plan_name || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Amount</span><span class="detail-value fw-bold">&#8377;${Number(s.payment_amount || 0).toLocaleString()}</span></div>
                        <div class="detail-item"><span class="detail-label">Start Date</span><span class="detail-value">${new Date(s.start_date).toLocaleDateString()}</span></div>
                        <div class="detail-item"><span class="detail-label">End Date</span><span class="detail-value">${new Date(s.end_date).toLocaleDateString()}</span></div>
                        <div class="detail-item"><span class="detail-label">Created</span><span class="detail-value">${new Date(s.created_at).toLocaleDateString()}</span></div>
                    </div>
                    <h6 class="fw-bold mt-3 mb-2"><i class="fas fa-user me-2 text-primary"></i>Owner Info</h6>
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">Name</span><span class="detail-value">${escapeHtml(s.owner_name || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Email</span><span class="detail-value">${escapeHtml(s.owner_email || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Phone</span><span class="detail-value">${escapeHtml(s.owner_phone || 'N/A')}</span></div>
                    </div>`;
            } else {
                document.getElementById('subscriptionModalBody').innerHTML = '<div class="alert alert-danger">Failed to load subscription details</div>';
            }
        })
        .catch(() => {
            document.getElementById('subscriptionModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>';
        });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

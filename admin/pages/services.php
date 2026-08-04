<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$search = $_GET['search'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$catFilter = $_GET['category'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = "WHERE 1=1";
$params = [];

if ($search !== '') {
    $where .= " AND (sc.name LIKE :search OR st.full_name LIKE :search2 OR sp.business_name LIKE :search3)";
    $params[':search'] = "%{$search}%";
    $params[':search2'] = "%{$search}%";
    $params[':search3'] = "%{$search}%";
}
if ($statusFilter !== '') {
    $where .= " AND s.status = :status";
    $params[':status'] = $statusFilter;
}
if ($catFilter !== '') {
    $where .= " AND s.category_id = :cat";
    $params[':cat'] = (int)$catFilter;
}

$countStmt = $pdo->prepare("
    SELECT COUNT(*) FROM service_requests s
    LEFT JOIN users st ON s.student_id = st.id
    LEFT JOIN service_providers sp ON s.provider_id = sp.id
    LEFT JOIN service_categories sc ON s.category_id = sc.id
    {$where}
");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT s.id, sc.name AS category_name, s.service_amount, s.platform_commission, s.status, s.title, s.created_at,
           st.full_name AS student_name,
           sp.business_name AS provider_name
    FROM service_requests s
    LEFT JOIN users st ON s.student_id = st.id
    LEFT JOIN service_providers sp ON s.provider_id = sp.id
    LEFT JOIN service_categories sc ON s.category_id = sc.id
    {$where}
    ORDER BY s.id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$services = $stmt->fetchAll();

$categories = $pdo->query("SELECT id, name FROM service_categories ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-tools me-2 text-warning"></i>All Service Requests (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <input type="text" class="form-control" style="max-width:220px" name="search" placeholder="Search category, student, provider..." value="<?= htmlspecialchars($search) ?>">
                <select class="form-select" style="max-width:160px" name="category">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $catId => $catName): ?>
                        <option value="<?= $catId ?>" <?= $catFilter == $catId ? 'selected' : '' ?>><?= htmlspecialchars($catName) ?></option>
                    <?php endforeach; ?>
                </select>
                <select class="form-select" style="max-width:160px" name="status">
                    <option value="">All Status</option>
                    <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="accepted" <?= $statusFilter === 'accepted' ? 'selected' : '' ?>>Accepted</option>
                    <option value="in_progress" <?= $statusFilter === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                    <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="cancelled" <?= $statusFilter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="services.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>ID</th><th>Student</th><th>Provider</th><th>Category</th><th>Amount</th><th>Commission</th><th>Status</th><th>Date</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($services)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No service requests found</td></tr>
                <?php else: foreach ($services as $s): ?>
                    <tr>
                        <td>#<?= $s['id'] ?></td>
                        <td><?= htmlspecialchars($s['student_name'] ?? 'N/A') ?></td>
                        <td><?= htmlspecialchars($s['provider_name'] ?? 'N/A') ?></td>
                        <td><span class="badge-status badge-approved"><?= htmlspecialchars($s['category_name'] ?? 'N/A') ?></span></td>
                        <td>&#8377;<?= number_format($s['service_amount']) ?></td>
                        <td>&#8377;<?= number_format($s['platform_commission']) ?></td>
                        <td><span class="badge-status badge-<?= $s['status'] ?>"><?= ucfirst(str_replace('_', ' ', $s['status'])) ?></span></td>
                        <td><?= date('d M Y', strtotime($s['created_at'])) ?></td>
                        <td>
                            <button class="btn btn-sm btn-outline-info btn-action" onclick="viewService(<?= $s['id'] ?>)" title="View"><i class="fas fa-eye"></i></button>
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

<div class="modal fade" id="serviceModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Service Request Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="serviceModalBody">
                <div class="text-center py-4"><div class="spinner-grow"></div></div>
            </div>
        </div>
    </div>
</div>

<script>
function viewService(id) {
    const modal = new bootstrap.Modal(document.getElementById('serviceModal'));
    document.getElementById('serviceModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/service_detail.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const s = data.data;
                document.getElementById('serviceModalBody').innerHTML = `
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">ID</span><span class="detail-value">#${s.id}</span></div>
                        <div class="detail-item"><span class="detail-label">Title</span><span class="detail-value">${escapeHtml(s.title || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Category</span><span class="detail-value">${escapeHtml(s.category_name || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Status</span><span class="detail-value"><span class="badge-status badge-${s.status}">${escapeHtml((s.status || '').replace('_', ' '))}</span></span></div>
                        <div class="detail-item"><span class="detail-label">Description</span><span class="detail-value">${escapeHtml(s.description || 'No description')}</span></div>
                        <div class="detail-item"><span class="detail-label">Amount</span><span class="detail-value fw-bold">&#8377;${Number(s.service_amount || 0).toLocaleString()}</span></div>
                        <div class="detail-item"><span class="detail-label">Commission</span><span class="detail-value">&#8377;${Number(s.platform_commission || 0).toLocaleString()}</span></div>
                        <div class="detail-item"><span class="detail-label">Date</span><span class="detail-value">${new Date(s.created_at).toLocaleDateString()}</span></div>
                    </div>
                    <h6 class="fw-bold mt-3 mb-2"><i class="fas fa-user-graduate me-2 text-success"></i>Student Info</h6>
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">Name</span><span class="detail-value">${escapeHtml(s.student_name || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Email</span><span class="detail-value">${escapeHtml(s.student_email || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Phone</span><span class="detail-value">${escapeHtml(s.student_phone || 'N/A')}</span></div>
                    </div>
                    <h6 class="fw-bold mt-3 mb-2"><i class="fas fa-tools me-2 text-warning"></i>Provider Info</h6>
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">Business Name</span><span class="detail-value">${escapeHtml(s.provider_name || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Email</span><span class="detail-value">${escapeHtml(s.provider_email || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Phone</span><span class="detail-value">${escapeHtml(s.provider_phone || 'N/A')}</span></div>
                    </div>`;
            } else {
                document.getElementById('serviceModalBody').innerHTML = '<div class="alert alert-danger">Failed to load service details</div>';
            }
        })
        .catch(() => {
            document.getElementById('serviceModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>';
        });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$search = $_GET['search'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = "WHERE 1=1";
$params = [];

if ($search !== '') {
    $where .= " AND (c.subject LIKE :search OR c.description LIKE :search2)";
    $params[':search'] = "%{$search}%";
    $params[':search2'] = "%{$search}%";
}
if ($statusFilter !== '') {
    $where .= " AND c.status = :status";
    $params[':status'] = $statusFilter;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM complaints c {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT c.id, c.user_id, c.target_type, c.target_id, c.subject, c.description, c.status, c.admin_remarks, c.created_at,
           u.full_name AS user_name, u.email AS user_email
    FROM complaints c
    LEFT JOIN users u ON c.user_id = u.id
    {$where}
    ORDER BY c.id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$complaints = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-exclamation-triangle me-2 text-warning"></i>All Complaints (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <input type="text" class="form-control" style="max-width:250px" name="search" placeholder="Search subject, description..." value="<?= htmlspecialchars($search) ?>">
                <select class="form-select" style="max-width:160px" name="status">
                    <option value="">All Status</option>
                    <option value="open" <?= $statusFilter === 'open' ? 'selected' : '' ?>>Open</option>
                    <option value="in_review" <?= $statusFilter === 'in_review' ? 'selected' : '' ?>>In Review</option>
                    <option value="resolved" <?= $statusFilter === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                    <option value="closed" <?= $statusFilter === 'closed' ? 'selected' : '' ?>>Closed</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="complaints.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th><th>User</th><th>Target</th><th>Subject</th><th>Status</th><th>Date</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($complaints)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No complaints found</td></tr>
                <?php else: foreach ($complaints as $c): ?>
                    <tr>
                        <td>#<?= $c['id'] ?></td>
                        <td>
                            <strong><?= htmlspecialchars($c['user_name'] ?? 'N/A') ?></strong>
                            <br><small class="text-muted"><?= htmlspecialchars($c['user_email'] ?? '') ?></small>
                        </td>
                        <td><span class="badge-status badge-active"><?= ucfirst($c['target_type']) ?></span></td>
                        <td><?= htmlspecialchars(mb_substr($c['subject'], 0, 40)) ?><?= mb_strlen($c['subject']) > 40 ? '...' : '' ?></td>
                        <td><span class="badge-status badge-<?= $c['status'] === 'open' ? 'pending' : ($c['status'] === 'in_review' ? 'active' : ($c['status'] === 'resolved' ? 'approved' : 'rejected')) ?>"><?= ucfirst(str_replace('_', ' ', $c['status'])) ?></span></td>
                        <td><?= date('d M Y', strtotime($c['created_at'])) ?></td>
                        <td>
                            <button class="btn btn-sm btn-outline-info btn-action" onclick="viewComplaint(<?= $c['id'] ?>)" title="View"><i class="fas fa-eye"></i></button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
    <div class="table-footer">
        <span class="pagination-info">Showing <?= $offset + 1 ?>-<?= min($offset + $perPage, $total) ?> of <?= $total ?></span>
        <nav>
            <ul class="pagination mb-0">
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="javascript:void(0)" onclick="paginate(<?= $page - 1 ?>, 'filterForm')">&laquo;</a>
                </li>
                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <a class="page-link" href="javascript:void(0)" onclick="paginate(<?= $i ?>, 'filterForm')"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="javascript:void(0)" onclick="paginate(<?= $page + 1 ?>, 'filterForm')">&raquo;</a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="complaintModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Complaint Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="complaintModalBody">
                <div class="text-center py-4"><div class="spinner-grow"></div></div>
            </div>
        </div>
    </div>
</div>

<script>
function viewComplaint(id) {
    const modal = new bootstrap.Modal(document.getElementById('complaintModal'));
    document.getElementById('complaintModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/complaint_detail.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const c = data.data;
                const statusBadge = c.status === 'open' ? 'pending' : (c.status === 'in_review' ? 'active' : (c.status === 'resolved' ? 'approved' : 'rejected'));
                document.getElementById('complaintModalBody').innerHTML = `
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">ID</span><span class="detail-value">#${c.id}</span></div>
                        <div class="detail-item"><span class="detail-label">User</span><span class="detail-value">${escapeHtml(c.user_name)} (${escapeHtml(c.user_email)})</span></div>
                        <div class="detail-item"><span class="detail-label">Target</span><span class="detail-value">${escapeHtml(c.target_type)}${c.target_id ? ' #' + c.target_id : ''}</span></div>
                        <div class="detail-item"><span class="detail-label">Subject</span><span class="detail-value">${escapeHtml(c.subject)}</span></div>
                        <div class="detail-item"><span class="detail-label">Status</span><span class="detail-value"><span class="badge-status badge-${statusBadge}">${escapeHtml(c.status.replace('_', ' '))}</span></span></div>
                        <div class="detail-item"><span class="detail-label">Date</span><span class="detail-value">${new Date(c.created_at).toLocaleString()}</span></div>
                    </div>
                    <div class="mt-3">
                        <strong>Message</strong>
                        <div class="border rounded p-3 mt-2 bg-light" style="white-space:pre-wrap">${escapeHtml(c.description)}</div>
                    </div>
                    ${c.admin_remarks ? `<div class="mt-3"><strong>Admin Remarks</strong><div class="border rounded p-3 mt-2 bg-light" style="white-space:pre-wrap">${escapeHtml(c.admin_remarks)}</div></div>` : ''}
                    <hr>
                    <h6 class="fw-bold">Update Complaint</h6>
                    <form id="updateComplaintForm" onsubmit="return submitComplaintUpdate(event, ${c.id})">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Status</label>
                            <select class="form-select" name="status" id="compStatus">
                                <option value="open" ${c.status === 'open' ? 'selected' : ''}>Open</option>
                                <option value="in_review" ${c.status === 'in_review' ? 'selected' : ''}>In Review</option>
                                <option value="resolved" ${c.status === 'resolved' ? 'selected' : ''}>Resolved</option>
                                <option value="closed" ${c.status === 'closed' ? 'selected' : ''}>Closed</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Admin Remarks</label>
                            <textarea class="form-control" name="admin_remarks" id="compRemarks" rows="3" placeholder="Enter admin remarks..."><?= htmlspecialchars($c['admin_remarks'] ?? '') ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm" id="compSubmitBtn"><i class="fas fa-save me-1"></i>Update</button>
                    </form>`;
            } else {
                document.getElementById('complaintModalBody').innerHTML = '<div class="alert alert-danger">Failed to load complaint details</div>';
            }
        })
        .catch(() => {
            document.getElementById('complaintModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>';
        });
}

function submitComplaintUpdate(e, id) {
    e.preventDefault();
    const btn = document.getElementById('compSubmitBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Updating...';
    const fd = csrfAppend(new FormData());
    fd.append('action', 'update_complaint');
    fd.append('complaint_id', id);
    fd.append('status', document.getElementById('compStatus').value);
    fd.append('admin_remarks', document.getElementById('compRemarks').value);
    fetch('/admin/api/actions.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            showToast(data.message, data.success ? 'success' : 'error');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-save me-1"></i>Update';
            if (data.success) setTimeout(() => location.reload(), 800);
        })
        .catch(() => {
            showToast('Error updating complaint', 'error');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-save me-1"></i>Update';
        });
    return false;
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

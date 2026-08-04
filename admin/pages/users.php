<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$search = $_GET['search'] ?? '';
$roleFilter = $_GET['role'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = "WHERE role != 'admin'";
$params = [];

if ($search !== '') {
    $where .= " AND (full_name LIKE :search OR email LIKE :search2 OR phone LIKE :search3)";
    $params[':search'] = "%{$search}%";
    $params[':search2'] = "%{$search}%";
    $params[':search3'] = "%{$search}%";
}
if ($roleFilter !== '') {
    $where .= " AND role = :role";
    $params[':role'] = $roleFilter;
}
if ($statusFilter !== '') {
    $where .= " AND is_active = :is_active";
    $params[':is_active'] = $statusFilter === 'active' ? 1 : 0;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM users {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("SELECT id, full_name, email, phone, role, is_active, is_verified, created_at FROM users {$where} ORDER BY id DESC LIMIT :limit OFFSET :offset");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-users me-2 text-primary"></i>All Users (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <input type="text" class="form-control" style="max-width:250px" name="search" placeholder="Search name, email, phone..." value="<?= htmlspecialchars($search) ?>">
                <select class="form-select" style="max-width:160px" name="role">
                    <option value="">All Roles</option>
                    <option value="student" <?= $roleFilter === 'student' ? 'selected' : '' ?>>Student</option>
                    <option value="citizen" <?= $roleFilter === 'citizen' ? 'selected' : '' ?>>Citizen</option>
                    <option value="owner" <?= $roleFilter === 'owner' ? 'selected' : '' ?>>Owner</option>
                    <option value="service_provider" <?= $roleFilter === 'service_provider' ? 'selected' : '' ?>>Service Provider</option>
                </select>
                <select class="form-select" style="max-width:160px" name="status">
                    <option value="">All Status</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="users.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Status</th><th>Verified</th><th>Joined</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No users found</td></tr>
                <?php else: foreach ($users as $u): ?>
                    <tr>
                        <td>#<?= $u['id'] ?></td>
                        <td><strong><?= htmlspecialchars($u['full_name']) ?></strong></td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td><?= htmlspecialchars($u['phone'] ?? 'N/A') ?></td>
                        <td><span class="badge-status badge-<?= $u['role'] === 'student' || $u['role'] === 'citizen' ? 'approved' : ($u['role'] === 'owner' ? 'active' : 'pending') ?>"><?= ucfirst(str_replace('_', ' ', $u['role'])) ?></span></td>
                        <td><span class="badge-status badge-<?= $u['is_active'] ? 'active' : 'inactive' ?>"><?= $u['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                        <td><span class="badge-status badge-<?= $u['is_verified'] ? 'verified' : 'unverified' ?>"><?= $u['is_verified'] ? 'Yes' : 'No' ?></span></td>
                        <td><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                        <td>
                            <button class="btn btn-sm btn-outline-info btn-action" onclick="viewUser(<?= $u['id'] ?>)" title="View"><i class="fas fa-eye"></i></button>
                            <button class="btn btn-sm btn-outline-<?= $u['is_active'] ? 'warning' : 'success' ?> btn-action" onclick="toggleUserStatus(<?= $u['id'] ?>, '<?= $u['is_active'] ? 'inactive' : 'active' ?>')" title="<?= $u['is_active'] ? 'Deactivate' : 'Activate' ?>"><i class="fas fa-<?= $u['is_active'] ? 'ban' : 'check' ?>"></i></button>
                            <button class="btn btn-sm btn-outline-danger btn-action" onclick="deleteUser(<?= $u['id'] ?>)" title="Delete"><i class="fas fa-trash"></i></button>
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

<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">User Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="userModalBody">
                <div class="text-center py-4"><div class="spinner-grow"></div></div>
            </div>
        </div>
    </div>
</div>

<script>
function viewUser(id) {
    const modal = new bootstrap.Modal(document.getElementById('userModal'));
    document.getElementById('userModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/user_detail.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const u = data.data;
                document.getElementById('userModalBody').innerHTML = `
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">ID</span><span class="detail-value">#${u.id}</span></div>
                        <div class="detail-item"><span class="detail-label">Name</span><span class="detail-value">${escapeHtml(u.full_name)}</span></div>
                        <div class="detail-item"><span class="detail-label">Email</span><span class="detail-value">${escapeHtml(u.email)}</span></div>
                        <div class="detail-item"><span class="detail-label">Phone</span><span class="detail-value">${escapeHtml(u.phone || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Role</span><span class="detail-value">${escapeHtml(u.role)}</span></div>
                        <div class="detail-item"><span class="detail-label">Status</span><span class="detail-value">${u.is_active ? 'Active' : 'Inactive'}</span></div>
                        <div class="detail-item"><span class="detail-label">Verified</span><span class="detail-value">${u.is_verified ? 'Yes' : 'No'}</span></div>
                        <div class="detail-item"><span class="detail-label">Joined</span><span class="detail-value">${new Date(u.created_at).toLocaleDateString()}</span></div>
                    </div>`;
            } else {
                document.getElementById('userModalBody').innerHTML = '<div class="alert alert-danger">Failed to load user details</div>';
            }
        })
        .catch(() => {
            document.getElementById('userModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>';
        });
}

function toggleUserStatus(id, status) {
    confirmAction('Are you sure you want to ' + (status === 'active' ? 'activate' : 'deactivate') + ' this user?', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'update_user_status');
        fd.append('user_id', id);
        fd.append('status', status);
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}

function deleteUser(id) {
    confirmAction('Are you sure you want to delete this user? This cannot be undone.', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'delete_user');
        fd.append('user_id', id);
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

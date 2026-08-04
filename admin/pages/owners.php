<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$search = $_GET['search'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = "WHERE u.role = 'owner'";
$params = [];

if ($search !== '') {
    $where .= " AND (u.full_name LIKE :search OR u.email LIKE :search2 OR u.phone LIKE :search3)";
    $params[':search'] = "%{$search}%";
    $params[':search2'] = "%{$search}%";
    $params[':search3'] = "%{$search}%";
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM users u {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT u.id, u.full_name, u.email, u.phone, u.is_verified, u.is_active, u.created_at,
           (SELECT COUNT(*) FROM properties WHERE owner_id = u.id) AS properties_count,
           (SELECT os.status FROM owner_subscriptions os WHERE os.owner_id = u.id AND os.status = 'active' ORDER BY os.end_date DESC LIMIT 1) AS subscription_status
    FROM users u
    {$where}
    ORDER BY u.id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$owners = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-id-badge me-2 text-primary"></i>All Owners (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <input type="text" class="form-control" style="max-width:300px" name="search" placeholder="Search name, email, phone..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Search</button>
                <a href="owners.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Verified</th><th>Active</th><th>Subscription</th><th>Properties</th><th>Joined</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($owners)): ?>
                    <tr><td colspan="10" class="text-center text-muted py-4">No owners found</td></tr>
                <?php else: foreach ($owners as $o): ?>
                    <tr>
                        <td>#<?= $o['id'] ?></td>
                        <td><strong><?= htmlspecialchars($o['full_name']) ?></strong></td>
                        <td><?= htmlspecialchars($o['email']) ?></td>
                        <td><?= htmlspecialchars($o['phone'] ?? 'N/A') ?></td>
                        <td><span class="badge-status badge-<?= $o['is_verified'] ? 'verified' : 'unverified' ?>"><?= $o['is_verified'] ? 'Verified' : 'Unverified' ?></span></td>
                        <td><span class="badge-status badge-<?= $o['is_active'] ? 'active' : 'inactive' ?>"><?= $o['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                        <td><span class="badge-status badge-<?= ($o['subscription_status'] ?? '') === 'active' ? 'active' : 'inactive' ?>"><?= ucfirst($o['subscription_status'] ?? 'None') ?></span></td>
                        <td><?= $o['properties_count'] ?></td>
                        <td><?= date('d M Y', strtotime($o['created_at'])) ?></td>
                        <td>
                            <button class="btn btn-sm btn-outline-info btn-action" onclick="viewOwner(<?= $o['id'] ?>)" title="View"><i class="fas fa-eye"></i></button>
                            <button class="btn btn-sm btn-outline-success btn-action" onclick="viewOwnerProperties(<?= $o['id'] ?>)" title="View Properties"><i class="fas fa-building"></i></button>
                            <?php if (!$o['is_verified']): ?>
                                <button class="btn btn-sm btn-outline-primary btn-action" onclick="verifyOwner(<?= $o['id'] ?>)" title="Verify"><i class="fas fa-shield-alt"></i></button>
                            <?php endif; ?>
                            <button class="btn btn-sm btn-outline-<?= $o['is_active'] ? 'warning' : 'success' ?> btn-action" onclick="toggleOwnerStatus(<?= $o['id'] ?>, '<?= $o['is_active'] ? 'inactive' : 'active' ?>')" title="<?= $o['is_active'] ? 'Suspend' : 'Activate' ?>"><i class="fas fa-<?= $o['is_active'] ? 'ban' : 'check' ?>"></i></button>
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

<div class="modal fade" id="ownerModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold">Owner Details</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="ownerModalBody"><div class="text-center py-4"><div class="spinner-grow"></div></div></div>
        </div>
    </div>
</div>

<div class="modal fade" id="ownerPropsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold">Owner Properties</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="ownerPropsModalBody"><div class="text-center py-4"><div class="spinner-grow"></div></div></div>
        </div>
    </div>
</div>

<script>
function viewOwner(id) {
    const modal = new bootstrap.Modal(document.getElementById('ownerModal'));
    document.getElementById('ownerModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/owner_detail.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const o = data.data;
                let subsHtml = 'None';
                if (o.subscription) {
                    subsHtml = `${escapeHtml(o.subscription.plan_name || 'N/A')} - &#8377;${Number(o.subscription.payment_amount || 0).toLocaleString()} (${escapeHtml(o.subscription.status)})<br>Valid: ${new Date(o.subscription.start_date).toLocaleDateString()} to ${new Date(o.subscription.end_date).toLocaleDateString()}`;
                }
                document.getElementById('ownerModalBody').innerHTML = `
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">ID</span><span class="detail-value">#${o.id}</span></div>
                        <div class="detail-item"><span class="detail-label">Name</span><span class="detail-value">${escapeHtml(o.full_name)}</span></div>
                        <div class="detail-item"><span class="detail-label">Email</span><span class="detail-value">${escapeHtml(o.email)}</span></div>
                        <div class="detail-item"><span class="detail-label">Phone</span><span class="detail-value">${escapeHtml(o.phone || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Verified</span><span class="detail-value">${o.is_verified ? 'Yes' : 'No'}</span></div>
                        <div class="detail-item"><span class="detail-label">Active</span><span class="detail-value">${o.is_active ? 'Yes' : 'No'}</span></div>
                        <div class="detail-item"><span class="detail-label">Properties</span><span class="detail-value">${o.properties_count}</span></div>
                        <div class="detail-item"><span class="detail-label">Subscription</span><span class="detail-value">${subsHtml}</span></div>
                        <div class="detail-item"><span class="detail-label">Joined</span><span class="detail-value">${new Date(o.created_at).toLocaleDateString()}</span></div>
                    </div>`;
            } else {
                document.getElementById('ownerModalBody').innerHTML = '<div class="alert alert-danger">Failed to load owner details</div>';
            }
        })
        .catch(() => { document.getElementById('ownerModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>'; });
}

function viewOwnerProperties(id) {
    const modal = new bootstrap.Modal(document.getElementById('ownerPropsModal'));
    document.getElementById('ownerPropsModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/owner_properties.php?owner_id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                let html = '';
                if (data.data.length === 0) {
                    html = '<div class="text-center text-muted py-3">No properties found</div>';
                } else {
                    html = '<div class="table-responsive"><table class="table"><thead><tr><th>ID</th><th>Title</th><th>City</th><th>Rent</th><th>Status</th></tr></thead><tbody>';
                    data.data.forEach(p => {
                        html += `<tr><td>#${p.id}</td><td>${escapeHtml(p.title)}</td><td>${escapeHtml(p.city || 'N/A')}</td><td>&#8377;${Number(p.rent_amount).toLocaleString()}</td><td><span class="badge-status badge-${p.status}">${escapeHtml(p.status)}</span></td></tr>`;
                    });
                    html += '</tbody></table></div>';
                }
                document.getElementById('ownerPropsModalBody').innerHTML = html;
            } else {
                document.getElementById('ownerPropsModalBody').innerHTML = '<div class="alert alert-danger">Failed to load properties</div>';
            }
        })
        .catch(() => { document.getElementById('ownerPropsModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>'; });
}

function verifyOwner(id) {
    confirmAction('Verify this owner?', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'verify_owner');
        fd.append('user_id', id);
        fd.append('status', 'verified');
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}

function toggleOwnerStatus(id, status) {
    confirmAction('Are you sure you want to ' + (status === 'active' ? 'activate' : 'suspend') + ' this owner?', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'update_user_status');
        fd.append('user_id', id);
        fd.append('status', status);
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

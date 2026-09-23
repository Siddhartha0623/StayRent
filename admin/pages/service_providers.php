<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$search = $_GET['search'] ?? '';
$catFilter = $_GET['category'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = "WHERE 1=1";
$params = [];

if ($search !== '') {
    $where .= " AND (sp.business_name LIKE :search OR u.full_name LIKE :search2 OR sp.service_area LIKE :search3)";
    $params[':search'] = "%{$search}%";
    $params[':search2'] = "%{$search}%";
    $params[':search3'] = "%{$search}%";
}
if ($catFilter !== '') {
    // Match providers offering this category — primary OR additional.
    $where .= " AND (sp.category_id = :cat OR EXISTS (SELECT 1 FROM service_provider_services sps WHERE sps.provider_id = sp.id AND sps.service_category_id = :cat))";
    $params[':cat'] = (int)$catFilter;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM service_providers sp JOIN users u ON sp.user_id = u.id {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT sp.id, sp.user_id, sp.business_name, sc.name AS category_name, sp.service_area, sp.rating, sp.total_services_completed, sp.is_verified, sp.is_available, sp.is_suspended,
           u.full_name, u.email, u.phone
    FROM service_providers sp
    JOIN users u ON sp.user_id = u.id
    LEFT JOIN service_categories sc ON sp.category_id = sc.id
    {$where}
    ORDER BY sp.id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$providers = $stmt->fetchAll();

$categories = $pdo->query("SELECT id, name FROM service_categories ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);

function provider_cat_icon(string $name): string {
    $icons = [
        'electrician' => '⚡',
        'plumber' => '🔧',
        'carpenter' => '🔨',
        'ac repair' => '❄️',
        'ro repair' => '💧',
        'house cleaning' => '🧹',
        'cleaning' => '🧹',
        'pest control' => '🦟',
        'painting' => '🎨',
        'moving' => '🚚',
        'internet' => '📶',
        'water supplier' => '💧',
        'laundry' => '🧺',
        'gas cylinder delivery' => '🛢️',
        'tv repair' => '📺',
        'home cook' => '🍳',
    ];
    return $icons[strtolower(trim($name))] ?? '🛠️';
}

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-wrench me-2 text-warning"></i>All Service Providers (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <input type="text" class="form-control" style="max-width:250px" name="search" placeholder="Search business, name, area..." value="<?= htmlspecialchars($search) ?>">
                <select class="form-select" style="max-width:180px" name="category">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $catId => $catName): ?>
                        <option value="<?= $catId ?>" <?= $catFilter == $catId ? 'selected' : '' ?>><?= htmlspecialchars($catName) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="service_providers.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table sp-table">
            <colgroup>
                <col style="width:50px">
                <col style="width:125px">
                <col style="width:145px">
                <col style="width:145px">
                <col style="width:110px">
                <col style="width:140px">
                <col style="width:95px">
                <col style="width:115px">
                <col style="width:110px">
                <col style="width:220px">
            </colgroup>
            <thead>
                <tr>
                    <th class="col-center">ID</th>
                    <th>Name</th>
                    <th>Business</th>
                    <th>Category</th>
                    <th>Area</th>
                    <th class="col-center">Rating</th>
                    <th class="col-center">Completed</th>
                    <th class="col-center">Verified</th>
                    <th class="col-center">Available</th>
                    <th class="col-center">Suspended</th>
                    <th class="col-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($providers)): ?>
                    <tr><td colspan="11" class="text-center text-muted py-4">No service providers found</td></tr>
                <?php else: foreach ($providers as $sp): $rating = (float)($sp['rating'] ?? 0); $stars = (int)round($rating); ?>
                    <tr>
                        <td class="col-center">#<?= $sp['id'] ?></td>
                        <td><strong><?= htmlspecialchars($sp['full_name']) ?></strong></td>
                        <td><?= htmlspecialchars($sp['business_name'] ?? 'N/A') ?></td>
                        <td><span class="badge-status badge-cat"><span class="badge-ico"><?= provider_cat_icon($sp['category_name'] ?? '') ?></span><?= htmlspecialchars($sp['category_name'] ?? 'N/A') ?></span></td>
                        <td><?= htmlspecialchars($sp['service_area'] ?? 'N/A') ?></td>
                        <td class="rating-cell col-center">
                            <span class="star-rating">
                                <?= str_repeat('<i class="fas fa-star"></i>', $stars) ?><?= str_repeat('<i class="fas fa-star empty"></i>', max(0, 5 - $stars)) ?>
                                <span class="rating-value"><?= number_format($rating, 1) ?></span>
                            </span>
                        </td>
                        <td class="col-center"><?= $sp['total_services_completed'] ?? 0 ?></td>
                        <td class="col-center"><span class="badge-status badge-<?= $sp['is_verified'] ? 'verified' : 'unverified' ?>"><?= $sp['is_verified'] ? '✔ Verified' : '✖ Not Verified' ?></span></td>
                        <td class="col-center"><span class="badge-status badge-<?= $sp['is_available'] ? 'active' : 'inactive' ?>"><?= $sp['is_available'] ? '🟢 Available' : '⚫ Offline' ?></span></td>
                        <td class="col-center"><span class="badge-status badge-<?= $sp['is_suspended'] ? 'suspended' : 'active' ?>"><?= $sp['is_suspended'] ? '⛔ Suspended' : '✔ Active' ?></span></td>
                        <td class="col-center actions-cell">
                            <button class="btn btn-sm btn-outline-info btn-action" onclick="viewProvider(<?= $sp['id'] ?>)" title="View"><i class="fas fa-eye"></i></button>
                            <?php if (!$sp['is_verified']): ?>
                                <button class="btn btn-sm btn-outline-success btn-action" onclick="verifyProvider(<?= $sp['id'] ?>)" title="Verify"><i class="fas fa-check"></i></button>
                            <?php endif; ?>
                            <button class="btn btn-sm btn-outline-<?= $sp['is_available'] ? 'warning' : 'success' ?> btn-action" onclick="toggleProviderStatus(<?= $sp['id'] ?>, '<?= $sp['is_available'] ? 'inactive' : 'active' ?>')" title="<?= $sp['is_available'] ? 'Deactivate' : 'Activate' ?>"><i class="fas fa-<?= $sp['is_available'] ? 'ban' : 'check' ?>"></i></button>
                            <button class="btn btn-sm btn-outline-<?= $sp['is_suspended'] ? 'success' : 'danger' ?> btn-action" onclick="suspendProvider(<?= $sp['id'] ?>, <?= $sp['is_suspended'] ? 'false' : 'true' ?>)" title="<?= $sp['is_suspended'] ? 'Reactivate' : 'Suspend' ?>"><i class="fas fa-<?= $sp['is_suspended'] ? 'play-circle' : 'user-slash' ?>"></i></button>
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

<div class="modal fade" id="providerModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold">Provider Details</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="providerModalBody"><div class="text-center py-4"><div class="spinner-grow"></div></div></div>
        </div>
    </div>
</div>

<script>
function viewProvider(id) {
    const modal = new bootstrap.Modal(document.getElementById('providerModal'));
    document.getElementById('providerModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/provider_detail.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const sp = data.data;
                document.getElementById('providerModalBody').innerHTML = `
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">ID</span><span class="detail-value">#${sp.id}</span></div>
                        <div class="detail-item"><span class="detail-label">Name</span><span class="detail-value">${escapeHtml(sp.full_name || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Email</span><span class="detail-value">${escapeHtml(sp.email || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Phone</span><span class="detail-value">${escapeHtml(sp.phone || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Business</span><span class="detail-value">${escapeHtml(sp.business_name || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Category</span><span class="detail-value">${escapeHtml(sp.category_name || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Area</span><span class="detail-value">${escapeHtml(sp.service_area || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Rating</span><span class="detail-value">${generateStars(sp.rating || 0)} (${sp.rating || 0})</span></div>
                        <div class="detail-item"><span class="detail-label">Services Completed</span><span class="detail-value">${sp.total_services_completed || 0}</span></div>
                        <div class="detail-item"><span class="detail-label">Verified</span><span class="detail-value">${sp.is_verified ? 'Yes' : 'No'}</span></div>
                        <div class="detail-item"><span class="detail-label">Available</span><span class="detail-value">${sp.is_available ? 'Yes' : 'No'}</span></div>
                        <div class="detail-item"><span class="detail-label">Suspended</span><span class="detail-value">${sp.is_suspended ? 'Yes' : 'No'}</span></div>
                    </div>`;
            } else {
                document.getElementById('providerModalBody').innerHTML = '<div class="alert alert-danger">Failed to load provider details</div>';
            }
        })
        .catch(() => { document.getElementById('providerModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>'; });
}

function verifyProvider(id) {
    confirmAction('Verify this service provider?', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'verify_service_provider');
        fd.append('provider_id', id);
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}

function toggleProviderStatus(id, status) {
    confirmAction('Change provider availability to ' + status + '?', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'update_provider_status');
        fd.append('provider_id', id);
        fd.append('status', status);
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}

function suspendProvider(id, suspending) {
    confirmAction((suspending ? 'Suspend this provider? They will be hidden from the marketplace and logged out.' : 'Reactivate this provider?'), () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', suspending ? 'suspend_service_provider' : 'unsuspend_service_provider');
        fd.append('provider_id', id);
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$search = $_GET['search'] ?? '';
$typeFilter = $_GET['property_type'] ?? '';
$roomFilter = $_GET['room_type'] ?? '';
$availFilter = $_GET['availability'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = "WHERE 1=1";
$params = [];

if ($search !== '') {
    $where .= " AND (p.title LIKE :search OR p.city LIKE :search2)";
    $params[':search'] = "%{$search}%";
    $params[':search2'] = "%{$search}%";
}
if ($typeFilter !== '') {
    $where .= " AND pt.slug = :ptype";
    $params[':ptype'] = $typeFilter;
}
if ($roomFilter !== '') {
    $where .= " AND rt.slug = :rtype";
    $params[':rtype'] = $roomFilter;
}
if ($availFilter !== '') {
    $where .= " AND p.is_available = :avail";
    $params[':avail'] = $availFilter === 'available' ? 1 : 0;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM properties p LEFT JOIN property_types pt ON p.property_type_id = pt.id LEFT JOIN room_types rt ON p.room_type_id = rt.id {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT p.id, p.title, pt.name AS property_type, rt.name AS room_type, p.city, p.rent_amount, p.status, p.is_available, p.created_at,
           u.full_name AS owner_name
    FROM properties p
    LEFT JOIN property_types pt ON p.property_type_id = pt.id
    LEFT JOIN room_types rt ON p.room_type_id = rt.id
    LEFT JOIN users u ON p.owner_id = u.id
    {$where}
    ORDER BY p.id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$properties = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-building me-2 text-success"></i>All Properties (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <input type="text" class="form-control" style="max-width:220px" name="search" placeholder="Search title, city..." value="<?= htmlspecialchars($search) ?>">
                <select class="form-select" style="max-width:160px" name="property_type">
                    <option value="">All Types</option>
                    <option value="apartment" <?= $typeFilter === 'apartment' ? 'selected' : '' ?>>Apartment</option>
                    <option value="house" <?= $typeFilter === 'house' ? 'selected' : '' ?>>House</option>
                    <option value="villa" <?= $typeFilter === 'villa' ? 'selected' : '' ?>>Villa</option>
                    <option value="pg" <?= $typeFilter === 'pg' ? 'selected' : '' ?>>PG</option>
                    <option value="hostel" <?= $typeFilter === 'hostel' ? 'selected' : '' ?>>Hostel</option>
                </select>
                <select class="form-select" style="max-width:160px" name="room_type">
                    <option value="">All Room Types</option>
                    <option value="single" <?= $roomFilter === 'single' ? 'selected' : '' ?>>Single</option>
                    <option value="double" <?= $roomFilter === 'double' ? 'selected' : '' ?>>Double</option>
                    <option value="shared" <?= $roomFilter === 'shared' ? 'selected' : '' ?>>Shared</option>
                    <option value="studio" <?= $roomFilter === 'studio' ? 'selected' : '' ?>>Studio</option>
                </select>
                <select class="form-select" style="max-width:160px" name="availability">
                    <option value="">All Availability</option>
                    <option value="available" <?= $availFilter === 'available' ? 'selected' : '' ?>>Available</option>
                    <option value="booked" <?= $availFilter === 'booked' ? 'selected' : '' ?>>Unavailable</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="properties.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>ID</th><th>Title</th><th>Owner</th><th>Type</th><th>Room</th><th>City</th><th>Rent</th><th>Status</th><th>Listed</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($properties)): ?>
                    <tr><td colspan="10" class="text-center text-muted py-4">No properties found</td></tr>
                <?php else: foreach ($properties as $p): ?>
                    <tr>
                        <td>#<?= $p['id'] ?></td>
                        <td><strong><?= htmlspecialchars($p['title']) ?></strong></td>
                        <td><?= htmlspecialchars($p['owner_name'] ?? 'N/A') ?></td>
                        <td><span class="badge-status badge-approved"><?= ucfirst($p['property_type'] ?? 'N/A') ?></span></td>
                        <td><?= ucfirst($p['room_type'] ?? 'N/A') ?></td>
                        <td><?= htmlspecialchars($p['city'] ?? 'N/A') ?></td>
                        <td>&#8377;<?= number_format($p['rent_amount']) ?></td>
                        <td><span class="badge-status badge-<?= $p['status'] ?>"><?= ucfirst($p['status']) ?></span></td>
                        <td><?= date('d M Y', strtotime($p['created_at'])) ?></td>
                        <td>
                            <button class="btn btn-sm btn-outline-info btn-action" onclick="viewProperty(<?= $p['id'] ?>)" title="View"><i class="fas fa-eye"></i></button>
                            <?php if ($p['status'] !== 'active'): ?>
                                <button class="btn btn-sm btn-outline-success btn-action" onclick="updatePropertyStatus(<?= $p['id'] ?>, 'active')" title="Approve"><i class="fas fa-check"></i></button>
                            <?php endif; ?>
                            <?php if ($p['status'] !== 'rejected'): ?>
                                <button class="btn btn-sm btn-outline-warning btn-action" onclick="updatePropertyStatus(<?= $p['id'] ?>, 'rejected')" title="Reject"><i class="fas fa-ban"></i></button>
                            <?php endif; ?>
                            <button class="btn btn-sm btn-outline-danger btn-action" onclick="deleteProperty(<?= $p['id'] ?>)" title="Delete"><i class="fas fa-trash"></i></button>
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
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="javascript:void(0)" onclick="paginate(<?= $page - 1 ?>, 'filterForm')">&laquo;</a></li>
                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="javascript:void(0)" onclick="paginate(<?= $i ?>, 'filterForm')"><?= $i ?></a></li>
                <?php endfor; ?>
                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="javascript:void(0)" onclick="paginate(<?= $page + 1 ?>, 'filterForm')">&raquo;</a></li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="propertyModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold">Property Details</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="propertyModalBody"><div class="text-center py-4"><div class="spinner-grow"></div></div></div>
        </div>
    </div>
</div>

<script>
function viewProperty(id) {
    const modal = new bootstrap.Modal(document.getElementById('propertyModal'));
    document.getElementById('propertyModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/property_detail.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const p = data.data;
                let imagesHtml = '';
                if (p.images && p.images.length > 0) {
                    imagesHtml = '<div class="mt-3"><strong>Images:</strong><div class="d-flex gap-2 mt-2 flex-wrap">';
                    p.images.forEach(img => {
                        const imgUrl = img.startsWith('http') ? img : '/uploads/' + img;
                        imagesHtml += `<img src="${imgUrl}" class="rounded" style="width:100px;height:75px;object-fit:cover;cursor:pointer" onclick="zoomImage('${imgUrl}')" onerror="this.style.display='none'">`;
                    });
                    imagesHtml += '</div></div>';
                }
                document.getElementById('propertyModalBody').innerHTML = `
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">ID</span><span class="detail-value">#${p.id}</span></div>
                        <div class="detail-item"><span class="detail-label">Title</span><span class="detail-value">${escapeHtml(p.title)}</span></div>
                        <div class="detail-item"><span class="detail-label">Owner</span><span class="detail-value">${escapeHtml(p.owner_name || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Type</span><span class="detail-value">${escapeHtml(p.property_type || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Room Type</span><span class="detail-value">${escapeHtml(p.room_type || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">City</span><span class="detail-value">${escapeHtml(p.city || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Address</span><span class="detail-value">${escapeHtml(p.address || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Rent</span><span class="detail-value">&#8377;${Number(p.rent_amount || 0).toLocaleString()}</span></div>
                        <div class="detail-item"><span class="detail-label">Security Deposit</span><span class="detail-value">&#8377;${Number(p.deposit_amount || 0).toLocaleString()}</span></div>
                        <div class="detail-item"><span class="detail-label">Status</span><span class="detail-value">${escapeHtml(p.status)}</span></div>
                        <div class="detail-item"><span class="detail-label">Available</span><span class="detail-value">${p.is_available ? 'Yes' : 'No'}</span></div>
                        <div class="detail-item"><span class="detail-label">Description</span><span class="detail-value">${escapeHtml(p.description || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Listed</span><span class="detail-value">${new Date(p.created_at).toLocaleDateString()}</span></div>
                    </div>${imagesHtml}`;
            } else {
                document.getElementById('propertyModalBody').innerHTML = '<div class="alert alert-danger">Failed to load property details</div>';
            }
        })
        .catch(() => { document.getElementById('propertyModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>'; });
}

function updatePropertyStatus(id, status) {
    confirmAction('Are you sure you want to ' + status + ' this property?', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'update_property_status');
        fd.append('property_id', id);
        fd.append('status', status);
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}

function deleteProperty(id) {
    confirmAction('Are you sure you want to delete this property? This cannot be undone.', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'delete_property');
        fd.append('property_id', id);
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

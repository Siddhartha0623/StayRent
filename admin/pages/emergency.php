<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$statusFilter = $_GET['status'] ?? '';
$typeFilter = $_GET['type'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = "WHERE 1=1";
$params = [];

if ($statusFilter !== '') {
    $where .= " AND ea.status = :status";
    $params[':status'] = $statusFilter;
}
if ($typeFilter !== '') {
    $where .= " AND ea.alert_type = :type";
    $params[':type'] = $typeFilter;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM emergency_alerts ea {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT ea.id, ea.user_id, ea.alert_type, ea.latitude, ea.longitude, ea.message, ea.status, ea.resolved_at, ea.created_at,
           u.full_name AS user_name, u.email AS user_email
    FROM emergency_alerts ea
    LEFT JOIN users u ON ea.user_id = u.id
    {$where}
    ORDER BY ea.id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$alerts = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-bell me-2 text-danger"></i>Emergency Alerts (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <select class="form-select" style="max-width:160px" name="type">
                    <option value="">All Types</option>
                    <option value="sos" <?= $typeFilter === 'sos' ? 'selected' : '' ?>>SOS</option>
                    <option value="fire" <?= $typeFilter === 'fire' ? 'selected' : '' ?>>Fire</option>
                    <option value="medical" <?= $typeFilter === 'medical' ? 'selected' : '' ?>>Medical</option>
                    <option value="theft" <?= $typeFilter === 'theft' ? 'selected' : '' ?>>Theft</option>
                    <option value="other" <?= $typeFilter === 'other' ? 'selected' : '' ?>>Other</option>
                </select>
                <select class="form-select" style="max-width:160px" name="status">
                    <option value="">All Status</option>
                    <option value="sent" <?= $statusFilter === 'sent' ? 'selected' : '' ?>>Sent</option>
                    <option value="acknowledged" <?= $statusFilter === 'acknowledged' ? 'selected' : '' ?>>Acknowledged</option>
                    <option value="resolved" <?= $statusFilter === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="emergency.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th><th>User</th><th>Type</th><th>Location</th><th>Message</th><th>Status</th><th>Date</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($alerts)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No emergency alerts found</td></tr>
                <?php else: foreach ($alerts as $a): ?>
                    <tr>
                        <td>#<?= $a['id'] ?></td>
                        <td>
                            <strong><?= htmlspecialchars($a['user_name'] ?? 'N/A') ?></strong>
                            <br><small class="text-muted"><?= htmlspecialchars($a['user_email'] ?? '') ?></small>
                        </td>
                        <td>
                            <span class="badge-status badge-<?= $a['alert_type'] === 'sos' ? 'rejected' : ($a['alert_type'] === 'fire' ? 'pending' : ($a['alert_type'] === 'medical' ? 'active' : 'approved')) ?>">
                                <i class="fas fa-<?= $a['alert_type'] === 'sos' ? 'exclamation-circle' : ($a['alert_type'] === 'fire' ? 'fire' : ($a['alert_type'] === 'medical' ? 'medkit' : ($a['alert_type'] === 'theft' ? 'user-shield' : 'info-circle'))) ?> me-1"></i>
                                <?= strtoupper($a['alert_type']) ?>
                            </span>
                        </td>
                        <td><small class="text-muted"><?= $a['latitude'] ?>, <?= $a['longitude'] ?></small></td>
                        <td><?= htmlspecialchars(mb_substr($a['message'] ?? '', 0, 40)) ?><?= mb_strlen($a['message'] ?? '') > 40 ? '...' : '' ?></td>
                        <td><span class="badge-status badge-<?= $a['status'] === 'sent' ? 'pending' : ($a['status'] === 'acknowledged' ? 'active' : 'approved') ?>"><?= ucfirst($a['status']) ?></span></td>
                        <td><?= date('d M Y H:i', strtotime($a['created_at'])) ?></td>
                        <td>
                            <button class="btn btn-sm btn-outline-info btn-action" onclick="viewAlert(<?= $a['id'] ?>)" title="View"><i class="fas fa-eye"></i></button>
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

<div class="modal fade" id="alertModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Emergency Alert Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="alertModalBody">
                <div class="text-center py-4"><div class="spinner-grow"></div></div>
            </div>
        </div>
    </div>
</div>

<script>
function viewAlert(id) {
    const modal = new bootstrap.Modal(document.getElementById('alertModal'));
    document.getElementById('alertModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/emergency_detail.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const a = data.data;
                const mapUrl = `https://www.google.com/maps?q=${a.latitude},${a.longitude}`;
                const statusBadge = a.status === 'sent' ? 'pending' : (a.status === 'acknowledged' ? 'active' : 'approved');
                const typeIcon = a.alert_type === 'sos' ? 'exclamation-circle' : (a.alert_type === 'fire' ? 'fire' : (a.alert_type === 'medical' ? 'medkit' : (a.alert_type === 'theft' ? 'user-shield' : 'info-circle')));
                document.getElementById('alertModalBody').innerHTML = `
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">ID</span><span class="detail-value">#${a.id}</span></div>
                        <div class="detail-item"><span class="detail-label">User</span><span class="detail-value">${escapeHtml(a.user_name)} (${escapeHtml(a.user_email)})</span></div>
                        <div class="detail-item"><span class="detail-label">Type</span><span class="detail-value"><i class="fas fa-${typeIcon} me-1"></i>${escapeHtml(a.alert_type.toUpperCase())}</span></div>
                        <div class="detail-item"><span class="detail-label">Location</span><span class="detail-value">${a.latitude}, ${a.longitude} <a href="${mapUrl}" target="_blank" class="ms-2"><i class="fas fa-map-marker-alt me-1"></i>Open in Maps</a></span></div>
                        <div class="detail-item"><span class="detail-label">Status</span><span class="detail-value"><span class="badge-status badge-${statusBadge}">${escapeHtml(a.status)}</span></span></div>
                        <div class="detail-item"><span class="detail-label">Date</span><span class="detail-value">${new Date(a.created_at).toLocaleString()}</span></div>
                        ${a.resolved_at ? `<div class="detail-item"><span class="detail-label">Resolved</span><span class="detail-value">${new Date(a.resolved_at).toLocaleString()}</span></div>` : ''}
                    </div>
                    ${a.message ? `<div class="mt-3"><strong>Message</strong><div class="border rounded p-3 mt-2 bg-light" style="white-space:pre-wrap">${escapeHtml(a.message)}</div></div>` : ''}
                    <hr>
                    <h6 class="fw-bold">Update Status</h6>
                    <form id="updateAlertForm" onsubmit="return submitAlertUpdate(event, ${a.id})">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">New Status</label>
                            <select class="form-select" name="status" id="alertStatus">
                                <option value="sent" ${a.status === 'sent' ? 'selected' : ''}>Sent</option>
                                <option value="acknowledged" ${a.status === 'acknowledged' ? 'selected' : ''}>Acknowledged</option>
                                <option value="resolved" ${a.status === 'resolved' ? 'selected' : ''}>Resolved</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm" id="alertSubmitBtn"><i class="fas fa-save me-1"></i>Update</button>
                    </form>`;
            } else {
                document.getElementById('alertModalBody').innerHTML = '<div class="alert alert-danger">Failed to load alert details</div>';
            }
        })
        .catch(() => {
            document.getElementById('alertModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>';
        });
}

function submitAlertUpdate(e, id) {
    e.preventDefault();
    const btn = document.getElementById('alertSubmitBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Updating...';
    const fd = csrfAppend(new FormData());
    fd.append('action', 'update_emergency_alert');
    fd.append('alert_id', id);
    fd.append('status', document.getElementById('alertStatus').value);
    fetch('/admin/api/actions.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            showToast(data.message, data.success ? 'success' : 'error');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-save me-1"></i>Update';
            if (data.success) setTimeout(() => location.reload(), 800);
        })
        .catch(() => {
            showToast('Error updating alert', 'error');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-save me-1"></i>Update';
        });
    return false;
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

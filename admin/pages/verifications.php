<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$statusFilter = $_GET['status'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = "WHERE 1=1";
$params = [];
if ($statusFilter !== '') {
    $where .= " AND ov.police_verification_status = :status";
    $params[':status'] = $statusFilter;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM owner_verifications ov {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT ov.id, ov.government_id_type, ov.police_verification_status, ov.created_at, ov.verified_at,
           u.full_name AS owner_name, u.email AS owner_email
    FROM owner_verifications ov
    LEFT JOIN users u ON ov.user_id = u.id
    {$where}
    ORDER BY ov.created_at DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$verifications = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-shield-alt me-2 text-danger"></i>Owner Verifications (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <select class="form-select" style="max-width:160px" name="status">
                    <option value="">All Status</option>
                    <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="verified" <?= $statusFilter === 'verified' ? 'selected' : '' ?>>Verified</option>
                    <option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="verifications.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>ID</th><th>Owner</th><th>ID Type</th><th>Submitted</th><th>Verified</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($verifications)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No verification records found</td></tr>
                <?php else: foreach ($verifications as $v): ?>
                    <tr>
                        <td>#<?= $v['id'] ?></td>
                        <td><strong><?= htmlspecialchars($v['owner_name'] ?? 'N/A') ?></strong><br><small class="text-muted"><?= htmlspecialchars($v['owner_email'] ?? '') ?></small></td>
                        <td><span class="badge-status badge-approved"><?= htmlspecialchars($v['government_id_type'] ?? 'N/A') ?></span></td>
                        <td><?= date('d M Y H:i', strtotime($v['created_at'])) ?></td>
                        <td><?= $v['verified_at'] ? date('d M Y H:i', strtotime($v['verified_at'])) : 'N/A' ?></td>
                        <td><span class="badge-status badge-<?= $v['police_verification_status'] === 'verified' ? 'approved' : $v['police_verification_status'] ?>"><?= ucfirst($v['police_verification_status']) ?></span></td>
                        <td>
                            <button class="btn btn-sm btn-outline-info btn-action" onclick="viewVerification(<?= $v['id'] ?>)" title="View Document"><i class="fas fa-eye"></i></button>
                            <?php if ($v['police_verification_status'] === 'pending'): ?>
                                <button class="btn btn-sm btn-outline-success btn-action" onclick="updateVerification(<?= $v['id'] ?>, 'verified')" title="Verify"><i class="fas fa-check"></i></button>
                                <button class="btn btn-sm btn-outline-danger btn-action" onclick="updateVerification(<?= $v['id'] ?>, 'rejected')" title="Reject"><i class="fas fa-times"></i></button>
                            <?php endif; ?>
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

<div class="modal fade" id="verifModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold">Verification Document</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="verifModalBody"><div class="text-center py-4"><div class="spinner-grow"></div></div></div>
        </div>
    </div>
</div>

<script>
function viewVerification(id) {
    const modal = new bootstrap.Modal(document.getElementById('verifModal'));
    document.getElementById('verifModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/verification_detail.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const v = data.data;
                let docHtml = '';
                if (v.government_id_photo) {
                    const docUrl = v.government_id_photo.startsWith('http') ? v.government_id_photo : '/uploads/' + v.government_id_photo;
                    if (/\.(jpg|jpeg|png|gif|webp)$/i.test(v.government_id_photo)) {
                        docHtml = `<div class="mt-3"><strong>Document:</strong><br><img src="${docUrl}" class="img-fluid rounded mt-2" style="max-height:400px;cursor:pointer" onclick="zoomImage('${docUrl}')" onerror="this.parentElement.innerHTML='<p class=text-muted>Image not available</p>'"></div>`;
                    } else {
                        docHtml = `<div class="mt-3"><strong>Document:</strong><br><a href="${docUrl}" target="_blank" class="btn btn-outline-primary btn-sm mt-2"><i class="fas fa-file me-1"></i>View Document</a></div>`;
                    }
                }
                let proofHtml = '';
                if (v.ownership_proof_photo) {
                    const proofUrl = v.ownership_proof_photo.startsWith('http') ? v.ownership_proof_photo : '/uploads/' + v.ownership_proof_photo;
                    if (/\.(jpg|jpeg|png|gif|webp)$/i.test(v.ownership_proof_photo)) {
                        proofHtml = `<div class="mt-3"><strong>Ownership Proof:</strong><br><img src="${proofUrl}" class="img-fluid rounded mt-2" style="max-height:400px;cursor:pointer" onclick="zoomImage('${proofUrl}')" onerror="this.parentElement.innerHTML='<p class=text-muted>Image not available</p>'"></div>`;
                    } else {
                        proofHtml = `<div class="mt-3"><strong>Ownership Proof:</strong><br><a href="${proofUrl}" target="_blank" class="btn btn-outline-primary btn-sm mt-2"><i class="fas fa-file me-1"></i>View Document</a></div>`;
                    }
                }
                document.getElementById('verifModalBody').innerHTML = `
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">ID</span><span class="detail-value">#${v.id}</span></div>
                        <div class="detail-item"><span class="detail-label">Owner</span><span class="detail-value">${escapeHtml(v.owner_name || 'N/A')} (${escapeHtml(v.owner_email || 'N/A')})</span></div>
                        <div class="detail-item"><span class="detail-label">ID Type</span><span class="detail-value">${escapeHtml(v.government_id_type || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">ID Number</span><span class="detail-value">${escapeHtml(v.government_id_number || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Police Verification</span><span class="detail-value">${escapeHtml(v.police_verification_status || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Submitted</span><span class="detail-value">${new Date(v.created_at).toLocaleString()}</span></div>
                        ${v.verified_at ? `<div class="detail-item"><span class="detail-label">Verified</span><span class="detail-value">${new Date(v.verified_at).toLocaleString()}</span></div>` : ''}
                        ${v.admin_remarks ? `<div class="detail-item"><span class="detail-label">Admin Remarks</span><span class="detail-value">${escapeHtml(v.admin_remarks)}</span></div>` : ''}
                    </div>${docHtml}${proofHtml}`;
            } else {
                document.getElementById('verifModalBody').innerHTML = '<div class="alert alert-danger">Failed to load verification details</div>';
            }
        })
        .catch(() => { document.getElementById('verifModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>'; });
}

function updateVerification(id, status) {
    const msg = status === 'verified' ? 'Approve this verification?' : 'Reject this verification?';
    confirmAction(msg, () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'verify_owner');
        fd.append('owner_id', id);
        fd.append('status', status);
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

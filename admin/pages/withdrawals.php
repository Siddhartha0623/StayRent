<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$statusFilter = $_GET['status'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$validStatuses = ['pending', 'processing', 'completed', 'failed', 'cancelled', 'processed', 'rejected'];
$where = "WHERE 1=1";
$params = [];

if ($statusFilter !== '' && in_array($statusFilter, $validStatuses, true)) {
    $where .= " AND wd.status = :status";
    $params[':status'] = $statusFilter;
}

$statsRow = $pdo->query("SELECT
    COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending_total,
    COALESCE(SUM(CASE WHEN status = 'processing' THEN amount ELSE 0 END), 0) AS processing_total,
    COALESCE(SUM(CASE WHEN status IN ('completed','processed') THEN amount ELSE 0 END), 0) AS completed_total,
    COUNT(*) AS total_requests
    FROM provider_withdrawals")->fetch();

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM provider_withdrawals wd {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT wd.*, sp.business_name,
           u.full_name AS provider_name, u.email AS provider_email, u.phone AS provider_phone
    FROM provider_withdrawals wd
    JOIN service_providers sp ON sp.id = wd.provider_id
    JOIN users u ON u.id = sp.user_id
    {$where}
    ORDER BY wd.requested_at DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$withdrawals = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-warning"><i class="fas fa-clock"></i></div>
            <div class="stat-value">&#8377;<?= number_format($statsRow['pending_total'] ?? 0) ?></div>
            <div class="stat-label">Pending</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-info"><i class="fas fa-spinner"></i></div>
            <div class="stat-value">&#8377;<?= number_format($statsRow['processing_total'] ?? 0) ?></div>
            <div class="stat-label">Processing</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-success"><i class="fas fa-check-circle"></i></div>
            <div class="stat-value">&#8377;<?= number_format($statsRow['completed_total'] ?? 0) ?></div>
            <div class="stat-label">Completed / Processed</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-primary"><i class="fas fa-list"></i></div>
            <div class="stat-value"><?= number_format($statsRow['total_requests'] ?? 0) ?></div>
            <div class="stat-label">Total Requests</div>
        </div>
    </div>
</div>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-money-bill-wave me-2 text-success"></i>Provider Withdrawals (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <select class="form-select" style="max-width:160px" name="status">
                    <option value="">All Status</option>
                    <?php foreach (['pending','processing','completed','failed','cancelled','processed','rejected'] as $s): ?>
                        <option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="withdrawals.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Provider</th>
                    <th>Method</th>
                    <th>Details</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Ref ID</th>
                    <th>Requested</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($withdrawals)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No withdrawal requests found</td></tr>
                <?php else: foreach ($withdrawals as $w): ?>
                    <tr>
                        <td>#<?= $w['id'] ?></td>
                        <td>
                            <?= htmlspecialchars($w['provider_name'] ?? 'N/A') ?><br>
                            <small class="text-muted"><?= htmlspecialchars($w['business_name'] ?? '') ?></small>
                        </td>
                        <td><span class="badge-status badge-<?= ($w['method'] ?? 'bank') === 'upi' ? 'info' : 'cat' ?>"><?= strtoupper($w['method'] ?? 'bank') ?></span></td>
                        <td>
                            <?php if (($w['method'] ?? 'bank') === 'upi'): ?>
                                <small><?= htmlspecialchars($w['upi_id'] ?? 'N/A') ?></small>
                            <?php else: ?>
                                <small><?= htmlspecialchars($w['bank_name'] ?? '') ?> | <?= htmlspecialchars($w['ifsc_code'] ?? '') ?></small><br>
                                <small class="text-muted"><?= htmlspecialchars($w['account_holder'] ?? '') ?> | <?= htmlspecialchars($w['account_number'] ?? '') ?></small>
                            <?php endif; ?>
                        </td>
                        <td><strong>&#8377;<?= number_format((float)$w['amount'], 2) ?></strong></td>
                        <td><span class="badge-status badge-<?= $w['status'] ?>"><?= ucfirst(str_replace('_', ' ', $w['status'])) ?></span></td>
                        <td><?= htmlspecialchars($w['reference_id'] ?? '-') ?></td>
                        <td><small><?= date('d M Y', strtotime($w['requested_at'])) ?></small></td>
                        <td class="actions-cell">
                            <?php if ($w['status'] === 'pending'): ?>
                                <button class="btn btn-sm btn-outline-success btn-action" onclick="approveWithdrawal(<?= $w['id'] ?>)" title="Approve (move to processing)"><i class="fas fa-check"></i></button>
                                <button class="btn btn-sm btn-outline-danger btn-action" onclick="rejectWithdrawal(<?= $w['id'] ?>)" title="Reject"><i class="fas fa-times"></i></button>
                                <button class="btn btn-sm btn-outline-secondary btn-action" onclick="cancelWithdrawal(<?= $w['id'] ?>)" title="Cancel"><i class="fas fa-ban"></i></button>
                            <?php elseif ($w['status'] === 'processing'): ?>
                                <button class="btn btn-sm btn-outline-success btn-action" onclick="completeWithdrawal(<?= $w['id'] ?>)" title="Mark completed"><i class="fas fa-flag-checkered"></i></button>
                                <button class="btn btn-sm btn-outline-warning btn-action" onclick="failWithdrawal(<?= $w['id'] ?>)" title="Mark failed (refund)"><i class="fas fa-exclamation-triangle"></i></button>
                            <?php else: ?>
                                <span class="text-muted">-</span>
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

<div class="modal fade" id="completeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold">Complete Withdrawal</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" id="completeWdId">
                <div class="mb-3">
                    <label class="form-label fw-bold">Reference / Transaction ID *</label>
                    <input type="text" class="form-control" id="completeRefId" placeholder="e.g. UPI-REF-12345 or NEFT-67890">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Remark (optional)</label>
                    <textarea class="form-control" id="completeRemark" rows="2" placeholder="Any note for the provider"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-success" onclick="submitComplete()">Mark Completed</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="remarkModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold" id="remarkModalTitle">Remark</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" id="remarkWdId">
                <input type="hidden" id="remarkAction">
                <div class="mb-3">
                    <label class="form-label fw-bold">Remark *</label>
                    <textarea class="form-control" id="remarkText" rows="3" placeholder="Reason for this action"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-danger" onclick="submitRemark()" id="remarkSubmitBtn">Submit</button>
            </div>
        </div>
    </div>
</div>

<script>
function approveWithdrawal(id) {
    confirmAction('Approve this withdrawal? (status -> processing)', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'approve');
        fd.append('id', id);
        fetch('/api/admin/withdrawals.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}

function rejectWithdrawal(id) {
    document.getElementById('remarkWdId').value = id;
    document.getElementById('remarkAction').value = 'reject';
    document.getElementById('remarkModalTitle').textContent = 'Reject Withdrawal';
    document.getElementById('remarkText').value = '';
    document.getElementById('remarkSubmitBtn').className = 'btn btn-danger';
    new bootstrap.Modal(document.getElementById('remarkModal')).show();
}

function cancelWithdrawal(id) {
    document.getElementById('remarkWdId').value = id;
    document.getElementById('remarkAction').value = 'cancel';
    document.getElementById('remarkModalTitle').textContent = 'Cancel Withdrawal';
    document.getElementById('remarkText').value = '';
    document.getElementById('remarkSubmitBtn').className = 'btn btn-danger';
    new bootstrap.Modal(document.getElementById('remarkModal')).show();
}

function failWithdrawal(id) {
    document.getElementById('remarkWdId').value = id;
    document.getElementById('remarkAction').value = 'fail';
    document.getElementById('remarkModalTitle').textContent = 'Mark Withdrawal Failed';
    document.getElementById('remarkText').value = '';
    document.getElementById('remarkSubmitBtn').className = 'btn btn-warning';
    new bootstrap.Modal(document.getElementById('remarkModal')).show();
}

function completeWithdrawal(id) {
    document.getElementById('completeWdId').value = id;
    document.getElementById('completeRefId').value = '';
    document.getElementById('completeRemark').value = '';
    new bootstrap.Modal(document.getElementById('completeModal')).show();
}

function submitRemark() {
    const id = document.getElementById('remarkWdId').value;
    const action = document.getElementById('remarkAction').value;
    const remark = document.getElementById('remarkText').value.trim();
    if (!remark) { showToast('Remark is required', 'error'); return; }
    const fd = csrfAppend(new FormData());
    fd.append('action', action);
    fd.append('id', id);
    fd.append('remark', remark);
    fetch('/api/admin/withdrawals.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
}

function submitComplete() {
    const id = document.getElementById('completeWdId').value;
    const ref = document.getElementById('completeRefId').value.trim();
    const remark = document.getElementById('completeRemark').value.trim();
    if (!ref) { showToast('Reference ID is required', 'error'); return; }
    const fd = csrfAppend(new FormData());
    fd.append('action', 'complete');
    fd.append('id', id);
    fd.append('reference_id', ref);
    if (remark) fd.append('remark', remark);
    fetch('/api/admin/withdrawals.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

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
    $where .= " AND (p.title LIKE :search OR s.full_name LIKE :search2 OR o.full_name LIKE :search3)";
    $params[':search'] = "%{$search}%";
    $params[':search2'] = "%{$search}%";
    $params[':search3'] = "%{$search}%";
}
if ($statusFilter !== '') {
    $where .= " AND b.status = :status";
    $params[':status'] = $statusFilter;
}

$countStmt = $pdo->prepare("
    SELECT COUNT(*) FROM bookings b
    LEFT JOIN properties p ON b.property_id = p.id
    LEFT JOIN users s ON b.student_id = s.id
    LEFT JOIN users o ON b.owner_id = o.id
    {$where}
");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT b.id, b.start_date, b.end_date, b.total_amount, b.status, b.created_at,
           p.title AS property_title,
           s.full_name AS student_name,
           o.full_name AS owner_name
    FROM bookings b
    LEFT JOIN properties p ON b.property_id = p.id
    LEFT JOIN users s ON b.student_id = s.id
    LEFT JOIN users o ON b.owner_id = o.id
    {$where}
    ORDER BY b.id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$bookings = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-calendar-check me-2 text-info"></i>All Bookings (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <input type="text" class="form-control" style="max-width:250px" name="search" placeholder="Search property, student, owner..." value="<?= htmlspecialchars($search) ?>">
                <select class="form-select" style="max-width:160px" name="status">
                    <option value="">All Status</option>
                    <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="confirmed" <?= $statusFilter === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="cancelled" <?= $statusFilter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="bookings.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>ID</th><th>Property</th><th>Student</th><th>Owner</th><th>Check-in</th><th>Check-out</th><th>Amount</th><th>Status</th><th>Created</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($bookings)): ?>
                    <tr><td colspan="10" class="text-center text-muted py-4">No bookings found</td></tr>
                <?php else: foreach ($bookings as $b): ?>
                    <tr>
                        <td>#<?= $b['id'] ?></td>
                        <td><strong><?= htmlspecialchars($b['property_title'] ?? 'N/A') ?></strong></td>
                        <td><?= htmlspecialchars($b['student_name'] ?? 'N/A') ?></td>
                        <td><?= htmlspecialchars($b['owner_name'] ?? 'N/A') ?></td>
                        <td><?= $b['start_date'] ? date('d M Y', strtotime($b['start_date'])) : 'N/A' ?></td>
                        <td><?= $b['end_date'] ? date('d M Y', strtotime($b['end_date'])) : 'N/A' ?></td>
                        <td>&#8377;<?= number_format($b['total_amount']) ?></td>
                        <td><span class="badge-status badge-<?= $b['status'] ?>"><?= ucfirst($b['status']) ?></span></td>
                        <td><?= date('d M Y', strtotime($b['created_at'])) ?></td>
                        <td>
                            <button class="btn btn-sm btn-outline-info btn-action" onclick="viewBooking(<?= $b['id'] ?>)" title="View"><i class="fas fa-eye"></i></button>
                            <?php if ($b['status'] === 'pending'): ?>
                                <button class="btn btn-sm btn-outline-success btn-action" onclick="updateBookingStatus(<?= $b['id'] ?>, 'confirmed')" title="Confirm"><i class="fas fa-check"></i></button>
                            <?php endif; ?>
                            <?php if (in_array($b['status'], ['pending', 'confirmed'])): ?>
                                <button class="btn btn-sm btn-outline-danger btn-action" onclick="updateBookingStatus(<?= $b['id'] ?>, 'cancelled')" title="Cancel"><i class="fas fa-times"></i></button>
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

<div class="modal fade" id="bookingModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Booking Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="bookingModalBody">
                <div class="text-center py-4"><div class="spinner-grow"></div></div>
            </div>
        </div>
    </div>
</div>

<script>
function viewBooking(id) {
    const modal = new bootstrap.Modal(document.getElementById('bookingModal'));
    document.getElementById('bookingModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/booking_detail.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const b = data.data;
                document.getElementById('bookingModalBody').innerHTML = `
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">ID</span><span class="detail-value">#${b.id}</span></div>
                        <div class="detail-item"><span class="detail-label">Status</span><span class="detail-value"><span class="badge-status badge-${b.status}">${escapeHtml(b.status)}</span></span></div>
                        <div class="detail-item"><span class="detail-label">Created</span><span class="detail-value">${new Date(b.created_at).toLocaleDateString()}</span></div>
                    </div>
                    <h6 class="fw-bold mt-3 mb-2"><i class="fas fa-home me-2 text-primary"></i>Property Info</h6>
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">Property</span><span class="detail-value">${escapeHtml(b.property_title || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">City</span><span class="detail-value">${escapeHtml(b.property_city || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Address</span><span class="detail-value">${escapeHtml(b.property_address || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Rent</span><span class="detail-value">&#8377;${Number(b.property_rent || 0).toLocaleString()}</span></div>
                    </div>
                    <h6 class="fw-bold mt-3 mb-2"><i class="fas fa-user-graduate me-2 text-success"></i>Student Info</h6>
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">Name</span><span class="detail-value">${escapeHtml(b.student_name || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Email</span><span class="detail-value">${escapeHtml(b.student_email || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Phone</span><span class="detail-value">${escapeHtml(b.student_phone || 'N/A')}</span></div>
                    </div>
                    <h6 class="fw-bold mt-3 mb-2"><i class="fas fa-user me-2 text-warning"></i>Owner Info</h6>
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">Name</span><span class="detail-value">${escapeHtml(b.owner_name || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Email</span><span class="detail-value">${escapeHtml(b.owner_email || 'N/A')}</span></div>
                        <div class="detail-item"><span class="detail-label">Phone</span><span class="detail-value">${escapeHtml(b.owner_phone || 'N/A')}</span></div>
                    </div>
                    <h6 class="fw-bold mt-3 mb-2"><i class="fas fa-calendar me-2 text-info"></i>Booking Info</h6>
                    <div class="detail-list">
                        <div class="detail-item"><span class="detail-label">Check-in</span><span class="detail-value">${b.start_date ? new Date(b.start_date).toLocaleDateString() : 'N/A'}</span></div>
                        <div class="detail-item"><span class="detail-label">Check-out</span><span class="detail-value">${b.end_date ? new Date(b.end_date).toLocaleDateString() : 'N/A'}</span></div>
                        <div class="detail-item"><span class="detail-label">Amount</span><span class="detail-value fw-bold">&#8377;${Number(b.total_amount || 0).toLocaleString()}</span></div>
                        <div class="detail-item"><span class="detail-label">Notes</span><span class="detail-value">${escapeHtml(b.notes || 'No notes')}</span></div>
                    </div>`;
            } else {
                document.getElementById('bookingModalBody').innerHTML = '<div class="alert alert-danger">Failed to load booking details</div>';
            }
        })
        .catch(() => {
            document.getElementById('bookingModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>';
        });
}

function updateBookingStatus(id, status) {
    confirmAction('Are you sure you want to ' + status + ' this booking?', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'update_booking_status');
        fd.append('booking_id', id);
        fd.append('status', status);
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

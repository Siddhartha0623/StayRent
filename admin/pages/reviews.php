<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$search = $_GET['search'] ?? '';
$ratingFilter = $_GET['rating'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = "WHERE 1=1";
$params = [];
if ($search !== '') {
    $where .= " AND (p.title LIKE :search OR u.full_name LIKE :search2)";
    $params[':search'] = "%{$search}%";
    $params[':search2'] = "%{$search}%";
}
if ($ratingFilter !== '') {
    $where .= " AND r.rating = :rating";
    $params[':rating'] = (int)$ratingFilter;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM reviews r {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT r.id, r.rating, r.comment, r.created_at,
           p.title AS property_title,
           u.full_name AS student_name
    FROM reviews r
    LEFT JOIN properties p ON r.property_id = p.id
    LEFT JOIN users u ON r.student_id = u.id
    {$where}
    ORDER BY r.created_at DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$reviews = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-star me-2 text-warning"></i>All Reviews (<?= $total ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <input type="text" class="form-control" style="max-width:250px" name="search" placeholder="Search property, student name..." value="<?= htmlspecialchars($search) ?>">
                <select class="form-select" style="max-width:160px" name="rating">
                    <option value="">All Ratings</option>
                    <option value="5" <?= $ratingFilter === '5' ? 'selected' : '' ?>>5 Stars</option>
                    <option value="4" <?= $ratingFilter === '4' ? 'selected' : '' ?>>4 Stars</option>
                    <option value="3" <?= $ratingFilter === '3' ? 'selected' : '' ?>>3 Stars</option>
                    <option value="2" <?= $ratingFilter === '2' ? 'selected' : '' ?>>2 Stars</option>
                    <option value="1" <?= $ratingFilter === '1' ? 'selected' : '' ?>>1 Star</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="reviews.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>ID</th><th>Property</th><th>Student</th><th>Rating</th><th>Comment</th><th>Date</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($reviews)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No reviews found</td></tr>
                <?php else: foreach ($reviews as $r): ?>
                    <tr>
                        <td>#<?= $r['id'] ?></td>
                        <td><strong><?= htmlspecialchars($r['property_title'] ?? 'N/A') ?></strong></td>
                        <td><?= htmlspecialchars($r['student_name'] ?? 'N/A') ?></td>
                        <td>
                            <span class="star-rating">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="fas fa-star <?= $i > $r['rating'] ? 'empty' : '' ?>"></i>
                                <?php endfor; ?>
                            </span>
                        </td>
                        <td><?= htmlspecialchars(mb_substr($r['comment'] ?? '', 0, 80)) ?><?= mb_strlen($r['comment'] ?? '') > 80 ? '...' : '' ?></td>
                        <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>
                        <td>
                            <button class="btn btn-sm btn-outline-info btn-action" onclick="viewReview(<?= $r['id'] ?>)" title="View"><i class="fas fa-eye"></i></button>
                            <button class="btn btn-sm btn-outline-danger btn-action" onclick="deleteReview(<?= $r['id'] ?>)" title="Delete"><i class="fas fa-trash"></i></button>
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

<div class="modal fade" id="reviewModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Review Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="reviewModalBody">
                <div class="text-center py-4"><div class="spinner-grow"></div></div>
            </div>
        </div>
    </div>
</div>

<script>
function viewReview(id) {
    const modal = new bootstrap.Modal(document.getElementById('reviewModal'));
    document.getElementById('reviewModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/review_detail.php?id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const rev = data.data;
                document.getElementById('reviewModalBody').innerHTML =
                    '<div class="detail-list">' +
                        '<div class="detail-item"><span class="detail-label">ID</span><span class="detail-value">#' + rev.id + '</span></div>' +
                        '<div class="detail-item"><span class="detail-label">Date</span><span class="detail-value">' + new Date(rev.created_at).toLocaleDateString() + '</span></div>' +
                    '</div>' +
                    '<h6 class="fw-bold mt-3 mb-2"><i class="fas fa-user-graduate me-2 text-success"></i>Student Info</h6>' +
                    '<div class="detail-list">' +
                        '<div class="detail-item"><span class="detail-label">Name</span><span class="detail-value">' + escapeHtml(rev.student_name || 'N/A') + '</span></div>' +
                        '<div class="detail-item"><span class="detail-label">Email</span><span class="detail-value">' + escapeHtml(rev.student_email || 'N/A') + '</span></div>' +
                    '</div>' +
                    '<h6 class="fw-bold mt-3 mb-2"><i class="fas fa-home me-2 text-primary"></i>Property Info</h6>' +
                    '<div class="detail-list">' +
                        '<div class="detail-item"><span class="detail-label">Property</span><span class="detail-value">' + escapeHtml(rev.property_title || 'N/A') + '</span></div>' +
                        '<div class="detail-item"><span class="detail-label">City</span><span class="detail-value">' + escapeHtml(rev.property_city || 'N/A') + '</span></div>' +
                    '</div>' +
                    '<h6 class="fw-bold mt-3 mb-2"><i class="fas fa-star me-2 text-warning"></i>Rating</h6>' +
                    '<div class="detail-list">' +
                        '<div class="detail-item"><span class="detail-label">Rating</span><span class="detail-value">' + generateStars(rev.rating) + '</span></div>' +
                        '<div class="detail-item"><span class="detail-label">Comment</span><span class="detail-value">' + escapeHtml(rev.comment || 'No comment') + '</span></div>' +
                    '</div>';
            } else {
                document.getElementById('reviewModalBody').innerHTML = '<div class="alert alert-danger">Failed to load review details</div>';
            }
        })
        .catch(() => {
            document.getElementById('reviewModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>';
        });
}

function deleteReview(id) {
    confirmAction('Are you sure you want to delete this review? This cannot be undone.', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'delete_review');
        fd.append('review_id', id);
        fetch('/admin/api/actions.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => { showToast(data.message, data.success ? 'success' : 'error'); if (data.success) setTimeout(() => location.reload(), 800); });
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

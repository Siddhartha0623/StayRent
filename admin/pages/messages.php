<?php
require_once __DIR__ . '/../auth/check_auth.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$sort = trim($_GET['sort'] ?? 'newest');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$allowedStatuses = ['unread', 'read', 'replied', 'archived'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
if (!in_array($sort, ['newest', 'oldest'], true)) {
    $sort = 'newest';
}

$where = "WHERE 1=1";
$params = [];

if ($search !== '') {
    $where .= " AND (m.name LIKE :search OR m.email LIKE :search2 OR m.subject LIKE :search3 OR m.message LIKE :search4)";
    $params[':search'] = "%{$search}%";
    $params[':search2'] = "%{$search}%";
    $params[':search3'] = "%{$search}%";
    $params[':search4'] = "%{$search}%";
}
if ($statusFilter !== '') {
    $where .= " AND m.status = :status";
    $params[':status'] = $statusFilter;
}
$order = $sort === 'oldest' ? 'm.created_at ASC' : 'm.created_at DESC';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM contact_messages m {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT m.id, m.name, m.email, m.phone, m.subject, m.message, m.status, m.admin_reply, m.replied_at, m.created_at
    FROM contact_messages m
    {$where}
    ORDER BY {$order}
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$messages = $stmt->fetchAll();

function msgBadgeClass(string $status): string
{
    switch ($status) {
        case 'unread':  return 'badge-pending';
        case 'read':    return 'badge-active';
        case 'replied': return 'badge-approved';
        case 'archived': return 'badge-rejected';
        default:        return 'badge-pending';
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="table-card mb-4">
    <div class="table-header">
        <h6><i class="fas fa-envelope me-2 text-primary"></i>Contact Messages (<?= number_format($total) ?>)</h6>
    </div>
    <div class="px-3 pb-3">
        <form method="GET" id="filterForm">
            <div class="filter-bar">
                <input type="text" class="form-control" style="max-width:250px" name="search" placeholder="Search name, email, subject, message..." value="<?= htmlspecialchars($search) ?>">
                <select class="form-select" style="max-width:160px" name="status">
                    <option value="">All Status</option>
                    <option value="unread" <?= $statusFilter === 'unread' ? 'selected' : '' ?>>Unread</option>
                    <option value="read" <?= $statusFilter === 'read' ? 'selected' : '' ?>>Read</option>
                    <option value="replied" <?= $statusFilter === 'replied' ? 'selected' : '' ?>>Replied</option>
                    <option value="archived" <?= $statusFilter === 'archived' ? 'selected' : '' ?>>Archived</option>
                </select>
                <select class="form-select" style="max-width:150px" name="sort">
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest First</option>
                    <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="messages.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-redo me-1"></i>Reset</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th><th>Sender</th><th>Subject</th><th>Message</th><th>Status</th><th>Date</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($messages)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No messages found</td></tr>
                <?php else: foreach ($messages as $m): ?>
                    <tr>
                        <td>#<?= $m['id'] ?></td>
                        <td>
                            <strong><?= htmlspecialchars($m['name']) ?></strong>
                            <br><small class="text-muted"><?= htmlspecialchars($m['email']) ?></small>
                        </td>
                        <td><?= htmlspecialchars($m['subject']) ?></td>
                        <td><?= htmlspecialchars(mb_substr($m['message'], 0, 50)) ?><?= mb_strlen($m['message']) > 50 ? '...' : '' ?></td>
                        <td><span class="badge-status <?= msgBadgeClass($m['status']) ?>"><?= ucfirst($m['status']) ?></span></td>
                        <td><?= date('d M Y', strtotime($m['created_at'])) ?></td>
                        <td>
                            <button class="btn btn-sm btn-outline-info btn-action" onclick="viewMessage(<?= $m['id'] ?>, true)" title="View"><i class="fas fa-eye"></i></button>
                            <button class="btn btn-sm btn-outline-primary btn-action" onclick="viewMessage(<?= $m['id'] ?>, false)" title="Reply"><i class="fas fa-reply"></i></button>
                            <?php if ($m['status'] === 'archived'): ?>
                                <button class="btn btn-sm btn-outline-success btn-action" onclick="restoreMessage(<?= $m['id'] ?>)" title="Restore"><i class="fas fa-undo"></i></button>
                            <?php else: ?>
                                <button class="btn btn-sm btn-outline-secondary btn-action" onclick="archiveMessage(<?= $m['id'] ?>)" title="Archive"><i class="fas fa-archive"></i></button>
                            <?php endif; ?>
                            <button class="btn btn-sm btn-outline-danger btn-action" onclick="deleteMessage(<?= $m['id'] ?>)" title="Delete"><i class="fas fa-trash"></i></button>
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

<div class="modal fade" id="messageModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="fas fa-envelope me-2 text-primary"></i>Message Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="messageModalBody">
                <div class="text-center py-4"><div class="spinner-grow"></div></div>
            </div>
        </div>
    </div>
</div>

<script>
function msgBadgeClass(status) {
    switch (status) {
        case 'unread': return 'badge-pending';
        case 'read': return 'badge-active';
        case 'replied': return 'badge-approved';
        case 'archived': return 'badge-rejected';
        default: return 'badge-pending';
    }
}

function viewMessage(id, autoRead) {
    const modal = new bootstrap.Modal(document.getElementById('messageModal'));
    document.getElementById('messageModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-grow"></div></div>';
    modal.show();
    fetch('/admin/api/messages.php?action=get&id=' + id)
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                document.getElementById('messageModalBody').innerHTML = '<div class="alert alert-danger">Failed to load message details</div>';
                return;
            }
            const m = data.data;
            const archived = m.status === 'archived';
            var html = '';
            html += '<div class="detail-list">';
            html += '<div class="detail-item"><span class="detail-label">ID</span><span class="detail-value">#' + escapeHtml(m.id) + '</span></div>';
            html += '<div class="detail-item"><span class="detail-label">Name</span><span class="detail-value">' + escapeHtml(m.name) + '</span></div>';
            html += '<div class="detail-item"><span class="detail-label">Email</span><span class="detail-value">' + escapeHtml(m.email) + '</span></div>';
            html += '<div class="detail-item"><span class="detail-label">Phone</span><span class="detail-value">' + escapeHtml(m.phone) + '</span></div>';
            html += '<div class="detail-item"><span class="detail-label">Subject</span><span class="detail-value">' + escapeHtml(m.subject) + '</span></div>';
            html += '<div class="detail-item"><span class="detail-label">Status</span><span class="detail-value"><span class="badge-status ' + msgBadgeClass(m.status) + '">' + escapeHtml(m.status) + '</span></span></div>';
            html += '<div class="detail-item"><span class="detail-label">Received</span><span class="detail-value">' + escapeHtml(m.created_at) + '</span></div>';
            html += '</div>';
            html += '<div class="mt-3"><strong>Message</strong>';
            html += '<div class="border rounded p-3 mt-2 bg-light" style="white-space:pre-wrap">' + escapeHtml(m.message) + '</div></div>';
            if (m.admin_reply) {
                html += '<div class="mt-3"><strong>Your Reply</strong>';
                html += '<div class="border rounded p-3 mt-2 bg-light" style="white-space:pre-wrap">' + escapeHtml(m.admin_reply) + '</div></div>';
            }
            html += '<hr>';
            html += '<h6 class="fw-bold">Reply to ' + escapeHtml(m.name) + '</h6>';
            html += '<form id="replyForm" onsubmit="return submitReply(event, ' + m.id + ')">';
            html += '<div class="mb-3"><textarea class="form-control" name="reply" id="replyText" rows="4" placeholder="Type your reply..."' + (archived ? ' disabled' : '') + '></textarea></div>';
            html += '<button type="submit" class="btn btn-primary btn-sm" id="replySubmitBtn"' + (archived ? ' disabled' : '') + '><i class="fas fa-paper-plane me-1"></i>Send Reply</button>';
            html += '<button type="button" class="btn btn-sm btn-outline-primary" onclick="unreadMessage(' + m.id + ')"><i class="fas fa-envelope-open me-1"></i>Mark Unread</button>';
            html += '</form>';
            document.getElementById('messageModalBody').innerHTML = html;
            if (autoRead && m.status === 'unread' && !archived) markRead(id);
        })
        .catch(() => {
            document.getElementById('messageModalBody').innerHTML = '<div class="alert alert-danger">Error loading data</div>';
        });
}

function markRead(id) {
    const fd = csrfAppend(new FormData());
    fd.append('action', 'mark_read');
    fd.append('id', id);
    fetch('/admin/api/messages.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => { if (data.success) loadNotifications(); })
        .catch(() => {});
}

function submitReply(e, id) {
    e.preventDefault();
    const text = document.getElementById('replyText').value.trim();
    if (text.length < 2) { showToast('Reply cannot be empty', 'error'); return false; }
    const btn = document.getElementById('replySubmitBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Sending...';
    const fd = csrfAppend(new FormData());
    fd.append('action', 'reply');
    fd.append('id', id);
    fd.append('reply', text);
    fetch('/admin/api/messages.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            showToast(data.message, data.success ? 'success' : 'error');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-paper-plane me-1"></i>Send Reply';
            if (data.success) {
                loadNotifications();
                setTimeout(() => location.reload(), 900);
            }
        })
        .catch(() => {
            showToast('Error sending reply', 'error');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-paper-plane me-1"></i>Send Reply';
        });
    return false;
}

function unreadMessage(id) {
    const fd = csrfAppend(new FormData());
    fd.append('action', 'mark_unread');
    fd.append('id', id);
    fetch('/admin/api/messages.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            showToast(data.message, data.success ? 'success' : 'error');
            if (data.success) { loadNotifications(); setTimeout(() => location.reload(), 900); }
        })
        .catch(() => showToast('Error updating message', 'error'));
}

function archiveMessage(id) {
    confirmAction('Archive this message?', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'archive');
        fd.append('id', id);
        fetch('/admin/api/messages.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                showToast(data.message, data.success ? 'success' : 'error');
                if (data.success) { loadNotifications(); setTimeout(() => location.reload(), 600); }
            })
            .catch(() => showToast('Error archiving message', 'error'));
    });
}

function restoreMessage(id) {
    confirmAction('Restore this message from archive?', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'restore');
        fd.append('id', id);
        fetch('/admin/api/messages.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                showToast(data.message, data.success ? 'success' : 'error');
                if (data.success) setTimeout(() => location.reload(), 600);
            })
            .catch(() => showToast('Error restoring message', 'error'));
    });
}

function deleteMessage(id) {
    confirmAction('Delete this message permanently? This cannot be undone.', () => {
        const fd = csrfAppend(new FormData());
        fd.append('action', 'delete');
        fd.append('id', id);
        fetch('/admin/api/messages.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                showToast(data.message, data.success ? 'success' : 'error');
                if (data.success) { loadNotifications(); setTimeout(() => location.reload(), 600); }
            })
            .catch(() => showToast('Error deleting message', 'error'));
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
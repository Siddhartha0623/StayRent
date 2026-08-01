<?php
/**
 * StayRent API - Admin List Complaints
 *
 * GET /api/admin/complaints.php?status=open&page=1
 *
 * Auth: Admin only
 */

require_once __DIR__ . '/../../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('admin');

$status  = $_GET['status'] ?? null;
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
$offset  = ($page - 1) * $perPage;

try {
    $db = db();

    $where = [];
    $params = [];

    if ($status && in_array($status, ['open', 'in_review', 'resolved', 'closed'])) {
        $where[] = 'c.status = :status';
        $params[':status'] = $status;
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM complaints c $whereClause");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    $stmt = $db->prepare("
        SELECT c.*, u.full_name AS user_name, u.email AS user_email
        FROM complaints c
        JOIN users u ON u.id = c.user_id
        $whereClause
        ORDER BY c.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $complaints = $stmt->fetchAll();

    $formatted = array_map(function ($c) {
        return [
            'id'            => (int) $c['id'],
            'user'          => $c['user_name'] . ' (' . $c['user_email'] . ')',
            'target_type'   => $c['target_type'],
            'target_id'     => $c['target_id'] ? (int) $c['target_id'] : null,
            'subject'       => $c['subject'],
            'description'   => $c['description'],
            'status'        => $c['status'],
            'admin_remarks' => $c['admin_remarks'],
            'resolved_at'   => $c['resolved_at'],
            'created_at'    => $c['created_at'],
        ];
    }, $complaints);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load complaints.');
    }
}

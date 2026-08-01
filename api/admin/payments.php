<?php
/**
 * StayRent API - Admin List Payments
 *
 * GET /api/admin/payments.php?status=completed&page=1
 *
 * Auth: Admin only
 */

require_once __DIR__ . '/../bootstrap.php';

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

    if ($status && in_array($status, ['pending', 'completed', 'failed', 'refunded'])) {
        $where[] = 'p.status = :status';
        $params[':status'] = $status;
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM payments p $whereClause");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    $stmt = $db->prepare("
        SELECT p.*, u.full_name AS user_name, u.email AS user_email, u.role AS user_role
        FROM payments p
        JOIN users u ON u.id = p.user_id
        $whereClause
        ORDER BY p.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $payments = $stmt->fetchAll();

    $formatted = array_map(function ($p) {
        return [
            'id'               => (int) $p['id'],
            'user'             => $p['user_name'] . ' (' . $p['user_email'] . ')',
            'user_role'        => $p['user_role'],
            'amount'           => (float) $p['amount'],
            'payment_method'   => $p['payment_method'],
            'transaction_id'   => $p['transaction_id'],
            'status'           => $p['status'],
            'description'      => $p['description'],
            'created_at'       => $p['created_at'],
        ];
    }, $payments);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load payments.');
    }
}

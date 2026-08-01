<?php
/**
 * StayRent API - Admin List Subscriptions
 *
 * GET /api/admin/subscriptions.php?status=active&page=1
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

    if ($status && in_array($status, ['active', 'expired', 'cancelled'])) {
        $where[] = 'os.status = :status';
        $params[':status'] = $status;
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM owner_subscriptions os $whereClause");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    $stmt = $db->prepare("
        SELECT os.*, sp.name AS plan_name, u.full_name AS owner_name, u.email AS owner_email
        FROM owner_subscriptions os
        JOIN subscription_plans sp ON sp.id = os.plan_id
        JOIN users u ON u.id = os.owner_id
        $whereClause
        ORDER BY os.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $subs = $stmt->fetchAll();

    $formatted = array_map(function ($s) {
        return [
            'id'              => (int) $s['id'],
            'owner'           => $s['owner_name'] . ' (' . $s['owner_email'] . ')',
            'plan'            => $s['plan_name'],
            'status'          => $s['status'],
            'start_date'      => $s['start_date'],
            'end_date'        => $s['end_date'],
            'payment_amount'  => (float) $s['payment_amount'],
            'payment_method'  => $s['payment_method'],
            'created_at'      => $s['created_at'],
        ];
    }, $subs);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load subscriptions.');
    }
}

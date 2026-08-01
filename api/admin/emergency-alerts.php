<?php
/**
 * StayRent API - Admin List Emergency Alerts
 *
 * GET /api/admin/emergency-alerts.php?status=sent&page=1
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

    if ($status && in_array($status, ['sent', 'acknowledged', 'resolved'])) {
        $where[] = 'ea.status = :status';
        $params[':status'] = $status;
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM emergency_alerts ea $whereClause");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    $stmt = $db->prepare("
        SELECT ea.*, u.full_name AS user_name, u.phone AS user_phone
        FROM emergency_alerts ea
        JOIN users u ON u.id = ea.user_id
        $whereClause
        ORDER BY ea.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $alerts = $stmt->fetchAll();

    $formatted = array_map(function ($a) {
        return [
            'id'            => (int) $a['id'],
            'user'          => $a['user_name'],
            'phone'         => $a['user_phone'],
            'alert_type'    => $a['alert_type'],
            'latitude'      => (float) $a['latitude'],
            'longitude'     => (float) $a['longitude'],
            'message'       => $a['message'],
            'status'        => $a['status'],
            'sent_to'       => $a['sent_to'] ? json_decode($a['sent_to'], true) : null,
            'resolved_at'   => $a['resolved_at'],
            'created_at'    => $a['created_at'],
        ];
    }, $alerts);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load emergency alerts.');
    }
}

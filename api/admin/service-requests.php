<?php
/**
 * StayRent API - Admin List Service Requests
 *
 * GET /api/admin/service-requests.php?status=pending&page=1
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

    if ($status && in_array($status, ['pending', 'accepted', 'in_progress', 'completed', 'cancelled'])) {
        $where[] = 'sr.status = :status';
        $params[':status'] = $status;
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM service_requests sr $whereClause");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    $stmt = $db->prepare("
        SELECT sr.id, sr.title, sr.status, sr.service_amount, sr.platform_commission,
               sr.created_at,
               sc.name AS category_name,
               s.full_name AS student_name,
               COALESCE(pu.full_name, 'Unassigned') AS provider_name
        FROM service_requests sr
        JOIN service_categories sc ON sc.id = sr.category_id
        JOIN users s ON s.id = sr.student_id
        LEFT JOIN service_providers sp ON sp.id = sr.provider_id
        LEFT JOIN users pu ON pu.id = sp.user_id
        $whereClause
        ORDER BY sr.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $requests = $stmt->fetchAll();

    $formatted = array_map(function ($r) {
        return [
            'id'              => (int) $r['id'],
            'title'           => $r['title'],
            'category'        => $r['category_name'],
            'student'         => $r['student_name'],
            'provider'        => $r['provider_name'],
            'status'          => $r['status'],
            'service_amount'  => (float) $r['service_amount'],
            'commission'      => (float) $r['platform_commission'],
            'created_at'      => $r['created_at'],
        ];
    }, $requests);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load service requests.');
    }
}

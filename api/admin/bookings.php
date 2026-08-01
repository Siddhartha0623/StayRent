<?php
/**
 * StayRent API - Admin List Bookings
 *
 * GET /api/admin/bookings.php?status=active&page=1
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

    if ($status && in_array($status, ['pending', 'confirmed', 'active', 'completed', 'cancelled'])) {
        $where[] = 'b.status = :status';
        $params[':status'] = $status;
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM bookings b $whereClause");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    $stmt = $db->prepare("
        SELECT b.id, b.start_date, b.end_date, b.total_amount, b.status, b.created_at,
               p.title AS property_title, p.city AS property_city,
               s.full_name AS student_name, o.full_name AS owner_name
        FROM bookings b
        JOIN properties p ON p.id = b.property_id
        JOIN users s ON s.id = b.student_id
        JOIN users o ON o.id = b.owner_id
        $whereClause
        ORDER BY b.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $bookings = $stmt->fetchAll();

    $formatted = array_map(function ($b) {
        return [
            'id'              => (int) $b['id'],
            'property'        => $b['property_title'] . ' (' . $b['property_city'] . ')',
            'student'         => $b['student_name'],
            'owner'           => $b['owner_name'],
            'start_date'      => $b['start_date'],
            'end_date'        => $b['end_date'],
            'total_amount'    => (float) $b['total_amount'],
            'status'          => $b['status'],
            'created_at'      => $b['created_at'],
        ];
    }, $bookings);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load bookings.');
    }
}

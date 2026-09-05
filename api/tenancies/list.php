<?php
/**
 * StayRent API - List Tenancies
 *
 * GET /api/tenancies/list.php?status=active&page=1&per_page=20
 *
 * Auth: student (own tenancies), owner (tenancies for their properties)
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$status  = $_GET['status'] ?? null;
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
$offset  = ($page - 1) * $perPage;

try {
    $db = db();

    $where = [];
    $params = [];

    if ($user['role'] === 'student') {
        $where[] = 't.student_id = :uid';
        $params[':uid'] = $user['id'];
    } elseif ($user['role'] === 'owner') {
        $where[] = 't.owner_id = :uid';
        $params[':uid'] = $user['id'];
    } else {
        sendForbidden('Access denied');
    }

    if ($status && in_array($status, ['active', 'completed', 'cancelled'], true)) {
        $where[] = 't.status = :status';
        $params[':status'] = $status;
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM tenancies t $whereClause");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    $stmt = $db->prepare("
        SELECT t.*,
               p.title AS property_title,
               p.city AS property_city,
               s.full_name AS student_name,
               o.full_name AS owner_name
        FROM tenancies t
        JOIN properties p ON p.id = t.property_id
        JOIN users s ON s.id = t.student_id
        JOIN users o ON o.id = t.owner_id
        $whereClause
        ORDER BY t.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $tenancies = $stmt->fetchAll();

    $formatted = array_map(function ($t) {
        return [
            'id'              => (int) $t['id'],
            'booking_id'      => (int) $t['booking_id'],
            'property'        => [
                'id'    => (int) $t['property_id'],
                'title' => $t['property_title'],
                'city'  => $t['property_city'],
            ],
            'student'         => [
                'id'   => (int) $t['student_id'],
                'name' => $t['student_name'],
            ],
            'owner'           => [
                'id'   => (int) $t['owner_id'],
                'name' => $t['owner_name'],
            ],
            'payment_plan'    => $t['payment_plan'],
            'start_date'      => $t['start_date'],
            'end_date'        => $t['end_date'],
            'num_months'      => (int) $t['num_months'],
            'rent_per_month'  => (float) $t['rent_per_month'],
            'deposit_amount'  => (float) $t['deposit_amount'],
            'total_rent'      => (float) $t['total_rent'],
            'rent_paid'       => (float) $t['rent_paid'],
            'rent_due'        => round((float) $t['total_rent'] - (float) $t['rent_paid'], 2),
            'status'          => $t['status'],
            'created_at'      => $t['created_at'],
            'updated_at'      => $t['updated_at'],
        ];
    }, $tenancies);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load tenancies.');
    }
}

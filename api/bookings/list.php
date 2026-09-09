<?php
/**
 * StayRent API - List Bookings
 *
 * GET /api/bookings/list.php?status=pending&page=1&per_page=20
 *
 * Auth: student (own bookings), owner (bookings for their properties)
 * For admin: all bookings (TODO: Phase admin)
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
        $where[] = 'b.student_id = :uid';
        $params[':uid'] = $user['id'];
    } elseif ($user['role'] === 'owner') {
        $where[] = 'b.owner_id = :uid';
        $params[':uid'] = $user['id'];
    } else {
        sendForbidden('Access denied');
    }

    if ($status && in_array($status, ['pending', 'confirmed', 'active', 'completed', 'cancelled'])) {
        $where[] = 'b.status = :status';
        $params[':status'] = $status;
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    // Count
    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM bookings b $whereClause");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    // Fetch
    $stmt = $db->prepare("
        SELECT b.*,
               p.title AS property_title,
               p.city AS property_city,
               p.rent_amount AS property_rent,
               s.full_name AS student_name,
               o.full_name AS owner_name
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

    // Format
    $formatted = array_map(function ($b) {
        return [
            'id'              => (int) $b['id'],
            'property'        => [
                'id'         => (int) $b['property_id'],
                'title'      => $b['property_title'],
                'city'       => $b['property_city'],
                'rent'       => (float) $b['property_rent'],
            ],
            'student'         => [
                'id'   => (int) $b['student_id'],
                'name' => $b['student_name'],
            ],
            'owner'           => [
                'id'   => (int) $b['owner_id'],
                'name' => $b['owner_name'],
            ],
            'start_date'      => $b['start_date'],
            'end_date'        => $b['end_date'],
            'total_amount'    => (float) $b['total_amount'],
            'rent_per_month'  => (float) $b['rent_per_month'],
            'deposit_amount'  => (float) $b['deposit_amount'],
            'num_months'      => (int) $b['num_months'],
            'payment_plan'    => $b['payment_plan'],
            'status'          => $b['status'],
            'notes'           => $b['notes'],
            'cancellation_reason' => $b['cancellation_reason'],
            'created_at'      => $b['created_at'],
            'updated_at'      => $b['updated_at'],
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

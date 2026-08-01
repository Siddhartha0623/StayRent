<?php
/**
 * StayRent API - Admin List Properties
 *
 * GET /api/admin/properties.php?status=pending&city=Bangalore&page=1
 *
 * Auth: Admin only
 */

require_once __DIR__ . '/../../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('admin');

$status  = $_GET['status'] ?? null;
$city    = $_GET['city'] ?? null;
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
$offset  = ($page - 1) * $perPage;

try {
    $db = db();

    $where = [];
    $params = [];

    if ($status && in_array($status, ['active', 'pending', 'inactive'])) {
        $where[] = 'p.status = :status';
        $params[':status'] = $status;
    }
    if ($city) {
        $where[] = 'p.city = :city';
        $params[':city'] = $city;
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM properties p $whereClause");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    $stmt = $db->prepare("
        SELECT p.id, p.title, p.city, p.rent_amount, p.status,
               p.average_rating, p.total_reviews, p.created_at,
               u.full_name AS owner_name, u.email AS owner_email
        FROM properties p
        JOIN users u ON u.id = p.owner_id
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
    $properties = $stmt->fetchAll();

    $formatted = array_map(function ($p) {
        return [
            'id'              => (int) $p['id'],
            'title'           => $p['title'],
            'city'            => $p['city'],
            'rent_amount'     => (float) $p['rent_amount'],
            'status'          => $p['status'],
            'average_rating'  => (float) $p['average_rating'],
            'total_reviews'   => (int) $p['total_reviews'],
            'owner_name'      => $p['owner_name'],
            'owner_email'     => $p['owner_email'],
            'created_at'      => $p['created_at'],
        ];
    }, $properties);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load properties.');
    }
}

<?php
/**
 * StayRent API - List Favorites
 *
 * GET /api/favorites/list.php?page=1&per_page=20
 *
 * Auth: Student only
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('student');

$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
$offset  = ($page - 1) * $perPage;

try {
    $db = db();

    // Count
    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM favorites WHERE user_id = :uid");
    $countStmt->execute([':uid' => $user['id']]);
    $total = (int) $countStmt->fetch()['total'];

    // Fetch
    $stmt = $db->prepare("
        SELECT f.id AS fav_id, f.created_at AS favorited_at,
               p.id AS pid, p.title, p.city, p.rent_amount,
               p.total_rooms, p.furnishing_status, p.average_rating, p.total_reviews,
               pt.name AS property_type, rt.name AS room_type
        FROM favorites f
        JOIN properties p ON p.id = f.property_id
        LEFT JOIN property_types pt ON pt.id = p.property_type_id
        LEFT JOIN room_types rt ON rt.id = p.room_type_id
        WHERE f.user_id = :uid
        ORDER BY f.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    $stmt->bindValue(':uid', $user['id'], PDO::PARAM_INT);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    // Fetch primary images
    $ids = array_column($rows, 'pid');
    $images = [];
    if (!empty($ids)) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $imgStmt = $db->prepare("
            SELECT property_id, image_path FROM property_images
            WHERE property_id IN ($ph) AND is_primary = 1
        ");
        $imgStmt->execute($ids);
        while ($row = $imgStmt->fetch()) {
            $images[$row['property_id']] = '/uploads/properties/' . $row['image_path'];
        }
    }

    $formatted = array_map(function ($r) use ($images) {
        $id = (int) $r['pid'];
        return [
            'id'                => (int) $r['fav_id'],
            'property'          => [
                'id'              => $id,
                'title'           => $r['title'],
                'city'            => $r['city'],
                'rent_amount'     => (float) $r['rent_amount'],
                'total_rooms'     => (int) $r['total_rooms'],
                'furnishing'      => $r['furnishing_status'],
                'property_type'   => $r['property_type'],
                'room_type'       => $r['room_type'],
                'average_rating'  => (float) $r['average_rating'],
                'total_reviews'   => (int) $r['total_reviews'],
                'primary_image'   => $images[$id] ?? null,
            ],
            'favorited_at'      => $r['favorited_at'],
        ];
    }, $rows);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load favorites.');
    }
}

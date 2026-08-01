<?php
/**
 * StayRent API - List Reviews for a Property
 *
 * GET /api/reviews/list.php?property_id=1&page=1&per_page=20
 *
 * Public (no auth required)
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$propertyId = (int) ($_GET['property_id'] ?? 0);
if ($propertyId <= 0) {
    sendValidationErrors(['property_id' => 'Property ID is required']);
}

$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
$offset  = ($page - 1) * $perPage;

try {
    $db = db();

    // Count
    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM reviews WHERE property_id = :pid");
    $countStmt->execute([':pid' => $propertyId]);
    $total = (int) $countStmt->fetch()['total'];

    // Fetch
    $stmt = $db->prepare("
        SELECT r.id, r.rating, r.comment, r.owner_reply, r.replied_at,
               r.created_at,
               u.id AS user_id, u.full_name AS user_name, u.profile_photo AS user_photo
        FROM reviews r
        JOIN users u ON u.id = r.student_id
        WHERE r.property_id = :pid
        ORDER BY r.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    $stmt->bindValue(':pid', $propertyId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $reviews = $stmt->fetchAll();

    $formatted = array_map(function ($r) {
        return [
            'id'            => (int) $r['id'],
            'rating'        => (int) $r['rating'],
            'comment'       => $r['comment'],
            'owner_reply'   => $r['owner_reply'],
            'replied_at'    => $r['replied_at'],
            'created_at'    => $r['created_at'],
            'user'          => [
                'id'    => (int) $r['user_id'],
                'name'  => $r['user_name'],
                'photo' => $r['user_photo'],
            ],
        ];
    }, $reviews);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load reviews.');
    }
}

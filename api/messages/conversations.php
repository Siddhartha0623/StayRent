<?php
/**
 * StayRent API - List Conversations
 *
 * GET /api/messages/conversations.php
 *
 * Auth: Any authenticated user
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
$offset  = ($page - 1) * $perPage;

try {
    $db = db();

    $countStmt = $db->prepare("
        SELECT COUNT(*) AS total FROM conversations
        WHERE sender_id = :uid1 OR receiver_id = :uid2
    ");
    $countStmt->execute([':uid1' => (int) $user['id'], ':uid2' => (int) $user['id']]);
    $total = (int) $countStmt->fetch()['total'];

    $stmt = $db->prepare("
        SELECT c.*,
               u.id AS other_user_id,
               u.full_name AS other_user_name,
               u.profile_photo AS other_user_photo
        FROM conversations c
        JOIN users u ON u.id = CASE
            WHEN c.sender_id = :uid1 THEN c.receiver_id
            ELSE c.sender_id
        END
        WHERE c.sender_id = :uid2 OR c.receiver_id = :uid3
        ORDER BY c.last_message_at DESC
        LIMIT :limit OFFSET :offset
    ");
    $uid = (int) $user['id'];
    $stmt->execute([
        ':uid1' => $uid,
        ':uid2' => $uid,
        ':uid3' => $uid,
        ':limit' => $perPage,
        ':offset' => $offset,
    ]);
    $rows = $stmt->fetchAll();

    $items = array_map(function ($c) {
        return [
            'id'                => (int) $c['id'],
            'sender_id'         => (int) $c['sender_id'],
            'receiver_id'       => (int) $c['receiver_id'],
            'property_id'       => $c['property_id'] ? (int) $c['property_id'] : null,
            'last_message'      => $c['last_message'],
            'last_message_at'   => $c['last_message_at'],
            'last_message_time' => $c['last_message_at'],
            'created_at'        => $c['created_at'],
            'other_user_id'     => (int) $c['other_user_id'],
            'other_user_name'   => $c['other_user_name'],
            'other_user_photo'  => $c['other_user_photo'],
        ];
    }, $rows);

    sendPaginated($items, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load conversations.');
    }
}

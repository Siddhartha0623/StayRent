<?php
/**
 * StayRent API - List Notifications
 *
 * GET /api/notifications/list.php?page=1&per_page=20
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

    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM notifications WHERE user_id = :uid");
    $countStmt->execute([':uid' => $user['id']]);
    $total = (int) $countStmt->fetch()['total'];

    $stmt = $db->prepare("
        SELECT id, title, message, type, data, is_read, created_at
        FROM notifications
        WHERE user_id = :uid
        ORDER BY created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    $stmt->bindValue(':uid', $user['id'], PDO::PARAM_INT);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $notifications = $stmt->fetchAll();

    $formatted = array_map(function ($n) {
        return [
            'id'         => (int) $n['id'],
            'title'      => $n['title'],
            'message'    => $n['message'],
            'type'       => $n['type'],
            'data'       => $n['data'] ? json_decode($n['data'], true) : null,
            'is_read'    => (bool) $n['is_read'],
            'created_at' => $n['created_at'],
        ];
    }, $notifications);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load notifications.');
    }
}

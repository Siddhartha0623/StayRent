<?php
/**
 * StayRent Service Provider Portal - Notifications List API
 *
 * GET /services/api/notifications/list.php?unread_only=1
 */

require_once __DIR__ . '/../../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = svc_json_auth();
$unreadOnly = !empty($_GET['unread_only']);

try {
    $sql = "SELECT * FROM notifications WHERE user_id = :uid";
    if ($unreadOnly) {
        $sql .= " AND is_read = FALSE";
    }
    $sql .= " ORDER BY created_at DESC LIMIT 60";

    $stmt = db()->prepare($sql);
    $stmt->execute([':uid' => $user['id']]);
    $rows = $stmt->fetchAll();

    $unread = svc_notifications_count((int) $user['id']);

    sendSuccess([
        'unread'  => $unread,
        'notifications' => array_map(function ($n) {
            return [
                'id'         => (int) $n['id'],
                'title'      => $n['title'],
                'message'    => $n['message'],
                'type'       => $n['type'],
                'data'       => $n['data'] ? json_decode($n['data'], true) : null,
                'is_read'    => (bool) $n['is_read'],
                'created_at' => $n['created_at'],
            ];
        }, $rows),
    ]);

} catch (PDOException $e) {
    sendError('Failed to load notifications.', 500);
}

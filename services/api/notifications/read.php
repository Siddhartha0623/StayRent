<?php
/**
 * StayRent Service Provider Portal - Notifications Read API
 *
 * POST /services/api/notifications/read.php
 * { id? }  Omit id to mark all as read.
 */

require_once __DIR__ . '/../../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = svc_json_auth();

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    $raw = $_POST;
}

$id = (int) ($raw['id'] ?? 0);

try {
    $db = db();
    if ($id > 0) {
        $db->prepare("UPDATE notifications SET is_read = TRUE WHERE id = :id AND user_id = :uid")
            ->execute([':id' => $id, ':uid' => $user['id']]);
    } else {
        $db->prepare("UPDATE notifications SET is_read = TRUE WHERE user_id = :uid")
            ->execute([':uid' => $user['id']]);
    }

    sendSuccess(['unread' => svc_notifications_count((int) $user['id'])], 'Notifications updated.');

} catch (PDOException $e) {
    sendError('Failed to update notifications.', 500);
}

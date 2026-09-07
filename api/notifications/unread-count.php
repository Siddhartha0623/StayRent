<?php
/**
 * StayRent API - Unread Notification Count
 *
 * GET /api/notifications/unread-count.php
 *
 * Auth: Any authenticated user
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

try {
    $db = db();

    $stmt = $db->prepare("SELECT COUNT(*) AS unread FROM notifications WHERE user_id = :uid AND is_read = FALSE");
    $stmt->execute([':uid' => $user['id']]);
    $count = (int) $stmt->fetch()['unread'];

    sendSuccess(['unread_count' => $count]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to count notifications.');
    }
}

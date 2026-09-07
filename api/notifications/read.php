<?php
/**
 * StayRent API - Mark Notifications Read
 *
 * POST /api/notifications/read.php
 *
 * Body: { "id": 1 } or { "ids": [1, 2, 3] } or { "all": true }
 *
 * Auth: Any authenticated user
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

try {
    $db = db();

    if (!empty($input['all'])) {
        // Mark all read
        $stmt = $db->prepare("UPDATE notifications SET is_read = TRUE WHERE user_id = :uid AND is_read = FALSE");
        $stmt->execute([':uid' => $user['id']]);
        $count = $stmt->rowCount();
        sendSuccess(['updated' => $count], "$count notifications marked as read.");

    } elseif (!empty($input['ids']) && is_array($input['ids'])) {
        // Mark specific IDs
        $ids = array_map('intval', $input['ids']);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("
            UPDATE notifications SET is_read = TRUE
            WHERE user_id = ? AND id IN ($placeholders) AND is_read = FALSE
        ");
        $stmt->execute(array_merge([$user['id']], $ids));
        $count = $stmt->rowCount();
        sendSuccess(['updated' => $count], "$count notifications marked as read.");

    } elseif (!empty($input['id'])) {
        // Mark single
        $stmt = $db->prepare("
            UPDATE notifications SET is_read = TRUE
            WHERE user_id = :uid AND id = :nid AND is_read = FALSE
        ");
        $stmt->execute([':uid' => $user['id'], ':nid' => $input['id']]);
        $count = $stmt->rowCount();
        sendSuccess(['updated' => $count], $count > 0 ? 'Notification marked as read.' : 'Already read.');

    } else {
        sendValidationErrors(['id' => 'Provide "id", "ids", or "all"']);
    }

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to mark notifications.');
    }
}

<?php
/**
 * StayRent API - List Messages in a Conversation
 *
 * GET /api/messages/list.php?conversation_id=1&page=1
 *
 * Auth: Any authenticated user (must be part of the conversation)
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$conversationId = isset($_GET['conversation_id']) ? (int) $_GET['conversation_id'] : 0;
if ($conversationId <= 0) {
    sendError('conversation_id is required');
}

$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset  = ($page - 1) * $perPage;

try {
    $db = db();

    // Verify user is part of this conversation
    $check = $db->prepare("
        SELECT id FROM conversations
        WHERE id = :cid AND (sender_id = :uid1 OR receiver_id = :uid2)
        LIMIT 1
    ");
    $check->execute([':cid' => $conversationId, ':uid1' => $user['id'], ':uid2' => $user['id']]);
    if (!$check->fetch()) {
        sendForbidden('You are not part of this conversation.');
    }

    // Count total messages
    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM messages WHERE conversation_id = :cid");
    $countStmt->execute([':cid' => $conversationId]);
    $total = (int) $countStmt->fetch()['total'];

    // Fetch messages
    $stmt = $db->prepare("
        SELECT id, conversation_id, sender_id, message, is_read, created_at
        FROM messages
        WHERE conversation_id = :cid
        ORDER BY created_at ASC
        LIMIT :limit OFFSET :offset
    ");
    $stmt->bindValue(':cid', $conversationId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $items = array_map(function ($m) {
        return [
            'id'              => (int) $m['id'],
            'conversation_id' => (int) $m['conversation_id'],
            'sender_id'       => (int) $m['sender_id'],
            'message'         => $m['message'],
            'is_read'         => (bool) $m['is_read'],
            'created_at'      => $m['created_at'],
        ];
    }, $rows);

    // Mark unread messages from the other user as read
    $mark = $db->prepare("
        UPDATE messages
        SET is_read = TRUE
        WHERE conversation_id = :cid1 AND sender_id != :uid AND is_read = FALSE
    ");
    $mark->execute([':cid1' => $conversationId, ':uid' => $user['id']]);

    sendPaginated($items, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load messages.');
    }
}

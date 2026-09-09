<?php
/**
 * StayRent API - Create (or reuse) a Conversation
 *
 * POST /api/messages/create.php
 *
 * Body: { "receiver_id": 2, "property_id": 1 }
 *
 * Auth: Any authenticated user
 *
 * Creates an empty conversation between the caller and the receiver, or
 * returns the existing one. Does not send a message - use send.php for that.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$input = getJsonInput();
if (empty($input['receiver_id'])) {
    sendValidationErrors(['receiver_id' => 'Receiver is required']);
}

$receiverId = (int) $input['receiver_id'];
$propertyId = isset($input['property_id']) ? (int) $input['property_id'] : null;

if ($receiverId <= 0) {
    sendError('Invalid receiver_id');
}

if ($receiverId === $user['id']) {
    sendError('You cannot start a conversation with yourself');
}

try {
    $db = db();

    $recvStmt = $db->prepare("SELECT id FROM users WHERE id = :rid AND is_active = TRUE LIMIT 1");
    $recvStmt->execute([':rid' => $receiverId]);
    if (!$recvStmt->fetch()) {
        sendNotFound('Receiver not found');
    }

    $convStmt = $db->prepare("
        SELECT id FROM conversations
        WHERE ((sender_id = :a AND receiver_id = :b) OR (sender_id = :c AND receiver_id = :d))
        LIMIT 1
    ");
    $convStmt->execute([':a' => $user['id'], ':b' => $receiverId, ':c' => $receiverId, ':d' => $user['id']]);
    $existing = $convStmt->fetch();

    if ($existing) {
        sendSuccess(['conversation_id' => (int) $existing['id']], 'Conversation already exists');
    }

    $create = $db->prepare("
        INSERT INTO conversations (sender_id, receiver_id, property_id, created_at)
        VALUES (:sender, :receiver, :prop, :created_at)
    ");
    $create->execute([
        ':sender'     => $user['id'],
        ':receiver'   => $receiverId,
        ':prop'       => $propertyId,
        ':created_at' => date('Y-m-d H:i:s'),
    ]);

    sendCreated(['conversation_id' => (int) $db->lastInsertId()], 'Conversation started');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to start conversation.');
    }
}
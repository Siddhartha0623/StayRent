<?php
/**
 * StayRent API - Send a Message
 *
 * POST /api/messages/send.php
 *
 * Body: { "receiver_id": 2, "message": "Hello!", "property_id": null }
 *
 * Auth: Any authenticated user
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$input = getJsonInput();
if (empty($input['receiver_id']) || empty($input['message'])) {
    sendValidationErrors(array_filter([
        'receiver_id' => empty($input['receiver_id']) ? 'Receiver is required' : null,
        'message'     => empty($input['message']) ? 'Message is required' : null,
    ]));
}

$receiverId = (int) $input['receiver_id'];
$message    = sanitize($input['message']);

if ($receiverId <= 0) {
    sendError('Invalid receiver_id');
}

if ($receiverId === $user['id']) {
    sendError('You cannot send a message to yourself');
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // Verify receiver exists
    $recvStmt = $db->prepare("SELECT id, full_name FROM users WHERE id = :rid AND is_active = TRUE LIMIT 1");
    $recvStmt->execute([':rid' => $receiverId]);
    $receiver = $recvStmt->fetch();
    if (!$receiver) {
        sendNotFound('Receiver not found');
    }

    // Find existing conversation between the two users
    $convStmt = $db->prepare("
        SELECT id FROM conversations
        WHERE ((sender_id = :a AND receiver_id = :b) OR (sender_id = :c AND receiver_id = :d))
        LIMIT 1
    ");
    $convStmt->execute([':a' => $user['id'], ':b' => $receiverId, ':c' => $receiverId, ':d' => $user['id']]);
    $conv = $convStmt->fetch();

    if ($conv) {
        $conversationId = (int) $conv['id'];
    } else {
        // Create new conversation
        $createConv = $db->prepare("
            INSERT INTO conversations (sender_id, receiver_id, property_id, last_message, last_message_at, created_at)
            VALUES (:sender, :receiver, :prop, :msg, :last_msg_at, :created_at)
        ");
        $createConv->execute([
            ':sender'      => $user['id'],
            ':receiver'    => $receiverId,
            ':prop'        => $input['property_id'] ?? null,
            ':msg'         => $message,
            ':last_msg_at' => $now,
            ':created_at'  => $now,
        ]);
        $conversationId = (int) $db->lastInsertId();
    }

    // Insert message
    $msgStmt = $db->prepare("
        INSERT INTO messages (conversation_id, sender_id, message, is_read, created_at)
        VALUES (:cid, :sid, :msg, FALSE, :now)
    ");
    $msgStmt->execute([
        ':cid'  => $conversationId,
        ':sid'  => $user['id'],
        ':msg'  => $message,
        ':now'  => $now,
    ]);
    $messageId = (int) $db->lastInsertId();

    // Update conversation last_message
    $updateConv = $db->prepare("
        UPDATE conversations SET last_message = :msg, last_message_at = :now WHERE id = :cid
    ");
    $updateConv->execute([
        ':msg' => $message,
        ':now' => $now,
        ':cid' => $conversationId,
    ]);

    // Notify receiver
    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :msg, 'message', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'   => $receiverId,
        ':title' => 'New Message',
        ':msg'   => $user['full_name'] . ' sent you a message',
        ':data'  => json_encode(['conversation_id' => $conversationId, 'message_id' => $messageId]),
        ':now'   => $now,
    ]);

    // Complement with an FCM push (silent no-op when FCM is not configured).
    notification_push($db, $receiverId, 'New Message',
        $user['full_name'] . ' sent you a message', 'message',
        ['conversation_id' => $conversationId, 'message_id' => $messageId]);

    sendCreated([
        'message_id'      => $messageId,
        'conversation_id' => $conversationId,
        'id'              => $messageId,
        'sender_id'       => (int) $user['id'],
        'receiver_id'     => $receiverId,
        'message'         => $message,
        'is_read'         => false,
        'created_at'      => $now,
    ], 'Message sent successfully');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to send message.');
    }
}

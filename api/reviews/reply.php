<?php
/**
 * StayRent API - Owner Reply to Review
 *
 * POST /api/reviews/reply.php
 *
 * Body: { "id": 1, "reply": "Thank you for your feedback!" }
 *
 * Auth: Owner only (must own the property the review is for)
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

$input = getJsonInput();
if ($input === null || empty($input['id']) || empty($input['reply'])) {
    sendValidationErrors(['id' => 'Review ID is required', 'reply' => 'Reply text is required']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // Get review with property owner check
    $stmt = $db->prepare("
        SELECT r.id, r.property_id, r.owner_reply, p.owner_id
        FROM reviews r
        JOIN properties p ON p.id = r.property_id
        WHERE r.id = :id
    ");
    $stmt->execute([':id' => $input['id']]);
    $review = $stmt->fetch();

    if (!$review) {
        sendNotFound('Review not found');
    }
    if ($review['owner_id'] != $user['id']) {
        sendForbidden('Access denied');
    }
    if ($review['owner_reply']) {
        sendError('You have already replied to this review');
    }

    $stmt = $db->prepare("
        UPDATE reviews SET owner_reply = :reply, replied_at = :replied_at, updated_at = :updated_at WHERE id = :id
    ");
    $stmt->execute([':reply' => $input['reply'], ':replied_at' => $now, ':updated_at' => $now, ':id' => $input['id']]);

    sendSuccess(['id' => (int) $input['id']], 'Reply submitted successfully.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to reply.');
    }
}

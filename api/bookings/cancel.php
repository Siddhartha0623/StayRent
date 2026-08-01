<?php
/**
 * StayRent API - Cancel Booking
 *
 * POST /api/bookings/cancel.php
 *
 * Body: { "id": 1, "reason": "Found another place" }
 *
 * Auth: Student (own booking)
 * Status: pending|confirmed -> cancelled
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('student');

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

if (empty($input['id'])) {
    sendValidationErrors(['id' => 'Booking ID is required']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $stmt = $db->prepare("SELECT * FROM bookings WHERE id = :id");
    $stmt->execute([':id' => $input['id']]);
    $booking = $stmt->fetch();

    if (!$booking) {
        sendNotFound('Booking not found');
    }
    if ($booking['student_id'] != $user['id']) {
        sendForbidden('Access denied');
    }
    if (!in_array($booking['status'], ['pending', 'confirmed'])) {
        sendError('Only pending or confirmed bookings can be cancelled');
    }

    $stmt = $db->prepare("
        UPDATE bookings SET status = 'cancelled', cancellation_reason = :reason, updated_at = :now WHERE id = :id
    ");
    $stmt->execute([
        ':reason' => $input['reason'] ?? null,
        ':now'    => $now,
        ':id'     => $input['id'],
    ]);

    // Notify owner
    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'booking', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $booking['owner_id'],
        ':title'   => 'Booking Cancelled',
        ':message' => "A booking for property #{$booking['property_id']} has been cancelled by the student." . (!empty($input['reason']) ? " Reason: {$input['reason']}" : ''),
        ':data'    => json_encode(['booking_id' => (int) $input['id']]),
        ':now'     => $now,
    ]);

    sendSuccess(['id' => (int) $input['id'], 'status' => 'cancelled'], 'Booking cancelled.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to cancel booking.');
    }
}

<?php
/**
 * StayRent API - Approve Booking
 *
 * POST /api/bookings/approve.php
 *
 * Body: { "id": 1 }
 *
 * Auth: Owner only (must be the property owner)
 * Status: pending -> confirmed
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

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
    if ($booking['owner_id'] != $user['id']) {
        sendForbidden('Access denied');
    }
    if ($booking['status'] !== 'pending') {
        sendError('Only pending bookings can be approved');
    }

    // Update status
    $stmt = $db->prepare("
        UPDATE bookings SET status = 'confirmed', updated_at = :now WHERE id = :id
    ");
    $stmt->execute([':now' => $now, ':id' => $input['id']]);

    // Notify student
    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'booking', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $booking['student_id'],
        ':title'   => 'Booking Confirmed',
        ':message' => "Your booking for property #{$booking['property_id']} has been confirmed by the owner.",
        ':data'    => json_encode(['booking_id' => (int) $input['id']]),
        ':now'     => $now,
    ]);

    sendSuccess(['id' => (int) $input['id'], 'status' => 'confirmed'], 'Booking confirmed successfully.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to approve booking.');
    }
}

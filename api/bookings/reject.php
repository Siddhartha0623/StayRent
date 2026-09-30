<?php
/**
 * StayRent API - Reject Booking
 *
 * POST /api/bookings/reject.php
 *
 * Body: { "id": 1, "reason": "Not available" }
 *
 * Auth: Owner only
 * Status: pending -> cancelled (with rejection reason)
 *
 * ATOMICITY (see bookings/approve.php)
 *   Runs in a transaction holding the booking row lock (SELECT ... FOR UPDATE)
 *   and the UPDATE re-asserts the source state in its WHERE clause with a
 *   rowCount() check. A request that loses the race to approve.php (or a
 *   duplicate reject) is rolled back with the same controlled error a stale
 *   sequential retry would get, and emits NO notification and NO
 *   cancellation_reason — so a booking that ended 'confirmed' can never be
 *   stamped with a rejection reason by the losing racer.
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

    $db->beginTransaction();

    // Lock the booking row so concurrent approve/reject/cancel calls on this
    // booking are serialized here rather than interleaving below.
    $stmt = $db->prepare("SELECT * FROM bookings WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $input['id']]);
    $booking = $stmt->fetch();

    if (!$booking) {
        $db->rollBack();
        sendNotFound('Booking not found');
    }
    if ($booking['owner_id'] != $user['id']) {
        $db->rollBack();
        sendForbidden('Access denied');
    }
    if ($booking['status'] !== 'pending') {
        $db->rollBack();
        sendError('Only pending bookings can be rejected');
    }

    // Atomic transition: the source state is part of the WHERE clause, so a
    // racing approve that already confirmed this row cannot be overwritten and
    // this rejection cannot write a cancellation_reason onto a 'confirmed'
    // booking.
    $stmt = $db->prepare("
        UPDATE bookings SET status = 'cancelled', cancellation_reason = :reason, updated_at = :now
        WHERE id = :id AND status = 'pending'
    ");
    $stmt->execute([
        ':reason' => $input['reason'] ?? null,
        ':now'    => $now,
        ':id'     => $input['id'],
    ]);
    if ($stmt->rowCount() !== 1) {
        $db->rollBack();
        sendError('Only pending bookings can be rejected');
    }

    // Notify student — only by the request that actually performed the
    // transition, so a losing racer never sends a bogus "Booking Rejected".
    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'booking', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $booking['student_id'],
        ':title'   => 'Booking Rejected',
        ':message' => "Your booking for property #{$booking['property_id']} has been rejected." . (!empty($input['reason']) ? " Reason: {$input['reason']}" : ''),
        ':data'    => json_encode(['booking_id' => (int) $input['id']]),
        ':now'     => $now,
    ]);

    $db->commit();

    sendSuccess(['id' => (int) $input['id'], 'status' => 'cancelled'], 'Booking rejected.');

} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    // 23505 = unique_violation. Defensive only; see approve.php.
    $sqlState = $e->getCode() ?: (string) ($e->errorInfo[0] ?? '');
    if ($sqlState === '23505') {
        sendError('Booking was already updated by another request.');
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to reject booking.');
    }
}

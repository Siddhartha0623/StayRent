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
 *
 * ATOMICITY (see bookings/approve.php)
 *   Runs in a transaction holding the booking row lock (SELECT ... FOR UPDATE)
 *   and the UPDATE re-asserts the source states in its WHERE clause with a
 *   rowCount() check. A request that loses the race to approve.php / reject.php
 *   is rolled back and emits NO notification and NO cancellation_reason.
 *
 *   NOTE ON BUSINESS SEMANTICS (unchanged by this fix): both 'pending' and
 *   'confirmed' remain valid source states, so a student may still cancel a
 *   booking the owner just confirmed. That is the pre-existing rule; what this
 *   fix guarantees is that each request is validated against the state that is
 *   actually committed, so a cancellation is never applied on top of a stale
 *   snapshot and never double-notifies.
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
    if ($booking['student_id'] != $user['id']) {
        $db->rollBack();
        sendForbidden('Access denied');
    }
    if (!in_array($booking['status'], ['pending', 'confirmed'], true)) {
        $db->rollBack();
        sendError('Only pending or confirmed bookings can be cancelled');
    }

    // Atomic transition: the source states are part of the WHERE clause, so a
    // racing approve that already moved the row out of this set cannot be
    // overwritten, and this cancellation is applied at most once.
    $stmt = $db->prepare("
        UPDATE bookings SET status = 'cancelled', cancellation_reason = :reason, updated_at = :now
        WHERE id = :id AND status IN ('pending', 'confirmed')
    ");
    $stmt->execute([
        ':reason' => $input['reason'] ?? null,
        ':now'    => $now,
        ':id'     => $input['id'],
    ]);
    if ($stmt->rowCount() !== 1) {
        $db->rollBack();
        sendError('Only pending or confirmed bookings can be cancelled');
    }

    // Notify owner — only by the request that actually performed the
    // transition, so a losing racer never sends a bogus "Booking Cancelled".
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

    $db->commit();

    sendSuccess(['id' => (int) $input['id'], 'status' => 'cancelled'], 'Booking cancelled.');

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
        sendServerError('Failed to cancel booking.');
    }
}

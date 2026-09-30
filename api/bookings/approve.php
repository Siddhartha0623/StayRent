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
 *
 * ATOMICITY (see bookings/payment.php for the reference pattern)
 *   The transition is performed inside a transaction that holds the booking
 *   row lock (SELECT ... FOR UPDATE), and the UPDATE itself re-asserts the
 *   source state in its WHERE clause with a rowCount() check. Both layers are
 *   required: the lock serializes concurrent callers on this booking, and the
 *   guarded UPDATE guarantees the transition is applied at most once even if
 *   the lock is ever bypassed.
 *
 *   A losing concurrent request therefore gets the same controlled
 *   'Only pending bookings can be approved' error a stale sequential retry
 *   would get, and it emits NO notification: the side effect runs only after
 *   the guarded UPDATE reports success.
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
        sendError('Only pending bookings can be approved');
    }

    // Atomic transition: the source state is part of the WHERE clause, so a
    // racing approve/reject/cancel that already moved the row cannot be
    // overwritten. rowCount() === 0 means someone else won the transition.
    $stmt = $db->prepare("
        UPDATE bookings SET status = 'confirmed', updated_at = :now
        WHERE id = :id AND status = 'pending'
    ");
    $stmt->execute([':now' => $now, ':id' => $input['id']]);
    if ($stmt->rowCount() !== 1) {
        $db->rollBack();
        sendError('Only pending bookings can be approved');
    }

    // Notify student — only reached by the request that actually performed
    // the transition, so a duplicate/racing approval never double-notifies.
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

    $db->commit();

    sendSuccess(['id' => (int) $input['id'], 'status' => 'confirmed'], 'Booking confirmed successfully.');

} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    // 23505 = unique_violation. Defensive only: bookings has no unique
    // constraint on this path, but if one is ever added the loser must get a
    // controlled error rather than a 500. Mirrors settlements/create.php.
    $sqlState = $e->getCode() ?: (string) ($e->errorInfo[0] ?? '');
    if ($sqlState === '23505') {
        sendError('Booking was already updated by another request.');
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to approve booking.');
    }
}

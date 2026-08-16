<?php
/**
 * StayRent API - Confirm Payment for Booking
 *
 * POST /api/bookings/payment.php
 *
 * Body: { "id": 1, "payment_method": "upi", "transaction_id": "TXN123" }
 *
 * Auth: Student (own booking)
 * Records a payment and advances booking to 'active'
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('student');

rateLimit('payment', 5, 300, 'user');

// Manual driver is dev/test only. In production, bookings are paid via
// POST /api/payments/create-order.php + the signed payment webhook - a client
// POST here is never treated as proof of payment.
payment_require_manual();

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$errors = [];
if (empty($input['id'])) $errors['id'] = 'Booking ID is required';
if (empty($input['payment_method'])) $errors['payment_method'] = 'Payment method is required';

if (!empty($errors)) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');
    $db->beginTransaction();

    // Lock the booking row so concurrent double-payment is serialized.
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
    if ($booking['status'] !== 'confirmed') {
        $db->rollBack();
        sendError('Only confirmed bookings can be paid for');
    }

    // Insert payment
    $payStmt = $db->prepare("
        INSERT INTO payments (user_id, amount, payment_method, payment_gateway, transaction_id, status, description, created_at, updated_at)
        VALUES (:uid, :amount, :method, 'manual', :txn_id, 'completed', :desc, :created_at, :updated_at)
    ");
    $payStmt->execute([
        ':uid'         => $user['id'],
        ':amount'      => $booking['total_amount'],
        ':method'      => $input['payment_method'],
        ':txn_id'      => $input['transaction_id'] ?? null,
        ':desc'        => "Payment for booking #{$booking['id']}",
        ':created_at'  => $now,
        ':updated_at'  => $now,
    ]);

    // Advance booking to active (guarded so a double-submit cannot re-advance)
    $stmt = $db->prepare("
        UPDATE bookings SET status = 'active', updated_at = :now WHERE id = :id AND status = 'confirmed'
    ");
    $stmt->execute([':now' => $now, ':id' => $input['id']]);
    if ($stmt->rowCount() === 0) {
        $db->rollBack();
        sendError('Only confirmed bookings can be paid for');
    }

    // Notify owner
    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'payment', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $booking['owner_id'],
        ':title'   => 'Payment Received',
        ':message' => "Payment of ₹{$booking['total_amount']} received for booking #{$booking['id']}. Booking is now active.",
        ':data'    => json_encode(['booking_id' => (int) $input['id']]),
        ':now'     => $now,
    ]);

    $db->commit();

    payment_record_manual($user['id'], 'booking', (int) $input['id'], (float) $booking['total_amount']);

    sendSuccess([
        'id'     => (int) $input['id'],
        'status' => 'active',
        'payment' => [
            'amount'    => (float) $booking['total_amount'],
            'method'    => $input['payment_method'],
            'txn_id'    => $input['transaction_id'] ?? null,
        ],
    ], 'Payment recorded. Booking is now active.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to process payment.');
    }
}

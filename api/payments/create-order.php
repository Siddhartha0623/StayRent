<?php
/**
 * StayRent API - Create Payment Order
 *
 * POST /api/payments/create-order.php
 *
 * Body: {
 *   "kind": "booking" | "food_order" | "food_subscription",
 *   "id": 123
 * }
 *
 * Auth: Student, Citizen or Owner (must own the entity).
 *
 * Creates a server-side payment order for an existing entity and, in the
 * razorpay driver, a gateway order whose amount is computed server-side from
 * the database - the client never supplies the amount or a transaction id.
 * The entity only advances to paid/active after the signed payment webhook
 * verifies order id, amount, currency, user and entity.
 *
 * In the manual (dev-only) driver this still creates the payment order and
 * returns a synthetic gateway_order_id so frontends have one code path.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole(['student', 'citizen', 'owner']);

rateLimit('payment', 5, 300, 'user');

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$kind = (string) ($input['kind'] ?? '');
$refId = (int) ($input['id'] ?? 0);

if (!in_array($kind, ['booking', 'food_order', 'food_subscription'], true)) {
    sendValidationErrors(['kind' => 'kind must be "booking", "food_order" or "food_subscription"']);
}
if ($refId <= 0) {
    sendValidationErrors(['id' => 'A valid entity id is required']);
}

try {
    $db = db();
    $userId = (int) $user['id'];
    $amount = null;

    if ($kind === 'booking') {
        if ($user['role'] !== 'student') {
            sendForbidden('Only students can pay for bookings');
        }
        $stmt = $db->prepare("SELECT * FROM bookings WHERE id = :id FOR UPDATE");
        $stmt->execute([':id' => $refId]);
        $booking = $stmt->fetch();
        if (!$booking) {
            sendNotFound('Booking not found');
        }
        if ((int) $booking['student_id'] !== $userId) {
            sendForbidden('Access denied');
        }
        if ($booking['status'] !== 'confirmed') {
            sendError('Only confirmed bookings can be paid for');
        }
        $amount = (float) $booking['total_amount'];

    } elseif ($kind === 'food_order') {
        $stmt = $db->prepare("SELECT * FROM food_orders WHERE id = :id FOR UPDATE");
        $stmt->execute([':id' => $refId]);
        $item = $stmt->fetch();
        if (!$item) {
            sendNotFound('Food order not found');
        }
        if ((int) $item['student_id'] !== $userId) {
            sendForbidden('Access denied');
        }
        if ($item['payment_status'] === 'paid') {
            sendError('This food order is already paid.', 422);
        }
        $amount = (float) $item['amount'];

    } else { // food_subscription
        $stmt = $db->prepare("SELECT * FROM food_subscriptions WHERE id = :id FOR UPDATE");
        $stmt->execute([':id' => $refId]);
        $item = $stmt->fetch();
        if (!$item) {
            sendNotFound('Food subscription not found');
        }
        if ((int) $item['student_id'] !== $userId) {
            sendForbidden('Access denied');
        }
        if ($item['payment_status'] === 'paid') {
            sendError('This food subscription is already paid.', 422);
        }
        $amount = (float) $item['total_amount'];
    }

    $order = payment_create_order($userId, $kind, $refId, $amount);

    sendCreated($order, 'Payment order created. Complete the checkout to pay.');

} catch (RuntimeException $e) {
    sendError($e->getMessage(), $e->getCode() === 502 ? 502 : 400);
} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to create payment order.');
    }
}

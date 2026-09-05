<?php
/**
 * StayRent API - Confirm Payment (manual/dev driver only)
 *
 * POST /api/payments/confirm.php
 * Body: { "payment_order_id": 123, "payment_method": "upi" }
 *
 * Auth: the owner of the payment order (student/citizen/owner).
 *
 * Manual driver ONLY (payment_require_manual). In dev, the app runs the same
 * create-order -> capture sequence it would in production, but instead of a
 * signed Razorpay webhook it confirms through this endpoint, which runs the
 * exact same verified `payment_process_capture` path. Never enabled in
 * production (payment_require_manual blocks it when PAYMENT_DRIVER is razorpay),
 * so client-side confirmation can never settle a real payment.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

rateLimit('payment', 5, 300, 'user');

payment_require_manual();

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$poId = (int) ($input['payment_order_id'] ?? 0);
if ($poId <= 0) {
    sendValidationErrors(['payment_order_id' => 'A valid payment_order_id is required']);
}

$method = strtolower((string) ($input['payment_method'] ?? 'upi'));
$allowedMethods = ['upi', 'card', 'cash', 'wallet', 'netbanking'];
if (!in_array($method, $allowedMethods, true)) {
    $method = 'upi';
}

try {
    $db = db();

    $stmt = $db->prepare("SELECT * FROM payment_orders WHERE id = :id");
    $stmt->execute([':id' => $poId]);
    $po = $stmt->fetch();

    if (!$po) {
        sendNotFound('Payment order not found');
    }
    if ((int) $po['user_id'] !== (int) $user['id']) {
        sendForbidden('Access denied');
    }
    if ($po['status'] === 'paid') {
        // Already settled - report current state (idempotent, mirrors the
        // webhook's duplicate-capture behaviour).
        $state = payment_status_for($po['kind'], (int) $po['ref_id']);
        sendSuccess(array_merge($state ?: [], ['captured' => true]), 'Payment already confirmed.');
    }
    if ($po['status'] !== 'created') {
        sendError('Payment order is not payable', 422);
    }

    $amountPaise = (int) round((float) $po['amount'] * 100);
    $gatewayPaymentId = 'manual_confirm_' . $po['receipt'] . '_' . bin2hex(random_bytes(4));

    $result = payment_process_capture($poId, $gatewayPaymentId, $method, $amountPaise, (string) $po['currency'], 'payment.captured');

    if ($result['status'] === 'rejected') {
        sendError($result['message'], 422);
    }
    if ($result['status'] === 'duplicate') {
        // Already applied - report the current settled state as success.
        $state = payment_status_for($po['kind'], (int) $po['ref_id']);
        sendSuccess($state, 'Payment already confirmed.');
    }

    $state = payment_status_for($po['kind'], (int) $po['ref_id']);
    sendSuccess(array_merge($state ?: [], [
        'entity'   => $result['entity'] ?? null,
        'captured' => true,
    ]), 'Payment confirmed.');
} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to confirm payment.');
    }
}
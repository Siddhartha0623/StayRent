<?php
/**
 * StayRent API - Payment Order Status
 *
 * GET /api/payments/status.php?kind=booking&id=123
 *   or /api/payments/status.php?payment_order_id=42
 *
 * Auth: Student, Citizen or Owner (must own the payment order).
 *
 * Returns the server-side payment lifecycle status so the client can refresh
 * after returning from the gateway checkout.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole(['student', 'citizen', 'owner']);

$poId  = (int) ($_GET['payment_order_id'] ?? 0);
$kind  = (string) ($_GET['kind'] ?? '');
$refId = (int) ($_GET['id'] ?? 0);

if ($poId > 0) {
    $stmt = db()->prepare("SELECT * FROM payment_orders WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $poId]);
    $po = $stmt->fetch();
} elseif ($kind !== '' && $refId > 0) {
    if (!in_array($kind, ['booking', 'subscription', 'food_order', 'food_subscription', 'tenancy', 'rent_installment'], true)) {
        sendValidationErrors(['kind' => 'Invalid payment kind']);
    }
    $stmt = db()->prepare("SELECT * FROM payment_orders WHERE kind = :kind AND ref_id = :ref ORDER BY id DESC LIMIT 1");
    $stmt->execute([':kind' => $kind, ':ref' => $refId]);
    $po = $stmt->fetch();
} else {
    sendValidationErrors(['kind' => 'Provide payment_order_id or kind + id']);
}

if (!$po) {
    sendNotFound('Payment order not found');
}

if ((int) $po['user_id'] !== (int) $user['id']) {
    sendForbidden('Access denied');
}

sendSuccess([
    'payment_order_id'   => (int) $po['id'],
    'status'             => $po['status'],
    'amount'             => (float) $po['amount'],
    'currency'           => $po['currency'],
    'gateway'            => $po['gateway'],
    'gateway_order_id'   => $po['gateway_order_id'],
    'gateway_payment_id' => $po['gateway_payment_id'],
    'paid_at'            => $po['paid_at'],
], 'Payment order status.');

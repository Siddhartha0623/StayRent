<?php
/**
 * StayRent API - Record Payment for a Food Order / Subscription
 *
 * POST /api/food/pay.php
 *
 * Body: {
 *   "kind": "order" | "subscription",
 *   "id": 123,
 *   "payment_method": "upi",
 *   "transaction_id": "TXN123"   // optional
 * }
 *
 * Auth: Student, Citizen or Owner (must own the order/subscription).
 * Marks the item paid so the food provider can complete/deliver it and
 * receive their wallet payout.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole(['student', 'citizen', 'owner']);

rateLimit('payment', 5, 300, 'user');

// Manual driver is dev/test only. In production, food is paid via
// POST /api/payments/create-order.php + the signed payment webhook - a client
// POST here is never treated as proof of payment.
payment_require_manual();

$input = getJsonInput();
if ($input === []) {
    sendError('Invalid JSON body');
}

$errors = [];
$kind = $input['kind'] ?? '';
if (!in_array($kind, ['order', 'subscription'], true)) {
    $errors['kind'] = 'kind must be "order" or "subscription"';
}
if (empty($input['id'])) {
    $errors['id'] = 'Food order/subscription ID is required';
}
if (empty($input['payment_method'])) {
    $errors['payment_method'] = 'Payment method is required';
}
if (!empty($errors)) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');
    $db->beginTransaction();

    if ($kind === 'order') {
        $stmt = $db->prepare("SELECT * FROM food_orders WHERE id = :id FOR UPDATE");
    } else {
        $stmt = $db->prepare("SELECT * FROM food_subscriptions WHERE id = :id FOR UPDATE");
    }
    $stmt->execute([':id' => $input['id']]);
    $item = $stmt->fetch();

    if (!$item) {
        $db->rollBack();
        sendNotFound('Food ' . $kind . ' not found');
    }
    if ((int) $item['student_id'] !== (int) $user['id']) {
        $db->rollBack();
        sendForbidden('Access denied');
    }
    if ($item['payment_status'] === 'paid') {
        $db->rollBack();
        sendError('This food ' . $kind . ' is already paid.', 422);
    }

    $amount = $kind === 'order' ? (float) $item['amount'] : (float) $item['total_amount'];
    $label  = $kind === 'order' ? 'order' : 'subscription';

    // Record the payment
    $payStmt = $db->prepare("
        INSERT INTO payments (user_id, amount, payment_method, payment_gateway, transaction_id, status, description, metadata, created_at, updated_at)
        VALUES (:uid, :amount, :method, 'manual', :txn_id, 'completed', :desc, :meta, :created_at, :updated_at)
    ");
    $payStmt->execute([
        ':uid'        => $user['id'],
        ':amount'     => $amount,
        ':method'     => $input['payment_method'],
        ':txn_id'     => $input['transaction_id'] ?? null,
        ':desc'       => "Payment for food {$label} #{$item['id']}",
        ':meta'       => json_encode([$kind . '_id' => (int) $item['id'], 'provider_id' => (int) $item['provider_id']]),
        ':created_at' => $now,
        ':updated_at' => $now,
    ]);

    // Mark paid (only if still unpaid - idempotency guard under the row lock)
    if ($kind === 'order') {
        $upd = $db->prepare("UPDATE food_orders SET payment_status = 'paid', paid_at = :paid_at, status = 'accepted', updated_at = :updated_at WHERE id = :id AND payment_status != 'paid'");
    } else {
        $upd = $db->prepare("UPDATE food_subscriptions SET payment_status = 'paid', paid_at = :paid_at, updated_at = :updated_at WHERE id = :id AND payment_status != 'paid'");
    }
    $upd->execute([':paid_at' => $now, ':updated_at' => $now, ':id' => $item['id']]);
    if ($upd->rowCount() === 0) {
        $db->rollBack();
        sendError('This food ' . $kind . ' is already paid.', 422);
    }

    // Notify provider
    $provStmt = $db->prepare("SELECT user_id FROM service_providers WHERE id = :pid");
    $provStmt->execute([':pid' => $item['provider_id']]);
    $providerUserId = (int) ($provStmt->fetchColumn() ?: 0);
    if ($providerUserId > 0) {
        $notifStmt = $db->prepare("
            INSERT INTO notifications (user_id, title, message, type, data, created_at)
            VALUES (:uid, :title, :message, 'payment', :data, :now)
        ");
        $notifStmt->execute([
            ':uid'     => $providerUserId,
            ':title'   => 'Payment Received',
            ':message' => "Payment of ₹" . number_format($amount, 2) . " received for food {$label} #{$item['id']}.",
            ':data'    => json_encode([$kind . '_id' => (int) $item['id']]),
            ':now'     => $now,
        ]);
    }

    $db->commit();

    $poKind = $kind === 'order' ? 'food_order' : 'food_subscription';
    payment_record_manual($user['id'], $poKind, (int) $item['id'], $amount);

    sendSuccess([
        'id'             => (int) $item['id'],
        'kind'           => $kind,
        'amount'         => $amount,
        'payment_status' => 'paid',
        'payment'        => [
            'method' => $input['payment_method'],
            'txn_id' => $input['transaction_id'] ?? null,
        ],
    ], 'Payment recorded. The provider has been notified.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to record payment.');
    }
}

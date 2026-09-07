<?php
/**
 * StayRent API - Subscribe to Plan
 *
 * POST /api/subscriptions/subscribe.php
 *
 * Body: { "plan_id": 2 }
 *
 * Auth: Owner only
 *
 * Manual driver (development/testing only):
 *   Body may also carry { "payment_method": "upi", "payment_reference": "TXN123" }
 *   for local confirmation. A payment_orders audit row is written but nothing
 *   is verified - manual mode can never run in production (config guard).
 *
 * Razorpay driver (production):
 *   Creates the subscription in 'pending' state plus a payment order and returns
 *   the checkout payload. The subscription only becomes 'active' after the
 *   signed payment.captured webhook verifies order id, amount, currency, user
 *   and plan. Client-provided transaction ids are never proof of payment.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

rateLimit('payment', 5, 300, 'user');

$input = getJsonInput();
if ($input === null || empty($input['plan_id'])) {
    sendValidationErrors(['plan_id' => 'Plan ID is required']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');
    $today = date('Y-m-d');

    // Get plan
    $planStmt = $db->prepare("SELECT * FROM subscription_plans WHERE id = :pid AND is_active = TRUE");
    $planStmt->execute([':pid' => $input['plan_id']]);
    $plan = $planStmt->fetch();
    if (!$plan) {
        sendNotFound('Plan not found');
    }

    $db->beginTransaction();

    // ─── Free plan: activate immediately (no money moves) ───────────────
    if ((float) $plan['price'] <= 0) {
        // Check owner already has an active subscription
        $activeStmt = $db->prepare("
            SELECT id FROM owner_subscriptions WHERE owner_id = :uid AND status = 'active' AND end_date >= :today FOR UPDATE
        ");
        $activeStmt->execute([':uid' => $user['id'], ':today' => $today]);
        if ($activeStmt->fetch()) {
            $db->rollBack();
            sendError('You already have an active subscription. Wait for it to expire or cancel it first.');
        }

        $endDate = date('Y-m-d', strtotime($today . " +{$plan['duration_days']} days"));
        $subStmt = $db->prepare("
            INSERT INTO owner_subscriptions (owner_id, plan_id, start_date, end_date, status,
                payment_amount, payment_method, payment_reference, created_at, updated_at)
            VALUES (:owner_id, :plan_id, :start_date, :end_date, 'active',
                :amount, :method, :ref, :created_at, :updated_at)
        ");
        $subStmt->execute([
            ':owner_id'    => $user['id'],
            ':plan_id'     => $plan['id'],
            ':start_date'  => $today,
            ':end_date'    => $endDate,
            ':amount'      => 0,
            ':method'      => null,
            ':ref'         => null,
            ':created_at'  => $now,
            ':updated_at'  => $now,
        ]);
        $subId = (int) $db->lastInsertId();

        $db->commit();

        sendCreated([
            'id'         => $subId,
            'plan'       => $plan['name'],
            'start_date' => $today,
            'end_date'   => $endDate,
            'amount'     => 0,
        ], "Subscribed to {$plan['name']} plan successfully.");
    }

    // ─── Paid plan ───────────────────────────────────────────────────────

    // Manual driver (dev/test): immediate confirmation, audit row only.
    if (payment_manual_mode()) {
        // Check if owner already has an active subscription (lock to serialize concurrent subscribes)
        $activeStmt = $db->prepare("
            SELECT id FROM owner_subscriptions WHERE owner_id = :uid AND status = 'active' AND end_date >= :today FOR UPDATE
        ");
        $activeStmt->execute([':uid' => $user['id'], ':today' => $today]);
        if ($activeStmt->fetch()) {
            $db->rollBack();
            sendError('You already have an active subscription. Wait for it to expire or cancel it first.');
        }

        // Calculate end date
        $endDate = date('Y-m-d', strtotime($today . " +{$plan['duration_days']} days"));

        // Insert subscription
        $subStmt = $db->prepare("
            INSERT INTO owner_subscriptions (owner_id, plan_id, start_date, end_date, status,
                payment_amount, payment_method, payment_reference, created_at, updated_at)
            VALUES (:owner_id, :plan_id, :start_date, :end_date, 'active',
                :amount, :method, :ref, :created_at, :updated_at)
        ");
        $subStmt->execute([
            ':owner_id'    => $user['id'],
            ':plan_id'     => $plan['id'],
            ':start_date'  => $today,
            ':end_date'    => $endDate,
            ':amount'      => $plan['price'],
            ':method'      => $input['payment_method'] ?? 'manual',
            ':ref'         => $input['payment_reference'] ?? null,
            ':created_at'  => $now,
            ':updated_at'  => $now,
        ]);

        $subId = (int) $db->lastInsertId();

        // Record payment (legacy ledger row)
        $payStmt = $db->prepare("
            INSERT INTO payments (user_id, subscription_id, amount, payment_method, payment_gateway,
                transaction_id, status, description, created_at, updated_at)
            VALUES (:uid, :sid, :amount, :method, 'manual', :ref, 'completed', :desc, :created_at, :updated_at)
        ");
        $payStmt->execute([
            ':uid'         => $user['id'],
            ':sid'         => $subId,
            ':amount'      => $plan['price'],
            ':method'      => $input['payment_method'] ?? 'manual',
            ':ref'         => $input['payment_reference'] ?? null,
            ':desc'        => "Subscription: {$plan['name']}",
            ':created_at'  => $now,
            ':updated_at'  => $now,
        ]);

        $db->commit();

        payment_record_manual($user['id'], 'subscription', $subId, (float) $plan['price']);

        sendCreated([
            'id'         => $subId,
            'plan'       => $plan['name'],
            'start_date' => $today,
            'end_date'   => $endDate,
            'amount'     => (float) $plan['price'],
        ], "Subscribed to {$plan['name']} plan successfully.");
    }

    // ─── Razorpay driver (production): pending until verified ────────────

    // Replace any abandoned pending subscription (never auto-activated) and
    // block a new one while an active subscription exists.
    $expStmt = $db->prepare("
        UPDATE owner_subscriptions SET status = 'cancelled', updated_at = :now
        WHERE owner_id = :uid AND status = 'pending'
    ");
    $expStmt->execute([':uid' => $user['id'], ':now' => $now]);

    $activeStmt = $db->prepare("
        SELECT id FROM owner_subscriptions WHERE owner_id = :uid AND status = 'active' AND end_date >= :today FOR UPDATE
    ");
    $activeStmt->execute([':uid' => $user['id'], ':today' => $today]);
    if ($activeStmt->fetch()) {
        $db->rollBack();
        sendError('You already have an active subscription. Wait for it to expire or cancel it first.');
    }

    // Insert subscription in 'pending' - no payment recorded, not active yet.
    $subStmt = $db->prepare("
        INSERT INTO owner_subscriptions (owner_id, plan_id, start_date, end_date, status,
            payment_amount, payment_method, payment_reference, created_at, updated_at)
        VALUES (:owner_id, :plan_id, :start_date, :end_date, 'pending',
            :amount, NULL, NULL, :created_at, :updated_at)
    ");
    $subStmt->execute([
        ':owner_id'    => $user['id'],
        ':plan_id'     => $plan['id'],
        ':start_date'  => $today,
        ':end_date'    => date('Y-m-d', strtotime($today . " +{$plan['duration_days']} days")),
        ':amount'      => $plan['price'],
        ':created_at'  => $now,
        ':updated_at'  => $now,
    ]);
    $subId = (int) $db->lastInsertId();

    // Payment order (created) for the pending subscription.
    $po = payment_insert_order($db, $user['id'], 'subscription', $subId, (float) $plan['price']);

    $db->commit();

    // Create the gateway order outside the DB transaction (network call).
    $gatewayOrderId = null;
    try {
        $gatewayOrderId = razorpay_create_order($po['receipt'], $po['amount'], [
            'kind'   => 'subscription',
            'ref_id' => $subId,
        ]);
        payment_attach_gateway_order($po['id'], $gatewayOrderId);
    } catch (Throwable $e) {
        payment_set_status($po['id'], 'failed');
        sendServerError('Payment gateway is unavailable. Please try again.');
    }

    sendCreated([
        'id'     => $subId,
        'plan'   => $plan['name'],
        'amount' => (float) $plan['price'],
        'payment_order' => [
            'payment_order_id' => $po['id'],
            'gateway_order_id' => $gatewayOrderId,
            'amount'           => $po['amount'],
            'currency'         => $po['currency'],
            'key_id'           => RAZORPAY_KEY_ID,
        ],
    ], 'Subscription created. Complete payment to activate your plan.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to subscribe.');
    }
}

<?php
/**
 * StayRent API - Subscribe to Plan
 *
 * POST /api/subscriptions/subscribe.php
 *
 * Body: { "plan_id": 2, "payment_method": "upi", "payment_reference": "TXN123" }
 *
 * Auth: Owner only
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

$input = getJsonInput();
if ($input === null || empty($input['plan_id'])) {
    sendValidationErrors(['plan_id' => 'Plan ID is required']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');
    $today = date('Y-m-d');

    // Get plan
    $planStmt = $db->prepare("SELECT * FROM subscription_plans WHERE id = :pid AND is_active = 1");
    $planStmt->execute([':pid' => $input['plan_id']]);
    $plan = $planStmt->fetch();
    if (!$plan) {
        sendNotFound('Plan not found');
    }

    // Check if owner already has an active subscription
    $activeStmt = $db->prepare("
        SELECT id FROM owner_subscriptions WHERE owner_id = :uid AND status = 'active' AND end_date >= :today
    ");
    $activeStmt->execute([':uid' => $user['id'], ':today' => $today]);
    if ($activeStmt->fetch()) {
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

    // Record payment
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

    // Update user role to owner if still student
    // (already owner from registration)

    sendCreated([
        'id'         => $subId,
        'plan'       => $plan['name'],
        'start_date' => $today,
        'end_date'   => $endDate,
        'amount'     => (float) $plan['price'],
    ], "Subscribed to {$plan['name']} plan successfully.");

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to subscribe.');
    }
}

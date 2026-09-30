<?php
/**
 * StayRent API - Pause a Meal Subscription
 *
 * POST /api/food/pause.php
 *
 * Body: { "subscription_id": 123 }
 *
 * Auth: Student, Citizen or Owner (must own the subscription).
 * Pauses an active subscription; it can be resumed later via resume.php.
 * Existing subscriptions and plans are never deleted or cancelled here.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole(['student', 'citizen', 'owner']);

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$subscriptionId = (int) ($input['subscription_id'] ?? 0);
if ($subscriptionId <= 0) {
    sendValidationErrors(['subscription_id' => 'Subscription id is required']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');
    $db->beginTransaction();

    $stmt = $db->prepare("
        SELECT fs.*, sp.user_id AS provider_user_id, sp.business_name AS provider_name,
               mp.plan_name
        FROM food_subscriptions fs
        JOIN service_providers sp ON sp.id = fs.provider_id
        JOIN meal_plans mp ON mp.id = fs.plan_id
        WHERE fs.id = :id
        FOR UPDATE
    ");
    $stmt->execute([':id' => $subscriptionId]);
    $sub = $stmt->fetch();

    if (!$sub) {
        $db->rollBack();
        sendNotFound('Subscription not found');
    }
    if ((int) $sub['student_id'] !== (int) $user['id']) {
        $db->rollBack();
        sendForbidden('Access denied');
    }
    if ($sub['status'] !== 'active') {
        $db->rollBack();
        sendError('Only an active subscription can be paused.', 422);
    }

    $upd = $db->prepare("UPDATE food_subscriptions SET status = 'paused', updated_at = :now WHERE id = :id AND status = 'active'");
    $upd->execute([':id' => $subscriptionId, ':now' => $now]);

    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'food', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $sub['provider_user_id'],
        ':title'   => 'Subscription Paused',
        ':message' => "{$user['full_name']} paused their subscription: {$sub['plan_name']}",
        ':data'    => json_encode(['food_subscription_id' => (int) $subscriptionId]),
        ':now'     => $now,
    ]);

    $db->commit();

    sendSuccess(['id' => (int) $subscriptionId, 'status' => 'paused'], 'Subscription paused. Resume it anytime from My Meals.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to pause the subscription.');
    }
}
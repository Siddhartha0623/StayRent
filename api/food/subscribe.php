<?php
/**
 * StayRent API - Subscribe to a Meal Plan
 *
 * POST /api/food/subscribe.php
 *
 * Body: {
 *   "plan_id": 1,
 *   "address": "Room 204, PG Block C, Koramangala, Bangalore",
 *   "latitude": 12.9352,
 *   "longitude": 77.6245,
 *   "start_date": "2026-08-10"   // optional, defaults to today
 * }
 *
 * Auth: Student, Citizen or Owner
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

$errors = [];
if (empty($input['plan_id'])) {
    $errors['plan_id'] = 'Meal plan is required';
}
if (empty($input['address'])) {
    $errors['address'] = 'Delivery address is required';
}
if (!empty($errors)) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $planStmt = $db->prepare("
        SELECT mp.*, sp.user_id AS provider_user_id, sp.is_suspended,
               u.is_active AS provider_active
        FROM meal_plans mp
        JOIN service_providers sp ON sp.id = mp.provider_id
        JOIN users u ON u.id = sp.user_id
        WHERE mp.id = :pid AND mp.is_active = TRUE
    ");
    $planStmt->execute([':pid' => $input['plan_id']]);
    $plan = $planStmt->fetch();

    if (!$plan || (int) $plan['is_suspended'] === 1 || !(int) $plan['provider_active']) {
        sendNotFound('Meal plan not available');
    }

    $startDate = isset($input['start_date'])
        ? date('Y-m-d', strtotime((string) $input['start_date']))
        : date('Y-m-d');
    if ($startDate === false || strtotime($startDate) < strtotime('today')) {
        $startDate = date('Y-m-d');
    }
    $days = $plan['duration'] === 'weekly' ? 7 : 30;
    $endDate = date('Y-m-d', strtotime($startDate . ' +' . $days . ' days'));

    $stmt = $db->prepare("
        INSERT INTO food_subscriptions
            (student_id, provider_id, plan_id, status, start_date, end_date, total_amount, address, created_at, updated_at)
        VALUES (:student_id, :provider_id, :plan_id, 'active', :start_date, :end_date, :total_amount, :address, :created_at, :updated_at)
    ");
    $stmt->execute([
        ':student_id'   => $user['id'],
        ':provider_id'  => $plan['provider_id'],
        ':plan_id'      => $plan['id'],
        ':start_date'   => $startDate,
        ':end_date'     => $endDate,
        ':total_amount' => $plan['price'],
        ':address'      => $input['address'],
        ':created_at'   => $now,
        ':updated_at'   => $now,
    ]);
    $subscriptionId = (int) $db->lastInsertId();

    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'food', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $plan['provider_user_id'],
        ':title'   => 'New Meal Subscription',
        ':message' => "{$user['full_name']} subscribed to your {$plan['duration']} plan: {$plan['plan_name']}",
        ':data'    => json_encode(['food_subscription_id' => $subscriptionId]),
        ':now'     => $now,
    ]);

    sendCreated([
        'id'          => $subscriptionId,
        'plan_name'   => $plan['plan_name'],
        'duration'    => $plan['duration'],
        'start_date'  => $startDate,
        'end_date'    => $endDate,
        'total_amount'=> (float) $plan['price'],
    ], 'Subscription started. Bon appétit!');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to start subscription.');
    }
}

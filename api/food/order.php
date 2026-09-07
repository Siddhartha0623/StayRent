<?php
/**
 * StayRent API - Direct Food Order
 *
 * POST /api/food/order.php
 *
 * Body: {
 *   "provider_id": 3,
 *   "meal": "lunch",              // breakfast | lunch | dinner | four_meals
 *   "item_name": "Dal Tadka combo", // optional note for the meal
 *   "quantity": 2,
 *   "scheduled_date": "2026-08-06",
 *   "scheduled_time": "13:00:00", // optional
 *   "address": "Room 204, PG Block C, Koramangala",
 *   "latitude": 12.9352,
 *   "longitude": 77.6245,
 *   "plan_id": null               // optional linked plan
 * }
 *
 * Auth: Student, Citizen or Owner
 * Price = provider base_price (per plate) x quantity.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../helpers/food.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole(['student', 'citizen', 'owner']);

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$errors = [];
if (empty($input['provider_id'])) {
    $errors['provider_id'] = 'Food provider is required';
}
if (!in_array($input['meal'] ?? '', ['breakfast', 'lunch', 'dinner', 'four_meals'], true)) {
    $errors['meal'] = 'Choose a valid meal';
}
if (empty($input['scheduled_date'])) {
    $errors['scheduled_date'] = 'Delivery date is required';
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

    $provStmt = $db->prepare("
        SELECT sp.id, sp.user_id AS provider_user_id, sp.base_price, sp.is_suspended,
               sc.slug AS category_slug, u.is_active AS provider_active
        FROM service_providers sp
        JOIN service_categories sc ON sc.id = sp.category_id
        JOIN users u ON u.id = sp.user_id
        WHERE sp.id = :pid AND sp.is_available = TRUE
    ");
    $provStmt->execute([':pid' => $input['provider_id']]);
    $provider = $provStmt->fetch();

    if (!$provider || (int) $provider['is_suspended'] === 1 || !(int) $provider['provider_active']) {
        sendNotFound('Food provider not available');
    }
    if (!foodIsFoodSlug($provider['category_slug'])) {
        sendValidationErrors(['provider_id' => 'This provider does not offer food ordering']);
    }

    // Optional linked plan must belong to the same provider
    $planId = null;
    if (!empty($input['plan_id'])) {
        $planStmt = $db->prepare("SELECT id FROM meal_plans WHERE id = :id AND provider_id = :pid AND is_active = 1");
        $planStmt->execute([':id' => $input['plan_id'], ':pid' => $provider['id']]);
        if (!$planStmt->fetch()) {
            sendValidationErrors(['plan_id' => 'Meal plan not found for this provider']);
        }
        $planId = (int) $input['plan_id'];
    }

    $quantity = max(1, min(50, (int) ($input['quantity'] ?? 1)));
    $perPlate = (float) $provider['base_price'];
    if ($perPlate <= 0) {
        $perPlate = 150.0; // sensible fallback when the provider has not set a plate price
    }
    $amount = round($perPlate * $quantity, 2);

    $scheduledDate = date('Y-m-d', strtotime((string) $input['scheduled_date']));
    if ($scheduledDate === false) {
        sendValidationErrors(['scheduled_date' => 'Invalid delivery date']);
    }
    $time = !empty($input['scheduled_time']) ? date('H:i:s', strtotime((string) $input['scheduled_time'])) : null;

    $stmt = $db->prepare("
        INSERT INTO food_orders
            (student_id, provider_id, plan_id, meal, item_name, quantity,
             scheduled_date, scheduled_time, amount, status, address, created_at, updated_at)
        VALUES
            (:student_id, :provider_id, :plan_id, :meal, :item_name, :quantity,
             :scheduled_date, :scheduled_time, :amount, 'pending', :address, :created_at, :updated_at)
    ");
    $stmt->execute([
        ':student_id'     => $user['id'],
        ':provider_id'    => $provider['id'],
        ':plan_id'        => $planId,
        ':meal'           => $input['meal'],
        ':item_name'      => !empty($input['item_name']) ? $input['item_name'] : null,
        ':quantity'       => $quantity,
        ':scheduled_date' => $scheduledDate,
        ':scheduled_time' => $time,
        ':amount'         => $amount,
        ':address'        => $input['address'],
        ':created_at'     => $now,
        ':updated_at'     => $now,
    ]);
    $orderId = (int) $db->lastInsertId();

    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'food', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $provider['provider_user_id'],
        ':title'   => 'New Food Order',
        ':message' => "{$user['full_name']} ordered {$quantity}× " . ucfirst(str_replace('_', ' ', $input['meal'])) . " for {$scheduledDate}",
        ':data'    => json_encode(['food_order_id' => $orderId]),
        ':now'     => $now,
    ]);

    sendCreated([
        'id'          => $orderId,
        'meal'        => $input['meal'],
        'quantity'    => $quantity,
        'amount'      => $amount,
        'scheduled_date' => $scheduledDate,
        'status'      => 'pending',
    ], 'Food order placed.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to place order.');
    }
}

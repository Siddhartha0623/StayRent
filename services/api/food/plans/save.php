<?php
/**
 * StayRent Service Provider Portal - Create / Update Meal Plan
 *
 * POST /services/api/food/plans/save.php
 *
 * Body: {
 *   "id": null,               // omit for create, set to edit
 *   "plan_name": "Full Month 4 Meals",
 *   "description": "...",
 *   "price": 4500,
 *   "duration": "monthly",    // weekly | monthly
 *   "included_meals": ["breakfast","lunch","dinner"],  // any of breakfast, lunch, dinner, four_meals
 *   "delivery_time": "13:00", // optional
 *   "available_days": ["mon","tue",...], // any of mon..sun
 *   "is_active": true
 * }
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/food.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$pid = svc_provider_id();

if (!svc_is_food_provider()) {
    sendError('The Food module is available for Home Cook and Home Kitchen providers only.', 403);
}

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    $raw = $_POST;
}

$planId  = !empty($raw['id']) ? (int) $raw['id'] : null;
$name    = trim((string) ($raw['plan_name'] ?? ''));
$price   = (float) ($raw['price'] ?? 0);
$duration = $raw['duration'] ?? '';
$meals   = $raw['included_meals'] ?? [];
$days    = $raw['available_days'] ?? [];
$time    = trim((string) ($raw['delivery_time'] ?? ''));
$active  = !empty($raw['is_active']);

$errors = [];
if ($name === '') {
    $errors['plan_name'] = 'Plan name is required';
}
if ($price <= 0) {
    $errors['price'] = 'Price must be greater than zero';
}
if (!in_array($duration, ['weekly', 'monthly'], true)) {
    $errors['duration'] = 'Duration must be weekly or monthly';
}
$meals = array_values(array_intersect(['breakfast', 'lunch', 'dinner', 'four_meals'], $meals));
if (!$meals) {
    $errors['included_meals'] = 'Choose at least one included meal';
}
$days = array_values(array_intersect(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], $days));
if (!$days) {
    $errors['available_days'] = 'Choose at least one available day';
}
if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
    $errors['delivery_time'] = 'Delivery time must be in HH:MM 24h format';
}
if (!empty($errors)) {
    sendValidationErrors($errors);
}

// Publish gate: an active plan is only visible to customers after the full
// media set is uploaded (exactly 1 menu card image + exactly 3 food photos).
// Drafts (is_active = 0) may be saved incomplete.
if ($active) {
    $media = food_media_counts(db(), $pid);
    if (!food_media_complete($media)) {
        $missing = food_publish_media_missing($media);
        sendValidationErrors(['media' => 'Plans can only be published after uploading exactly 1 menu card image + 3 food photos. Missing: '
            . implode(', ', $missing) . '. Save the plan as inactive (draft) to keep it unpublished.']);
    }
}

// Ownership check for edits
if ($planId) {
    $owns = db()->prepare("SELECT id FROM meal_plans WHERE id = :id AND provider_id = :pid");
    $owns->execute([':id' => $planId, ':pid' => $pid]);
    if (!$owns->fetch()) {
        sendNotFound('Meal plan not found');
    }
}

$timeDb = $time !== '' ? $time . ':00' : null;

if ($planId) {
    db()->prepare("UPDATE meal_plans SET plan_name = :name, description = :desc, price = :price,
        duration = :dur, included_meals = :meals, delivery_time = :time, available_days = :days,
        is_active = :active, updated_at = NOW() WHERE id = :id")
        ->execute([
            ':name'   => $name,
            ':desc'   => trim((string) ($raw['description'] ?? '')) ?: null,
            ':price'  => $price,
            ':dur'    => $duration,
            ':meals'  => '{' . implode(',', $meals) . '}',
            ':time'   => $timeDb,
            ':days'   => '{' . implode(',', $days) . '}',
            ':active' => $active ? 1 : 0,
            ':id'     => $planId,
        ]);
    $savedId = $planId;
    $message = 'Meal plan updated.';
} else {
    db()->prepare("INSERT INTO meal_plans
        (provider_id, plan_name, description, price, duration, included_meals, delivery_time, available_days, is_active)
        VALUES (:pid, :name, :desc, :price, :dur, :meals, :time, :days, :active)")
        ->execute([
            ':pid'    => $pid,
            ':name'   => $name,
            ':desc'   => trim((string) ($raw['description'] ?? '')) ?: null,
            ':price'  => $price,
            ':dur'    => $duration,
            ':meals'  => '{' . implode(',', $meals) . '}',
            ':time'   => $timeDb,
            ':days'   => '{' . implode(',', $days) . '}',
            ':active' => $active ? 1 : 0,
        ]);
    $savedId = (int) db()->lastInsertId();
    $message = 'Meal plan created.';
}

sendSuccess(['id' => $savedId], $message);

<?php
/**
 * StayRent Service Provider Portal - Save Weekly Menu Cell
 *
 * POST /services/api/food/menu/save.php
 *
 * Body: { "day": "mon", "meal": "lunch", "item_name": "Dal Tadka", "description": "optional" }
 * Creates or updates the cell for that day x meal.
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

$day  = (string) ($raw['day'] ?? '');
$meal = (string) ($raw['meal'] ?? '');
$item = trim((string) ($raw['item_name'] ?? ''));

$errors = [];
if (!in_array($day, array_keys(FOOD_DAYS), true)) {
    $errors['day'] = 'Invalid day';
}
if (!in_array($meal, array_keys(FOOD_MEALS), true)) {
    $errors['meal'] = 'Invalid meal';
}
if ($item === '') {
    $errors['item_name'] = 'Menu item is required';
}
if (!empty($errors)) {
    sendValidationErrors($errors);
}

db()->prepare("INSERT INTO weekly_menu (provider_id, day, meal, item_name, description)
    VALUES (:pid, :day, :meal, :item, :desc)
    ON CONFLICT (provider_id, day, meal) DO UPDATE SET item_name = :item2, description = :desc2, updated_at = NOW()")
    ->execute([
        ':pid'   => $pid,
        ':day'   => $day,
        ':meal'  => $meal,
        ':item'  => $item,
        ':desc'  => trim((string) ($raw['description'] ?? '')) ?: null,
        ':item2' => $item,
        ':desc2' => trim((string) ($raw['description'] ?? '')) ?: null,
    ]);

sendSuccess([], 'Menu updated.');

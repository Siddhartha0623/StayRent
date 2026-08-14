<?php
/**
 * StayRent Service Provider Portal - Delete Weekly Menu Cell
 *
 * POST /services/api/food/menu/delete.php  Body: { "day": "mon", "meal": "lunch" }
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

if (!in_array($day, array_keys(FOOD_DAYS), true) || !in_array($meal, array_keys(FOOD_MEALS), true)) {
    sendValidationErrors(['day' => 'Invalid day or meal']);
}

$stmt = db()->prepare("DELETE FROM weekly_menu WHERE provider_id = :pid AND day = :day AND meal = :meal");
$stmt->execute([':pid' => $pid, ':day' => $day, ':meal' => $meal]);

sendSuccess([], 'Menu item removed.');

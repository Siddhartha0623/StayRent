<?php
/**
 * StayRent Service Provider Portal - Delete Meal Plan
 *
 * POST /services/api/food/plans/delete.php  Body: { "id": 5 }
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

$planId = (int) ($raw['id'] ?? 0);
if ($planId <= 0) {
    sendValidationErrors(['id' => 'Meal plan id is required']);
}

// Block deletion when active subscriptions reference the plan
$subCount = db()->prepare("SELECT COUNT(*) FROM food_subscriptions WHERE plan_id = :id AND status = 'active'");
$subCount->execute([':id' => $planId]);
if ((int) $subCount->fetchColumn() > 0) {
    sendError('This plan has active subscriptions and cannot be deleted. Deactivate it instead.', 422);
}

$stmt = db()->prepare("DELETE FROM meal_plans WHERE id = :id AND provider_id = :pid");
$stmt->execute([':id' => $planId, ':pid' => $pid]);
if ($stmt->rowCount() === 0) {
    sendNotFound('Meal plan not found');
}

sendSuccess(['id' => $planId], 'Meal plan deleted.');

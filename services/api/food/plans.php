<?php
/**
 * StayRent Service Provider Portal - Meal Plans API
 *
 * GET  /services/api/food/plans.php - list plans for the current provider
 * POST /services/api/food/plans/save.php   - create or update a plan
 * POST /services/api/food/plans/delete.php - delete a plan
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/food.php';

svc_json_auth();
$pid = svc_provider_id();

if (!svc_is_food_provider()) {
    sendError('The Food module is available for Home Cook and Home Kitchen providers only.', 403);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $plans = db()->query("SELECT id, plan_name, description, price, duration,
        array_to_string(included_meals, ',') AS included_meals,
        delivery_time,
        array_to_string(available_days, ',') AS available_days,
        is_active
        FROM meal_plans WHERE provider_id = " . (int) $pid . " ORDER BY is_active DESC, duration, price")->fetchAll();

    $formatted = array_map(function ($p) {
        return [
            'id'              => (int) $p['id'],
            'plan_name'       => $p['plan_name'],
            'description'     => $p['description'],
            'price'           => (float) $p['price'],
            'duration'        => $p['duration'],
            'included_meals'  => $p['included_meals'] ? array_filter(explode(',', $p['included_meals'])) : [],
            'delivery_time'   => $p['delivery_time'],
            'available_days'  => $p['available_days'] ? array_filter(explode(',', $p['available_days'])) : [],
            'is_active'       => (bool) $p['is_active'],
        ];
    }, $plans);

    sendSuccess(['plans' => $formatted], 'Meal plans loaded.');
}

sendError('Method not allowed', 405);

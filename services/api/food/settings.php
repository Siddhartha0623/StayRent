<?php
/**
 * StayRent Service Provider Portal - Food Settings API
 *
 * GET  /services/api/food/settings.php - current food config + constants
 * POST /services/api/food/settings.php - update food_type, meal_preference,
 *       package_types, delivery_radius_km
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/food.php';

svc_json_auth();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $settings = svc_food_settings() ?: svc_food_default_settings();
    $settings['package_types'] = is_array($settings['package_types'])
        ? array_values($settings['package_types'])
        : ($settings['package_types'] ? array_filter(explode(',', $settings['package_types'])) : ['weekly', 'monthly']);
    sendSuccess([
        'settings' => $settings,
        'is_food_provider' => svc_is_food_provider(),
        'constants' => [
            'food_types' => FOOD_TYPES,
            'food_prefs' => FOOD_PREFS,
            'meals'      => FOOD_MEALS,
            'days'       => FOOD_DAYS,
        ],
    ], 'Food settings loaded.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

if (!svc_is_food_provider()) {
    sendError('The Food module is available for Home Cook and Home Kitchen providers only.', 403);
}

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    $raw = $_POST;
}

$errors = [];
if (!in_array($raw['food_type'] ?? '', array_keys(FOOD_TYPES), true)) {
    $errors['food_type'] = 'Please choose a food service type';
}
if (!in_array($raw['meal_preference'] ?? '', ['veg', 'non_veg', 'both'], true)) {
    $errors['meal_preference'] = 'Please choose a meal preference';
}
if ((float) ($raw['delivery_radius_km'] ?? 0) < 1) {
    $errors['delivery_radius_km'] = 'Delivery radius must be at least 1 km';
}
if (!empty($errors)) {
    sendValidationErrors($errors);
}

$settings = svc_food_save_settings([
    'food_type'          => $raw['food_type'],
    'meal_preference'    => $raw['meal_preference'],
    'package_types'      => $raw['package_types'] ?? ['weekly', 'monthly'],
    'delivery_radius_km' => (float) $raw['delivery_radius_km'],
]);

$settings['package_types'] = $settings['package_types']
    ? array_filter(explode(',', $settings['package_types']))
    : ['weekly', 'monthly'];

sendSuccess(['settings' => $settings], 'Food settings saved.');

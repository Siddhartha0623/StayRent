<?php
/**
 * StayRent API - List Subscription Plans
 *
 * GET /api/subscriptions/plans.php
 *
 * Public
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

try {
    $db = db();

    $stmt = $db->prepare("
        SELECT id, name, slug, description, price, duration_days, max_properties, features, is_active
        FROM subscription_plans
        WHERE is_active = TRUE
        ORDER BY price ASC
    ");
    $stmt->execute();
    $plans = $stmt->fetchAll();

    $formatted = array_map(function ($p) {
        return [
            'id'              => (int) $p['id'],
            'name'            => $p['name'],
            'slug'            => $p['slug'],
            'description'     => $p['description'],
            'price'           => (float) $p['price'],
            'duration_days'   => (int) $p['duration_days'],
            'max_properties'  => (int) $p['max_properties'],
            'features'        => $p['features'] ? json_decode($p['features'], true) : [],
        ];
    }, $plans);

    setCacheHeaders(3600);
    sendSuccess($formatted);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load subscription plans.');
    }
}

<?php
/**
 * StayRent API - List Service Categories
 *
 * GET /api/services/categories.php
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
        SELECT id, name, slug, description, icon, commission_rate, is_active
        FROM service_categories
        WHERE is_active = TRUE
        ORDER BY name ASC
    ");
    $stmt->execute();
    $categories = $stmt->fetchAll();

    $formatted = array_map(function ($c) {
        return [
            'id'             => (int) $c['id'],
            'name'           => $c['name'],
            'slug'           => $c['slug'],
            'description'    => $c['description'],
            'icon'           => $c['icon'],
            'commission_rate' => (float) $c['commission_rate'],
        ];
    }, $categories);

    setCacheHeaders(3600);
    sendSuccess($formatted);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load service categories.');
    }
}

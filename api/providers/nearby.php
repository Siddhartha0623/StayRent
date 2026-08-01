<?php
/**
 * StayRent API - Nearby Service Providers
 *
 * GET /api/providers/nearby.php?latitude=12.97&longitude=77.59&radius=10&category_id=1
 *
 * Public - finds available providers within radius
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../helpers/geo.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$lat    = (float) ($_GET['latitude'] ?? 0);
$lng    = (float) ($_GET['longitude'] ?? 0);
$radius = min(50, max(1, (float) ($_GET['radius'] ?? 10)));
$categoryId = !empty($_GET['category_id']) ? (int) $_GET['category_id'] : null;

if ($lat == 0 || $lng == 0) {
    sendValidationErrors(['latitude' => 'Latitude and longitude are required']);
}

try {
    $db = db();

    $where = ["sp.is_available = 1", "sp.latitude IS NOT NULL", "sp.longitude IS NOT NULL"];
    $params = [];

    if ($categoryId) {
        $where[] = 'sp.category_id = :cid';
        $params[':cid'] = $categoryId;
    }

    // Phase 25: bounding box SQL pre-filter to avoid loading ALL providers
    [$minLat, $maxLat, $minLng, $maxLng] = boundingBox($lat, $lng, $radius);
    $where[] = 'sp.latitude BETWEEN :min_lat AND :max_lat';
    $where[] = 'sp.longitude BETWEEN :min_lng AND :max_lng';
    $params[':min_lat'] = $minLat;
    $params[':max_lat'] = $maxLat;
    $params[':min_lng'] = $minLng;
    $params[':max_lng'] = $maxLng;

    $whereClause = 'WHERE ' . implode(' AND ', $where);

    $stmt = $db->prepare("
        SELECT sp.id, sp.user_id, sp.business_name, sp.description,
               sp.experience_years, sp.service_area, sp.base_price, sp.price_unit,
               sp.rating, sp.total_reviews, sp.total_services_completed,
               sp.latitude, sp.longitude, sp.service_radius_km,
               sc.name AS category_name,
               u.full_name, u.profile_photo
        FROM service_providers sp
        JOIN users u ON u.id = sp.user_id
        JOIN service_categories sc ON sc.id = sp.category_id
        $whereClause
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->execute();
    $candidates = $stmt->fetchAll();

    // Fine-filter with Haversine (only on bounding-box subset)
    $results = [];
    foreach ($candidates as $p) {
        $dist = haversineDistance($lat, $lng, (float) $p['latitude'], (float) $p['longitude']);
        if ($dist <= $radius && $dist <= (float) $p['service_radius_km']) {
            $p['distance_km'] = round($dist, 2);
            $results[] = $p;
        }
    }

    usort($results, fn($a, $b) => $a['distance_km'] <=> $b['distance_km']);

    $formatted = array_map(function ($p) {
        return [
            'id'                     => (int) $p['id'],
            'name'                   => $p['full_name'],
            'business_name'          => $p['business_name'],
            'category'               => $p['category_name'],
            'description'            => $p['description'],
            'experience_years'       => (int) $p['experience_years'],
            'base_price'             => (float) $p['base_price'],
            'price_unit'             => $p['price_unit'],
            'rating'                 => (float) $p['rating'],
            'total_reviews'          => (int) $p['total_reviews'],
            'total_completed'        => (int) $p['total_services_completed'],
            'service_area'           => $p['service_area'],
            'distance_km'            => $p['distance_km'],
            'profile_photo'          => $p['profile_photo'],
        ];
    }, $results);

    sendSuccess($formatted);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load providers.');
    }
}

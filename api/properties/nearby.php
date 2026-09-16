<?php
/**
 * StayRent API - Nearby Properties
 *
 * GET /api/properties/nearby.php?latitude=12.97&longitude=77.59&radius=5
 *
 * Uses Haversine formula in PHP to avoid native-prepare parameter issues.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../helpers/geo.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$lat    = (float) ($_GET['latitude'] ?? 0);
$lng    = (float) ($_GET['longitude'] ?? 0);
$radius = min(50, max(1, (float) ($_GET['radius'] ?? 5)));
$page   = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));

if ($lat == 0 || $lng == 0) {
    sendValidationErrors(['latitude' => 'Latitude and longitude are required']);
}

try {
    $db = db();

    // Phase 25: bounding box SQL pre-filter to avoid loading ALL properties
    [$minLat, $maxLat, $minLng, $maxLng] = boundingBox($lat, $lng, $radius);

    $stmt = $db->prepare("
        SELECT p.id, p.title, p.description, p.city, p.state,
               p.rent_amount, p.deposit_amount, p.total_rooms, p.total_bathrooms,
               p.furnishing_status, p.average_rating, p.total_reviews,
               p.is_featured, p.latitude, p.longitude,
               u.full_name AS owner_name,
               pt.name AS property_type_name,
               rt.name AS room_type_name
        FROM properties p
        JOIN users u ON u.id = p.owner_id
        LEFT JOIN property_types pt ON pt.id = p.property_type_id
        LEFT JOIN room_types rt ON rt.id = p.room_type_id
        WHERE p.status = 'active'
          AND p.is_available = TRUE
          AND p.latitude IS NOT NULL
          AND p.longitude IS NOT NULL
          AND p.latitude BETWEEN :min_lat AND :max_lat
          AND p.longitude BETWEEN :min_lng AND :max_lng
    ");
    $stmt->execute([
        ':min_lat' => $minLat,
        ':max_lat' => $maxLat,
        ':min_lng' => $minLng,
        ':max_lng' => $maxLng,
    ]);
    $candidates = $stmt->fetchAll();

    // Fine-filter with Haversine (only on bounding-box subset)
    $results = [];
    foreach ($candidates as $p) {
        $dist = haversineDistance($lat, $lng, (float) $p['latitude'], (float) $p['longitude']);
        if ($dist <= $radius) {
            $p['distance_km'] = round($dist, 2);
            $results[] = $p;
        }
    }

    // Sort by distance
    usort($results, fn($a, $b) => $a['distance_km'] <=> $b['distance_km']);

    $total = count($results);
    $items = array_slice($results, ($page - 1) * $perPage, $perPage);

    // Fetch primary images
    $ids = array_column($items, 'id');
    $images = [];
    if (!empty($ids)) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $imgStmt = $db->prepare("
            SELECT property_id, image_path
            FROM property_images
            WHERE property_id IN ($ph) AND is_cover = TRUE
            ORDER BY display_order ASC
        ");
        $imgStmt->execute($ids);
        while ($row = $imgStmt->fetch()) {
            $images[$row['property_id']] = propertyImageUrl($row['image_path']);
        }
    }

    $formatted = array_map(function ($p) use ($images) {
        $id = (int) $p['id'];
        return [
            'id'                => $id,
            'title'             => $p['title'],
            'property_type'     => $p['property_type_name'],
            'room_type'         => $p['room_type_name'],
            'city'              => $p['city'],
            'rent_amount'       => (float) $p['rent_amount'],
            'total_rooms'       => (int) $p['total_rooms'],
            'furnishing_status' => $p['furnishing_status'],
            'average_rating'    => (float) $p['average_rating'],
            'total_reviews'     => (int) $p['total_reviews'],
            'is_featured'       => (bool) $p['is_featured'],
            'distance_km'       => $p['distance_km'],
            'primary_image'     => $images[$id] ?? null,
            'latitude'          => (float) $p['latitude'],
            'longitude'         => (float) $p['longitude'],
        ];
    }, $items);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load nearby properties.');
    }
}

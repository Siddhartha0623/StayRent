<?php
/**
 * StayRent API - Nearby Service Providers
 *
 * GET /api/providers/nearby.php
 *   ?latitude=12.97&longitude=77.59&radius=10&category_id=1
 *   &q=fan&min_rating=4&max_price=1000&verified=1&sort=distance|rating|price
 *
 * Public - finds available, non-suspended providers within radius,
 * sorted nearest-first by default.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../helpers/geo.php';
require_once __DIR__ . '/../helpers/food.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$lat    = (float) ($_GET['latitude'] ?? 0);
$lng    = (float) ($_GET['longitude'] ?? 0);
$radius = min(50, max(1, (float) ($_GET['radius'] ?? 10)));
$categoryId = !empty($_GET['category_id']) ? (int) $_GET['category_id'] : null;
$q          = trim((string) ($_GET['q'] ?? ''));
$minRating  = !empty($_GET['min_rating']) ? (float) $_GET['min_rating'] : 0;
$maxPrice   = !empty($_GET['max_price']) ? (float) $_GET['max_price'] : 0;
$verifiedOnly = (($_GET['verified'] ?? '') !== '' && (int) $_GET['verified'] === 1);
$sort       = in_array(($_GET['sort'] ?? ''), ['rating', 'price', 'distance'], true) ? $_GET['sort'] : 'distance';

// Food-only filters (only meaningful when browsing the food category)
$vegFilter   = in_array(($_GET['veg'] ?? ''), ['veg', 'non_veg', 'both'], true) ? $_GET['veg'] : '';
$foodTypeFilter = in_array(($_GET['food_type'] ?? ''), ['home_cook', 'home_kitchen', 'restaurant', 'hotel', 'mess'], true) ? $_GET['food_type'] : '';

if ($lat == 0 || $lng == 0) {
    sendValidationErrors(['latitude' => 'Latitude and longitude are required']);
}

try {
    $db = db();

    // Resolve the selected category slug so food filters only apply on food.
    $selectedIsFood = false;
    if ($categoryId) {
        $catStmt = $db->prepare("SELECT slug FROM service_categories WHERE id = :cid AND is_active = TRUE");
        $catStmt->execute([':cid' => $categoryId]);
        $catRow = $catStmt->fetch();
        $selectedIsFood = $catRow && foodIsFoodSlug($catRow['slug']);
    }
    $applyFoodFilters = $selectedIsFood && ($vegFilter !== '' || $foodTypeFilter !== '');

    $where = [
        "sp.is_available = TRUE",
        "sp.is_suspended = FALSE",
        "sp.is_verified = TRUE",
        "sp.latitude IS NOT NULL",
        "sp.longitude IS NOT NULL",
    ];
    $params = [];

    if ($categoryId) {
        // Match providers offering this category — primary OR additional.
        $where[] = '(sp.category_id = :cid OR EXISTS (
            SELECT 1 FROM service_provider_services sps
            WHERE sps.provider_id = sp.id AND sps.service_category_id = :cid
        ))';
        $params[':cid'] = $categoryId;
    }

    if ($minRating > 0) {
        $where[] = 'sp.rating >= :min_rating';
        $params[':min_rating'] = $minRating;
    }

    if ($maxPrice > 0) {
        $where[] = 'sp.base_price <= :max_price';
        $params[':max_price'] = $maxPrice;
    }

    if ($applyFoodFilters) {
        if ($foodTypeFilter !== '') {
            // NULL settings fall back to the category default (Home Kitchen -> home_kitchen)
            $where[] = "COALESCE(pfs.food_type::text, CASE WHEN sc.slug = 'home-kitchen' THEN 'home_kitchen' ELSE 'home_cook' END) = :food_type";
            $params[':food_type'] = $foodTypeFilter;
        }
        if ($vegFilter === 'veg') {
            $where[] = "COALESCE(pfs.meal_preference::text, 'both') IN ('veg', 'both')";
        } elseif ($vegFilter === 'non_veg') {
            $where[] = "COALESCE(pfs.meal_preference::text, 'both') IN ('non_veg', 'both')";
        }
    }

    if ($q !== '') {
        $where[] = '(sp.business_name LIKE :q1 OR sp.description LIKE :q2 OR sp.service_area LIKE :q3 OR u.full_name LIKE :q4)';
        $like = "%{$q}%";
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
        $params[':q4'] = $like;
    }

    // Bounding box SQL pre-filter to avoid loading ALL providers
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
               sc.id AS category_id, sc.name AS category_name, sc.slug AS category_slug,
               sc.icon AS category_icon,
               u.full_name, u.profile_photo, u.phone,
               u.location AS user_location, u.city AS user_city, u.area AS user_area,
               u.pincode AS user_pincode, u.state AS user_state,
               pfs.food_type, pfs.meal_preference,
               array_to_string(pfs.package_types, ',') AS package_types,
               pfs.delivery_radius_km, pfs.cover_photo
        FROM service_providers sp
        JOIN users u ON u.id = sp.user_id
        JOIN service_categories sc ON sc.id = sp.category_id
        LEFT JOIN provider_food_settings pfs ON pfs.provider_id = sp.id
        $whereClause
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->execute();
    $candidates = $stmt->fetchAll();

    // Batch-load every category each candidate offers (incl. additional).
    $categoriesByProvider = [];
    if ($candidates) {
        $cpIds = implode(',', array_map(fn($p) => (int) $p['id'], $candidates));
        $cpRows = $db->query("
            SELECT sps.provider_id, sc.id, sc.name, sc.slug, sc.icon, sps.is_primary
            FROM service_provider_services sps
            JOIN service_categories sc ON sc.id = sps.service_category_id
            WHERE sps.provider_id IN ($cpIds)
            ORDER BY sps.is_primary DESC, sc.name ASC
        ")->fetchAll();
        foreach ($cpRows as $cr) {
            $categoriesByProvider[(int) $cr['provider_id']][] = [
                'id'         => (int) $cr['id'],
                'name'       => $cr['name'],
                'slug'       => $cr['slug'],
                'icon'       => $cr['icon'],
                'is_primary' => (bool) $cr['is_primary'],
            ];
        }
    }

    // Fine-filter with Haversine (only on bounding-box subset)
    $results = [];
    foreach ($candidates as $p) {
        $dist = haversineDistance($lat, $lng, (float) $p['latitude'], (float) $p['longitude']);
        $isFood = foodIsFoodSlug($p['category_slug']);
        $providerRadius = (float) $p['service_radius_km'];
        if ($isFood && !empty($p['delivery_radius_km']) && (float) $p['delivery_radius_km'] > 0) {
            $providerRadius = min($providerRadius, (float) $p['delivery_radius_km']);
        }
        if ($dist <= $radius && $dist <= $providerRadius) {
            $p['distance_km'] = round($dist, 2);
            $p['_is_food'] = $isFood;
            $results[] = $p;
        }
    }

    if ($sort === 'rating') {
        usort($results, fn($a, $b) => $b['rating'] <=> $a['rating']);
    } elseif ($sort === 'price') {
        usort($results, fn($a, $b) => $a['base_price'] <=> $b['base_price']);
    } else {
        usort($results, fn($a, $b) => $a['distance_km'] <=> $b['distance_km']);
    }

    $formatted = array_map(function ($p) use ($categoriesByProvider) {
        $addressParts = array_filter([
            $p['user_location'] ?: null,
            $p['user_area'] ?: null,
            $p['user_city'] ?: null,
            $p['user_state'] ?: null,
        ]);
        return [
            'id'                => (int) $p['id'],
            'name'              => $p['full_name'],
            'business_name'     => $p['business_name'],
            'category'          => [
                'id'    => (int) $p['category_id'],
                'name'  => $p['category_name'],
                'slug'  => $p['category_slug'],
                'icon'  => $p['category_icon'],
            ],
            'categories'        => $categoriesByProvider[(int) $p['id']] ?? [],
            'description'       => $p['description'],
            'experience_years'  => (int) $p['experience_years'],
            'base_price'        => (float) $p['base_price'],
            'price_unit'        => $p['price_unit'],
            'rating'            => (float) $p['rating'],
            'total_reviews'     => (int) $p['total_reviews'],
            'total_completed'   => (int) $p['total_services_completed'],
            'service_area'      => $p['service_area'],
            'distance_km'       => $p['distance_km'],
            'eta_minutes'       => max(15, (int) ceil(15 + (float) $p['distance_km'] * 2)),
            'profile_photo'     => $p['profile_photo'],
            'phone'             => $p['phone'],
            'address'           => implode(', ', $addressParts),
            'food'              => $p['_is_food'] ? [
                'is_food'        => true,
                'food_type'      => $p['food_type'] ?? foodDefaultType($p['category_slug']),
                'food_type_name' => FOOD_TYPES[$p['food_type'] ?? foodDefaultType($p['category_slug'])] ?? 'Home Cook',
                'meal_preference'=> $p['meal_preference'] ?? 'both',
                'meal_pref_name' => FOOD_PREFS[$p['meal_preference'] ?? 'both'] ?? 'Veg & Non-Veg',
                'package_types'  => $p['package_types'] ? array_values(array_filter(explode(',', $p['package_types']))) : [],
                'delivery_radius_km' => (float) ($p['delivery_radius_km'] ?? $p['service_radius_km']),
                'cover_photo'    => $p['cover_photo'],
            ] : null,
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

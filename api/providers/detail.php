<?php
/**
 * StayRent API - Provider Detail
 *
 * GET /api/providers/detail.php?id=1
 *
 * Public
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../helpers/food.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$providerId = (int) ($_GET['id'] ?? 0);
if ($providerId <= 0) {
    sendValidationErrors(['id' => 'Provider ID is required']);
}

try {
    $db = db();

    $stmt = $db->prepare("
        SELECT sp.*, sc.name AS category_name, sc.slug AS category_slug, sc.icon AS category_icon,
               u.full_name, u.phone, u.profile_photo,
               u.location AS user_location, u.city AS user_city, u.area AS user_area,
               u.pincode AS user_pincode, u.state AS user_state,
               u.created_at AS member_since
        FROM service_providers sp
        JOIN users u ON u.id = sp.user_id
        JOIN service_categories sc ON sc.id = sp.category_id
        WHERE sp.id = :id
    ");
    $stmt->execute([':id' => $providerId]);
    $p = $stmt->fetch();

    if (!$p) {
        sendNotFound('Provider not found');
    }

    if ((int) $p['is_suspended'] === 1) {
        sendNotFound('Provider not found');
    }

    // Recent service reviews
    $revStmt = $db->prepare("
        SELECT sr.rating, sr.comment, sr.created_at,
               u.full_name AS student_name
        FROM service_reviews sr
        JOIN users u ON u.id = sr.student_id
        WHERE sr.provider_id = :pid
        ORDER BY sr.created_at DESC
        LIMIT 5
    ");
    $revStmt->execute([':pid' => $providerId]);
    $reviews = $revStmt->fetchAll();

    $addressParts = array_filter([
        $p['user_location'] ?: null,
        $p['user_area'] ?: null,
        $p['user_city'] ?: null,
        $p['user_state'] ?: null,
    ]);

    $food = foodProviderBundle($db, $providerId, $p['category_slug']);

    sendSuccess([
        'id'                       => (int) $p['id'],
        'name'                     => $p['full_name'],
        'business_name'            => $p['business_name'],
        'description'              => $p['description'],
        'category'                 => ['id' => (int) $p['category_id'], 'name' => $p['category_name'], 'slug' => $p['category_slug'], 'icon' => $p['category_icon']],
        'categories'               => provider_services_categories($db, $providerId),
        'food'                     => $food,
        'experience_years'         => (int) $p['experience_years'],
        'skills'                   => $p['skills'] ? json_decode($p['skills'], true) : [],
        'service_area'             => $p['service_area'],
        'base_price'               => (float) $p['base_price'],
        'price_unit'               => $p['price_unit'],
        'is_verified'              => (bool) $p['is_verified'],
        'is_available'             => (bool) $p['is_available'],
        'rating'                   => (float) $p['rating'],
        'total_reviews'            => (int) $p['total_reviews'],
        'total_completed'          => (int) $p['total_services_completed'],
        'working_hours'            => $p['working_hours'] ? json_decode($p['working_hours'], true) : [],
        'service_radius_km'        => (float) ($p['service_radius_km'] ?? 10),
        'latitude'                 => $p['latitude'] ? (float) $p['latitude'] : null,
        'longitude'                => $p['longitude'] ? (float) $p['longitude'] : null,
        'phone'                    => $p['phone'],
        'address'                  => implode(', ', $addressParts),
        'city'                     => $p['user_city'],
        'profile_photo'            => $p['profile_photo'],
        'member_since'             => $p['member_since'],
        'reviews'                  => array_map(function ($r) {
            return [
                'rating'       => (int) $r['rating'],
                'comment'      => $r['comment'],
                'student_name' => $r['student_name'],
                'created_at'   => $r['created_at'],
            ];
        }, $reviews),
    ]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load provider.');
    }
}

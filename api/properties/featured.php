<?php
/**
 * StayRent API - Featured Properties
 *
 * GET /api/properties/featured.php
 *
 * Returns top-featured, high-rated properties.
 * Optional: ?limit=10
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$limit = min(20, max(1, (int) ($_GET['limit'] ?? 10)));

try {
    $db = db();

    // Showcase (dev-seeded) records are visible only in development.
    // In production, genuine registered owners/properties only.
    $showcaseFilter = (APP_ENV === 'development') ? '' : ' AND u.is_showcase = FALSE';

    $stmt = $db->prepare("
        SELECT p.*,
               u.full_name AS owner_name,
               pt.name AS property_type_name,
               rt.name AS room_type_name,
               (SELECT MIN(nl.distance_km) FROM nearby_locations nl
                WHERE nl.property_id = p.id AND nl.location_type = 'college') AS college_distance,
               EXISTS(SELECT 1 FROM owner_verifications ov
                      WHERE ov.user_id = p.owner_id
                        AND ov.police_verification_status = 'verified') AS is_verified
        FROM properties p
        JOIN users u ON u.id = p.owner_id
        LEFT JOIN property_types pt ON pt.id = p.property_type_id
        LEFT JOIN room_types rt ON rt.id = p.room_type_id
        WHERE p.status = 'active'
          AND p.is_available = TRUE
          AND u.is_demo = FALSE
          AND u.email NOT ILIKE '%@e2e.test'$showcaseFilter
        ORDER BY p.is_featured DESC, p.created_at DESC, p.average_rating DESC
        LIMIT :limit
    ");
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $properties = $stmt->fetchAll();

    // Fetch one primary image per property (cover first, then oldest)
    $ids = array_column($properties, 'id');
    $images = [];
    if (!empty($ids)) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $imgStmt = $db->prepare("
            SELECT pi.property_id, pi.image_path
            FROM property_images pi
            WHERE pi.property_id IN ($ph)
              AND pi.id = (
                  SELECT sub.id
                  FROM property_images sub
                  WHERE sub.property_id = pi.property_id
                  ORDER BY sub.is_cover DESC, sub.id ASC
                  LIMIT 1
              )
        ");
        $imgStmt->execute($ids);
        while ($row = $imgStmt->fetch()) {
            $images[$row['property_id']] = propertyImageUrl($row['image_path']);
        }
    }

    // Amenities per property
    $amenitiesMap = [];
    if (!empty($ids)) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $amStmt = $db->prepare("
            SELECT pa.property_id, a.name
            FROM property_amenities pa
            JOIN amenities a ON a.id = pa.amenity_id
            WHERE pa.property_id IN ($ph)
            ORDER BY a.name
        ");
        $amStmt->execute($ids);
        while ($row = $amStmt->fetch()) {
            $amenitiesMap[$row['property_id']][] = $row['name'];
        }
    }

    // Favorited set (optional auth)
    $favSet = [];
    $viewer = Auth::optionalAuth();
    if ($viewer && !empty($ids)) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $favStmt = $db->prepare("
            SELECT property_id FROM favorites
            WHERE user_id = ? AND property_id IN ($ph)
        ");
        $favStmt->execute(array_merge([$viewer['id']], $ids));
        while ($row = $favStmt->fetch()) {
            $favSet[$row['property_id']] = true;
        }
    }

    $items = array_map(function ($p) use ($images, $amenitiesMap, $favSet) {
        $id = (int) $p['id'];
        return [
            'id'                => $id,
            'title'             => $p['title'],
            'property_type'     => $p['property_type_name'],
            'room_type'         => $p['room_type_name'],
            'city'              => $p['city'],
            'state'             => $p['state'],
            'rent_amount'       => (float) $p['rent_amount'],
            'deposit_amount'    => (float) $p['deposit_amount'],
            'total_rooms'       => (int) $p['total_rooms'],
            'furnishing_status' => $p['furnishing_status'],
            'average_rating'    => (float) $p['average_rating'],
            'total_reviews'     => (int) $p['total_reviews'],
            'is_featured'       => true,
            'is_verified'       => (bool) $p['is_verified'],
            'is_favorited'      => isset($favSet[$id]),
            'college_distance'  => $p['college_distance'] !== null ? (float) $p['college_distance'] : null,
            'amenities'         => $amenitiesMap[$id] ?? [],
            'primary_image'     => $images[$id] ?? null,
        ];
    }, $properties);

    sendSuccess($items);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load featured properties.');
    }
}

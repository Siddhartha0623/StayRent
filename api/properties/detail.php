<?php
/**
 * StayRent API - Property Detail
 *
 * GET /api/properties/detail.php?id=1
 *
 * Response: full property with images, amenities, owner, reviews
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$propertyId = (int) ($_GET['id'] ?? 0);
if ($propertyId <= 0) {
    sendValidationErrors(['id' => 'Property ID is required']);
}

try {
    $db = db();

    // ─── Fetch property ─────────────────────────────────────
    $stmt = $db->prepare("
        SELECT p.*,
               u.full_name AS owner_name,
               u.phone AS owner_phone,
               u.profile_photo AS owner_photo,
               u.is_verified AS owner_verified,
               pt.name AS property_type_name,
               pt.slug AS property_type_slug,
               rt.name AS room_type_name,
               rt.slug AS room_type_slug
        FROM properties p
        JOIN users u ON u.id = p.owner_id
        LEFT JOIN property_types pt ON pt.id = p.property_type_id
        LEFT JOIN room_types rt ON rt.id = p.room_type_id
        WHERE p.id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $propertyId]);
    $p = $stmt->fetch();

    if (!$p) {
        sendNotFound('Property not found');
    }

    // Increment view count
    $db->prepare("UPDATE properties SET view_count = view_count + 1 WHERE id = :id")->execute([':id' => $propertyId]);

    // ─── Fetch images ───────────────────────────────────────
    $imgStmt = $db->prepare("
        SELECT id, image_path, category, is_cover, display_order
        FROM property_images
        WHERE property_id = :pid
        ORDER BY is_cover DESC, display_order ASC
    ");
    $imgStmt->execute([':pid' => $propertyId]);
    $images = [];
    while ($row = $imgStmt->fetch()) {
        $images[] = [
            'id'            => (int) $row['id'],
            'url'           => propertyImageUrl($row['image_path']),
            'category'      => $row['category'] ?? 'building',
            'is_cover'      => (bool) $row['is_cover'],
            'display_order' => (int) $row['display_order'],
        ];
    }

    // ─── Fetch amenities ────────────────────────────────────
    $amenStmt = $db->prepare("
        SELECT a.name, a.icon, a.category
        FROM property_amenities pa
        JOIN amenities a ON a.id = pa.amenity_id
        WHERE pa.property_id = :pid
        ORDER BY a.category, a.name
    ");
    $amenStmt->execute([':pid' => $propertyId]);
    $amenities = $amenStmt->fetchAll();

    // ─── Fetch recent reviews ───────────────────────────────
    $revStmt = $db->prepare("
        SELECT r.id, r.rating, r.comment, r.created_at,
               u.id AS user_id, u.full_name AS user_name, u.profile_photo AS user_photo
        FROM reviews r
        JOIN users u ON u.id = r.student_id
        WHERE r.property_id = :pid
        ORDER BY r.created_at DESC
        LIMIT 5
    ");
    $revStmt->execute([':pid' => $propertyId]);
    $reviews = [];
    while ($row = $revStmt->fetch()) {
        $reviews[] = [
            'id'         => (int) $row['id'],
            'rating'     => (float) $row['rating'],
            'comment'    => $row['comment'],
            'created_at' => $row['created_at'],
            'user' => [
                'id'    => (int) $row['user_id'],
                'name'  => $row['user_name'],
                'photo' => $row['user_photo'],
            ],
        ];
    }

    // ─── Format response ────────────────────────────────────
    $property = [
        'id'                  => (int) $p['id'],
        'title'               => $p['title'],
        'description'         => $p['description'],
        'property_type'       => $p['property_type_name'],
        'property_type_slug'  => $p['property_type_slug'],
        'room_type'           => $p['room_type_name'],
        'room_type_slug'      => $p['room_type_slug'],
        'address'             => $p['address'],
        'city'                => $p['city'],
        'state'               => $p['state'],
        'latitude'            => $p['latitude'] ? (float) $p['latitude'] : null,
        'longitude'           => $p['longitude'] ? (float) $p['longitude'] : null,
        'rent_amount'         => (float) $p['rent_amount'],
        'deposit_amount'      => (float) $p['deposit_amount'],
        'available_from'      => $p['available_from'],
        'is_available'        => (bool) $p['is_available'],
        'is_featured'         => (bool) $p['is_featured'],
        'status'              => $p['status'],
        'total_rooms'         => (int) $p['total_rooms'],
        'total_bathrooms'     => (int) $p['total_bathrooms'],
        'floor_number'        => $p['floor_number'] !== null ? (int) $p['floor_number'] : null,
        'total_floors'        => $p['total_floors'] !== null ? (int) $p['total_floors'] : null,
        'furnishing_status'   => $p['furnishing_status'],
        'average_rating'      => (float) $p['average_rating'],
        'total_reviews'       => (int) $p['total_reviews'],
        'view_count'          => (int) $p['view_count'] + 1,
        'images'              => $images,
        'amenities'           => $amenities,
        'reviews'             => $reviews,
        'owner' => [
            'id'        => (int) $p['owner_id'],
            'name'      => $p['owner_name'],
            'phone'     => $p['owner_phone'],
            'photo'     => $p['owner_photo'],
            'verified'  => (bool) $p['owner_verified'],
        ],
        'created_at' => $p['created_at'],
    ];

    sendSuccess($property);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load property.');
    }
}

<?php
/**
 * StayRent API - List Properties
 *
 * GET /api/properties/list.php
 *
 * Query params (all optional):
 *   page, per_page, city, property_type_id, room_type_id,
 *   min_rent, max_rent, furnishing_status, is_available,
 *   sort_by (newest|price_low|price_high|rating)
 *
 * Authorization (owner management inventory vs public marketplace):
 *   owner  -> always scoped to the JWT identity; any other owner_id is
 *             rejected 403. May request any status (e.g. status=all).
 *   admin  -> may filter by owner_id / status (moderation).
 *   other  -> public marketplace only: active listings, no owner_id.
 *             Anything else is rejected 403.
 *
 * Response: paginated properties with images, amenities, owner info
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

try {
    $db = db();

    // ─── Parse filters ──────────────────────────────────────
    $page       = max(1, (int) ($_GET['page'] ?? 1));
    $perPage    = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
    $offset     = ($page - 1) * $perPage;
    $city       = trim($_GET['city'] ?? '');
    $typeId     = (int) ($_GET['property_type_id'] ?? 0);
    $roomTypeId = (int) ($_GET['room_type_id'] ?? 0);
    $minRent    = (float) ($_GET['min_rent'] ?? 0);
    $maxRent    = (float) ($_GET['max_rent'] ?? 0);
    $furnishing = trim($_GET['furnishing_status'] ?? '');
    $available  = isset($_GET['is_available']) ? (int) $_GET['is_available'] : -1;
    $sortBy     = trim($_GET['sort_by'] ?? 'newest');
    $requestedOwnerId = (int) ($_GET['owner_id'] ?? 0);
    $ownerId    = $requestedOwnerId;
    $status     = trim($_GET['status'] ?? 'active');

    // ─── Authorization scope ─────────────────────────────────
    // owner_id is a client-supplied filter, so it must never decide who may
    // read whose inventory. Owners are scoped by the JWT identity only.
    $viewer  = Auth::optionalAuth();
    $role    = $viewer['role'] ?? null;
    $isOwner = $role === 'owner';
    $isAdmin = $role === 'admin';

    if ($isOwner) {
        // Reject cross-owner access instead of silently returning own rows.
        if ($requestedOwnerId > 0 && $requestedOwnerId !== (int) $viewer['id']) {
            sendForbidden('You can only view your own properties.');
        }
        $ownerId = (int) $viewer['id'];
    } elseif (!$isAdmin) {
        // Guests, students and service providers only get the public
        // marketplace: no owner filter and no unpublished inventory.
        if ($requestedOwnerId > 0) {
            sendForbidden('You do not have permission to view owner inventory.');
        }
        if ($status !== 'active') {
            sendForbidden('You do not have permission to view unpublished properties.');
        }
    }

    // ─── Build WHERE ────────────────────────────────────────
    $where  = [];
    $params = [];

    // Default: only show active/featured properties for public listing
    if ($status !== 'all') {
        $where[]  = "p.status = :status";
        $params[':status'] = $status;
    }

    if ($city !== '') {
        $where[]  = "p.city = :city";
        $params[':city'] = $city;
    }
    if ($typeId > 0) {
        $where[]  = "p.property_type_id = :type_id";
        $params[':type_id'] = $typeId;
    }
    if ($roomTypeId > 0) {
        $where[]  = "p.room_type_id = :room_type_id";
        $params[':room_type_id'] = $roomTypeId;
    }
    if ($minRent > 0) {
        $where[]  = "p.rent_amount >= :min_rent";
        $params[':min_rent'] = $minRent;
    }
    if ($maxRent > 0) {
        $where[]  = "p.rent_amount <= :max_rent";
        $params[':max_rent'] = $maxRent;
    }
    if ($furnishing !== '' && in_array($furnishing, ['unfurnished', 'semi_furnished', 'fully_furnished'])) {
        $where[]  = "p.furnishing_status = :furnishing";
        $params[':furnishing'] = $furnishing;
    }
    if ($available >= 0) {
        $where[]  = "p.is_available = :available";
        $params[':available'] = $available;
    }
    if ($ownerId > 0) {
        $where[]  = "p.owner_id = :owner_id";
        $params[':owner_id'] = $ownerId;
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    // ─── Sort ───────────────────────────────────────────────
    $orderBy = match ($sortBy) {
        'price_low'  => 'p.rent_amount ASC',
        'price_high' => 'p.rent_amount DESC',
        'rating'     => 'p.average_rating DESC',
        default      => 'p.created_at DESC',
    };

    // ─── Count total ────────────────────────────────────────
    $countSql = "SELECT COUNT(*) AS total FROM properties p $whereClause";
    $countStmt = $db->prepare($countSql);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    // ─── Fetch properties ───────────────────────────────────
    $sql = "
        SELECT p.*,
               u.full_name AS owner_name,
               u.phone AS owner_phone,
               u.profile_photo AS owner_photo,
               pt.name AS property_type_name,
               pt.slug AS property_type_slug,
               rt.name AS room_type_name,
               rt.slug AS room_type_slug
        FROM properties p
        JOIN users u ON u.id = p.owner_id
        LEFT JOIN property_types pt ON pt.id = p.property_type_id
        LEFT JOIN room_types rt ON rt.id = p.room_type_id
        $whereClause
        ORDER BY $orderBy
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $db->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $properties = $stmt->fetchAll();

    // ─── Enrich each property ───────────────────────────────
    $propertyIds = array_column($properties, 'id');

    // Fetch images for all properties
    $images = [];
    if (!empty($propertyIds)) {
        $placeholders = implode(',', array_fill(0, count($propertyIds), '?'));
        $imgStmt = $db->prepare("
            SELECT property_id, id, image_path, category, is_cover, display_order
            FROM property_images
            WHERE property_id IN ($placeholders)
            ORDER BY is_cover DESC, display_order ASC
        ");
        $imgStmt->execute($propertyIds);
        while ($row = $imgStmt->fetch()) {
            $images[$row['property_id']][] = [
                'id'            => (int) $row['id'],
                'url'           => propertyImageUrl($row['image_path']),
                'category'      => $row['category'] ?? 'building',
                'is_cover'      => (bool) $row['is_cover'],
                'display_order' => (int) $row['display_order'],
            ];
        }
    }

    // Fetch amenities for all properties
    $amenities = [];
    if (!empty($propertyIds)) {
        $placeholders = implode(',', array_fill(0, count($propertyIds), '?'));
        $amenStmt = $db->prepare("
            SELECT pa.property_id, a.name, a.icon, a.category
            FROM property_amenities pa
            JOIN amenities a ON a.id = pa.amenity_id
            WHERE pa.property_id IN ($placeholders)
        ");
        $amenStmt->execute($propertyIds);
        while ($row = $amenStmt->fetch()) {
            $amenities[$row['property_id']][] = [
                'name'     => $row['name'],
                'icon'     => $row['icon'],
                'category' => $row['category'],
            ];
        }
    }

    // ─── Format response ────────────────────────────────────
    $items = array_map(function ($p) use ($images, $amenities) {
        $id = (int) $p['id'];
        return [
            'id'                  => $id,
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
            'view_count'          => (int) $p['view_count'],
            'images'              => $images[$id] ?? [],
            'amenities'           => $amenities[$id] ?? [],
            'owner' => [
                'id'    => (int) $p['owner_id'],
                'name'  => $p['owner_name'],
                'phone' => $p['owner_phone'],
                'photo' => $p['owner_photo'],
            ],
            'created_at' => $p['created_at'],
        ];
    }, $properties);

    sendPaginated($items, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load properties.');
    }
}

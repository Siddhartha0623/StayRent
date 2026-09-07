<?php
/**
 * StayRent API - Search Properties
 *
 * GET /api/properties/search.php
 *
 * Premium smart-search endpoint powering the redesigned search modal.
 *
 * Filters:
 *   q             - full-text keyword (title, address, city)
 *   city          - exact city name
 *   types[]       - property type slugs (pg, hostel, apartment, flat, villa,
 *                   house, shared_room, private_room, 1bhk, 2bhk, 3bhk)
 *   amenities[]   - amenity IDs (all selected must match)
 *   min_rent      - minimum monthly rent
 *   max_rent      - maximum monthly rent
 *   near_college  - 1 to require proximity to a college
 *   radius_km     - max distance from college (default 5)
 *   availability  - today | this_week | next_month
 *   sort_by       - price_low | price_high | nearest | rating | newest | popular
 *   lat, lng      - user coordinates (used by "nearest" sort + distance)
 *
 * Example:
 *   /api/properties/search.php?city=Bangalore&types[]=1bhk&types[]=2bhk
 *     &min_rent=10000&max_rent=30000&near_college=1&radius_km=5
 *     &availability=today&sort_by=nearest&lat=12.97&lng=77.59
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

try {
    $db = db();

    $q         = trim($_GET['q'] ?? '');
    $page      = max(1, (int) ($_GET['page'] ?? 1));
    $perPage   = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
    $offset    = ($page - 1) * $perPage;
    $city      = trim($_GET['city'] ?? '');
    $minRent   = (float) ($_GET['min_rent'] ?? 0);
    $maxRent   = (float) ($_GET['max_rent'] ?? 0);
    $sortBy    = trim($_GET['sort_by'] ?? 'newest');
    $nearCollege = (int) ($_GET['near_college'] ?? 0) === 1;
    $radiusKm  = max(1, min(50, (float) ($_GET['radius_km'] ?? 5)));
    $availability = trim($_GET['availability'] ?? '');
    $lat       = (float) ($_GET['lat'] ?? 0);
    $lng       = (float) ($_GET['lng'] ?? 0);

    $typeSlugs = $_GET['types'] ?? [];
    if (!is_array($typeSlugs)) $typeSlugs = [$typeSlugs];
    $typeSlugs = array_values(array_filter(array_map('strval', $typeSlugs)));

    $amenityIds = $_GET['amenities'] ?? [];
    if (!is_array($amenityIds)) $amenityIds = [$amenityIds];
    $amenityIds = array_values(array_filter(array_map('intval', $amenityIds), fn ($id) => $id > 0));

    $where  = ["p.status = 'active'"];
    $params = [];

    // ── Keyword (Phase 25 full-text search) ──────────────────────────
    if ($q !== '') {
        $fulltextQuery = preg_replace('/[^\w\s]/u', '', $q);
        if (strlen($fulltextQuery) >= 2) {
            $where[] = "(p.title ILIKE :q OR p.address ILIKE :q2 OR p.city ILIKE :q3)";
            $like    = "%{$fulltextQuery}%";
            $params[':q']  = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        } else {
            $where[]  = "(p.title LIKE :q OR p.address LIKE :q2 OR p.city LIKE :q3)";
            $like     = "%{$q}%";
            $params[':q']  = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }
    }

    // ── City ─────────────────────────────────────────────────────────
    if ($city !== '') {
        $where[]  = "p.city = :city";
        $params[':city'] = $city;
    }

    // ── Property type chips (pt name OR rt name) ─────────────────────
    if (!empty($typeSlugs)) {
        $typeMap = [
            'pg'           => ['pt' => ['PG'], 'rt' => ['PG']],
            'hostel'       => ['pt' => ['Hostel'], 'rt' => ['Hostel']],
            'apartment'    => ['pt' => ['Apartment']],
            'flat'         => ['pt' => ['Flat'], 'rt' => ['Flat']],
            'villa'        => ['pt' => ['Villa']],
            'house'        => ['pt' => ['House'], 'rt' => ['House']],
            'shared_room'  => ['rt' => ['Shared Room']],
            'private_room' => ['rt' => ['Single Room']],
            '1bhk'         => ['rt' => ['1 BHK']],
            '2bhk'         => ['rt' => ['2 BHK']],
            '3bhk'         => ['rt' => ['3 BHK']],
        ];
        $ptNames = [];
        $rtNames = [];
        foreach ($typeSlugs as $slug) {
            if (!isset($typeMap[$slug])) continue;
            foreach ($typeMap[$slug]['pt'] ?? [] as $n) $ptNames[] = $n;
            foreach ($typeMap[$slug]['rt'] ?? [] as $n) $rtNames[] = $n;
        }
        $ptNames = array_values(array_unique($ptNames));
        $rtNames = array_values(array_unique($rtNames));

        $typeCond = [];
        if (!empty($ptNames)) {
            $ph = [];
            foreach ($ptNames as $i => $n) { $k = ":ptn$i"; $ph[] = $k; $params[$k] = $n; }
            $typeCond[] = 'pt.name IN (' . implode(',', $ph) . ')';
        }
        if (!empty($rtNames)) {
            $ph = [];
            foreach ($rtNames as $i => $n) { $k = ":rtn$i"; $ph[] = $k; $params[$k] = $n; }
            $typeCond[] = 'rt.name IN (' . implode(',', $ph) . ')';
        }
        if (!empty($typeCond)) {
            $where[] = '(' . implode(' OR ', $typeCond) . ')';
        }
    }

    // ── Budget ───────────────────────────────────────────────────────
    if ($minRent > 0) {
        $where[]  = "p.rent_amount >= :min_rent";
        $params[':min_rent'] = $minRent;
    }
    if ($maxRent > 0) {
        $where[]  = "p.rent_amount <= :max_rent";
        $params[':max_rent'] = $maxRent;
    }

    // ── Amenities (all selected must match) ──────────────────────────
    if (!empty($amenityIds)) {
        $ph = [];
        foreach ($amenityIds as $i => $aid) { $k = ":am$i"; $ph[] = $k; $params[$k] = $aid; }
        $where[] = "p.id IN (
            SELECT pa.property_id FROM property_amenities pa
            WHERE pa.amenity_id IN (" . implode(',', $ph) . ")
            GROUP BY pa.property_id
            HAVING COUNT(DISTINCT pa.amenity_id) = :am_count
        )";
        $params[':am_count'] = count($amenityIds);
    }

    // ── Near college ─────────────────────────────────────────────────
    if ($nearCollege) {
        $where[] = "p.id IN (
            SELECT nl.property_id FROM nearby_locations nl
            WHERE nl.location_type = 'college' AND nl.distance_km <= :radius
        )";
        $params[':radius'] = $radiusKm;
    }

    // ── Availability ─────────────────────────────────────────────────
    if (in_array($availability, ['today', 'this_week', 'next_month'], true)) {
        $where[] = "p.is_available = TRUE";
        switch ($availability) {
            case 'today':
                $where[] = "(p.available_from IS NULL OR p.available_from <= CURRENT_DATE)";
                break;
            case 'this_week':
                $where[] = "(p.available_from IS NULL OR p.available_from <= CURRENT_DATE + INTERVAL '7 days')";
                break;
            case 'next_month':
                $where[] = "(p.available_from IS NULL OR p.available_from <= CURRENT_DATE + INTERVAL '1 month')";
                break;
        }
    }

    $whereClause = 'WHERE ' . implode(' AND ', $where);

    // ── Sorting ──────────────────────────────────────────────────────
    $orderBy = match ($sortBy) {
        'price_low'  => 'p.rent_amount ASC, p.created_at DESC',
        'price_high' => 'p.rent_amount DESC, p.created_at DESC',
        'rating'     => 'p.average_rating DESC, p.total_reviews DESC',
        'popular'    => 'p.view_count DESC, p.average_rating DESC',
        'nearest'    => $lat && $lng
            ? "(6371 * 2 * ASIN(SQRT(POWER(SIN(($lat - p.latitude) * PI() / 180 / 2), 2)
                + COS($lat * PI() / 180) * COS(p.latitude * PI() / 180)
                * POWER(SIN(($lng - p.longitude) * PI() / 180 / 2), 2)))) ASC"
            : 'p.average_rating DESC',
        default      => 'p.created_at DESC',
    };

    // ── Count ────────────────────────────────────────────────────────
    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM properties p
        JOIN property_types pt ON pt.id = p.property_type_id
        LEFT JOIN room_types rt ON rt.id = p.room_type_id
        $whereClause");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    // ── Fetch ────────────────────────────────────────────────────────
    $sql = "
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
        JOIN property_types pt ON pt.id = p.property_type_id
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

    // ── Primary images ───────────────────────────────────────────────
    $ids = array_column($properties, 'id');
    $images = [];
    if (!empty($ids)) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $imgStmt = $db->prepare("
            SELECT property_id, image_path
            FROM property_images
            WHERE property_id IN ($ph) AND is_cover = TRUE
            LIMIT 1
        ");
        $imgStmt->execute($ids);
        while ($row = $imgStmt->fetch()) {
            $images[$row['property_id']] = propertyImageUrl($row['image_path']);
        }
    }

    // ── Amenities per property ───────────────────────────────────────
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

    // ── Favorited set (optional auth) ────────────────────────────────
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

    // ── Build response items ─────────────────────────────────────────
    $items = array_map(function ($p) use ($images, $amenitiesMap, $favSet, $lat, $lng) {
        $id = (int) $p['id'];

        $distanceKm = null;
        if ($lat && $lng && $p['latitude'] !== null && $p['longitude'] !== null) {
            $distanceKm = haversineDistance($lat, $lng, (float) $p['latitude'], (float) $p['longitude']);
        }

        return [
            'id'                => $id,
            'title'             => $p['title'],
            'description'       => $p['description'],
            'property_type'     => $p['property_type_name'],
            'room_type'         => $p['room_type_name'],
            'address'           => $p['address'],
            'city'              => $p['city'],
            'state'             => $p['state'],
            'rent_amount'       => (float) $p['rent_amount'],
            'deposit_amount'    => (float) $p['deposit_amount'],
            'total_rooms'       => (int) $p['total_rooms'],
            'total_bathrooms'   => (int) $p['total_bathrooms'],
            'furnishing_status' => $p['furnishing_status'],
            'average_rating'    => (float) $p['average_rating'],
            'total_reviews'     => (int) $p['total_reviews'],
            'is_available'      => (bool) $p['is_available'],
            'is_featured'       => (bool) $p['is_featured'],
            'is_verified'       => (bool) $p['is_verified'],
            'is_favorited'      => isset($favSet[$id]),
            'available_from'    => $p['available_from'],
            'latitude'          => $p['latitude'] !== null ? (float) $p['latitude'] : null,
            'longitude'         => $p['longitude'] !== null ? (float) $p['longitude'] : null,
            'college_distance'  => $p['college_distance'] !== null ? (float) $p['college_distance'] : null,
            'distance_km'       => $distanceKm !== null ? round($distanceKm, 1) : null,
            'amenities'         => $amenitiesMap[$id] ?? [],
            'primary_image'     => $images[$id] ?? null,
        ];
    }, $properties);

    sendPaginated($items, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Search failed.');
    }
}

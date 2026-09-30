<?php
/**
 * StayRent API - Property Detail
 *
 * GET /api/properties/detail.php?id=1
 *
 * Response: full property with images, amenities, owner, reviews
 *
 * Authorization (public marketplace vs owner management):
 *   active listing          -> readable by everyone (public marketplace),
 *                              but only public fields are returned.
 *   non-active listing      -> only the owning account (JWT identity) or an
 *                              admin. Everyone else gets 404 so a private
 *                              listing cannot be probed by guessing ids.
 *   owner contact details   -> only the owner themself (matched on the JWT
 *                              user id) or an admin. The phone column is not
 *                              even selected for anybody else.
 *   view_count              -> marketplace views only: public listing, read by
 *                              somebody who is not the owner/admin, counted at
 *                              most once per client per 30 minutes. Denied or
 *                              management reads never move the counter.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$propertyId = (int) ($_GET['id'] ?? 0);
if ($propertyId <= 0) {
    sendValidationErrors(['id' => 'Property ID is required']);
}

/** Minimum seconds between two counted views of one property by one client. */
const PROPERTY_VIEW_COOLDOWN = 1800;

/**
 * Identify the requesting client for view de-duplication.
 * Authenticated callers are keyed by user id, guests by socket IP.
 */
function propertyViewClientKey(?array $viewer): string
{
    if ($viewer) {
        return 'u' . (int) $viewer['id'];
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (env('TRUST_PROXY', false)) {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['HTTP_X_REAL_IP'] ?? $ip;
    }
    if (str_contains((string) $ip, ',')) {
        $ip = trim(explode(',', (string) $ip)[0]);
    }

    return 'i' . $ip;
}

/**
 * Decide whether this read should be counted as a marketplace view.
 * File based, mirroring helpers/rate_limit.php, so no schema change is needed.
 * Fails closed (no count) when the marker directory is not writable.
 */
function propertyViewShouldCount(int $propertyId, ?array $viewer): bool
{
    $dir = sys_get_temp_dir() . '/stayrent_views';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        return false;
    }

    $file = $dir . '/' . md5('view|' . $propertyId . '|' . propertyViewClientKey($viewer));
    $now  = time();

    if (is_file($file) && (int) @file_get_contents($file) > $now - PROPERTY_VIEW_COOLDOWN) {
        return false;
    }

    @file_put_contents($file, (string) $now, LOCK_EX);

    // Opportunistic cleanup so markers cannot grow without bound.
    if (random_int(1, 50) === 1) {
        foreach (glob($dir . '/*') ?: [] as $stale) {
            if ((int) @file_get_contents($stale) < $now - 86400) {
                @unlink($stale);
            }
        }
    }

    return true;
}

try {
    $db = db();

    // ─── Viewer identity (JWT only, never a query parameter) ──
    $viewer   = Auth::optionalAuth();
    $role     = $viewer['role'] ?? null;
    $viewerId = (int) ($viewer['id'] ?? 0);
    $isAdmin  = $role === 'admin';
    $isOwner  = $role === 'owner';

    // ─── Fetch property ─────────────────────────────────────
    // owner_phone is resolved in SQL so the column is only read for the owner
    // themself or an admin. Everyone else receives NULL, so the value can
    // never leak through the response.
    $stmt = $db->prepare("
        SELECT p.*,
               u.full_name AS owner_name,
               CASE WHEN :is_admin = 1 OR u.id = :viewer_id
                    THEN u.phone ELSE NULL END AS owner_phone,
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
    $stmt->execute([
        ':id'        => $propertyId,
        ':viewer_id' => $viewerId,
        ':is_admin'  => $isAdmin ? 1 : 0,
    ]);
    $p = $stmt->fetch();

    if (!$p) {
        sendNotFound('Property not found');
    }

    // ─── Authorization scope ─────────────────────────────────
    $isSelfOwner     = $isOwner && $viewerId === (int) $p['owner_id'];
    $isPublicListing = $p['status'] === 'active';
    $isManagement    = $isSelfOwner || $isAdmin;

    // A listing that is not public is only visible to its owner or an admin.
    // 404 (not 403) so private listings cannot be enumerated by id.
    if (!$isPublicListing && !$isManagement) {
        sendNotFound('Property not found');
    }

    // ─── Increment view count ────────────────────────────────
    // Marketplace interest only: public listing, viewed by somebody who is not
    // the owner or an admin, de-duplicated per client. Owner self-service,
    // admin moderation and any denied request never move the counter.
    $viewCount  = (int) $p['view_count'];
    $countViews = $isPublicListing && !$isManagement && propertyViewShouldCount($propertyId, $viewer);

    if ($countViews) {
        $db->prepare("UPDATE properties SET view_count = view_count + 1 WHERE id = :id")->execute([':id' => $propertyId]);
        $viewCount++;
    }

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
    // Explicit field whitelist. Nothing is passed through from the row as-is,
    // so new columns (or owner PII) can not be published by accident.
    $owner = [
        'id'        => (int) $p['owner_id'],
        'name'      => $p['owner_name'],
        'photo'     => $p['owner_photo'],
        'verified'  => (bool) $p['owner_verified'],
    ];
    if ($isManagement && !empty($p['owner_phone'])) {
        // Only ever populated for the owner themself or an admin.
        $owner['phone'] = $p['owner_phone'];
    }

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
        'view_count'          => $viewCount,
        'images'              => $images,
        'amenities'           => $amenities,
        'reviews'             => $reviews,
        'owner'               => $owner,
        'created_at'          => $p['created_at'],
    ];

    sendSuccess($property);

} catch (PDOException $e) {
    // Diagnostics stay server side; the client only learns that it failed.
    error_log('[properties/detail] ' . $e->getMessage());
    sendServerError('Failed to load property.');
}

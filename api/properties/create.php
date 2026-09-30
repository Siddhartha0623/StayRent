<?php
/**
 * StayRent API - Create Property
 *
 * POST /api/properties/create.php
 *
 * Headers: Authorization: Bearer {token}
 * Role: owner
 *
 * Body (JSON):
 *   {
 *     "title": "2BHK in Koramangala",
 *     "description": "Spacious flat...",
 *     "property_type_id": 1,
 *     "room_type_id": 5,
 *     "address": "123 Main St, Koramangala",
 *     "city": "Bangalore",
 *     "state": "Karnataka",
 *     "latitude": 12.9352,
 *     "longitude": 77.6245,
 *     "rent_amount": 25000,
 *     "deposit_amount": 50000,
 *     "available_from": "2026-08-01",
 *     "total_rooms": 2,
 *     "total_bathrooms": 1,
 *     "floor_number": 3,
 *     "total_floors": 5,
 *     "furnishing_status": "semi_furnished",
 *     "amenity_ids": [1, 2, 4]
 *   }
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

// ─── Auth: owner only ──────────────────────────────────────
$user = Auth::requireRole('owner');

// ─── Get input ─────────────────────────────────────────────
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (str_contains($contentType, 'application/json')) {
    $input = getJsonInput();
} else {
    $input = sanitizeArray($_POST);
}

// Empty form strings for optional DB fields become NULL (MariaDB rejects '').
foreach (['available_from', 'deposit_amount', 'latitude', 'longitude',
          'property_type_id', 'room_type_id', 'floor_number', 'total_floors',
          'total_rooms', 'total_bathrooms'] as $f) {
    if (isset($input[$f]) && trim((string) $input[$f]) === '') {
        $input[$f] = null;
    }
}

// ─── Sanitize free-text fields (Stored-XSS hardening) ─────
// The JSON write path used to store these raw while multipart only ran
// strip_tags via sanitizeArray(). Apply one consistent, non-encoding rule
// to both paths so raw markup is never persisted. Apostrophes, quotes,
// ampersands, Unicode and newlines (description) are preserved.
foreach (['title', 'description', 'address', 'city', 'state'] as $field) {
    if (array_key_exists($field, $input)) {
        $input[$field] = sanitizePropertyTextField($input[$field], $field === 'description');
    }
}

// ─── Validate ──────────────────────────────────────────────
$errors = [];
$required = ['title', 'address', 'city', 'rent_amount'];
foreach ($required as $field) {
    if (empty(trim($input[$field] ?? ''))) {
        $errors[$field] = ucwords(str_replace('_', ' ', $field)) . ' is required';
    }
}
// DB column caps: title VARCHAR(255), city/state VARCHAR(100).
foreach (['title' => 255, 'city' => 100, 'state' => 100] as $field => $max) {
    if (isset($input[$field]) && mb_strlen((string) $input[$field]) > $max) {
        $errors[$field] = ucwords(str_replace('_', ' ', $field)) . " must be at most {$max} characters";
    }
}
if (!empty($errors)) {
    sendValidationErrors($errors);
}

if (!isset($input['rent_amount']) || !is_numeric($input['rent_amount']) || $input['rent_amount'] <= 0) {
    sendValidationErrors(['rent_amount' => 'Rent must be a positive number']);
}

// ─── Collect property photos by category ────────────────────
// Product rule: publishing is blocked until every required photo
// section is complete (building 1, bedroom/bathroom/kitchen 1–3,
// food 1–3 when the Mess amenity is selected; optional sections 0–3).
$imageFiles   = collectPropertyImageFiles(propertyImageCategoriesInput());
$categoryCounts = [];
foreach (array_keys(PROPERTY_IMAGE_CATEGORIES) as $key) {
    $categoryCounts[$key] = 0;
}
foreach ($imageFiles as $entry) {
    $categoryCounts[$entry['category']]++;
}

if (count($imageFiles) === 0) {
    sendValidationErrors(['images' => 'At least one photo is required before publishing']);
}
if (count($imageFiles) > PROPERTY_IMAGE_MAX_TOTAL) {
    sendValidationErrors(['images' => 'Maximum ' . PROPERTY_IMAGE_MAX_TOTAL . ' photos per property']);
}

$imageErrors = [];
foreach ($imageFiles as $entry) {
    $check = validatePropertyImage($entry['file']);
    if (!$check['valid']) {
        $imageErrors['images_' . $entry['index']] = $check['error'];
    }
}
if (!empty($imageErrors)) {
    sendValidationErrors($imageErrors);
}

$amenityIds = array_map('intval', (array) ($input['amenity_ids'] ?? []));
$hasMess    = in_array(MESS_AMENITY_ID, $amenityIds, true);
$countCheck = validatePropertyImageCategoryCounts($categoryCounts, $hasMess);
if (!$countCheck['ok']) {
    sendValidationErrors($countCheck['errors']);
}

$coverIndex = isset($_POST['cover_index']) ? (int) $_POST['cover_index'] : -1;

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // ─── Check owner subscription ───────────────────────────
    $subStmt = $db->prepare("
        SELECT id FROM owner_subscriptions
        WHERE owner_id = :owner_id AND status = 'active' AND end_date >= CURRENT_DATE
        LIMIT 1
    ");
    $subStmt->execute([':owner_id' => $user['id']]);
    if (!$subStmt->fetch()) {
        sendForbidden('You need an active subscription to list properties.');
    }

    // ─── Create property ────────────────────────────────────
    $stmt = $db->prepare("
        INSERT INTO properties (
            owner_id, title, description, property_type_id, room_type_id,
            address, city, state, latitude, longitude,
            rent_amount, deposit_amount, available_from,
            is_available, status, total_rooms, total_bathrooms,
            floor_number, total_floors, furnishing_status,
            created_at, updated_at
        ) VALUES (
            :owner_id, :title, :description, :type_id, :room_id,
            :address, :city, :state, :lat, :lng,
            :rent, :deposit, :available_from,
            TRUE, 'pending', :total_rooms, :total_bathrooms,
            :floor_number, :total_floors, :furnishing,
            :created_at, :updated_at
        )
    ");

    $stmt->execute([
        ':owner_id'       => $user['id'],
        ':title'          => $input['title'],
        ':description'    => $input['description'] ?? null,
        ':type_id'        => $input['property_type_id'] ?? null,
        ':room_id'        => $input['room_type_id'] ?? null,
        ':address'        => $input['address'],
        ':city'           => $input['city'],
        ':state'          => $input['state'] ?? null,
        ':lat'            => $input['latitude'] ?? null,
        ':lng'            => $input['longitude'] ?? null,
        ':rent'           => $input['rent_amount'],
        ':deposit'        => $input['deposit_amount'] ?? 0,
        ':available_from' => $input['available_from'] ?? null,
        ':total_rooms'    => $input['total_rooms'] ?? 1,
        ':total_bathrooms'=> $input['total_bathrooms'] ?? 1,
        ':floor_number'   => $input['floor_number'] ?? null,
        ':total_floors'   => $input['total_floors'] ?? null,
        ':furnishing'     => $input['furnishing_status'] ?? 'unfurnished',
        ':created_at'     => $now,
        ':updated_at'     => $now,
    ]);

    $propertyId = (int) $db->lastInsertId();

    // ─── Attach amenities ───────────────────────────────────
    if (!empty($amenityIds) && is_array($amenityIds)) {
        $amenStmt = $db->prepare("
            INSERT INTO property_amenities (property_id, amenity_id)
            VALUES (:pid, :aid)
        ");
        foreach ($amenityIds as $aid) {
            $amenStmt->execute([':pid' => $propertyId, ':aid' => (int) $aid]);
        }
    }

    // ─── Handle image uploads ───────────────────────────────
    $uploadedImages = [];
    $insertedIds    = [];
    foreach ($imageFiles as $entry) {
        $file = $entry['file'];
        $result = handleFileUpload($file, 'properties');
        if (!$result['success']) {
            continue;
        }

        $imgStmt = $db->prepare("
            INSERT INTO property_images (property_id, image_path, category, is_cover, display_order)
            VALUES (:pid, :path, :category, FALSE, :order)
        ");
        $imgStmt->execute([
            ':pid'      => $propertyId,
            ':path'     => $result['filename'],
            ':category' => $entry['category'],
            ':order'    => $entry['index'],
        ]);

        $insertedIds[] = (int) $db->lastInsertId();
        $uploadedImages[] = [
            'id'            => (int) $db->lastInsertId(),
            'url'           => propertyImageUrl($result['filename']),
            'category'      => $entry['category'],
            'is_cover'      => false,
            'display_order' => $entry['index'],
        ];
    }

    // Guarantee exactly one cover photo: honor cover_index, else default
    // to the Building Front View (the canonical listing cover).
    $coverId = null;
    if ($coverIndex >= 0 && isset($insertedIds[$coverIndex])) {
        $coverId = $insertedIds[$coverIndex];
    } else {
        foreach ($imageFiles as $idx => $entry) {
            if ($entry['category'] === 'building' && isset($insertedIds[$idx])) {
                $coverId = $insertedIds[$idx];
                break;
            }
        }
        if ($coverId === null && isset($insertedIds[0])) {
            $coverId = $insertedIds[0];
        }
    }
    if ($coverId !== null) {
        $db->prepare("UPDATE property_images SET is_cover = TRUE WHERE id = :id")
           ->execute([':id' => $coverId]);
        foreach ($uploadedImages as $idx => $img) {
            if ($img['id'] === $coverId) {
                $uploadedImages[$idx]['is_cover'] = true;
            }
        }
    }

    sendCreated([
        'id'     => $propertyId,
        'status' => 'pending',
        'images' => $uploadedImages,
    ], 'Property created successfully. It will be visible after admin approval.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to create property.');
    }
}

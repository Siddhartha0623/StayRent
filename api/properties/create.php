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

// ─── Validate ──────────────────────────────────────────────
$errors = [];
$required = ['title', 'address', 'city', 'rent_amount'];
foreach ($required as $field) {
    if (empty(trim($input[$field] ?? ''))) {
        $errors[$field] = ucwords(str_replace('_', ' ', $field)) . ' is required';
    }
}
if (!empty($errors)) {
    sendValidationErrors($errors);
}

if (!isset($input['rent_amount']) || !is_numeric($input['rent_amount']) || $input['rent_amount'] <= 0) {
    sendValidationErrors(['rent_amount' => 'Rent must be a positive number']);
}

// ─── Collect property photos ────────────────────────────────
// Product rule: publishing is blocked until at least one photo
// (JPG/JPEG/PNG/WEBP, 300KB–1MB) has been uploaded, max 3 per property.
$imageFiles = [];
if (isset($_FILES['images']) && is_array($_FILES['images']) && is_array($_FILES['images']['name'])) {
    $count = count($_FILES['images']['name']);
    for ($i = 0; $i < $count; $i++) {
        $imageFiles[] = [
            'name'     => $_FILES['images']['name'][$i],
            'type'     => $_FILES['images']['type'][$i],
            'tmp_name' => $_FILES['images']['tmp_name'][$i],
            'error'    => $_FILES['images']['error'][$i],
            'size'     => $_FILES['images']['size'][$i],
        ];
    }
}

if (count($imageFiles) === 0) {
    sendValidationErrors(['images' => 'At least one photo is required before publishing']);
}
if (count($imageFiles) > PROPERTY_IMAGE_MAX_COUNT) {
    sendValidationErrors(['images' => 'Maximum ' . PROPERTY_IMAGE_MAX_COUNT . ' photos per property']);
}

$imageErrors = [];
foreach ($imageFiles as $i => $file) {
    $check = validatePropertyImage($file);
    if (!$check['valid']) {
        $imageErrors['images_' . $i] = $check['error'];
    }
}
if (!empty($imageErrors)) {
    sendValidationErrors($imageErrors);
}

// Photo labels (parallel to images[]) and cover selection
$labelInput = $_POST['labels'] ?? [];
if (is_string($labelInput)) {
    $labelInput = json_decode($labelInput, true) ?: [];
}
if (!is_array($labelInput)) {
    $labelInput = [];
}
$coverIndex = isset($_POST['cover_index']) ? (int) $_POST['cover_index'] : 0;

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // ─── Check owner subscription ───────────────────────────
    $subStmt = $db->prepare("
        SELECT id FROM owner_subscriptions
        WHERE owner_id = :owner_id AND status = 'active' AND end_date >= CURDATE()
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
            1, 'pending', :total_rooms, :total_bathrooms,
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
    $amenityIds = $input['amenity_ids'] ?? [];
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
    foreach ($imageFiles as $i => $file) {
        $result = handleFileUpload($file, 'properties');
        if (!$result['success']) {
            continue;
        }

        $isPrimary = ($i === $coverIndex) ? 1 : 0;
        $label     = normalizePropertyImageLabel($labelInput[$i] ?? null);

        $imgStmt = $db->prepare("
            INSERT INTO property_images (property_id, image_path, label, is_primary, display_order)
            VALUES (:pid, :path, :label, :primary, :order)
        ");
        $imgStmt->execute([
            ':pid'     => $propertyId,
            ':path'    => $result['filename'],
            ':label'   => $label,
            ':primary' => $isPrimary,
            ':order'   => $i,
        ]);

        $uploadedImages[] = [
            'id'            => (int) $db->lastInsertId(),
            'url'           => propertyImageUrl($result['filename']),
            'label'         => $label,
            'is_primary'    => (bool) $isPrimary,
            'display_order' => $i,
        ];
    }

    // Guarantee exactly one cover photo
    if (count($uploadedImages) > 0 && !in_array(true, array_column($uploadedImages, 'is_primary'), true)) {
        $db->prepare("UPDATE property_images SET is_primary = 1 WHERE id = :id")
           ->execute([':id' => $uploadedImages[0]['id']]);
        $uploadedImages[0]['is_primary'] = true;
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

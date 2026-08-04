<?php
/**
 * StayRent API - Update Property
 *
 * POST /api/properties/update.php?id=1
 *
 * Headers: Authorization: Bearer {token}
 * Role: owner (must own the property)
 *
 * Body: same fields as create, all optional (partial update)
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

$propertyId = (int) ($_GET['id'] ?? 0);
if ($propertyId <= 0) {
    sendValidationErrors(['id' => 'Property ID is required']);
}

try {
    $db = db();

    // Verify ownership
    $check = $db->prepare("SELECT id, owner_id FROM properties WHERE id = :id LIMIT 1");
    $check->execute([':id' => $propertyId]);
    $property = $check->fetch();

    if (!$property) {
        sendNotFound('Property not found');
    }
    if ((int) $property['owner_id'] !== (int) $user['id']) {
        sendForbidden('You can only update your own properties');
    }

    // Get input
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($contentType, 'application/json')) {
        $input = getJsonInput();
    } else {
        $input = sanitizeArray($_POST);
    }

    // Empty form strings for optional DB fields become NULL (MariaDB rejects '').
    foreach (['available_from', 'deposit_amount', 'latitude', 'longitude',
              'property_type_id', 'room_type_id', 'floor_number', 'total_floors',
              'total_rooms', 'total_bathrooms', 'furnishing_status'] as $f) {
        if (isset($input[$f]) && trim((string) $input[$f]) === '') {
            $input[$f] = null;
        }
    }

    if (empty($input)) {
        sendValidationErrors(['body' => 'No fields to update']);
    }

    // Allowed fields
    $allowed = [
        'title', 'description', 'property_type_id', 'room_type_id',
        'address', 'city', 'state', 'latitude', 'longitude',
        'rent_amount', 'deposit_amount', 'available_from',
        'is_available', 'total_rooms', 'total_bathrooms',
        'floor_number', 'total_floors', 'furnishing_status',
    ];

    $sets   = [];
    $params = [':id' => $propertyId];

    foreach ($allowed as $field) {
        if (array_key_exists($field, $input)) {
            $sets[]     = "$field = :$field";
            $params[":$field"] = $input[$field];
        }
    }

    if (empty($sets)) {
        $hasImageOps = isset($input['cover_image_id'])
            || (isset($input['remove_image_ids']) && is_array($input['remove_image_ids']))
            || (isset($_FILES['images']) && is_array($_FILES['images']) && is_array($_FILES['images']['name']));
        if (!$hasImageOps) {
            sendValidationErrors(['body' => 'No valid fields to update']);
        }
    }

    $sets[]     = "updated_at = :now";
    $params[':now'] = date('Y-m-d H:i:s');

    $sql = "UPDATE properties SET " . implode(', ', $sets) . " WHERE id = :id";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    // Update amenities if provided
    if (isset($input['amenity_ids']) && is_array($input['amenity_ids'])) {
        $db->prepare("DELETE FROM property_amenities WHERE property_id = :pid")
           ->execute([':pid' => $propertyId]);

        $amenStmt = $db->prepare("INSERT INTO property_amenities (property_id, amenity_id) VALUES (:pid, :aid)");
        foreach ($input['amenity_ids'] as $aid) {
            $amenStmt->execute([':pid' => $propertyId, ':aid' => (int) $aid]);
        }
    }

    // ─── Image management ───────────────────────────────────
    // Set cover photo
    if (isset($input['cover_image_id'])) {
        $coverId = (int) $input['cover_image_id'];
        $own = $db->prepare("SELECT id FROM property_images WHERE id = :iid AND property_id = :pid");
        $own->execute([':iid' => $coverId, ':pid' => $propertyId]);
        if (!$own->fetch()) {
            sendValidationErrors(['cover_image_id' => 'Cover photo does not belong to this property']);
        }
        $db->prepare("UPDATE property_images SET is_primary = 0 WHERE property_id = :pid")
           ->execute([':pid' => $propertyId]);
        $db->prepare("UPDATE property_images SET is_primary = 1 WHERE id = :iid")
           ->execute([':iid' => $coverId]);
    }

    // Remove photos (DB rows + files)
    if (isset($input['remove_image_ids']) && is_array($input['remove_image_ids'])) {
        $removeIds = array_filter(array_map('intval', $input['remove_image_ids']));
        foreach ($removeIds as $rid) {
            $img = $db->prepare("SELECT id, image_path, is_primary FROM property_images WHERE id = :iid AND property_id = :pid");
            $img->execute([':iid' => $rid, ':pid' => $propertyId]);
            $row = $img->fetch();
            if (!$row) {
                continue;
            }
            deleteFile('/api/uploads/properties/' . $row['image_path']);
            $db->prepare("DELETE FROM property_images WHERE id = :iid")
               ->execute([':iid' => $rid]);

            if ((int) $row['is_primary'] === 1) {
                $promote = $db->prepare("SELECT id FROM property_images WHERE property_id = :pid ORDER BY display_order ASC LIMIT 1");
                $promote->execute([':pid' => $propertyId]);
                $next = $promote->fetch();
                if ($next) {
                    $db->prepare("UPDATE property_images SET is_primary = 1 WHERE id = :iid")
                       ->execute([':iid' => $next['id']]);
                }
            }
        }
    }

    // Add new photos (multipart: images[] + labels[] + cover_index)
    if (isset($_FILES['images']) && is_array($_FILES['images']) && is_array($_FILES['images']['name'])) {
        $newFiles = [];
        $count = count($_FILES['images']['name']);
        for ($i = 0; $i < $count; $i++) {
            $newFiles[] = [
                'name'     => $_FILES['images']['name'][$i],
                'type'     => $_FILES['images']['type'][$i],
                'tmp_name' => $_FILES['images']['tmp_name'][$i],
                'error'    => $_FILES['images']['error'][$i],
                'size'     => $_FILES['images']['size'][$i],
            ];
        }

        $existingCount = $db->prepare("SELECT COUNT(*) FROM property_images WHERE property_id = :pid");
        $existingCount->execute([':pid' => $propertyId]);
        $existingTotal = (int) $existingCount->fetchColumn();

        if ($existingTotal + count($newFiles) > PROPERTY_IMAGE_MAX_COUNT) {
            sendValidationErrors(['images' => 'Maximum ' . PROPERTY_IMAGE_MAX_COUNT . ' photos per property']);
        }

        $labelInput = $_POST['labels'] ?? [];
        if (is_string($labelInput)) {
            $labelInput = json_decode($labelInput, true) ?: [];
        }
        if (!is_array($labelInput)) {
            $labelInput = [];
        }
        $coverIndex = isset($_POST['cover_index']) ? (int) $_POST['cover_index'] : -1;

        $startOrder = $db->prepare("SELECT COALESCE(MAX(display_order), -1) + 1 FROM property_images WHERE property_id = :pid");
        $startOrder->execute([':pid' => $propertyId]);
        $order = (int) $startOrder->fetchColumn();

        foreach ($newFiles as $i => $file) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                continue;
            }
            $check = validatePropertyImage($file);
            if (!$check['valid']) {
                sendValidationErrors(['images_' . $i => $check['error']]);
            }
            $result = handleFileUpload($file, 'properties');
            if (!$result['success']) {
                sendValidationErrors(['images_' . $i => $result['error']]);
            }

            $label = normalizePropertyImageLabel($labelInput[$i] ?? null);
            $isPrimary = ($i === $coverIndex) ? 1 : 0;

            $imgStmt = $db->prepare("
                INSERT INTO property_images (property_id, image_path, label, is_primary, display_order)
                VALUES (:pid, :path, :label, :primary, :order)
            ");
            $imgStmt->execute([
                ':pid'     => $propertyId,
                ':path'    => $result['filename'],
                ':label'   => $label,
                ':primary' => $isPrimary,
                ':order'   => $order++,
            ]);
        }

        // Ensure at least one cover exists
        $hasPrimary = $db->prepare("SELECT COUNT(*) FROM property_images WHERE property_id = :pid AND is_primary = 1");
        $hasPrimary->execute([':pid' => $propertyId]);
        if ($hasPrimary->fetchColumn() === 0) {
            $first = $db->prepare("SELECT id FROM property_images WHERE property_id = :pid ORDER BY display_order ASC LIMIT 1");
            $first->execute([':pid' => $propertyId]);
            $firstRow = $first->fetch();
            if ($firstRow) {
                $db->prepare("UPDATE property_images SET is_primary = 1 WHERE id = :iid")
                   ->execute([':iid' => $firstRow['id']]);
            }
        }
    }

    sendSuccess(['id' => $propertyId], 'Property updated successfully');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to update property.');
    }
}

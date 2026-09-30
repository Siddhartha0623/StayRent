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

    // ─── Sanitize free-text fields (Stored-XSS hardening) ───
    // Same rules as create.php; only fields actually supplied are touched so
    // partial-update behavior is preserved. Raw markup is never persisted.
    foreach (['title', 'description', 'address', 'city', 'state'] as $field) {
        if (array_key_exists($field, $input)) {
            $input[$field] = sanitizePropertyTextField($input[$field], $field === 'description');
        }
    }

    // DB column caps: title VARCHAR(255), city/state VARCHAR(100).
    $errors = [];
    foreach (['title' => 255, 'city' => 100, 'state' => 100] as $field => $max) {
        if (isset($input[$field]) && mb_strlen((string) $input[$field]) > $max) {
            $errors[$field] = ucwords(str_replace('_', ' ', $field)) . " must be at most {$max} characters";
        }
    }
    if (!empty($errors)) {
        sendValidationErrors($errors);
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
            $value      = $input[$field];
            // PDO emulated prepares convert PHP false to '' which Postgres
            // rejects for boolean columns; bind a boolean-safe literal.
            if ($field === 'is_available') {
                $value = is_bool($value)
                    ? ($value ? 'true' : 'false')
                    : (in_array($value, ['1', 'true', 't', 1, true], true) ? 'true' : 'false');
            }
            $params[":$field"] = $value;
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
        $db->prepare("UPDATE property_images SET is_cover = FALSE WHERE property_id = :pid")
           ->execute([':pid' => $propertyId]);
        $db->prepare("UPDATE property_images SET is_cover = TRUE WHERE id = :iid")
           ->execute([':iid' => $coverId]);
    }

    // Remove photos (DB rows + files) — never below a required section's min.
    if (isset($input['remove_image_ids']) && is_array($input['remove_image_ids'])) {
        $removeIds = array_filter(array_map('intval', $input['remove_image_ids']));
        if (!empty($removeIds)) {
            $rows = [];
            $ph = [];
            $params = [':pid' => $propertyId];
            foreach ($removeIds as $i => $rid) {
                $key = ':rid' . $i;
                $ph[] = $key;
                $params[$key] = (int) $rid;
            }
            $ph = implode(',', $ph);
            $imgStmt = $db->prepare("
                SELECT id, image_path, category, is_cover
                FROM property_images
                WHERE property_id = :pid AND id IN ($ph)
            ");
            $imgStmt->execute($params);
            while ($row = $imgStmt->fetch()) {
                $rows[(int) $row['id']] = $row;
            }

            $hasMess = propertyHasMessAmenity($db, $propertyId);
            $counts = propertyImageCategoryCounts($db, $propertyId);
            foreach ($rows as $row) {
                $counts[normalizePropertyImageCategory($row['category'])]--;
            }
            $countCheck = validatePropertyImageCategoryCounts($counts, $hasMess, true);
            if (!$countCheck['ok']) {
                sendValidationErrors($countCheck['errors']);
            }

            foreach ($removeIds as $rid) {
                $row = $rows[(int) $rid] ?? null;
                if (!$row) {
                    continue;
                }
                deleteFile('/api/uploads/properties/' . $row['image_path']);
                $db->prepare("DELETE FROM property_images WHERE id = :iid")
                   ->execute([':iid' => (int) $rid]);

                    if ((int) $row['is_cover'] === 1) {
                    $promote = $db->prepare("SELECT id FROM property_images WHERE property_id = :pid ORDER BY (category = 'building') DESC, display_order ASC LIMIT 1");
                    $promote->execute([':pid' => $propertyId]);
                    $next = $promote->fetch();
                    if ($next) {
                        $db->prepare("UPDATE property_images SET is_cover = TRUE WHERE id = :iid")
                           ->execute([':iid' => $next['id']]);
                    }
                }
            }
        }
    }

    // Add new photos (multipart: images[] + categories[] + cover_index)
    if (isset($_FILES['images']) && is_array($_FILES['images']) && is_array($_FILES['images']['name'])) {
        $newFiles = collectPropertyImageFiles(propertyImageCategoriesInput());

        $existingTotal = (int) $db->query("SELECT COUNT(*) FROM property_images WHERE property_id = $propertyId")->fetchColumn();
        if ($existingTotal + count($newFiles) > PROPERTY_IMAGE_MAX_TOTAL) {
            sendValidationErrors(['images' => 'Maximum ' . PROPERTY_IMAGE_MAX_TOTAL . ' photos per property']);
        }

        $counts = propertyImageCategoryCounts($db, $propertyId);
        foreach ($newFiles as $entry) {
            $counts[$entry['category']]++;
        }
        $hasMess = propertyHasMessAmenity($db, $propertyId);
        // Adding only validates per-category max (min is enforced at publish).
        $countCheck = validatePropertyImageCategoryCounts($counts, $hasMess, false);
        if (!$countCheck['ok']) {
            sendValidationErrors($countCheck['errors']);
        }

        $coverIndex = isset($_POST['cover_index']) ? (int) $_POST['cover_index'] : -1;
        $startOrder = (int) $db->query("SELECT COALESCE(MAX(display_order), -1) + 1 FROM property_images WHERE property_id = $propertyId")->fetchColumn();

        $insertedIds = [];
        $order = $startOrder;
        foreach ($newFiles as $entry) {
            $file = $entry['file'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                continue;
            }
            $check = validatePropertyImage($file);
            if (!$check['valid']) {
                sendValidationErrors(['images_' . $entry['index'] => $check['error']]);
            }
            $result = handleFileUpload($file, 'properties');
            if (!$result['success']) {
                sendValidationErrors(['images_' . $entry['index'] => $result['error']]);
            }

            $imgStmt = $db->prepare("
                INSERT INTO property_images (property_id, image_path, category, is_cover, display_order)
                VALUES (:pid, :path, :category, FALSE, :order)
            ");
            $imgStmt->execute([
                ':pid'      => $propertyId,
                ':path'     => $result['filename'],
                ':category' => $entry['category'],
                ':order'    => $order,
            ]);
            $insertedIds[] = (int) $db->lastInsertId();
            $order++;
        }

        // Ensure at least one cover exists (prefer Building Front View).
        $coverId = null;
        if ($coverIndex >= 0 && isset($insertedIds[$coverIndex])) {
            $coverId = $insertedIds[$coverIndex];
        } else {
            $hasCover = (int) $db->query("SELECT COUNT(*) FROM property_images WHERE property_id = $propertyId AND is_cover = TRUE")->fetchColumn();
            if ($hasCover === 0) {
                $first = $db->query("SELECT id FROM property_images WHERE property_id = $propertyId ORDER BY (category = 'building') DESC, display_order ASC LIMIT 1")->fetch();
                if ($first) {
                    $coverId = (int) $first['id'];
                }
            }
        }
        if ($coverId !== null) {
            $db->prepare("UPDATE property_images SET is_cover = TRUE WHERE id = :iid")
               ->execute([':iid' => $coverId]);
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

<?php
/**
 * StayRent API - Manage Property Images
 *
 * Serves the path-style routes:
 *   POST   /api/properties/{id}/images           -> add photos (multipart: images[] + labels[] + cover_index)
 *   DELETE /api/properties/{id}/images/{imageId} -> remove a photo
 *   PUT    /api/properties/{id}/images           -> set cover (JSON: {"image_id": N})
 *
 * Headers: Authorization: Bearer {token}
 * Role: owner (must own the property)
 */

require_once __DIR__ . '/../bootstrap.php';

$user = Auth::requireRole('owner');

$propertyId = (int) ($_GET['id'] ?? 0);
if ($propertyId <= 0) {
    sendValidationErrors(['id' => 'Property ID is required']);
}

try {
    $db = db();

    $check = $db->prepare("SELECT id, owner_id, status FROM properties WHERE id = :id LIMIT 1");
    $check->execute([':id' => $propertyId]);
    $property = $check->fetch();

    if (!$property) {
        sendNotFound('Property not found');
    }
    if ((int) $property['owner_id'] !== (int) $user['id']) {
        sendForbidden('You can only manage your own properties');
    }

    $method = $_SERVER['REQUEST_METHOD'];

    // ─── ADD PHOTOS ─────────────────────────────────────────
    if ($method === 'POST') {
        $newFiles = [];
        if (isset($_FILES['images']) && is_array($_FILES['images']) && is_array($_FILES['images']['name'])) {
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
        }

        if (count($newFiles) === 0) {
            sendValidationErrors(['images' => 'No photos provided']);
        }

        $existingTotal = $db->prepare("SELECT COUNT(*) FROM property_images WHERE property_id = :pid");
        $existingTotal->execute([':pid' => $propertyId]);
        $current = (int) $existingTotal->fetchColumn();

        if ($current + count($newFiles) > PROPERTY_IMAGE_MAX_COUNT) {
            sendValidationErrors(['images' => 'Maximum ' . PROPERTY_IMAGE_MAX_COUNT . ' photos per property']);
        }

        foreach ($newFiles as $i => $file) {
            $checkImg = validatePropertyImage($file);
            if (!$checkImg['valid']) {
                sendValidationErrors(['images_' . $i => $checkImg['error']]);
            }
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

        $uploaded = [];
        foreach ($newFiles as $i => $file) {
            $result = handleFileUpload($file, 'properties');
            if (!$result['success']) {
                sendServerError($result['error']);
            }

            $label = normalizePropertyImageLabel($labelInput[$i] ?? null);
            $isPrimary = ($i === $coverIndex) ? 1 : 0;
            $thisOrder = $order++;

            $imgStmt = $db->prepare("
                INSERT INTO property_images (property_id, image_path, label, is_primary, display_order)
                VALUES (:pid, :path, :label, :primary, :order)
            ");
            $imgStmt->execute([
                ':pid'     => $propertyId,
                ':path'    => $result['filename'],
                ':label'   => $label,
                ':primary' => $isPrimary,
                ':order'   => $thisOrder,
            ]);

            $uploaded[] = [
                'id'            => (int) $db->lastInsertId(),
                'url'           => propertyImageUrl($result['filename']),
                'label'         => $label,
                'is_primary'    => (bool) $isPrimary,
                'display_order' => $thisOrder,
            ];
        }

        $hasPrimary = $db->prepare("SELECT COUNT(*) FROM property_images WHERE property_id = :pid AND is_primary = 1");
        $hasPrimary->execute([':pid' => $propertyId]);
        if ($hasPrimary->fetchColumn() === 0) {
            $first = $db->prepare("SELECT id FROM property_images WHERE property_id = :pid ORDER BY display_order ASC LIMIT 1");
            $first->execute([':pid' => $propertyId]);
            $firstRow = $first->fetch();
            if ($firstRow) {
                $db->prepare("UPDATE property_images SET is_primary = 1 WHERE id = :iid")
                   ->execute([':iid' => $firstRow['id']]);
                foreach ($uploaded as $idx => $img) {
                    if ($img['id'] === (int) $firstRow['id']) {
                        $uploaded[$idx]['is_primary'] = true;
                    }
                }
            }
        }

        sendCreated(['images' => $uploaded], 'Photos uploaded');
    }

    // ─── REMOVE PHOTO(S) ────────────────────────────────────
    if ($method === 'DELETE') {
        $removeIds = [];
        $imageId = (int) ($_GET['imageId'] ?? 0);
        if ($imageId > 0) {
            $removeIds[] = $imageId;
        } else {
            $body = getJsonInput();
            $removeIds = array_filter(array_map('intval', $body['image_ids'] ?? $body['image_id'] ?? []));
        }

        if (empty($removeIds)) {
            sendValidationErrors(['image_ids' => 'Image ID is required']);
        }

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

        sendSuccess([], 'Photo(s) removed');
    }

    // ─── SET COVER ──────────────────────────────────────────
    if ($method === 'PUT') {
        $body = getJsonInput();
        $coverId = (int) ($body['image_id'] ?? 0);
        if ($coverId <= 0) {
            sendValidationErrors(['image_id' => 'Image ID is required']);
        }

        $own = $db->prepare("SELECT id FROM property_images WHERE id = :iid AND property_id = :pid");
        $own->execute([':iid' => $coverId, ':pid' => $propertyId]);
        if (!$own->fetch()) {
            sendValidationErrors(['image_id' => 'Photo does not belong to this property']);
        }

        $db->prepare("UPDATE property_images SET is_primary = 0 WHERE property_id = :pid")
           ->execute([':pid' => $propertyId]);
        $db->prepare("UPDATE property_images SET is_primary = 1 WHERE id = :iid")
           ->execute([':iid' => $coverId]);

        sendSuccess(['cover_image_id' => $coverId], 'Cover photo updated');
    }

    sendError('Method not allowed', 405);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to manage photos.');
    }
}

<?php
/**
 * StayRent API - Manage Property Images
 *
 * Serves the path-style routes:
 *   POST   /api/properties/{id}/images           -> add photos (multipart: images[] + categories[] + cover_index)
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

    $hasMess = propertyHasMessAmenity($db, $propertyId);
    $method  = $_SERVER['REQUEST_METHOD'];

    // ─── ADD PHOTOS ─────────────────────────────────────────
    if ($method === 'POST') {
        $newFiles = collectPropertyImageFiles(propertyImageCategoriesInput());

        if (count($newFiles) === 0) {
            sendValidationErrors(['images' => 'No photos provided']);
        }

        $existingTotal = (int) $db->query("SELECT COUNT(*) FROM property_images WHERE property_id = $propertyId")->fetchColumn();
        if ($existingTotal + count($newFiles) > PROPERTY_IMAGE_MAX_TOTAL) {
            sendValidationErrors(['images' => 'Maximum ' . PROPERTY_IMAGE_MAX_TOTAL . ' photos per property']);
        }

        foreach ($newFiles as $entry) {
            $checkImg = validatePropertyImage($entry['file']);
            if (!$checkImg['valid']) {
                sendValidationErrors(['images_' . $entry['index'] => $checkImg['error']]);
            }
        }

        $counts = propertyImageCategoryCounts($db, $propertyId);
        foreach ($newFiles as $entry) {
            $counts[$entry['category']]++;
        }
        // Adding only validates per-category max (min is enforced at publish).
        $countCheck = validatePropertyImageCategoryCounts($counts, $hasMess, false);
        if (!$countCheck['ok']) {
            sendValidationErrors($countCheck['errors']);
        }

        $coverIndex = isset($_POST['cover_index']) ? (int) $_POST['cover_index'] : -1;
        $startOrder = (int) $db->query("SELECT COALESCE(MAX(display_order), -1) + 1 FROM property_images WHERE property_id = $propertyId")->fetchColumn();

        $uploaded   = [];
        $insertedIds = [];
        $order      = $startOrder;
        foreach ($newFiles as $entry) {
            $result = handleFileUpload($entry['file'], 'properties');
            if (!$result['success']) {
                sendServerError($result['error']);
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
            $uploaded[] = [
                'id'            => (int) $db->lastInsertId(),
                'url'           => propertyImageUrl($result['filename']),
                'category'      => $entry['category'],
                'is_cover'      => false,
                'display_order' => $order,
            ];
            $order++;
        }

        // Honor cover_index for the new batch, then guarantee one cover exists.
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
            foreach ($uploaded as $idx => $img) {
                if ($img['id'] === $coverId) {
                    $uploaded[$idx]['is_cover'] = true;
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

        // Fetch rows first so we can enforce required-section minimums.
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

        $db->prepare("UPDATE property_images SET is_cover = FALSE WHERE property_id = :pid")
           ->execute([':pid' => $propertyId]);
        $db->prepare("UPDATE property_images SET is_cover = TRUE WHERE id = :iid")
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

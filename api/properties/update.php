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
        sendValidationErrors(['body' => 'No valid fields to update']);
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

    sendSuccess(['id' => $propertyId], 'Property updated successfully');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to update property.');
    }
}

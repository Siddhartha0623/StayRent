<?php
/**
 * StayRent API - Delete Property
 *
 * POST /api/properties/delete.php?id=1
 *
 * Headers: Authorization: Bearer {token}
 * Role: owner (must own the property)
 * Soft delete: sets status to 'inactive'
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
    $check = $db->prepare("SELECT id, owner_id FROM properties WHERE id = :id AND status != 'inactive' LIMIT 1");
    $check->execute([':id' => $propertyId]);
    $property = $check->fetch();

    if (!$property) {
        sendNotFound('Property not found or already deleted');
    }
    if ((int) $property['owner_id'] !== (int) $user['id']) {
        sendForbidden('You can only delete your own properties');
    }

    // Check for active bookings
    $bookCheck = $db->prepare("
        SELECT id FROM bookings
        WHERE property_id = :pid AND status IN ('pending', 'confirmed')
        LIMIT 1
    ");
    $bookCheck->execute([':pid' => $propertyId]);
    if ($bookCheck->fetch()) {
        sendError('Cannot delete property with active bookings. Cancel them first.', 409);
    }

    // Soft delete
    $stmt = $db->prepare("
        UPDATE properties SET status = 'inactive', is_available = FALSE, updated_at = :now
        WHERE id = :id
    ");
    $stmt->execute([':id' => $propertyId, ':now' => date('Y-m-d H:i:s')]);

    sendSuccess(null, 'Property deleted successfully');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to delete property.');
    }
}

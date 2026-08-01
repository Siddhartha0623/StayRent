<?php
/**
 * StayRent API - Check Favorite Status
 *
 * GET /api/favorites/check.php?property_id=1
 *
 * Auth: Student only
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('student');

$propertyId = (int) ($_GET['property_id'] ?? 0);
if ($propertyId <= 0) {
    sendValidationErrors(['property_id' => 'Property ID is required']);
}

try {
    $db = db();

    $stmt = $db->prepare("SELECT id FROM favorites WHERE user_id = :uid AND property_id = :pid");
    $stmt->execute([':uid' => $user['id'], ':pid' => $propertyId]);
    $exists = $stmt->fetch() !== false;

    sendSuccess(['favorited' => $exists]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to check favorite status.');
    }
}

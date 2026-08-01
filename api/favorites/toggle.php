<?php
/**
 * StayRent API - Toggle Favorite
 *
 * POST /api/favorites/toggle.php
 *
 * Body: { "property_id": 1 }
 *
 * Auth: Student only
 * Toggles: adds if not favorited, removes if already favorited
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('student');

$input = getJsonInput();
if ($input === null || empty($input['property_id'])) {
    sendValidationErrors(['property_id' => 'Property ID is required']);
}

try {
    $db = db();

    // Check property exists
    $stmt = $db->prepare("SELECT id FROM properties WHERE id = :pid AND status = 'active'");
    $stmt->execute([':pid' => $input['property_id']]);
    if (!$stmt->fetch()) {
        sendNotFound('Property not found');
    }

    // Check if already favorited
    $stmt = $db->prepare("SELECT id FROM favorites WHERE user_id = :uid AND property_id = :pid");
    $stmt->execute([':uid' => $user['id'], ':pid' => $input['property_id']]);
    $existing = $stmt->fetch();

    if ($existing) {
        // Remove
        $stmt = $db->prepare("DELETE FROM favorites WHERE id = :id");
        $stmt->execute([':id' => $existing['id']]);
        sendSuccess(['favorited' => false], 'Removed from favorites.');
    } else {
        // Add
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare("
            INSERT INTO favorites (user_id, property_id, created_at) VALUES (:uid, :pid, :now)
        ");
        $stmt->execute([':uid' => $user['id'], ':pid' => $input['property_id'], ':now' => $now]);
        sendSuccess(['favorited' => true], 'Added to favorites.');
    }

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to toggle favorite.');
    }
}

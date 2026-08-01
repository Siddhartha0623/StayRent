<?php
/**
 * StayRent API - Share Live Location
 *
 * POST /api/emergency/share-location.php
 *
 * Body: { "latitude": 12.97, "longitude": 77.59, "alert_id": 1 }
 *
 * Auth: Any authenticated user
 * Allows user to share their current location during an emergency
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$errors = [];
if (empty($input['latitude']) || empty($input['longitude'])) {
    $errors['location'] = 'Latitude and longitude are required';
}

if (!empty($errors)) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // If alert_id provided, update the existing alert
    if (!empty($input['alert_id'])) {
        $stmt = $db->prepare("
            UPDATE emergency_alerts
            SET latitude = :lat, longitude = :lng
            WHERE id = :aid AND user_id = :uid
        ");
        $stmt->execute([
            ':lat' => $input['latitude'],
            ':lng' => $input['longitude'],
            ':aid' => $input['alert_id'],
            ':uid' => $user['id'],
        ]);

        if ($stmt->rowCount() === 0) {
            sendNotFound('Alert not found or access denied');
        }

        sendSuccess([
            'alert_id'  => (int) $input['alert_id'],
            'latitude'  => (float) $input['latitude'],
            'longitude' => (float) $input['longitude'],
            'updated_at' => $now,
        ], 'Location updated.');
    } else {
        // Create a new location share (non-emergency)
        $stmt = $db->prepare("
            INSERT INTO emergency_alerts (user_id, latitude, longitude, alert_type, status, message, created_at)
            VALUES (:uid, :lat, :lng, 'other', 'sent', 'Location shared', :now)
        ");
        $stmt->execute([
            ':uid'  => $user['id'],
            ':lat'  => $input['latitude'],
            ':lng'  => $input['longitude'],
            ':now'  => $now,
        ]);

        sendCreated([
            'alert_id'  => (int) $db->lastInsertId(),
            'latitude'  => (float) $input['latitude'],
            'longitude' => (float) $input['longitude'],
        ], 'Location shared.');
    }

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to share location.');
    }
}

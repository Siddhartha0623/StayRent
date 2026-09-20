<?php
/**
 * StayRent API - Device FCM Token Management
 *
 * POST /api/devices/token.php   – register / update a device token
 * DELETE /api/devices/token.php – remove a device token (logout)
 *
 * Body (POST):
 *   { "token": "fcm_token_string", "platform": "android|ios|web", "app": "student|owner|service_provider" }
 *
 * Body (DELETE):
 *   { "token": "fcm_token_string" }
 *
 * Auth: Any authenticated user
 */

require_once __DIR__ . '/../bootstrap.php';

$user = Auth::authenticate();
$input = getJsonInput();
$db = db();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'DELETE') {
    // ─── Delete a token ──────────────────────────────────────
    // Accept token from JSON body or query string (Dio DELETE sends no body)
    $token = trim($input['token'] ?? ($_GET['token'] ?? ''));
    if ($token === '') {
        sendValidationErrors(['token' => 'Token is required']);
    }

    try {
        $stmt = $db->prepare("DELETE FROM device_tokens WHERE token = :token AND user_id = :uid");
        $stmt->execute([':token' => $token, ':uid' => (int) $user['id']]);

        sendSuccess(['deleted' => true]);
    } catch (PDOException $e) {
        if (APP_DEBUG) {
            sendServerError('Database error: ' . $e->getMessage());
        } else {
            sendServerError('Failed to delete device token.');
        }
    }

} elseif ($method === 'POST') {
    // ─── Register / update a token ──────────────────────────
    $token    = trim($input['token'] ?? '');
    $platform = strtolower(trim($input['platform'] ?? ''));
    $app      = strtolower(trim($input['app'] ?? ''));

    $errors = array_filter([
        'token'    => $token === '' ? 'FCM token is required' : null,
        'platform' => !in_array($platform, ['android', 'ios', 'web'], true) ? 'Platform must be android, ios, or web' : null,
        'app'      => !in_array($app, ['student', 'owner', 'service_provider'], true) ? 'App must be student, owner, or service_provider' : null,
    ]);

    if (!empty($errors)) {
        sendValidationErrors($errors);
    }

    try {
        $now = date('Y-m-d H:i:s');

        // Upsert: if token already exists, update user_id / platform / app.
        // If user already has a token for this platform, replace it.
        $db->beginTransaction();

        // Check if this token already belongs to someone else
        $existing = $db->prepare("SELECT id, user_id FROM device_tokens WHERE token = :token");
        $existing->execute([':token' => $token]);
        $existingRow = $existing->fetch();

        if ($existingRow) {
            // Token exists — reassign to current user if needed and update metadata
            $stmt = $db->prepare("
                UPDATE device_tokens
                SET user_id = :uid, platform = :platform, app = :app, updated_at = :now
                WHERE token = :token
            ");
            $stmt->execute([
                ':uid'      => (int) $user['id'],
                ':platform' => $platform,
                ':app'      => $app,
                ':now'      => $now,
                ':token'    => $token,
            ]);
        } else {
            // Remove any previous token from this user for same platform+app
            $del = $db->prepare("DELETE FROM device_tokens WHERE user_id = :uid AND platform = :platform AND app = :app");
            $del->execute([
                ':uid'      => (int) $user['id'],
                ':platform' => $platform,
                ':app'      => $app,
            ]);

            // Insert new token
            $stmt = $db->prepare("
                INSERT INTO device_tokens (user_id, token, platform, app, created_at, updated_at)
                VALUES (:uid, :token, :platform, :app, :now, :now)
            ");
            $stmt->execute([
                ':uid'      => (int) $user['id'],
                ':token'    => $token,
                ':platform' => $platform,
                ':app'      => $app,
                ':now'      => $now,
            ]);
        }

        $db->commit();

        sendSuccess([
            'token_id' => (int) ($existingRow['id'] ?? $db->lastInsertId()),
            'platform' => $platform,
            'app'      => $app,
        ], 'Device token registered');

    } catch (PDOException $e) {
        $db->rollBack();
        if (APP_DEBUG) {
            sendServerError('Database error: ' . $e->getMessage());
        } else {
            sendServerError('Failed to register device token.');
        }
    }

} else {
    sendError('Method not allowed', 405);
}

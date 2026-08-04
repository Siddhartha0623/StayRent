<?php
/**
 * StayRent Service Provider Portal - Profile Photo Upload API
 *
 * POST /services/api/profile/upload.php  (multipart: photo)
 */

require_once __DIR__ . '/../../includes/init.php';
require_once dirname(__DIR__, 3) . '/api/config/app.php';
require_once dirname(__DIR__, 3) . '/api/helpers/upload.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$user = svc_user();

if (!hasValidUpload('photo')) {
    sendError('Please choose an image to upload.', 422);
}

$result = handleFileUpload($_FILES['photo'], 'profiles');
if (!$result['success']) {
    sendError($result['error'], 422);
}

try {
    db()->prepare("UPDATE users SET profile_photo = :path WHERE id = :uid")
        ->execute([':path' => $result['path'], ':uid' => $user['id']]);

    sendSuccess([
        'url' => $result['path'],
    ], 'Profile photo updated.');
} catch (PDOException $e) {
    sendError('Failed to save profile photo.', 500);
}

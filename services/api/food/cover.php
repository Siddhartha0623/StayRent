<?php
/**
 * StayRent Service Provider Portal - Food Cover Photo Upload
 *
 * POST /services/api/food/cover.php  (multipart: photo)
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/food.php';
require_once dirname(__DIR__, 3) . '/api/config/app.php';
require_once dirname(__DIR__, 3) . '/api/helpers/upload.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

svc_json_auth();

if (!svc_is_food_provider()) {
    sendError('The Food module is available for Home Cook and Home Kitchen providers only.', 403);
}

if (!hasValidUpload('photo')) {
    sendError('Please choose an image to upload.', 422);
}

$result = handleFileUpload($_FILES['photo'], FOOD_UPLOAD_DIR);
if (!$result['success']) {
    sendError($result['error'], 422);
}

try {
    $settings = svc_food_settings();
    $oldCover = $settings['cover_photo'] ?? null;

    svc_food_save_settings(['cover_photo' => $result['path']]);

    // Clean up the replaced cover
    if ($oldCover && $oldCover !== $result['path']) {
        deleteFile($oldCover);
    }

    sendSuccess([
        'url' => $result['path'],
    ], 'Cover photo updated.');
} catch (PDOException $e) {
    sendError('Failed to save cover photo.', 500);
}

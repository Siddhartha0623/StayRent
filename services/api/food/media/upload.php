<?php
/**
 * StayRent Service Provider Portal - Food Media Upload
 *
 * POST /services/api/food/media/upload.php  (multipart)
 *   - media_type: menu_pdf | menu_image | food_photo
 *   - file: the upload
 *   - caption: optional
 *
 * Images use the shared handleFileUpload rules; menu PDFs get their own
 * application/pdf validation and are stored in the same 'food' folder.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/food.php';
require_once dirname(__DIR__, 4) . '/api/config/app.php';
require_once dirname(__DIR__, 4) . '/api/helpers/upload.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$pid = svc_provider_id();

if (!svc_is_food_provider()) {
    sendError('The Food module is available for Home Cook and Home Kitchen providers only.', 403);
}

$mediaType = (string) ($_POST['media_type'] ?? '');
$caption   = trim((string) ($_POST['caption'] ?? ''));

if (!in_array($mediaType, ['menu_pdf', 'menu_image', 'food_photo'], true)) {
    sendValidationErrors(['media_type' => 'Invalid media type']);
}
if (!hasValidUpload('file')) {
    sendError('Please choose a file to upload.', 422);
}

// Upload-time caps enforce the publish rule at the source: at most 1 menu
// card image and 3 food photos per provider.
$counts = food_media_counts(db(), $pid);
if ($mediaType === 'menu_image' && $counts['menu_image'] >= FOOD_MAX_MENU_IMAGES) {
    sendError('Only ' . FOOD_MAX_MENU_IMAGES . ' menu card image is allowed. Delete the existing menu card image to replace it.', 422);
}
if ($mediaType === 'food_photo' && $counts['food_photo'] >= FOOD_MAX_FOOD_PHOTOS) {
    sendError('Only ' . FOOD_MAX_FOOD_PHOTOS . ' food photos are allowed. Delete one before uploading another.', 422);
}

$file = $_FILES['file'];
if ($file['size'] > MAX_UPLOAD_SIZE) {
    sendError('File must be under 5MB.', 422);
}

if ($mediaType === 'menu_pdf') {
    $mimeType = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);
    }
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if ($mimeType !== 'application/pdf' || $ext !== 'pdf') {
        sendError('Menu PDF must be a valid .pdf file.', 422);
    }
    $result = uploadFoodPdf($file);
    if (!$result['success']) {
        sendError($result['error'], 422);
    }
} else {
    $result = handleFileUpload($file, FOOD_UPLOAD_DIR);
    if (!$result['success']) {
        sendError($result['error'], 422);
    }
}

try {
    db()->prepare("INSERT INTO food_media (provider_id, media_type, file_path, caption) VALUES (:pid, :type, :path, :cap)")
        ->execute([
            ':pid'  => $pid,
            ':type' => $mediaType,
            ':path' => $result['path'],
            ':cap'  => $caption !== '' ? $caption : null,
        ]);

    sendCreated([
        'id'         => (int) db()->lastInsertId(),
        'media_type' => $mediaType,
        'file_path'  => $result['path'],
        'caption'    => $caption !== '' ? $caption : null,
    ], 'Media uploaded.');
} catch (PDOException $e) {
    sendError('Failed to save media.', 500);
}

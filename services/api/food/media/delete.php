<?php
/**
 * StayRent Service Provider Portal - Delete Food Media
 *
 * POST /services/api/food/media/delete.php  Body: { "id": 3 }
 * Removes the row and unlinks the stored file.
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

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    $raw = $_POST;
}

$mediaId = (int) ($raw['id'] ?? 0);
if ($mediaId <= 0) {
    sendValidationErrors(['id' => 'Media id is required']);
}

$stmt = db()->prepare("SELECT file_path FROM food_media WHERE id = :id AND provider_id = :pid");
$stmt->execute([':id' => $mediaId, ':pid' => $pid]);
$row = $stmt->fetch();
if (!$row) {
    sendNotFound('Media not found');
}

db()->prepare("DELETE FROM food_media WHERE id = :id AND provider_id = :pid")
    ->execute([':id' => $mediaId, ':pid' => $pid]);

if ($row['file_path']) {
    deleteFile($row['file_path']);
}

sendSuccess(['id' => $mediaId], 'Media deleted.');

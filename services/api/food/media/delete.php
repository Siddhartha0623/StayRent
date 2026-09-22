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

// Deleting media never touches existing subscriptions, but if the remaining
// set no longer meets the publish rule (1 menu card + 3 food photos) the
// provider's live plans are non-destructively moved back to draft. They can
// publish again once the full media set is restored.
$counts = food_media_counts(db(), $pid);
$autoDrafted = null;
if (!food_media_complete($counts)) {
    $draft = db()->prepare("UPDATE meal_plans SET is_active = FALSE, updated_at = NOW()
        WHERE provider_id = :pid AND is_active = TRUE");
    $draft->execute([':pid' => $pid]);
    if ($draft->rowCount() > 0) {
        $autoDrafted = (int) $draft->rowCount();
    }
}

$payload = ['id' => $mediaId];
$message = 'Media deleted.';
if ($autoDrafted !== null) {
    $payload['auto_drafted'] = true;
    $payload['auto_drafted_plans'] = $autoDrafted;
    $message .= ' Your meal plans were moved to draft because the publish requirement '
        . '(1 menu card image + 3 food photos) is no longer met. Active subscriptions are unaffected.';
}
sendSuccess($payload, $message);

<?php
/**
 * StayRent Service Provider Portal - Accept Job API
 *
 * POST /services/api/jobs/accept.php  { request_id }
 * Assigns an open marketplace request to this provider.
 */

require_once __DIR__ . '/../../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$user = svc_user();
$prov = svc_provider();
$pid  = (int) $prov['id'];

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    $raw = $_POST;
}
$requestId = (int) ($raw['request_id'] ?? 0);

if ($requestId <= 0) {
    sendError('Request ID is required', 422);
}

try {
    $db = db();

    $stmt = $db->prepare("
        SELECT sr.* FROM service_requests sr
        WHERE sr.id = :id
          AND sr.status = 'pending'
          AND sr.provider_id IS NULL
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([':id' => $requestId]);
    $req = $stmt->fetch();

    if (!$req) {
        sendError('This request is no longer available.', 409);
    }

    if ((int) $req['category_id'] !== (int) $prov['category_id']) {
        sendError('This request is outside your service category.', 422);
    }

    // Double-check the provider hasn't already declined it
    $decl = $db->prepare("SELECT 1 FROM service_request_declines WHERE service_request_id = :rid AND provider_id = :pid");
    $decl->execute([':rid' => $requestId, ':pid' => $pid]);
    if ($decl->fetch()) {
        sendError('You have already declined this request.', 422);
    }

    $upd = $db->prepare("UPDATE service_requests SET provider_id = :pid, status = 'accepted', updated_at = NOW() WHERE id = :rid");
    $upd->execute([':pid' => $pid, ':rid' => $requestId]);

    svc_notify((int) $req['student_id'], 'Service request accepted',
        ucfirst($prov['business_name'] ?: ($user['full_name'] ?? 'Your provider')) . ' accepted your request "' . $req['title'] . '".',
        'booking', ['request_id' => $requestId]);

    sendSuccess(['request_id' => $requestId], 'Request accepted.');

} catch (PDOException $e) {
    sendError('Failed to accept request.', 500);
}

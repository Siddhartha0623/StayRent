<?php
/**
 * StayRent Service Provider Portal - Reject Job API
 *
 * POST /services/api/jobs/reject.php  { request_id }
 * Declines an open request; it stays open for other providers.
 */

require_once __DIR__ . '/../../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$pid = svc_provider_id();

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

    $chk = $db->prepare("SELECT id FROM service_requests WHERE id = :rid AND status = 'pending' AND provider_id IS NULL");
    $chk->execute([':rid' => $requestId]);
    if (!$chk->fetch()) {
        sendError('This request is no longer available.', 409);
    }

    $ins = $db->prepare("
        INSERT INTO service_request_declines (service_request_id, provider_id, created_at)
        VALUES (:rid, :pid, NOW())
        ON CONFLICT (service_request_id, provider_id) DO NOTHING
    ");
    $ins->execute([':rid' => $requestId, ':pid' => $pid]);

    sendSuccess(['request_id' => $requestId], 'Request declined.');

} catch (PDOException $e) {
    sendError('Failed to decline request.', 500);
}

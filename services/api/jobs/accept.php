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
    $db->beginTransaction();

    $stmt = $db->prepare("
        SELECT sr.* FROM service_requests sr
        WHERE sr.id = :id
          AND sr.status = 'pending'
          AND (sr.provider_id IS NULL OR sr.provider_id = :pid)
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([':id' => $requestId, ':pid' => $pid]);
    $req = $stmt->fetch();

    if (!$req) {
        sendError('This request is no longer available.', 409);
    }

    if ($req['provider_id'] === null && !provider_services_matches($db, $pid, (int) $req['category_id'])) {
        sendError('This request is outside your service categories.', 422);
    }

    // Double-check the provider hasn't already declined it
    $decl = $db->prepare("SELECT 1 FROM service_request_declines WHERE service_request_id = :rid AND provider_id = :pid");
    $decl->execute([':rid' => $requestId, ':pid' => $pid]);
    if ($decl->fetch()) {
        sendError('You have already declined this request.', 422);
    }

    // Fill in pricing if the request was booked without a quoted amount
    $serviceAmount = (float) $req['service_amount'];
    $commission    = (float) $req['platform_commission'];
    $payout        = (float) $req['provider_payout'];

    if ($serviceAmount <= 0) {
        $serviceAmount = (float) ($prov['base_price'] ?? 0);
        $rate = commission_rate_for_category($db, (int) $req['category_id']);
        $commission = round($serviceAmount * $rate / 100, 2);
        $payout = round($serviceAmount - $commission, 2);
    }

    $upd = $db->prepare("
        UPDATE service_requests
        SET provider_id = :pid, status = 'accepted',
            service_amount = :amount, platform_commission = :comm, provider_payout = :payout,
            updated_at = NOW()
        WHERE id = :rid
    ");
    $upd->execute([':pid' => $pid, ':rid' => $requestId, ':amount' => $serviceAmount, ':comm' => $commission, ':payout' => $payout]);

    if ($upd->rowCount() === 0) {
        $db->rollBack();
        sendError('This request was already accepted by another provider.', 409);
    }

    svc_notify((int) $req['student_id'], 'Service request accepted',
        ucfirst($prov['business_name'] ?: ($user['full_name'] ?? 'Your provider')) . ' accepted your request "' . $req['title'] . '".',
        'booking', ['request_id' => $requestId]);

    $db->commit();

    sendSuccess(['request_id' => $requestId], 'Request accepted.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    sendError('Failed to accept request.', 500);
}

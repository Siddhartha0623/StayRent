<?php
/**
 * StayRent API - Accept Service Request
 *
 * POST /api/service-requests/accept.php
 *
 * Body: { "id": 1, "service_amount": 500 }
 *
 * Auth: service_provider only (must match category or be unassigned)
 * Status: pending -> accepted
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('service_provider');

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

if (empty($input['id'])) {
    sendValidationErrors(['id' => 'Service request ID is required']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // Get provider profile
    $provStmt = $db->prepare("SELECT id, category_id, is_available, is_suspended FROM service_providers WHERE user_id = :uid");
    $provStmt->execute([':uid' => $user['id']]);
    $prov = $provStmt->fetch();
    if (!$prov) {
        sendError('Provider profile not found');
    }
    if (!$prov['is_available']) {
        sendForbidden('Your availability is turned off. Enable it to accept requests.');
    }
    if ($prov['is_suspended']) {
        sendForbidden('Your account is suspended. Contact admin.');
    }

    // Get request
    $stmt = $db->prepare("SELECT * FROM service_requests WHERE id = :id");
    $stmt->execute([':id' => $input['id']]);
    $req = $stmt->fetch();

    if (!$req) {
        sendNotFound('Service request not found');
    }
    if ($req['status'] !== 'pending') {
        sendError('Only pending requests can be accepted');
    }
    // Must be unassigned or in provider's category
    if ($req['provider_id'] !== null && $req['provider_id'] != $prov['id']) {
        sendForbidden('This request is assigned to another provider');
    }
    if ($req['provider_id'] === null && $req['category_id'] != $prov['category_id']) {
        sendForbidden('This request is not in your service category');
    }

    // Calculate commission
    $catStmt = $db->prepare("SELECT commission_rate FROM service_categories WHERE id = :cid");
    $catStmt->execute([':cid' => $req['category_id']]);
    $cat = $catStmt->fetch();
    $serviceAmount = (float) ($input['service_amount'] ?? 0);
    $commission = $serviceAmount * ((float) $cat['commission_rate'] / 100);
    $payout = $serviceAmount - $commission;

    // Update
    $updStmt = $db->prepare("
        UPDATE service_requests
        SET provider_id = :pid, status = 'accepted',
            service_amount = :amount, platform_commission = :comm, provider_payout = :payout,
            updated_at = :now
        WHERE id = :id
    ");
    $updStmt->execute([
        ':pid'     => $prov['id'],
        ':amount'  => $serviceAmount,
        ':comm'    => $commission,
        ':payout'  => $payout,
        ':now'     => $now,
        ':id'      => $input['id'],
    ]);

    // Notify student
    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'service_request', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $req['student_id'],
        ':title'   => 'Service Request Accepted',
        ':message' => "Your service request '{$req['title']}' has been accepted. Amount: ₹{$serviceAmount}",
        ':data'    => json_encode(['service_request_id' => (int) $input['id']]),
        ':now'     => $now,
    ]);

    sendSuccess([
        'id'                => (int) $input['id'],
        'status'            => 'accepted',
        'service_amount'    => $serviceAmount,
        'platform_commission' => $commission,
        'provider_payout'   => $payout,
    ], 'Service request accepted.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to accept service request.');
    }
}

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

    // Validate service amount — must be a positive finite number with a floor.
    $serviceAmount = (float) ($input['service_amount'] ?? 0);
    if ($serviceAmount <= 0 || $serviceAmount > 1000000 || !is_finite($serviceAmount)) {
        sendValidationErrors(['service_amount' => 'Service amount must be between 1 and 1,000,000']);
    }

    $db->beginTransaction();

    // Get provider profile
    $provStmt = $db->prepare("SELECT id, category_id, is_available, is_suspended FROM service_providers WHERE user_id = :uid");
    $provStmt->execute([':uid' => $user['id']]);
    $prov = $provStmt->fetch();
    if (!$prov) {
        $db->rollBack();
        sendError('Provider profile not found');
    }
    if (!$prov['is_available']) {
        $db->rollBack();
        sendForbidden('Your availability is turned off. Enable it to accept requests.');
    }
    if ($prov['is_suspended']) {
        $db->rollBack();
        sendForbidden('Your account is suspended. Contact admin.');
    }

    // Lock the request row to prevent two providers accepting simultaneously.
    $stmt = $db->prepare("SELECT * FROM service_requests WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $input['id']]);
    $req = $stmt->fetch();

    if (!$req) {
        $db->rollBack();
        sendNotFound('Service request not found');
    }
    if ($req['status'] !== 'pending') {
        $db->rollBack();
        sendError('Only pending requests can be accepted');
    }
    // Must be unassigned or in provider's category
    if ($req['provider_id'] !== null && $req['provider_id'] != $prov['id']) {
        $db->rollBack();
        sendForbidden('This request is assigned to another provider');
    }
    if ($req['provider_id'] === null && !provider_services_matches($db, (int) $prov['id'], (int) $req['category_id'])) {
        $db->rollBack();
        sendForbidden('This request is not in one of your service categories');
    }

    // Calculate commission from the server-validated amount
    $rate = commission_rate_for_category($db, (int) $req['category_id']);
    $commission = round($serviceAmount * $rate / 100, 2);
    $payout = round($serviceAmount - $commission, 2);

    // Update — status guard ensures only pending requests are accepted
    $updStmt = $db->prepare("
        UPDATE service_requests
        SET provider_id = :pid, status = 'accepted',
            service_amount = :amount, platform_commission = :comm, provider_payout = :payout,
            updated_at = :now
        WHERE id = :id AND status = 'pending'
    ");
    $updStmt->execute([
        ':pid'     => $prov['id'],
        ':amount'  => $serviceAmount,
        ':comm'    => $commission,
        ':payout'  => $payout,
        ':now'     => $now,
        ':id'      => $input['id'],
    ]);

    if ($updStmt->rowCount() === 0) {
        $db->rollBack();
        sendError('This request was already accepted by another provider.');
    }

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

    notification_push(
        $db,
        (int) $req['student_id'],
        'Service Request Accepted',
        "Your service request '{$req['title']}' has been accepted. Amount: ₹{$serviceAmount}",
        'service_request',
        ['service_request_id' => (int) $input['id']],
    );

    $db->commit();

    sendSuccess([
        'id'                => (int) $input['id'],
        'status'            => 'accepted',
        'service_amount'    => $serviceAmount,
        'platform_commission' => $commission,
        'provider_payout'   => $payout,
    ], 'Service request accepted.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to accept service request.');
    }
}

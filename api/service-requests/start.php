<?php
/**
 * StayRent API - Start Service Request (On The Way)
 *
 * POST /api/service-requests/start.php
 *
 * Body: { "id": 1 }
 *
 * Auth: service_provider only (must be the assigned provider)
 * Status: accepted -> in_progress
 * Notifies the customer that the provider is on the way.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('service_provider');

$input = getJsonInput();
if ($input === null || empty($input['id'])) {
    sendValidationErrors(['id' => 'Service request ID is required']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $provStmt = $db->prepare("SELECT id FROM service_providers WHERE user_id = :uid");
    $provStmt->execute([':uid' => $user['id']]);
    $prov = $provStmt->fetch();
    if (!$prov) {
        sendError('Provider profile not found');
    }

    $stmt = $db->prepare("SELECT * FROM service_requests WHERE id = :id");
    $stmt->execute([':id' => $input['id']]);
    $req = $stmt->fetch();

    if (!$req) {
        sendNotFound('Service request not found');
    }
    if ($req['provider_id'] != $prov['id']) {
        sendForbidden('Access denied');
    }
    if ($req['status'] !== 'accepted') {
        sendError('Only accepted requests can be started');
    }

    $stmt = $db->prepare("
        UPDATE service_requests
        SET status = 'in_progress', updated_at = :now
        WHERE id = :id
    ");
    $stmt->execute([':now' => $now, ':id' => $input['id']]);

    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'service_request', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $req['student_id'],
        ':title'   => 'Provider On The Way',
        ':message' => "Your service provider is on the way for '{$req['title']}'. Please be ready at the scheduled time.",
        ':data'    => json_encode(['service_request_id' => (int) $input['id']]),
        ':now'     => $now,
    ]);

    notification_push(
        $db,
        (int) $req['student_id'],
        'Provider On The Way',
        "Your service provider is on the way for '{$req['title']}'. Please be ready at the scheduled time.",
        'service_request',
        ['service_request_id' => (int) $input['id']],
    );

    sendSuccess(['id' => (int) $input['id'], 'status' => 'in_progress'], 'Service marked as in progress.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to start service request.');
    }
}

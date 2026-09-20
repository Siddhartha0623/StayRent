<?php
/**
 * StayRent API - Cancel Service Request
 *
 * POST /api/service-requests/cancel.php
 *
 * Body: { "id": 1, "reason": "No longer needed" }
 *
 * Auth: student, citizen or owner (own request)
 * Status: pending|accepted -> cancelled
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole(['student', 'citizen', 'owner']);

$input = getJsonInput();
if ($input === null || empty($input['id'])) {
    sendValidationErrors(['id' => 'Service request ID is required']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $stmt = $db->prepare("SELECT * FROM service_requests WHERE id = :id");
    $stmt->execute([':id' => $input['id']]);
    $req = $stmt->fetch();

    if (!$req) {
        sendNotFound('Service request not found');
    }
    if ($req['student_id'] != $user['id']) {
        sendForbidden('Access denied');
    }
    if (!in_array($req['status'], ['pending', 'accepted'])) {
        sendError('Only pending or accepted requests can be cancelled');
    }

    $stmt = $db->prepare("
        UPDATE service_requests
        SET status = 'cancelled', cancellation_reason = :reason, updated_at = :now
        WHERE id = :id
    ");
    $stmt->execute([':reason' => $input['reason'] ?? null, ':now' => $now, ':id' => $input['id']]);

    // Notify provider if assigned
    if ($req['provider_id']) {
        $provStmt = $db->prepare("SELECT user_id FROM service_providers WHERE id = :pid");
        $provStmt->execute([':pid' => $req['provider_id']]);
        $provUser = $provStmt->fetch();

        if ($provUser) {
            $notifStmt = $db->prepare("
                INSERT INTO notifications (user_id, title, message, type, data, created_at)
                VALUES (:uid, :title, :message, 'service_request', :data, :now)
            ");
            $notifStmt->execute([
                ':uid'     => $provUser['user_id'],
                ':title'   => 'Service Request Cancelled',
                ':message' => "Service request '{$req['title']}' has been cancelled by the customer.",
                ':data'    => json_encode(['service_request_id' => (int) $input['id']]),
                ':now'     => $now,
            ]);

            notification_push(
                $db,
                (int) $provUser['user_id'],
                'Service Request Cancelled',
                "Service request '{$req['title']}' has been cancelled by the customer.",
                'service_request',
                ['service_request_id' => (int) $input['id']],
            );
        }
    }

    sendSuccess(['id' => (int) $input['id'], 'status' => 'cancelled'], 'Service request cancelled.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to cancel service request.');
    }
}

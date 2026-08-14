<?php
/**
 * StayRent API - Complete Service Request
 *
 * POST /api/service-requests/complete.php
 *
 * Body: { "id": 1, "completion_notes": "Fan repaired" }
 *
 * Auth: service_provider only (must be assigned provider)
 * Status: accepted|in_progress -> completed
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
    if (!in_array($req['status'], ['accepted', 'in_progress'])) {
        sendError('Only accepted or in-progress requests can be completed');
    }

    $stmt = $db->prepare("
        UPDATE service_requests
        SET status = 'completed', completion_notes = :notes, completed_at = :completed_at, updated_at = :updated_at
        WHERE id = :id
    ");
    $stmt->execute([':notes' => $input['completion_notes'] ?? null, ':completed_at' => $now, ':updated_at' => $now, ':id' => $input['id']]);

    $payout = (float) $req['provider_payout'];

    // Commission record (idempotent per request)
    $commStmt = $db->prepare("
        INSERT INTO commissions (service_request_id, provider_id, service_amount, commission_rate, commission_amount, status, created_at, updated_at)
        VALUES (:sr_id, :prov_id, :amount, :rate, :comm_amount, 'deducted', :now, :now)
        ON DUPLICATE KEY UPDATE commission_amount = VALUES(commission_amount), status = 'deducted', updated_at = :now2
    ");
    $commStmt->execute([
        ':sr_id'      => $input['id'],
        ':prov_id'    => $prov['id'],
        ':amount'     => $req['service_amount'],
        ':rate'       => $req['platform_commission'] > 0 && $req['service_amount'] > 0
                            ? round(($req['platform_commission'] / $req['service_amount']) * 100, 2)
                            : 0,
        ':comm_amount' => $req['platform_commission'],
        ':now'        => $now,
        ':now2'       => $now,
    ]);

    // Credit provider wallet (idempotent via ON DUPLICATE KEY UPDATE)
    $walletStmt = $db->prepare("
        INSERT INTO provider_wallets (provider_id, balance, total_earned, total_withdrawn)
        VALUES (:pid, :amount, :amount2, 0)
        ON DUPLICATE KEY UPDATE
            balance = balance + VALUES(balance),
            total_earned = total_earned + VALUES(total_earned)
    ");
    $walletStmt->execute([':pid' => $prov['id'], ':amount' => $payout, ':amount2' => $payout]);

    // Update provider stats
    $provUpd = $db->prepare("
        UPDATE service_providers
        SET total_services_completed = total_services_completed + 1,
            total_earnings = total_earnings + :payout,
            updated_at = :now
        WHERE id = :pid
    ");
    $provUpd->execute([':payout' => $payout, ':now' => $now, ':pid' => $prov['id']]);

    // Notify student
    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'service_request', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $req['student_id'],
        ':title'   => 'Service Completed',
        ':message' => "Your service request '{$req['title']}' has been completed.",
        ':data'    => json_encode(['service_request_id' => (int) $input['id']]),
        ':now'     => $now,
    ]);
    $notifStmt->execute([
        ':uid'     => $req['student_id'],
        ':title'   => 'Payment Received',
        ':message' => "Payment of ₹" . number_format((float) $req['service_amount'], 2) . " for '{$req['title']}' has been received. Thank you!",
        ':data'    => json_encode(['service_request_id' => (int) $input['id']]),
        ':now'     => $now,
    ]);

    sendSuccess(['id' => (int) $input['id'], 'status' => 'completed'], 'Service request completed.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to complete service request.');
    }
}

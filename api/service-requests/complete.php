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

    $db->beginTransaction();

    $provStmt = $db->prepare("SELECT id FROM service_providers WHERE user_id = :uid");
    $provStmt->execute([':uid' => $user['id']]);
    $prov = $provStmt->fetch();
    if (!$prov) {
        $db->rollBack();
        sendError('Provider profile not found');
    }

    // Lock the request row so concurrent completes cannot double-payout.
    $stmt = $db->prepare("SELECT * FROM service_requests WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $input['id']]);
    $req = $stmt->fetch();

    if (!$req) {
        $db->rollBack();
        sendNotFound('Service request not found');
    }
    if ($req['provider_id'] != $prov['id']) {
        $db->rollBack();
        sendForbidden('Access denied');
    }
    if (!in_array($req['status'], ['accepted', 'in_progress'])) {
        $db->rollBack();
        sendError('Only accepted or in-progress requests can be completed');
    }

    $stmt = $db->prepare("
        UPDATE service_requests
        SET status = 'completed', completion_notes = :notes, completed_at = :completed_at, updated_at = :updated_at
        WHERE id = :id AND status IN ('accepted', 'in_progress')
    ");
    $stmt->execute([':notes' => $input['completion_notes'] ?? null, ':completed_at' => $now, ':updated_at' => $now, ':id' => $input['id']]);
    if ($stmt->rowCount() === 0) {
        $db->rollBack();
        sendError('This service request was already completed.');
    }

    // Payout is recomputed server-side from the server-stored service_amount at
    // the category commission rate - the provider can never set it, and
    // payout + commission always reconcile back to service_amount. This is the
    // documented payment-on-completion business model (see report).
    $rate       = commission_rate_for_category($db, (int) $req['category_id']);
    $commission = round((float) $req['service_amount'] * $rate / 100, 2);
    $payout     = round((float) $req['service_amount'] - $commission, 2);

    // Commission record (idempotent per request - uk_comm_request)
    $commStmt = $db->prepare("
        INSERT INTO commissions (service_request_id, provider_id, service_amount, commission_rate, commission_amount, status, source, created_at, updated_at)
        VALUES (:sr_id, :prov_id, :amount, :rate, :comm_amount, 'deducted', 'service', :created_at, :updated_at)
        ON CONFLICT (service_request_id) DO UPDATE SET
            commission_amount = EXCLUDED.commission_amount,
            commission_rate   = EXCLUDED.commission_rate,
            status            = 'deducted',
            updated_at        = EXCLUDED.updated_at
    ");
    $commStmt->execute([
        ':sr_id'      => $input['id'],
        ':prov_id'    => $prov['id'],
        ':amount'     => $req['service_amount'],
        ':rate'       => $rate,
        ':comm_amount' => $commission,
        ':created_at' => $now,
        ':updated_at' => $now,
    ]);

    $selComm = $db->prepare("SELECT id FROM commissions WHERE service_request_id = :id LIMIT 1");
    $selComm->execute([':id' => $input['id']]);
    $commId = (int) ($selComm->fetchColumn() ?: 0);

    // Credit provider wallet and append the immutable audit row. The
    // uk_wt_credit (service, request_id, 'credit') unique key enforces
    // one-payout-per-request at the DB level: a replayed completion violates
    // it and rolls the whole transaction back.
    payment_wallet_credit($db, (int) $prov['id'], $payout, 'service', (int) $input['id'], [
        'commission_id' => $commId,
        'description'   => 'Service payout for request #' . $input['id'],
        'metadata'      => [
            'service_amount' => (float) $req['service_amount'],
            'commission'     => $commission,
        ],
    ]);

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

    notification_push(
        $db,
        (int) $req['student_id'],
        'Service Completed',
        "Your service request '{$req['title']}' has been completed.",
        'service_request',
        ['service_request_id' => (int) $input['id']],
    );
    notification_push(
        $db,
        (int) $req['student_id'],
        'Payment Received',
        "Payment of ₹" . number_format((float) $req['service_amount'], 2) . " for '{$req['title']}' has been received. Thank you!",
        'service_request',
        ['service_request_id' => (int) $input['id']],
    );

    $db->commit();

    sendSuccess(['id' => (int) $input['id'], 'status' => 'completed'], 'Service request completed.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to complete service request.');
    }
}

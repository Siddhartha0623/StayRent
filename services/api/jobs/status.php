<?php
/**
 * StayRent Service Provider Portal - Job Status Update API
 *
 * POST /services/api/jobs/status.php  { request_id, status, reason? }
 * status: in_progress | completed | cancelled
 */

require_once __DIR__ . '/../../includes/init.php';
require_once dirname(__DIR__, 3) . '/api/helpers/payments.php';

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
$status    = $raw['status'] ?? '';
$reason    = trim((string) ($raw['reason'] ?? ''));

if ($requestId <= 0 || !in_array($status, ['in_progress', 'completed', 'cancelled'], true)) {
    sendError('Invalid request or status.', 422);
}
if ($status === 'cancelled' && $reason === '') {
    sendError('Cancellation reason is required.', 422);
}

try {
    $db = db();
    $db->beginTransaction();

    // Lock the request row so concurrent status changes / payouts are serialized.
    $stmt = $db->prepare("SELECT * FROM service_requests WHERE id = :rid AND provider_id = :pid FOR UPDATE");
    $stmt->execute([':rid' => $requestId, ':pid' => $pid]);
    $req = $stmt->fetch();

    if (!$req) {
        $db->rollBack();
        sendError('Job not found for this provider.', 404);
    }

    $current = $req['status'];
    $validTransitions = [
        'accepted'    => ['in_progress', 'completed', 'cancelled'],
        'in_progress' => ['completed', 'cancelled'],
    ];

    if (!in_array($status, $validTransitions[$current] ?? [], true)) {
        $db->rollBack();
        sendError("Cannot change status from '{$current}' to '{$status}'.", 422);
    }

    if ($status === 'completed') {
        // Guard against double completion: only transition from accepted/in_progress.
        $upd = $db->prepare("
            UPDATE service_requests
            SET status = 'completed', completed_at = NOW(), updated_at = NOW()
            WHERE id = :rid AND status IN ('accepted', 'in_progress')
        ");
        $upd->execute([':rid' => $requestId]);
        if ($upd->rowCount() === 0) {
            $db->rollBack();
            sendError('This job was already completed.', 422);
        }

        // Payout recomputed server-side from the server-stored amount at the
        // category commission rate (identical math to the mobile complete
        // endpoint) - the provider never supplies the payout.
        $rate       = commission_rate_for_category($db, (int) $req['category_id']);
        $commission = round((float) $req['service_amount'] * $rate / 100, 2);
        $payout     = round((float) $req['service_amount'] - $commission, 2);

        // Commission record (idempotent per request - uk_comm_request)
        $comm = $db->prepare("
            INSERT INTO commissions (service_request_id, provider_id, service_amount, commission_rate, commission_amount, status, source)
            VALUES (:rid, :pid, :amount, :rate, :comm, 'deducted', 'service')
            ON CONFLICT (service_request_id) DO UPDATE SET
                commission_amount = EXCLUDED.commission_amount,
                commission_rate   = EXCLUDED.commission_rate
        ");
        $comm->execute([
            ':rid' => $requestId, ':pid' => $pid,
            ':amount' => $req['service_amount'], ':rate' => $rate, ':comm' => $commission,
        ]);

        $selComm = $db->prepare("SELECT id FROM commissions WHERE service_request_id = :id LIMIT 1");
        $selComm->execute([':id' => $requestId]);
        $commId = (int) ($selComm->fetchColumn() ?: 0);

        // Credit provider wallet + append the immutable audit row. The
        // uk_wt_credit (service, request_id, 'credit') unique key enforces
        // one-payout-per-request: a replayed completion rolls back.
        payment_wallet_credit($db, $pid, $payout, 'service', $requestId, [
            'commission_id' => $commId,
            'description'   => 'Service payout for request #' . $requestId,
            'metadata'      => [
                'service_amount' => (float) $req['service_amount'],
                'commission'     => $commission,
            ],
        ]);

        // Provider lifetime stats
        $pstats = $db->prepare("
            UPDATE service_providers
            SET total_services_completed = total_services_completed + 1,
                total_earnings = total_earnings + :amount
            WHERE id = :pid
        ");
        $pstats->execute([':pid' => $pid, ':amount' => $payout]);

        svc_notify((int) $req['student_id'], 'Service completed',
            'Your request "' . $req['title'] . '" has been marked completed. Please review your provider.',
            'payment', ['request_id' => $requestId]);

    } elseif ($status === 'cancelled') {
        $upd = $db->prepare("
            UPDATE service_requests
            SET status = 'cancelled', cancellation_reason = :reason, updated_at = NOW()
            WHERE id = :rid
        ");
        $upd->execute([':rid' => $requestId, ':reason' => $reason]);

        svc_notify((int) $req['student_id'], 'Service cancelled',
            'Your request "' . $req['title'] . '" was cancelled by the provider. Reason: ' . $reason,
            'cancel', ['request_id' => $requestId]);
    } else {
        // in_progress
        $upd = $db->prepare("UPDATE service_requests SET status = 'in_progress', updated_at = NOW() WHERE id = :rid");
        $upd->execute([':rid' => $requestId]);

        svc_notify((int) $req['student_id'], 'Service started',
            ucfirst($prov['business_name'] ?: ($user['full_name'] ?? 'Provider')) . ' has started working on "' . $req['title'] . '".',
            'booking', ['request_id' => $requestId]);
    }

    $db->commit();

    sendSuccess(['request_id' => $requestId, 'status' => $status], 'Job status updated.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    sendError('Failed to update job status.', 500);
}

<?php
/**
 * StayRent Service Provider Portal - Job Status Update API
 *
 * POST /services/api/jobs/status.php  { request_id, status, reason? }
 * status: in_progress | completed | cancelled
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

    $stmt = $db->prepare("SELECT * FROM service_requests WHERE id = :rid AND provider_id = :pid FOR UPDATE");
    $stmt->execute([':rid' => $requestId, ':pid' => $pid]);
    $req = $stmt->fetch();

    if (!$req) {
        sendError('Job not found for this provider.', 404);
    }

    $current = $req['status'];
    $validTransitions = [
        'accepted'    => ['in_progress', 'completed', 'cancelled'],
        'in_progress' => ['completed', 'cancelled'],
    ];

    if (!in_array($status, $validTransitions[$current] ?? [], true)) {
        sendError("Cannot change status from '{$current}' to '{$status}'.", 422);
    }

    if ($status === 'completed') {
        $payout = (float) $req['provider_payout'];
        if ($payout <= 0) {
            $payout = (float) $req['service_amount'] - (float) $req['platform_commission'];
            if ($payout < 0) { $payout = 0; }
        }

        $upd = $db->prepare("
            UPDATE service_requests
            SET status = 'completed', completed_at = NOW(), updated_at = NOW()
            WHERE id = :rid
        ");
        $upd->execute([':rid' => $requestId]);

        // Credit wallet (idempotent via INSERT ... ON DUPLICATE)
        $wallet = $db->prepare("
            INSERT INTO provider_wallets (provider_id, balance, total_earned, total_withdrawn)
            VALUES (:pid, :amount, :amount2, 0)
            ON DUPLICATE KEY UPDATE
                balance = balance + VALUES(balance),
                total_earned = total_earned + VALUES(total_earned)
        ");
        $wallet->execute([':pid' => $pid, ':amount' => $payout, ':amount2' => $payout]);

        // Provider lifetime stats
        $pstats = $db->prepare("
            UPDATE service_providers
            SET total_services_completed = total_services_completed + 1,
                total_earnings = total_earnings + :amount
            WHERE id = :pid
        ");
        $pstats->execute([':pid' => $pid, ':amount' => $payout]);

        // Commission record
        $cat = $db->prepare("SELECT commission_rate FROM service_categories WHERE id = :cid");
        $cat->execute([':cid' => $req['category_id']]);
        $rate = (float) ($cat->fetch()['commission_rate'] ?? 10.0);
        $commission = round((float) $req['service_amount'] * $rate / 100, 2);
        $comm = $db->prepare("
            INSERT INTO commissions (service_request_id, provider_id, service_amount, commission_rate, commission_amount, status)
            VALUES (:rid, :pid, :amount, :rate, :comm, 'deducted')
            ON DUPLICATE KEY UPDATE commission_amount = VALUES(commission_amount)
        ");
        $comm->execute([
            ':rid' => $requestId, ':pid' => $pid,
            ':amount' => $req['service_amount'], ':rate' => $rate, ':comm' => $commission,
        ]);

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

    sendSuccess(['request_id' => $requestId, 'status' => $status], 'Job status updated.');

} catch (PDOException $e) {
    sendError('Failed to update job status.', 500);
}

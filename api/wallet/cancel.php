<?php
/**
 * StayRent API - Provider Withdrawal Cancel
 *
 * POST /api/wallet/cancel.php
 *
 * Auth: service_provider only
 *
 * Body: { "id": 123 }
 *
 * Allows a provider to cancel their own withdrawal request (only
 * while status = 'pending'). Restores the held balance.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('service_provider');
$input = getJsonInput();
if (!is_array($input) || empty($input['id'])) {
    sendValidationErrors(['id' => 'Withdrawal ID is required.']);
}

$wdId = (int) $input['id'];

try {
    $db = db();
    $db->beginTransaction();

    $provStmt = $db->prepare("SELECT id FROM service_providers WHERE user_id = :uid");
    $provStmt->execute([':uid' => $user['id']]);
    $prov = $provStmt->fetch();
    if (!$prov) {
        $db->rollBack();
        sendError('Provider profile not found');
    }
    $pid = (int) $prov['id'];

    $stmt = $db->prepare("SELECT * FROM provider_withdrawals WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $wdId]);
    $wd = $stmt->fetch();

    if (!$wd) {
        $db->rollBack();
        sendNotFound('Withdrawal request not found.');
    }
    if ((int) $wd['provider_id'] !== $pid) {
        $db->rollBack();
        sendForbidden('You are not allowed to access this withdrawal.');
    }
    if ($wd['status'] !== 'pending') {
        $db->rollBack();
        sendError("Cannot cancel: this withdrawal is already {$wd['status']}.", 409);
    }

    $amount = (float) $wd['amount'];

    // Restore balance
    $db->prepare("INSERT INTO provider_wallets (provider_id) VALUES (:pid) ON CONFLICT (provider_id) DO NOTHING")
        ->execute([':pid' => $pid]);

    $w = $db->prepare("SELECT balance FROM provider_wallets WHERE provider_id = :pid FOR UPDATE");
    $w->execute([':pid' => $pid]);
    $walletRow = $w->fetch();
    $balanceAfter = round((float) ($walletRow['balance'] ?? 0) + $amount, 2);

    $upd = $db->prepare("
        UPDATE provider_wallets
        SET balance = :bal, total_withdrawn = GREATEST(total_withdrawn - :amount, 0), updated_at = NOW()
        WHERE provider_id = :pid
    ");
    $upd->execute([':bal' => $balanceAfter, ':amount' => $amount, ':pid' => $pid]);

    $now = date('Y-m-d H:i:s');
    $cancelStmt = $db->prepare("
        UPDATE provider_withdrawals
        SET status = 'cancelled', processed_at = :now
        WHERE id = :id AND status = 'pending'
    ");
    $cancelStmt->execute([':now' => $now, ':id' => $wdId]);
    if ($cancelStmt->rowCount() === 0) {
        $db->rollBack();
        sendError('This withdrawal was already processed.', 409);
    }

    payment_wallet_log($db, $pid, 'release', $amount, $balanceAfter, 'withdrawal', $wdId, [
        'withdrawal_id' => $wdId,
        'description'   => 'Withdrawal #' . $wdId . ' cancelled by provider - balance restored',
    ]);

    $db->commit();

    sendSuccess([
        'id'         => $wdId,
        'status'     => 'cancelled',
        'new_balance' => $balanceAfter,
    ], 'Withdrawal request cancelled.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to cancel withdrawal.');
    }
}

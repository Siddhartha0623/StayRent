<?php
/**
 * StayRent API - Owner Withdraw Own Request (cancel)
 *
 * POST /api/owner-wallet/withdrawal-cancel.php
 *      { "id": 12 }
 *
 * Auth: Owner only, and the withdrawal must belong to the caller.
 *
 * An owner may cancel their own request while it is still 'pending'. Once an
 * admin has moved it to 'processing' the owner can no longer cancel - the
 * payout is being processed and only an admin can fail/cancel it.
 *
 * The hold is released inside the same transaction as the status flip, and
 * uk_owner_ledger_once guarantees a withdrawal can only ever be released once.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');
$uid  = (int) $user['id'];

$input = getJsonInput();
$id    = (int) ($input['id'] ?? 0);
if ($id <= 0) {
    sendValidationErrors(['id' => 'A valid withdrawal id is required.']);
}

try {
    $db = db();
    $db->beginTransaction();

    // Lock the withdrawal first, then the wallet (consistent lock order).
    $stmt = $db->prepare("SELECT * FROM owner_withdrawals WHERE id = :id AND owner_id = :uid FOR UPDATE");
    $stmt->execute([':id' => $id, ':uid' => $uid]);
    $wd = $stmt->fetch();

    if (!$wd) {
        $db->rollBack();
        sendNotFound('Withdrawal request not found.');
    }
    if ($wd['status'] !== 'pending') {
        $db->rollBack();
        sendError('This withdrawal can no longer be cancelled (status: ' . $wd['status'] . ').', 409);
    }

    $amount = round((float) $wd['amount'], 2);

    $upd = $db->prepare("
        UPDATE owner_withdrawals
        SET status = 'cancelled', processed_at = NOW(),
            admin_remark = COALESCE(NULLIF(admin_remark, ''), 'Cancelled by owner')
        WHERE id = :id AND status = 'pending'
    ");
    $upd->execute([':id' => $id]);
    if ($upd->rowCount() === 0) {
        $db->rollBack();
        sendError('This withdrawal was already processed.', 409);
    }

    $newBalance = owner_wallet_release($db, $uid, $amount, $id, [
        'description' => 'Withdrawal #' . $id . ' cancelled by owner (hold released)',
    ]);

    $db->commit();

    sendSuccess([
        'id'           => $id,
        'status'       => 'cancelled',
        'new_balance'  => $newBalance,
        'balance_after'=> $newBalance,
    ], 'Withdrawal request cancelled.');

} catch (PDOException $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to cancel withdrawal request.');
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    if (APP_DEBUG) {
        sendServerError('Error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to cancel withdrawal request.');
    }
}

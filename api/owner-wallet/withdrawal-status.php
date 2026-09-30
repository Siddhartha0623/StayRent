<?php
/**
 * StayRent API - Owner Withdrawal Status
 *
 * GET /api/owner-wallet/withdrawal-status.php?id=12
 *
 * Auth: Owner only. Returns a single withdrawal belonging to the caller,
 * masked, plus the wallet balance at that moment and the ledger rows the
 * withdrawal produced.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    sendValidationErrors(['id' => 'A valid withdrawal id is required.']);
}

try {
    $db  = db();
    $uid = (int) $user['id'];

    $stmt = $db->prepare("
        SELECT id, amount, status, payout_account_id, method, bank_name, account_holder,
               account_number, ifsc_code, upi_id, upi_holder, reference_id, admin_remark,
               requested_at, processed_at
        FROM owner_withdrawals
        WHERE id = :id AND owner_id = :uid
        LIMIT 1
    ");
    $stmt->execute([':id' => $id, ':uid' => $uid]);
    $row = $stmt->fetch();

    if (!$row) {
        sendNotFound('Withdrawal request not found.');
    }

    // The ledger rows this withdrawal produced (hold / release / debit).
    $led = $db->prepare("
        SELECT kind, amount, balance_after, created_at
        FROM owner_ledger
        WHERE source = 'withdrawal' AND source_id = :sid
        ORDER BY id
    ");
    $led->execute([':sid' => $id]);
    $ledger = array_map(function ($l) {
        return [
            'kind'          => (string) $l['kind'],
            'amount'        => (float) $l['amount'],
            'balance_after' => (float) $l['balance_after'],
            'created_at'    => $l['created_at'],
        ];
    }, $led->fetchAll());

    $summary = owner_wallet_summary($db, $uid);

    sendSuccess([
        'withdrawal' => owner_wallet_public_withdrawal($row),
        'ledger'     => $ledger,
        'balance'    => $summary['balance'],
    ], 'Withdrawal status retrieved successfully.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load withdrawal status.');
    }
}

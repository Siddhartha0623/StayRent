<?php
/**
 * StayRent API - Owner Wallet Balance
 *
 * GET /api/owner-wallet/balance.php
 *
 * Auth: Owner only.
 *
 * Returns the owner's settlement/reporting balance, lifetime earned and
 * withdrawn totals, the amount currently reserved by pending withdrawals and
 * the configurable min/max withdrawal limits. Never returns any bank/UPI data.
 *
 * This is a REPORTING balance of rent the owner has actually earned. StayRent
 * does not hold the tenant's rent money.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

try {
    $db  = db();
    $uid = (int) $user['id'];

    $summary = owner_wallet_summary($db, $uid);

    sendSuccess([
        'owner_id'         => $uid,
        'balance'          => $summary['balance'],
        'available_balance'=> $summary['available_balance'],
        'total_earned'     => $summary['total_earned'],
        'total_withdrawn'  => $summary['total_withdrawn'],
        'pending_hold'     => $summary['pending_hold'],
        'overdrawn'        => $summary['overdrawn'],
        'min_withdrawal'   => $summary['min_withdrawal'],
        'max_withdrawal'   => $summary['max_withdrawal'],
        'is_verified'      => (bool) $user['is_verified'],
        'can_withdraw'     => $summary['available_balance'] >= $summary['min_withdrawal'],
    ], 'Wallet balance retrieved successfully.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load wallet balance.');
    }
}

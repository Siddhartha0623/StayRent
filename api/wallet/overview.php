<?php
/**
 * StayRent API - Provider Wallet Overview
 *
 * GET /api/wallet/overview.php
 *
 * Auth: service_provider only
 *
 * Returns:
 *   balance, total_earned, total_withdrawn, pending_amount,
 *   recent_transactions (last 30 ledger events),
 *   recent_withdrawals (last 10 masked)
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('service_provider');

try {
    $db = db();

    $provStmt = $db->prepare("SELECT id FROM service_providers WHERE user_id = :uid");
    $provStmt->execute([':uid' => $user['id']]);
    $prov = $provStmt->fetch();
    if (!$prov) {
        sendError('Provider profile not found');
    }
    $pid = (int) $prov['id'];

    $db->prepare("INSERT INTO provider_wallets (provider_id) VALUES (:pid) ON CONFLICT (provider_id) DO NOTHING")
        ->execute([':pid' => $pid]);

    $wallet = $db->prepare("SELECT balance, total_earned, total_withdrawn FROM provider_wallets WHERE provider_id = :pid");
    $wallet->execute([':pid' => $pid]);
    $w = $wallet->fetch();

    $pendingAmt = $db->prepare("
        SELECT COALESCE(SUM(amount), 0) AS p
        FROM provider_withdrawals
        WHERE provider_id = :pid AND status IN ('pending', 'processing')
    ");
    $pendingAmt->execute([':pid' => $pid]);
    $pending = (float) $pendingAmt->fetch()['p'];

    $txStmt = $db->prepare("
        SELECT id, kind, amount, balance_after, source, source_id, description, created_at
        FROM wallet_transactions
        WHERE provider_id = :pid
        ORDER BY id DESC
        LIMIT 30
    ");
    $txStmt->execute([':pid' => $pid]);

    $wdStmt = $db->prepare("
        SELECT id, amount, status, method, upi_id, account_number, requested_at, processed_at
        FROM provider_withdrawals
        WHERE provider_id = :pid
        ORDER BY requested_at DESC
        LIMIT 10
    ");
    $wdStmt->execute([':pid' => $pid]);
    $wdRows = $wdStmt->fetchAll();

    sendSuccess([
        'balance'         => round((float) $w['balance'], 2),
        'total_earned'    => round((float) $w['total_earned'], 2),
        'total_withdrawn' => round((float) $w['total_withdrawn'], 2),
        'pending_amount'  => round($pending, 2),
        'transactions'    => $txStmt->fetchAll(),
        'withdrawals'     => array_map(function ($r) {
            return [
                'id'             => (int) $r['id'],
                'amount'         => round((float) $r['amount'], 2),
                'status'         => $r['status'],
                'method'         => $r['method'] ?? 'bank',
                'upi_id'         => $r['upi_id'] ? maskVpa($r['upi_id']) : null,
                'account_number' => maskAccount($r['account_number']),
                'requested_at'   => $r['requested_at'],
                'processed_at'   => $r['processed_at'],
            ];
        }, $wdRows),
    ]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load wallet.');
    }
}

function maskAccount(?string $number): string
{
    if (!$number) {
        return '';
    }
    $len = strlen($number);
    if ($len <= 4) {
        return str_repeat('*', $len);
    }
    return str_repeat('*', $len - 4) . substr($number, -4);
}

function maskVpa(?string $vpa): string
{
    if (!$vpa) {
        return '';
    }
    $parts = explode('@', $vpa);
    $userPart = $parts[0] ?? '';
    $domain = $parts[1] ?? '';
    if (strlen($userPart) <= 2) {
        return str_repeat('*', strlen($userPart)) . '@' . $domain;
    }
    return substr($userPart, 0, 2) . str_repeat('*', strlen($userPart) - 2) . '@' . $domain;
}

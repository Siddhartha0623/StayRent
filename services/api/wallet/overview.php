<?php
/**
 * StayRent Service Provider Portal - Wallet Overview API
 *
 * GET /services/api/wallet/overview.php
 */

require_once __DIR__ . '/../../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$pid = svc_provider_id();

try {
    $db = db();

    // Ensure a wallet row exists
    $db->prepare("INSERT INTO provider_wallets (provider_id) VALUES (:pid) ON DUPLICATE KEY UPDATE provider_id = provider_id")
        ->execute([':pid' => $pid]);

    $w = $db->prepare("SELECT balance, total_earned, total_withdrawn FROM provider_wallets WHERE provider_id = :pid");
    $w->execute([':pid' => $pid]);
    $wallet = $w->fetch();

    $pending = $db->prepare("SELECT COALESCE(SUM(amount),0) AS p FROM provider_withdrawals WHERE provider_id = :pid AND status = 'pending'");
    $pending->execute([':pid' => $pid]);
    $pendingAmt = (float) $pending->fetch()['p'];

    // Timeline: completed job payouts (in) + food payouts (in) + withdrawals (out)
    $earns = $db->prepare("
        SELECT id, title, provider_payout AS amount, completed_at AS at
        FROM service_requests
        WHERE provider_id = :pid AND status = 'completed' AND provider_payout > 0
        ORDER BY completed_at DESC
    ");
    $earns->execute([':pid' => $pid]);

    $foodEarns = $db->prepare("
        SELECT id, 'food_order' AS source, service_amount, commission_amount, created_at AS at
        FROM commissions
        WHERE provider_id = :pid AND source IN ('food_order','food_subscription') AND status = 'deducted'
        ORDER BY created_at DESC
    ");
    $foodEarns->execute([':pid' => $pid]);

    $withs = $db->prepare("
        SELECT id, amount, status, requested_at AS at, processed_at
        FROM provider_withdrawals
        WHERE provider_id = :pid
        ORDER BY requested_at DESC
    ");
    $withs->execute([':pid' => $pid]);

    $events = [];
    foreach ($earns->fetchAll() as $e) {
        $events[] = [
            'kind'    => 'earning',
            'title'   => 'Job payout - ' . $e['title'],
            'amount'  => round((float) $e['amount'], 2),
            'at'      => $e['at'],
        ];
    }
    foreach ($foodEarns->fetchAll() as $fe) {
        $label = $fe['source'] === 'food_order' ? 'Food order payout' : 'Meal subscription payout';
        $events[] = [
            'kind'    => 'earning',
            'title'   => $label . ' #' . $fe['id'],
            'amount'  => round((float) $fe['service_amount'] - (float) $fe['commission_amount'], 2),
            'at'      => $fe['at'],
        ];
    }
    foreach ($withs->fetchAll() as $wd) {
        $events[] = [
            'kind'   => 'withdrawal',
            'title'  => 'Withdrawal to bank',
            'amount' => round((float) $wd['amount'], 2),
            'at'     => $wd['at'],
            'status' => $wd['status'],
        ];
    }
    usort($events, function ($a, $b) {
        return strcmp($b['at'], $a['at']);
    });

    sendSuccess([
        'balance'         => round((float) $wallet['balance'], 2),
        'total_earned'    => round((float) $wallet['total_earned'], 2),
        'total_withdrawn' => round((float) $wallet['total_withdrawn'], 2),
        'pending'         => $pendingAmt,
        'transactions'    => array_slice($events, 0, 30),
    ]);

} catch (PDOException $e) {
    sendError('Failed to load wallet.', 500);
}

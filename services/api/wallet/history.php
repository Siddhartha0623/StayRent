<?php
/**
 * StayRent Service Provider Portal - Withdrawal History API
 *
 * GET /services/api/wallet/history.php
 */

require_once __DIR__ . '/../../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$pid = svc_provider_id();

try {
    $stmt = db()->prepare("
        SELECT id, amount, status, bank_name, account_holder, account_number, ifsc_code,
               admin_remark, requested_at, processed_at
        FROM provider_withdrawals
        WHERE provider_id = :pid
        ORDER BY requested_at DESC
        LIMIT 50
    ");
    $stmt->execute([':pid' => $pid]);
    $rows = $stmt->fetchAll();

    sendSuccess([
        'withdrawals' => array_map(function ($r) {
            return [
                'id'             => (int) $r['id'],
                'amount'         => round((float) $r['amount'], 2),
                'status'         => $r['status'],
                'bank_name'      => $r['bank_name'],
                'account_holder' => $r['account_holder'],
                'account_number' => maskAccount($r['account_number']),
                'ifsc_code'      => $r['ifsc_code'],
                'admin_remark'   => $r['admin_remark'],
                'requested_at'   => $r['requested_at'],
                'processed_at'   => $r['processed_at'],
            ];
        }, $rows),
    ]);

} catch (PDOException $e) {
    sendError('Failed to load history.', 500);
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

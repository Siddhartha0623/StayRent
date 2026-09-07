<?php
/**
 * StayRent API - Provider Withdrawal History
 *
 * GET /api/wallet/history.php?page=1
 *
 * Auth: service_provider only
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

    $page    = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
    $offset  = ($page - 1) * $perPage;

    $count = $db->prepare("SELECT COUNT(*) FROM provider_withdrawals WHERE provider_id = :pid");
    $count->execute([':pid' => $pid]);
    $total = (int) $count->fetchColumn();

    $stmt = $db->prepare("
        SELECT id, amount, status, method, upi_id, upi_holder, bank_name,
               account_holder, account_number, ifsc_code, reference_id,
               admin_remark, requested_at, processed_at
        FROM provider_withdrawals
        WHERE provider_id = :pid
        ORDER BY requested_at DESC
        LIMIT :limit OFFSET :offset
    ");
    $stmt->bindValue(':pid', $pid, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $items = array_map(function ($r) {
        return [
            'id'             => (int) $r['id'],
            'amount'         => round((float) $r['amount'], 2),
            'status'         => $r['status'],
            'method'         => $r['method'] ?? 'bank',
            'upi_id'         => $r['upi_id'] ? maskVpa($r['upi_id']) : null,
            'bank_name'      => $r['bank_name'],
            'account_holder' => $r['account_holder'] ?? $r['upi_holder'] ?? null,
            'account_number' => maskAccount($r['account_number']),
            'ifsc_code'      => $r['ifsc_code'],
            'reference_id'   => $r['reference_id'],
            'admin_remark'   => $r['admin_remark'],
            'requested_at'   => $r['requested_at'],
            'processed_at'   => $r['processed_at'],
        ];
    }, $stmt->fetchAll());

    sendPaginated($items, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load withdrawal history.');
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

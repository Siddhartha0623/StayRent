<?php
/**
 * StayRent API - Provider Withdrawal Detail
 *
 * GET /api/wallet/detail.php?id=123
 *
 * Auth: service_provider only (owner-scoped)
 *
 * Returns a single withdrawal with masked payout details, status, admin
 * reference/remark, and timestamps. Returns 404 when the id does not exist
 * and 403 when it belongs to another provider.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('service_provider');

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    sendValidationErrors(['id' => 'A valid withdrawal id is required.']);
}

try {
    $db = db();

    $provStmt = $db->prepare("SELECT id FROM service_providers WHERE user_id = :uid");
    $provStmt->execute([':uid' => $user['id']]);
    $prov = $provStmt->fetch();
    if (!$prov) {
        sendError('Provider profile not found');
    }
    $pid = (int) $prov['id'];

    $stmt = $db->prepare("
        SELECT id, provider_id, amount, status, method, upi_id, upi_holder,
               bank_name, account_holder, account_number, ifsc_code,
               reference_id, admin_remark, requested_at, processed_at
        FROM provider_withdrawals
        WHERE id = :id
    ");
    $stmt->execute([':id' => $id]);
    $wd = $stmt->fetch();

    if (!$wd) {
        sendNotFound('Withdrawal request not found.');
    }
    if ((int) $wd['provider_id'] !== $pid) {
        sendForbidden('You are not allowed to access this withdrawal.');
    }

    sendSuccess([
        'id'             => (int) $wd['id'],
        'amount'         => round((float) $wd['amount'], 2),
        'status'         => $wd['status'],
        'method'         => $wd['method'] ?? 'bank',
        'upi_id'         => $wd['upi_id'] ? maskVpa($wd['upi_id']) : null,
        'upi_holder'     => $wd['upi_holder'],
        'bank_name'      => $wd['bank_name'],
        'account_holder' => $wd['account_holder'],
        'account_number' => maskAccount($wd['account_number']),
        'ifsc_code'      => $wd['ifsc_code'],
        'reference_id'   => $wd['reference_id'],
        'admin_remark'   => $wd['admin_remark'],
        'requested_at'   => $wd['requested_at'],
        'processed_at'   => $wd['processed_at'],
    ]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load withdrawal details.');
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
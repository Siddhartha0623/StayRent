<?php
/**
 * StayRent API - Owner Withdrawal History
 *
 * GET /api/owner-wallet/withdrawals.php?page=1&per_page=20&status=pending
 *
 * Auth: Owner only. Scoped to the authenticated owner; instruments are masked.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

try {
    $db  = db();
    $uid = (int) $user['id'];

    $page    = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
    $offset  = ($page - 1) * $perPage;

    $where  = ['owner_id = :uid'];
    $params = [':uid' => $uid];

    $status = trim((string) ($_GET['status'] ?? ''));
    if ($status !== '' && in_array($status, ['pending', 'processing', 'completed', 'failed', 'cancelled'], true)) {
        $where[]          = 'status = :status';
        $params[':status'] = $status;
    }

    $whereClause = implode(' AND ', $where);

    $count = $db->prepare("SELECT COUNT(*) FROM owner_withdrawals WHERE {$whereClause}");
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $stmt = $db->prepare("
        SELECT id, amount, status, payout_account_id, method, bank_name, account_holder,
               account_number, ifsc_code, upi_id, upi_holder, reference_id, admin_remark,
               requested_at, processed_at
        FROM owner_withdrawals
        WHERE {$whereClause}
        ORDER BY id DESC
        LIMIT {$perPage} OFFSET {$offset}
    ");
    $stmt->execute($params);

    $items = array_map('owner_wallet_public_withdrawal', $stmt->fetchAll());

    sendPaginated($items, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load withdrawal history.');
    }
}

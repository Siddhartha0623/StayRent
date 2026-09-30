<?php
/**
 * StayRent API - Owner Wallet Ledger History
 *
 * GET /api/owner-wallet/ledger.php?page=1&per_page=20&kind=credit
 *
 * Auth: Owner only.
 *
 * Read-only view of the append-only owner_ledger for the authenticated owner.
 * Every row carries the balance_after produced at the time the row was
 * appended, so the history is self-reconciling. The caller can only ever see
 * their own owner's rows.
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
    $perPage = min(100, max(1, (int) ($_GET['per_page'] ?? 20)));
    $offset  = ($page - 1) * $perPage;

    $where  = ['owner_id = :uid'];
    $params = [':uid' => $uid];

    $kind = trim((string) ($_GET['kind'] ?? ''));
    if ($kind !== '' && in_array($kind, ['credit', 'debit', 'hold', 'release'], true)) {
        $where[]          = 'kind = :kind';
        $params[':kind']  = $kind;
    }

    $source = trim((string) ($_GET['source'] ?? ''));
    if ($source !== '' && in_array($source, ['rent_installment', 'withdrawal', 'manual'], true)) {
        $where[]           = 'source = :source';
        $params[':source'] = $source;
    }

    $whereClause = implode(' AND ', $where);

    $count = $db->prepare("SELECT COUNT(*) FROM owner_ledger WHERE {$whereClause}");
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $stmt = $db->prepare("
        SELECT id, kind, amount, balance_after, source, source_id, tenancy_id,
               rent_installment_id, payment_order_id, withdrawal_id,
               gateway_payment_id, gateway_refund_id, description, metadata, created_at
        FROM owner_ledger
        WHERE {$whereClause}
        ORDER BY id DESC
        LIMIT {$perPage} OFFSET {$offset}
    ");
    $stmt->execute($params);

    $items = array_map(function ($r) {
        return [
            'id'                 => (int) $r['id'],
            'kind'               => (string) $r['kind'],
            'amount'             => (float) $r['amount'],
            'balance_after'      => (float) $r['balance_after'],
            'source'             => (string) $r['source'],
            'source_id'          => (int) $r['source_id'],
            'tenancy_id'         => $r['tenancy_id'] !== null ? (int) $r['tenancy_id'] : null,
            'rent_installment_id'=> $r['rent_installment_id'] !== null ? (int) $r['rent_installment_id'] : null,
            'payment_order_id'   => $r['payment_order_id'] !== null ? (int) $r['payment_order_id'] : null,
            'withdrawal_id'      => $r['withdrawal_id'] !== null ? (int) $r['withdrawal_id'] : null,
            'gateway_payment_id' => $r['gateway_payment_id'],
            'gateway_refund_id'  => $r['gateway_refund_id'],
            'description'        => $r['description'],
            'metadata'           => $r['metadata'] !== null ? json_decode((string) $r['metadata'], true) : null,
            'created_at'         => $r['created_at'],
        ];
    }, $stmt->fetchAll());

    sendPaginated($items, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load wallet ledger.');
    }
}

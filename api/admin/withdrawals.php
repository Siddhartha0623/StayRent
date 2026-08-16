<?php
/**
 * StayRent API - Admin Withdrawals (list + approve/reject)
 *
 * GET  /api/admin/withdrawals.php?status=pending&page=1   -> list requests
 * POST /api/admin/withdrawals.php
 *      { "id": 123, "action": "approve" | "reject", "remark": "..." }
 *
 * Auth: Admin only.
 *
 * Withdrawal money is held (debited) at request time
 * (services/api/wallet/withdraw.php). This endpoint is the reconcile side:
 *   * approve -> marks the request 'processed' (money stays with the provider,
 *     flagged as withdrawn).
 *   * reject  -> restores the held balance to the provider wallet in the SAME
 *     transaction, records a 'release' audit row in wallet_transactions, and
 *     flips the request to 'rejected'. Idempotent: an already processed or
 *     rejected request can never be acted on twice (status guard + FOR UPDATE).
 */

require_once __DIR__ . '/../bootstrap.php';

$user = Auth::requireRole('admin');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $status  = $_GET['status'] ?? null;
    $page    = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
    $offset  = ($page - 1) * $perPage;

    try {
        $db = db();

        $where = [];
        $params = [];
        if ($status && in_array($status, ['pending', 'processed', 'rejected'], true)) {
            $where[] = 'wd.status = :status';
            $params[':status'] = $status;
        }
        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM provider_withdrawals wd $whereClause");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetch()['total'];

        $stmt = $db->prepare("
            SELECT wd.*, sp.business_name, u.full_name AS provider_name, u.email AS provider_email
            FROM provider_withdrawals wd
            JOIN service_providers sp ON sp.id = wd.provider_id
            JOIN users u ON u.id = sp.user_id
            $whereClause
            ORDER BY wd.requested_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $formatted = array_map(function ($w) {
            return [
                'id'              => (int) $w['id'],
                'provider_id'     => (int) $w['provider_id'],
                'provider'        => $w['provider_name'] . ' (' . $w['provider_email'] . ')',
                'business_name'   => $w['business_name'],
                'amount'          => (float) $w['amount'],
                'status'          => $w['status'],
                'bank_name'       => $w['bank_name'],
                'account_holder'  => $w['account_holder'],
                'account_number'  => $w['account_number'],
                'ifsc_code'       => $w['ifsc_code'],
                'admin_remark'    => $w['admin_remark'],
                'requested_at'    => $w['requested_at'],
                'processed_at'    => $w['processed_at'],
            ];
        }, $stmt->fetchAll());

        sendPaginated($formatted, $page, $perPage, $total);

    } catch (PDOException $e) {
        if (APP_DEBUG) {
            sendServerError('Database error: ' . $e->getMessage());
        } else {
            sendServerError('Failed to load withdrawal requests.');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$id     = (int) ($input['id'] ?? 0);
$action = (string) ($input['action'] ?? '');
$remark = trim((string) ($input['remark'] ?? ''));

if ($id <= 0 || !in_array($action, ['approve', 'reject'], true)) {
    sendValidationErrors(['id' => 'A valid withdrawal id and action are required']);
}
if ($action === 'reject' && $remark === '') {
    sendValidationErrors(['remark' => 'A remark is required when rejecting a withdrawal']);
}

try {
    $db = db();
    $db->beginTransaction();

    $stmt = $db->prepare("SELECT * FROM provider_withdrawals WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $id]);
    $wd = $stmt->fetch();

    if (!$wd) {
        $db->rollBack();
        sendNotFound('Withdrawal request not found');
    }
    if ($wd['status'] !== 'pending') {
        $db->rollBack();
        sendError("This withdrawal was already {$wd['status']}.", 409);
    }

    $providerId = (int) $wd['provider_id'];
    $amount     = (float) $wd['amount'];

    if ($action === 'reject') {
        // Restore the held balance in the same transaction as the status flip.
        $db->prepare("INSERT INTO provider_wallets (provider_id) VALUES (:pid) ON DUPLICATE KEY UPDATE provider_id = provider_id")
            ->execute([':pid' => $providerId]);

        $walletStmt = $db->prepare("SELECT balance FROM provider_wallets WHERE provider_id = :pid FOR UPDATE");
        $walletStmt->execute([':pid' => $providerId]);
        $walletRow = $walletStmt->fetch();
        $balanceAfter = round((float) ($walletRow['balance'] ?? 0) + $amount, 2);

        $upd = $db->prepare("
            UPDATE provider_wallets
            SET balance = :bal, total_withdrawn = GREATEST(total_withdrawn - :amount, 0), updated_at = NOW()
            WHERE provider_id = :pid
        ");
        $upd->execute([':bal' => $balanceAfter, ':amount' => $amount, ':pid' => $providerId]);
    }

    $now = date('Y-m-d H:i:s');
    $status = $action === 'approve' ? 'processed' : 'rejected';
    $upd = $db->prepare("
        UPDATE provider_withdrawals
        SET status = :status, admin_remark = :remark, processed_at = :now
        WHERE id = :id AND status = 'pending'
    ");
    $upd->execute([':status' => $status, ':remark' => $remark, ':now' => $now, ':id' => $id]);
    if ($upd->rowCount() === 0) {
        $db->rollBack();
        sendError('This withdrawal was already processed.', 409);
    }

    if ($action === 'reject') {
        // Immutable 'release' audit row (uk_wt_credit allows one per withdrawal).
        payment_wallet_log($db, $providerId, 'release', $amount, $balanceAfter, 'withdrawal', $id, [
            'withdrawal_id' => $id,
            'description'   => 'Withdrawal #' . $id . ' rejected - balance restored',
            'metadata'      => ['remark' => $remark],
        ]);

        try {
            $uStmt = $db->prepare("SELECT sp.user_id FROM service_providers sp WHERE sp.id = :pid LIMIT 1");
            $uStmt->execute([':pid' => $providerId]);
            $provUserId = (int) ($uStmt->fetchColumn() ?: 0);
            if ($provUserId > 0) {
                payment_notify($db, $provUserId, 'Withdrawal Rejected',
                    'Your withdrawal request of ₹' . number_format($amount, 2) . ' was rejected. The amount has been credited back to your wallet.',
                    'wallet', ['withdrawal_id' => $id]);
            }
        } catch (Throwable $e) {
            // best effort
        }
    }

    $db->commit();

    sendSuccess([
        'id'     => $id,
        'status' => $status,
    ], 'Withdrawal request ' . ($action === 'approve' ? 'approved' : 'rejected') . '.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to process withdrawal request.');
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Failed to process withdrawal request: ' . $e->getMessage());
    } else {
        sendServerError('Failed to process withdrawal request.');
    }
}

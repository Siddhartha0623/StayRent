<?php
/**
 * StayRent API - Admin Withdrawals (list + approve/reject)
 *
 * GET  /api/admin/withdrawals.php?status=pending&page=1   -> list requests
 * POST /api/admin/withdrawals.php
 *      { "id": 123, "action": "approve"|"reject"|"process"|"complete"|"fail"|"cancel",
 *        "remark": "...", "reference_id": "..." }
 *
 * Auth: Admin only.
 *
 * Lifecycle:
 *   pending   -> approve    = processing (held money continues)
 *   processing-> complete   = completed  (requires reference_id)
 *   pending   -> reject     = rejected   (balance restored)
 *   pending|processing -> fail     = failed      (balance restored)
 *   pending|processing -> cancel   = cancelled   (balance restored)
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
        if ($status && in_array($status, ['pending', 'processing', 'completed', 'failed', 'cancelled', 'processed', 'rejected'], true)) {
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
            $bankAcc = $w['account_number'] ?? '';
            $maskLen = strlen($bankAcc);
            $maskedAcc = $maskLen > 4 ? str_repeat('*', $maskLen - 4) . substr($bankAcc, -4) : $bankAcc;
            $upiDisplay = '';
            if (!empty($w['upi_id'])) {
                $upiDisplay = $w['upi_id'];
            }
            return [
                'id'              => (int) $w['id'],
                'provider_id'     => (int) $w['provider_id'],
                'provider'        => $w['provider_name'] . ' (' . $w['provider_email'] . ')',
                'business_name'   => $w['business_name'],
                'amount'          => (float) $w['amount'],
                'status'          => $w['status'],
                'method'          => $w['method'] ?? 'bank',
                'upi_id'          => $upiDisplay,
                'bank_name'       => $w['bank_name'],
                'account_holder'  => $w['account_holder'],
                'account_number'  => $maskedAcc,
                'ifsc_code'       => $w['ifsc_code'],
                'reference_id'    => $w['reference_id'],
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

$id          = (int) ($input['id'] ?? 0);
$action      = (string) ($input['action'] ?? '');
$remark      = trim((string) ($input['remark'] ?? ''));
$referenceId = trim((string) ($input['reference_id'] ?? ''));

$validActions = ['approve', 'reject', 'process', 'complete', 'fail', 'cancel'];
if ($id <= 0 || !in_array($action, $validActions, true)) {
    sendValidationErrors(['id' => 'A valid withdrawal id and action are required']);
}
if (in_array($action, ['reject', 'fail', 'cancel'], true) && $remark === '') {
    sendValidationErrors(['remark' => 'A remark is required for this action']);
}
if ($action === 'complete' && $referenceId === '') {
    sendValidationErrors(['reference_id' => 'A reference/transaction ID is required when completing a withdrawal']);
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

    // Valid from-state per action
    $validFrom = [
        'approve'  => ['pending'],
        'process'  => ['pending', 'processing'],
        'complete' => ['processing'],
        'reject'   => ['pending'],
        'fail'     => ['pending', 'processing'],
        'cancel'   => ['pending', 'processing'],
    ];
    if (!in_array($wd['status'], $validFrom[$action] ?? [], true)) {
        $db->rollBack();
        sendError("Cannot {$action}: this withdrawal is already {$wd['status']}.", 409);
    }

    $providerId = (int) $wd['provider_id'];
    $amount     = (float) $wd['amount'];

    // Actions that restore the held balance: reject, fail, cancel
    $needsRestore = in_array($action, ['reject', 'fail', 'cancel'], true);
    $balanceAfter = (float) $amount;

    if ($needsRestore) {
        $db->prepare("INSERT INTO provider_wallets (provider_id) VALUES (:pid) ON CONFLICT (provider_id) DO NOTHING")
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

    // Map action to new status
    $statusMap = [
        'approve'  => 'processing',
        'process'  => 'processing',
        'complete' => 'completed',
        'reject'   => 'rejected',
        'fail'     => 'failed',
        'cancel'   => 'cancelled',
    ];
    $newStatus = $statusMap[$action];

    if ($action === 'complete') {
        $upd = $db->prepare("
            UPDATE provider_withdrawals
            SET status = :status, reference_id = :ref, admin_remark = :remark, processed_at = :now
            WHERE id = :id
        ");
        $upd->execute([':status' => $newStatus, ':ref' => $referenceId, ':remark' => $remark ?: null, ':now' => $now, ':id' => $id]);
    } else {
        $upd = $db->prepare("
            UPDATE provider_withdrawals
            SET status = :status, admin_remark = :remark, processed_at = :now
            WHERE id = :id
        ");
        $upd->execute([':status' => $newStatus, ':remark' => $remark ?: null, ':now' => $now, ':id' => $id]);
    }
    if ($upd->rowCount() === 0) {
        $db->rollBack();
        sendError('This withdrawal was already processed.', 409);
    }

    if ($needsRestore) {
        payment_wallet_log($db, $providerId, 'release', $amount, $balanceAfter, 'withdrawal', $id, [
            'withdrawal_id' => $id,
            'description'   => 'Withdrawal #' . $id . ' ' . $action . ' - balance restored',
            'metadata'      => ['remark' => $remark],
        ]);
    }

    // Notify provider
    try {
        $uStmt = $db->prepare("SELECT sp.user_id FROM service_providers sp WHERE sp.id = :pid LIMIT 1");
        $uStmt->execute([':pid' => $providerId]);
        $provUserId = (int) ($uStmt->fetchColumn() ?: 0);
        if ($provUserId > 0) {
            $notifyMessages = [
                'approve'  => 'Your withdrawal request of ₹' . number_format($amount, 2) . ' is now being processed.',
                'process'  => 'Your withdrawal request of ₹' . number_format($amount, 2) . ' is being processed.',
                'complete' => 'Your withdrawal of ₹' . number_format($amount, 2) . ' has been completed. Ref: ' . $referenceId,
                'reject'   => 'Your withdrawal request of ₹' . number_format($amount, 2) . ' was rejected. The amount has been credited back to your wallet.',
                'fail'     => 'Your withdrawal of ₹' . number_format($amount, 2) . ' has failed. The amount has been credited back to your wallet.',
                'cancel'   => 'Your withdrawal of ₹' . number_format($amount, 2) . ' has been cancelled. The amount has been credited back to your wallet.',
            ];
            payment_notify($db, $provUserId, 'Withdrawal ' . ucfirst($newStatus),
                $notifyMessages[$action] ?? "Your withdrawal status has been updated to {$newStatus}.",
                'wallet', ['withdrawal_id' => $id]);
        }
    } catch (Throwable $e) {
        // best effort
    }

    $db->commit();

    sendSuccess([
        'id'     => $id,
        'status' => $newStatus,
    ], 'Withdrawal request ' . $action . 'd successfully.');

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

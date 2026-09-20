<?php
/**
 * StayRent API - Admin Platform Commission Withdrawal
 *
 * GET  /api/admin/platform-withdrawals.php
 *      -> balance summary + recent platform transactions + withdrawal history
 *
 * POST /api/admin/platform-withdrawals.php
 *   request  { "action": "request", "amount": 1000, "method": "bank"|"upi",
 *              bank:  "bank_name","account_holder","account_number","ifsc_code"
 *              upi:   "upi_id","upi_holder" }
 *   approve  { "action": "approve", "id": 123 }                 pending -> processing
 *   process  { "action": "process", "id": 123 }                 pending -> processing (alias)
 *   complete { "action": "complete", "id": 123, "reference_id": "...", "admin_remark": "..." }
 *                                                               processing -> completed
 *   fail     { "action": "fail", "id": 123, "admin_remark": "..." }
 *                                                               processing -> failed (hold released)
 *   cancel   { "action": "cancel", "id": 123, "admin_remark": "..." }
 *                                                               pending|processing -> cancelled (hold released)
 *
 * Auth: Admin only (Auth::requireRole('admin')), same bearer-token mechanism
 *       used by every other admin endpoint.
 *
 * Money flow (all in one DB transaction each):
 *   request  -> platform_wallets.balance -= amount      + ledger kind='hold'
 *   complete -> platform_wallets.total_withdrawn += amount
 *               (balance stays out - it was already held) + ledger kind='debit'
 *   fail     -> platform_wallets.balance += amount      + ledger kind='release'
 *   cancel   -> platform_wallets.balance += amount      + ledger kind='release'
 *
 * Concurrency / idempotency:
 *   * Every mutation locks platform_withdrawals FOR UPDATE and locks the
 *     platform wallet FOR UPDATE (wallet always locked second).
 *   * uk_plt_once (source, source_id, kind) on platform_transactions makes a
 *     second hold/release/debit row for the same withdrawal impossible at the
 *     DB level - the amount can never be released (or completed) twice.
 *   * terminal-action repeat attempts fail the state check (409) before any
 *     money moves, so total_withdrawn only ever increases exactly once.
 */

require_once __DIR__ . '/../bootstrap.php';

$user = Auth::requireRole('admin');

if (!function_exists('plt_wd_ledger')) {
    /**
     * Append exactly one platform ledger row for a withdrawal lifecycle event.
     * uk_plt_once (source = 'withdrawal', source_id, kind) guarantees a single
     * hold / release / debit per withdrawal.
     */
    function plt_wd_ledger(PDO $db, string $kind, float $amount, float $balanceAfter, int $withdrawalId, string $description): void
    {
        $st = $db->prepare("
            INSERT INTO platform_transactions
                (kind, amount, balance_after, source, source_id, withdrawal_id, description, created_at)
            VALUES
                (:kind, :amount, :balance_after, 'withdrawal', :sid, :wid, :desc, CURRENT_TIMESTAMP)
        ");
        $st->execute([
            ':kind'          => $kind,
            ':amount'        => $amount,
            ':balance_after' => $balanceAfter,
            ':sid'           => $withdrawalId,
            ':wid'           => $withdrawalId,
            ':desc'          => $description,
        ]);
    }
}

/**
 * Lock the default platform account (create it first), returning its balance.
 */
function plt_lock_wallet(PDO $db): float
{
    $db->prepare("INSERT INTO platform_wallets (account_key) VALUES ('default') ON CONFLICT (account_key) DO NOTHING")
        ->execute();
    $st = $db->prepare("SELECT balance FROM platform_wallets WHERE account_key = 'default' FOR UPDATE");
    $st->execute();
    $wallet = $st->fetch();
    return round((float) ($wallet['balance'] ?? 0), 2);
}

/* ─── GET: balance + ledger + withdrawal history ─────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $db = db();

        $wallet = $db->query("SELECT balance, total_earned, total_withdrawn FROM platform_wallets WHERE account_key = 'default'")->fetch();
        $balance         = round((float) ($wallet['balance'] ?? 0), 2);
        $totalEarned     = round((float) ($wallet['total_earned'] ?? 0), 2);
        $totalWithdrawn  = round((float) ($wallet['total_withdrawn'] ?? 0), 2);

        $hold = $db->query("
            SELECT COALESCE(SUM(amount), 0) AS held
            FROM platform_withdrawals
            WHERE status IN ('pending', 'processing')
        ")->fetch();
        $pendingHold = round((float) $hold['held'], 2);

        $txns = $db->query("
            SELECT id, kind, amount, balance_after, source, source_id, commission_id,
                   withdrawal_id, gateway_payout_id, description, metadata, created_at
            FROM platform_transactions
            ORDER BY id DESC
            LIMIT 20
        ")->fetchAll();
        $recentTxns = array_map(function ($t) {
            return [
                'id'             => (int) $t['id'],
                'kind'           => $t['kind'],
                'amount'         => (float) $t['amount'],
                'balance_after'  => (float) $t['balance_after'],
                'source'         => $t['source'],
                'source_id'      => (int) $t['source_id'],
                'commission_id'  => $t['commission_id'] !== null ? (int) $t['commission_id'] : null,
                'withdrawal_id'  => $t['withdrawal_id'] !== null ? (int) $t['withdrawal_id'] : null,
                'description'    => $t['description'],
                'created_at'     => $t['created_at'],
            ];
        }, $txns);

        $wds = $db->query("
            SELECT id, amount, status, method, bank_name, account_holder, account_number,
                   ifsc_code, upi_id, upi_holder, reference_id, admin_remark, requested_at, processed_at
            FROM platform_withdrawals
            ORDER BY id DESC
            LIMIT 20
        ")->fetchAll();
        $withdrawals = array_map(function ($w) {
            $bankAcc = (string) ($w['account_number'] ?? '');
            return [
                'id'             => (int) $w['id'],
                'amount'         => (float) $w['amount'],
                'status'         => $w['status'],
                'method'         => $w['method'] ?? 'bank',
                'bank_name'      => $w['bank_name'],
                'account_holder' => $w['account_holder'],
                'account_number' => strlen($bankAcc) > 4 ? str_repeat('*', strlen($bankAcc) - 4) . substr($bankAcc, -4) : $bankAcc,
                'ifsc_code'      => $w['ifsc_code'],
                'upi_id'         => $w['upi_id'],
                'upi_holder'     => $w['upi_holder'],
                'reference_id'   => $w['reference_id'],
                'admin_remark'   => $w['admin_remark'],
                'requested_at'   => $w['requested_at'],
                'processed_at'   => $w['processed_at'],
            ];
        }, $wds);

        sendSuccess([
            'balance'           => $balance,
            'total_earned'      => $totalEarned,
            'total_withdrawn'   => $totalWithdrawn,
            'available_balance' => $balance,
            'pending_hold'      => $pendingHold,
            'recent_transactions' => $recentTxns,
            'withdrawals'         => $withdrawals,
        ], 'Platform balance retrieved successfully.');
    } catch (PDOException $e) {
        if (APP_DEBUG) {
            sendServerError('Database error: ' . $e->getMessage());
        } else {
            sendServerError('Failed to load platform balance.');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    sendError('Invalid JSON body', 400);
}

$action = (string) ($input['action'] ?? '');
$id     = (int) ($input['id'] ?? 0);

/* ─── REQUEST: create a withdrawal and hold the amount ───────── */
if ($action === 'request') {
    $amount = round((float) ($input['amount'] ?? 0), 2);
    $method = strtolower(trim((string) ($input['method'] ?? 'bank')));
    $errors = [];

    if (!in_array($method, ['bank', 'upi'], true)) {
        $errors['method'] = 'Method must be bank or upi.';
    }
    if ($amount < 100) {
        $errors['amount'] = 'Minimum withdrawal is ₹100.';
    }
    if ($amount > 1000000.00) {
        $errors['amount'] = 'Maximum withdrawal per request is ₹1,000,000.';
    }

    $bankName  = trim((string) ($input['bank_name'] ?? ''));
    $holder    = trim((string) ($input['account_holder'] ?? ''));
    $accountNo = trim((string) ($input['account_number'] ?? ''));
    $ifsc      = strtoupper(trim((string) ($input['ifsc_code'] ?? '')));
    $upiId     = trim((string) ($input['upi_id'] ?? ''));
    $upiHolder = trim((string) ($input['upi_holder'] ?? ''));

    if ($method === 'upi') {
        if ($upiId === '') {
            $errors['upi_id'] = 'UPI VPA is required.';
        } elseif (!preg_match('/^[a-zA-Z0-9._-]+@[a-zA-Z][a-zA-Z0-9._-]*$/', $upiId)) {
            $errors['upi_id'] = 'Invalid UPI VPA format (expected user@provider).';
        }
        if ($upiHolder === '') {
            $errors['upi_holder'] = 'Account holder name is required.';
        }
    } else {
        if ($bankName === '')  { $errors['bank_name'] = 'Bank name is required.'; }
        if ($holder === '')    { $errors['account_holder'] = 'Account holder name is required.'; }
        if ($accountNo === '') { $errors['account_number'] = 'Account number is required.'; }
        if ($ifsc === '' || strlen($ifsc) < 6) { $errors['ifsc_code'] = 'Valid IFSC code is required.'; }
    }

    if ($errors) {
        sendValidationErrors($errors);
    }

    try {
        $db = db();
        $db->beginTransaction();

        $currentBalance = plt_lock_wallet($db);

        if ($amount > $currentBalance) {
            $db->rollBack();
            sendError('Insufficient platform balance.', 422, [
                'amount' => 'Available balance is ₹' . number_format($currentBalance, 2),
            ]);
        }

        if ($method === 'upi') {
            $ins = $db->prepare("
                INSERT INTO platform_withdrawals (amount, status, method, upi_id, upi_holder)
                VALUES (:amount, 'pending', 'upi', :upi_id, :upi_holder)
                RETURNING id
            ");
            $ins->execute([':amount' => $amount, ':upi_id' => $upiId, ':upi_holder' => $upiHolder]);
        } else {
            $ins = $db->prepare("
                INSERT INTO platform_withdrawals (amount, status, method, bank_name, account_holder, account_number, ifsc_code)
                VALUES (:amount, 'pending', 'bank', :bank, :holder, :acc, :ifsc)
                RETURNING id
            ");
            $ins->execute([
                ':amount' => $amount,
                ':bank'   => $bankName,
                ':holder' => $holder,
                ':acc'    => $accountNo,
                ':ifsc'   => $ifsc,
            ]);
        }
        $wdId = (int) $ins->fetchColumn();

        $newBalance = round($currentBalance - $amount, 2);

        $db->prepare("UPDATE platform_wallets SET balance = :bal WHERE account_key = 'default'")
            ->execute([':bal' => $newBalance]);

        plt_wd_ledger($db, 'hold', $amount, $newBalance, $wdId, 'Withdrawal #' . $wdId . ' hold');

        $db->commit();

        sendSuccess([
            'id'           => $wdId,
            'amount'       => $amount,
            'status'       => 'pending',
            'method'       => $method,
            'new_balance'  => $newBalance,
            'balance_after'=> $newBalance,
        ], 'Withdrawal request submitted for review.');
    } catch (PDOException $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        if (APP_DEBUG) {
            sendServerError('Database error: ' . $e->getMessage());
        } else {
            sendServerError('Failed to submit platform withdrawal.');
        }
    }
}

/* ─── LIFECYCLE: approve / process / complete / fail / cancel ── */
$referenceId = trim((string) ($input['reference_id'] ?? ''));
$adminRemark = trim((string) ($input['admin_remark'] ?? ''));

$validFrom = [
    'approve'  => ['pending'],
    'process'  => ['pending'],
    'complete' => ['processing'],
    'fail'     => ['processing'],
    'cancel'   => ['pending', 'processing'],
];
if (!array_key_exists($action, $validFrom)) {
    sendValidationErrors(['action' => 'Invalid action.'], 'Validation failed', 422);
}
if ($id <= 0) {
    sendValidationErrors(['id' => 'A valid withdrawal id is required.']);
}
if ($action === 'complete' && $referenceId === '') {
    sendValidationErrors(['reference_id' => 'A reference/transaction ID is required when completing a withdrawal']);
}
if (in_array($action, ['complete', 'fail', 'cancel'], true) && $adminRemark === '') {
    sendValidationErrors(['admin_remark' => 'A remark is required for this action']);
}

try {
    $db = db();
    $db->beginTransaction();

    $stmt = $db->prepare("SELECT * FROM platform_withdrawals WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $id]);
    $wd = $stmt->fetch();

    if (!$wd) {
        $db->rollBack();
        sendNotFound('Withdrawal request not found');
    }
    if (!in_array($wd['status'], $validFrom[$action], true)) {
        $db->rollBack();
        sendError('Cannot ' . $action . ': this withdrawal is already ' . $wd['status'] . '.', 409);
    }

    $amount     = round((float) $wd['amount'], 2);
    $newBalance = null;

    if (in_array($action, ['fail', 'cancel'], true)) {
        // Release the held amount back to the available balance, exactly once.
        $currentBalance = plt_lock_wallet($db);
        $newBalance     = round($currentBalance + $amount, 2);
        $db->prepare("UPDATE platform_wallets SET balance = :bal WHERE account_key = 'default'")
            ->execute([':bal' => $newBalance]);
        plt_wd_ledger($db, 'release', $amount, $newBalance, $id, 'Withdrawal #' . $id . ' released (' . $action . ')');
    } elseif ($action === 'complete') {
        // Money was already debited at hold time; only recognize the payout.
        // Guard the wallet row so total_withdrawn increments under the lock.
        plt_lock_wallet($db);
        $db->prepare("UPDATE platform_wallets SET total_withdrawn = total_withdrawn + :amt WHERE account_key = 'default'")
            ->execute([':amt' => $amount]);
        $afterWallet = $db->query("SELECT balance FROM platform_wallets WHERE account_key = 'default'")->fetch();
        $newBalance  = round((float) $afterWallet['balance'], 2);
        plt_wd_ledger($db, 'debit', $amount, $newBalance, $id, 'Withdrawal #' . $id . ' completed');
    }

    // Status flip (always in the same transaction as any money movement).
    if ($action === 'complete') {
        $upd = $db->prepare("
            UPDATE platform_withdrawals
            SET status = 'completed', reference_id = :ref, admin_remark = :remark, processed_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $upd->execute([':ref' => $referenceId, ':remark' => $adminRemark, ':id' => $id]);
    } else {
        $upd = $db->prepare("
            UPDATE platform_withdrawals
            SET status = :status, admin_remark = :remark, processed_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $statusMap = ['approve' => 'processing', 'process' => 'processing', 'fail' => 'failed', 'cancel' => 'cancelled'];
        $upd->execute([':status' => $statusMap[$action], ':remark' => $adminRemark ?: null, ':id' => $id]);
    }
    if ($upd->rowCount() === 0) {
        $db->rollBack();
        sendError('This withdrawal was already processed.', 409);
    }

    $db->commit();

    sendSuccess([
        'id'           => $id,
        'status'       => $action === 'complete' ? 'completed' : $statusMap[$action],
        'new_balance'  => $newBalance,
    ], 'Withdrawal request ' . $action . 'd successfully.');

} catch (PDOException $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to process withdrawal request.');
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    if (APP_DEBUG) {
        sendServerError('Failed to process withdrawal request: ' . $e->getMessage());
    } else {
        sendServerError('Failed to process withdrawal request.');
    }
}
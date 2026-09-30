<?php
/**
 * StayRent API - Owner Withdrawal Request
 *
 * POST /api/owner-wallet/withdraw.php
 *      { "amount": 5000, "payout_account_id": 12 }
 *      { "amount": 5000 }   -> uses the default (or first verified) account
 *
 * Auth: Owner only (Auth::requireRole('owner')), and the account must be
 *       verified (users.is_verified = TRUE).
 *
 * This creates a REPORTING-BALANCE withdrawal. StayRent does not hold the
 * tenant's rent money; the request reserves an amount of the owner's earned
 * balance and an admin completes it as an external bank/UPI transfer.
 *
 * Guards, in order:
 *   1. authenticated + role='owner'          (403 otherwise)
 *   2. users.is_verified = TRUE              (403 otherwise)
 *   3. amount >= configurable minimum, <= configurable maximum
 *   4. a verified, active payout account is resolved
 *   5. request-rate limit: max N requests per owner per hour plus an optional
 *      cooldown, enforced in the DB so it holds behind any proxy
 *   6. ONE transaction: lock owner_wallets FOR UPDATE, re-check the available
 *      balance under the lock, insert owner_withdrawals, append the 'hold'
 *      ledger row, update the cached balance. Two concurrent requests can
 *      therefore never both pass the balance check for the same money.
 *   7. uk_owner_ledger_once (source='withdrawal', source_id, kind) makes a
 *      repeated hold impossible at the DB level.
 *
 * The payout instrument is SNAPSHOTTED onto the withdrawal so a later edit to
 * the owner's account can never rewrite what was requested.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');
$uid  = (int) $user['id'];

// ─── KYC gate: only verified owners may withdraw ──────────────
if (!$user['is_verified']) {
    sendError('Complete your owner verification before requesting a withdrawal.', 403);
}

// IP-based limiter (the DB-level per-owner limiter below is the hard one).
rateLimit('owner_withdrawal_request', 10, 3600);

$input  = getJsonInput();
$amount = round((float) ($input['amount'] ?? 0), 2);
$min    = owner_wallet_min_amount();
$max    = owner_wallet_max_amount();

$errors = [];
if ($amount <= 0) {
    $errors['amount'] = 'Amount must be greater than zero.';
} elseif ($amount < $min) {
    $errors['amount'] = 'Minimum withdrawal is ₹' . number_format($min, 2) . '.';
} elseif ($amount > $max) {
    $errors['amount'] = 'Maximum withdrawal per request is ₹' . number_format($max, 2) . '.';
}
if ($errors) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $db->beginTransaction();

    // ─── Rate limit (per owner, DB-backed) ──────────────────────
    $perHour = owner_wallet_requests_per_hour();
    $recent  = $db->prepare("
        SELECT COUNT(*) AS c FROM owner_withdrawals
        WHERE owner_id = :uid AND requested_at >= (NOW() - INTERVAL '1 hour')
    ");
    $recent->execute([':uid' => $uid]);
    if ((int) $recent->fetch()['c'] >= $perHour) {
        $db->rollBack();
        header('Retry-After: 3600');
        sendError("You can request at most {$perHour} withdrawals per hour. Please try again later.", 429);
    }

    $cooldown = owner_wallet_cooldown_seconds();
    if ($cooldown > 0) {
        $last = $db->prepare("
            SELECT EXTRACT(EPOCH FROM (NOW() - MAX(requested_at))) AS secs
            FROM owner_withdrawals WHERE owner_id = :uid
        ");
        $last->execute([':uid' => $uid]);
        $since = $last->fetch()['secs'];
        if ($since !== null && (float) $since < $cooldown) {
            $wait = (int) ceil($cooldown - (float) $since);
            $db->rollBack();
            header("Retry-After: {$wait}");
            sendError("Please wait {$wait} more seconds before requesting another withdrawal.", 429);
        }
    }

    // ─── Resolve the payout account ─────────────────────────────
    $accountId = (int) ($input['payout_account_id'] ?? 0);
    $accSql = "
        SELECT id, method, bank_name, account_holder, account_number, ifsc_code,
               upi_id, upi_holder, label, is_default, is_verified, is_active
        FROM owner_payout_accounts
        WHERE owner_id = :uid AND is_active = TRUE AND is_verified = TRUE
    ";
    if ($accountId > 0) {
        $accStmt = $db->prepare($accSql . ' AND id = :id LIMIT 1');
        $accStmt->execute([':uid' => $uid, ':id' => $accountId]);
    } else {
        $accStmt = $db->prepare($accSql . ' ORDER BY is_default DESC, id DESC LIMIT 1');
        $accStmt->execute([':uid' => $uid]);
    }
    $account = $accStmt->fetch();
    if (!$account) {
        $db->rollBack();
        if ($accountId > 0) {
            sendError('That payout account is unavailable or not yet verified by an admin.', 422);
        }
        sendError('Add a payout account and have it verified by an admin before requesting a withdrawal.', 422);
    }

    // ─── Lock the wallet and re-check the balance under the lock ─
    // This is what makes concurrent requests safe: the second transaction
    // blocks on the row lock and then sees the first request's deducted
    // balance, so it is rejected instead of double-spending.
    $wallet = owner_wallet_lock($db, $uid);
    if ($amount > $wallet['balance']) {
        $db->rollBack();
        sendError('Insufficient available balance.', 422, [
            'amount'          => $amount,
            'available_balance' => $wallet['balance'],
        ]);
    }

    // ─── Create the withdrawal + hold atomically ────────────────
    $ins = $db->prepare("
        INSERT INTO owner_withdrawals
            (owner_id, amount, status, payout_account_id, method, bank_name,
             account_holder, account_number, ifsc_code, upi_id, upi_holder,
             requested_at, processed_at)
        VALUES
            (:uid, :amount, 'pending', :acc_id, :method, :bank,
             :holder, :acc, :ifsc, :upi, :upi_holder,
             NOW(), NULL)
        RETURNING id
    ");
    $ins->execute([
        ':uid'        => $uid,
        ':amount'     => $amount,
        ':acc_id'     => (int) $account['id'],
        ':method'     => (string) $account['method'],
        ':bank'       => $account['bank_name'],
        ':holder'     => $account['account_holder'],
        ':acc'        => $account['account_number'],
        ':ifsc'       => $account['ifsc_code'],
        ':upi'        => $account['upi_id'],
        ':upi_holder' => $account['upi_holder'],
    ]);
    $wdId = (int) $ins->fetchColumn();

    // Hold the amount: balance drops immediately so it cannot be spent twice.
    $newBalance = owner_wallet_hold($db, $uid, $amount, $wdId, [
        'description' => 'Withdrawal #' . $wdId . ' requested (funds held)',
    ]);

    $db->commit();

    sendCreated([
        'id'                => $wdId,
        'amount'            => $amount,
        'status'            => 'pending',
        'method'            => (string) $account['method'],
        'masked_account_number' => owner_wallet_mask_account($account['account_number']),
        'masked_upi_id'     => owner_wallet_mask_upi($account['upi_id']),
        'masked_ifsc'       => owner_wallet_mask_ifsc($account['ifsc_code']),
        'new_balance'       => $newBalance,
        'balance_after'     => $newBalance,
    ], 'Withdrawal request submitted for review.');

} catch (PDOException $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to submit withdrawal request.');
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    if (APP_DEBUG) {
        sendServerError('Error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to submit withdrawal request.');
    }
}

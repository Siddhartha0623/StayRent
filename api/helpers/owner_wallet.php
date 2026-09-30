<?php
/**
 * StayRent API - Owner Wallet Helpers
 *
 * Settlement / REPORTING balance for landlords. NOT a custodial funds
 * account: rent is still paid by the tenant straight to the owner via
 * the existing tenant->owner Razorpay flow, which this file does not
 * modify. The wallet records what the owner has *earned* (rent that was
 * actually collected and verified) so it can be reported, and later paid
 * out as an external bank/UPI transfer.
 *
 * EARNINGS RULES (all enforced here, never at the call site)
 *   * Only rent installments with status='paid' whose payment_orders row
 *     reached status='paid' are credited.
 *   * Deposits are NEVER credited. The tenancy checkout charge mixes
 *     rent + deposit; only the per-installment `paid_amount` (which never
 *     contains deposit money) is credited.
 *   * tenancy_settlements are NEVER credited.
 *   * bookings.total_amount is NEVER used.
 *
 * MONEY SAFETY
 *   * Every mutation runs inside a caller-owned transaction.
 *   * The wallet row is locked with SELECT ... FOR UPDATE first, so
 *     balance, total_earned and total_withdrawn are read and written
 *     under the lock and concurrent withdrawals cannot double-spend.
 *   * Every mutation appends exactly one owner_ledger row carrying the
 *     resulting `balance_after`.
 *   * uk_owner_ledger_once UNIQUE (source, source_id, kind) is the
 *     DB-level one-shot guard. A duplicate (gateway retry, replayed
 *     webhook, replayed refund, repeated lifecycle action) is treated as
 *     a no-op, so money can never be applied twice.
 *   * owner_ledger is append-only (trg_owner_ledger_no_update blocks
 *     UPDATE/DELETE).
 *   * `balance` may go NEGATIVE when an already-credited rent payment is
 *     refunded after the owner already spent the credit. There is no
 *     receivable/debt ledger in this architecture, so clamping at zero
 *     (as provider_wallets does) would silently desynchronise the balance
 *     from the ledger. The negative value is surfaced as `overdrawn` and
 *     simply blocks new withdrawals until earned rent restores it.
 *
 * This file is deliberately standalone: it shares no table, helper or
 * code path with provider_wallets / wallet_transactions / platform_*.
 */

// ─── Configurable limits (platform_settings, seeded by migration 024) ──

/**
 * Read a numeric platform setting, falling back to $default when the key is
 * absent, blank or unparseable so a bad setting can never break withdrawals.
 */
function owner_wallet_setting(string $key, float $default): float
{
    try {
        $stmt = db()->prepare("SELECT setting_value FROM platform_settings WHERE setting_key = :k LIMIT 1");
        $stmt->execute([':k' => $key]);
        $raw = $stmt->fetchColumn();
        if ($raw === false || $raw === null || trim((string) $raw) === '') {
            return $default;
        }
        return (float) $raw;
    } catch (Throwable $e) {
        return $default;
    }
}

/** Minimum owner withdrawal request amount. */
function owner_wallet_min_amount(): float
{
    $v = owner_wallet_setting('owner_min_withdrawal_amount', 100.0);
    return $v > 0 ? $v : 100.0;
}

/** Maximum owner withdrawal request amount. */
function owner_wallet_max_amount(): float
{
    $v = owner_wallet_setting('owner_max_withdrawal_amount', 1000000.0);
    return $v > 0 ? $v : 1000000.0;
}

/** Max withdrawal requests per owner per hour. */
function owner_wallet_requests_per_hour(): int
{
    return (int) max(1, owner_wallet_setting('owner_withdrawal_requests_per_hour', 3.0));
}

/** Min seconds between two withdrawal requests by the same owner. */
function owner_wallet_cooldown_seconds(): int
{
    return (int) max(0, owner_wallet_setting('owner_withdrawal_cooldown_seconds', 0.0));
}

// ─── Payout-instrument masking ────────────────────────────────
// Full account numbers and UPI ids are stored but are NEVER returned by
// any endpoint. Every API response is built from these helpers only.

/** Mask a bank account number, keeping only the last 4 digits. */
function owner_wallet_mask_account(?string $accountNumber): string
{
    $v = trim((string) $accountNumber);
    if ($v === '') {
        return '';
    }
    $len = strlen($v);
    if ($len <= 4) {
        return str_repeat('*', $len);
    }
    return str_repeat('*', $len - 4) . substr($v, -4);
}

/** Mask a UPI VPA, keeping the first char and the @provider suffix. */
function owner_wallet_mask_upi(?string $upiId): string
{
    $v = trim((string) $upiId);
    if ($v === '') {
        return '';
    }
    $at = strpos($v, '@');
    if ($at === false || $at === 0) {
        return str_repeat('*', strlen($v));
    }
    $local  = substr($v, 0, $at);
    $suffix = substr($v, $at); // '@provider'
    return substr($local, 0, 1) . str_repeat('*', max(1, strlen($local) - 1)) . $suffix;
}

/** Mask an IFSC code, keeping only the first 4 characters. */
function owner_wallet_mask_ifsc(?string $ifsc): string
{
    $v = strtoupper(trim((string) $ifsc));
    if ($v === '') {
        return '';
    }
    if (strlen($v) <= 4) {
        return str_repeat('*', strlen($v));
    }
    return substr($v, 0, 4) . str_repeat('*', strlen($v) - 4);
}

/**
 * Build the public, masked representation of a payout account row.
 * Deliberately omits account_number / upi_id / full ifsc.
 */
function owner_wallet_public_account(array $row): array
{
    return [
        'id'               => (int) $row['id'],
        'method'           => (string) $row['method'],
        'label'            => $row['label'] ?? null,
        'bank_name'        => $row['bank_name'] ?? null,
        'account_holder'   => $row['account_holder'] ?? null,
        'masked_account_number' => owner_wallet_mask_account($row['account_number'] ?? null),
        'masked_ifsc'      => owner_wallet_mask_ifsc($row['ifsc_code'] ?? null),
        'masked_upi_id'    => owner_wallet_mask_upi($row['upi_id'] ?? null),
        'upi_holder'       => $row['upi_holder'] ?? null,
        'is_default'       => (bool) ($row['is_default'] ?? false),
        'is_verified'      => (bool) ($row['is_verified'] ?? false),
        'verified_at'      => $row['verified_at'] ?? null,
        'is_active'        => (bool) ($row['is_active'] ?? true),
        'created_at'       => $row['created_at'] ?? null,
    ];
}

/**
 * Build the public, masked representation of an owner_withdrawals row.
 * The instrument is snapshotted on the withdrawal, so the same masking
 * applies here.
 */
function owner_wallet_public_withdrawal(array $row): array
{
    return [
        'id'               => (int) $row['id'],
        'amount'           => (float) $row['amount'],
        'status'           => (string) $row['status'],
        'method'           => (string) $row['method'],
        'bank_name'        => $row['bank_name'] ?? null,
        'account_holder'   => $row['account_holder'] ?? null,
        'masked_account_number' => owner_wallet_mask_account($row['account_number'] ?? null),
        'masked_ifsc'      => owner_wallet_mask_ifsc($row['ifsc_code'] ?? null),
        'masked_upi_id'    => owner_wallet_mask_upi($row['upi_id'] ?? null),
        'upi_holder'       => $row['upi_holder'] ?? null,
        'reference_id'     => $row['reference_id'] ?? null,
        'admin_remark'     => $row['admin_remark'] ?? null,
        'payout_account_id' => isset($row['payout_account_id']) && $row['payout_account_id'] !== null
            ? (int) $row['payout_account_id'] : null,
        'requested_at'     => $row['requested_at'] ?? null,
        'processed_at'     => $row['processed_at'] ?? null,
    ];
}

// ─── Wallet core ──────────────────────────────────────────────

/** Create the wallet row for an owner if it does not exist yet. */
function owner_wallet_ensure(PDO $db, int $ownerId): void
{
    $db->prepare("INSERT INTO owner_wallets (owner_id) VALUES (:oid) ON CONFLICT (owner_id) DO NOTHING")
        ->execute([':oid' => $ownerId]);
}

/**
 * Lock the owner wallet FOR UPDATE and return its cached totals.
 * The lock is what serialises concurrent withdrawals for one owner.
 *
 * @return array{balance: float, total_earned: float, total_withdrawn: float}
 */
function owner_wallet_lock(PDO $db, int $ownerId): array
{
    owner_wallet_ensure($db, $ownerId);
    $stmt = $db->prepare("SELECT balance, total_earned, total_withdrawn FROM owner_wallets WHERE owner_id = :oid FOR UPDATE");
    $stmt->execute([':oid' => $ownerId]);
    $row = $stmt->fetch();
    return [
        'balance'         => round((float) ($row['balance'] ?? 0), 2),
        'total_earned'    => round((float) ($row['total_earned'] ?? 0), 2),
        'total_withdrawn' => round((float) ($row['total_withdrawn'] ?? 0), 2),
    ];
}

/**
 * Append exactly one owner_ledger row.
 *
 * uk_owner_ledger_once UNIQUE (source, source_id, kind) makes this a
 * one-shot operation, enforced in ONE round trip by
 * `ON CONFLICT ... DO NOTHING RETURNING id`: an empty result means the row
 * already existed and the call is a no-op.
 *
 * ON CONFLICT is used rather than catching SQLSTATE 23505 on purpose: in
 * PostgreSQL a unique violation aborts the whole transaction, so a caught
 * PDOException would still poison every later statement and the commit.
 * `ON CONFLICT DO NOTHING` is not an error, so the transaction stays usable
 * and the duplicate is simply skipped.
 *
 * @return bool true when the row was written, false when it already existed
 */
function owner_wallet_ledger(PDO $db, int $ownerId, string $kind, float $amount, float $balanceAfter, string $source, int $sourceId, array $opts = []): bool
{
    $stmt = $db->prepare("
        INSERT INTO owner_ledger
            (owner_id, kind, amount, balance_after, source, source_id, tenancy_id,
             rent_installment_id, payment_order_id, withdrawal_id,
             gateway_payment_id, gateway_refund_id, description, metadata)
        VALUES
            (:oid, :kind, :amount, :balance_after, :source, :sid, :tenancy_id,
             :installment_id, :po_id, :wd_id,
             :gpid, :gref, :desc, :meta)
        ON CONFLICT (source, source_id, kind) DO NOTHING
        RETURNING id
    ");
    $stmt->execute([
        ':oid'            => $ownerId,
        ':kind'           => $kind,
        ':amount'         => round($amount, 2),
        ':balance_after'  => round($balanceAfter, 2),
        ':source'         => $source,
        ':sid'            => $sourceId,
        ':tenancy_id'     => $opts['tenancy_id'] ?? null,
        ':installment_id' => $opts['rent_installment_id'] ?? null,
        ':po_id'          => $opts['payment_order_id'] ?? null,
        ':wd_id'          => $opts['withdrawal_id'] ?? null,
        ':gpid'           => $opts['gateway_payment_id'] ?? null,
        ':gref'           => $opts['gateway_refund_id'] ?? null,
        ':desc'           => $opts['description'] ?? null,
        ':meta'           => isset($opts['metadata']) ? json_encode($opts['metadata'], JSON_UNESCAPED_UNICODE) : null,
    ]);

    $written = $stmt->fetchColumn() !== false;
    if (!$written) {
        error_log("[owner-wallet] duplicate owner_ledger row ignored (source={$source}, source_id={$sourceId}, kind={$kind}).");
    }
    return $written;
}

/**
 * Shared mutation core: lock, append the ledger row, then update the cached
 * wallet totals. The ledger insert happens FIRST so a duplicate short-circuits
 * before any cached total is touched.
 *
 * @return float balance after the mutation
 */
function owner_wallet_mutate(PDO $db, int $ownerId, string $kind, float $amount, string $source, int $sourceId, array $opts = []): float
{
    $amount = round($amount, 2);

    $deltaBalance   = array_key_exists('delta_balance', $opts)   ? round((float) $opts['delta_balance'], 2)   : 0.0;
    $deltaEarned    = array_key_exists('delta_earned', $opts)    ? round((float) $opts['delta_earned'], 2)    : 0.0;
    $deltaWithdrawn = array_key_exists('delta_withdrawn', $opts) ? round((float) $opts['delta_withdrawn'], 2) : 0.0;

    $wallet = owner_wallet_lock($db, $ownerId);
    $balanceAfter = round($wallet['balance'] + $deltaBalance, 2);

    $written = owner_wallet_ledger($db, $ownerId, $kind, $amount, $balanceAfter, $source, $sourceId, $opts);
    if (!$written) {
        return $wallet['balance']; // already applied - no cached total change
    }

    // total_earned is a lifetime metric: it is reduced on a reversal but can
    // never legitimately go below zero because a credit always preceded it.
    $db->prepare("
        UPDATE owner_wallets
        SET balance         = :balance,
            total_earned    = GREATEST(total_earned + :delta_earned, 0.00),
            total_withdrawn = GREATEST(total_withdrawn + :delta_withdrawn, 0.00)
        WHERE owner_id = :oid
    ")->execute([
        ':balance'          => $balanceAfter,
        ':delta_earned'     => $deltaEarned,
        ':delta_withdrawn'  => $deltaWithdrawn,
        ':oid'              => $ownerId,
    ]);

    return $balanceAfter;
}

/**
 * Credit earned rent to an owner. Idempotent per (source, source_id).
 *
 * @return float balance after the credit
 */
function owner_wallet_credit(PDO $db, int $ownerId, float $amount, string $source, int $sourceId, array $opts = []): float
{
    $amount = round($amount, 2);
    $opts['delta_balance'] = $amount;
    $opts['delta_earned']  = $amount;
    return owner_wallet_mutate($db, $ownerId, 'credit', $amount, $source, $sourceId, $opts);
}

/**
 * Reverse a previously credited amount (a refunded rent payment).
 * `balance` is allowed to go negative rather than being clamped, so the
 * wallet never silently disagrees with the ledger.
 *
 * @return float balance after the debit
 */
function owner_wallet_debit(PDO $db, int $ownerId, float $amount, string $source, int $sourceId, array $opts = []): float
{
    $amount = round($amount, 2);
    $opts['delta_balance'] = -$amount;
    $opts['delta_earned']  = -$amount;
    return owner_wallet_mutate($db, $ownerId, 'debit', $amount, $source, $sourceId, $opts);
}

/**
 * Reserve funds for a pending withdrawal request. `balance` drops
 * immediately, so the amount can never be spent twice.
 *
 * @return float balance after the hold
 */
function owner_wallet_hold(PDO $db, int $ownerId, float $amount, int $withdrawalId, array $opts = []): float
{
    $amount = round($amount, 2);
    $opts['delta_balance']  = -$amount;
    $opts['withdrawal_id']  = $withdrawalId;
    return owner_wallet_mutate($db, $ownerId, 'hold', $amount, 'withdrawal', $withdrawalId, $opts);
}

/**
 * Return a held amount to the available balance (withdrawal failed/cancelled).
 *
 * @return float balance after the release
 */
function owner_wallet_release(PDO $db, int $ownerId, float $amount, int $withdrawalId, array $opts = []): float
{
    $amount = round($amount, 2);
    $opts['delta_balance'] = $amount;
    $opts['withdrawal_id'] = $withdrawalId;
    return owner_wallet_mutate($db, $ownerId, 'release', $amount, 'withdrawal', $withdrawalId, $opts);
}

/**
 * Recognise a completed payout. The money was already removed from
 * `balance` at hold time, so this only increments total_withdrawn and
 * records the debit row.
 *
 * @return float balance after settlement
 */
function owner_wallet_settle(PDO $db, int $ownerId, float $amount, int $withdrawalId, array $opts = []): float
{
    $amount = round($amount, 2);
    $opts['delta_balance']   = 0.0;
    $opts['delta_withdrawn'] = $amount;
    $opts['withdrawal_id']   = $withdrawalId;
    return owner_wallet_mutate($db, $ownerId, 'debit', $amount, 'withdrawal', $withdrawalId, $opts);
}

/** Total currently reserved by pending / processing withdrawals. */
function owner_wallet_pending_hold(PDO $db, int $ownerId): float
{
    $stmt = $db->prepare("
        SELECT COALESCE(SUM(amount), 0) AS held
        FROM owner_withdrawals
        WHERE owner_id = :oid AND status IN ('pending', 'processing')
    ");
    $stmt->execute([':oid' => $ownerId]);
    return round((float) ($stmt->fetch()['held'] ?? 0), 2);
}

/**
 * Public balance summary. `available_balance` equals `balance` because a
 * pending withdrawal is already deducted from it at hold time;
 * `pending_hold` is reported separately for transparency.
 */
function owner_wallet_summary(PDO $db, int $ownerId): array
{
    $stmt = $db->prepare("SELECT balance, total_earned, total_withdrawn FROM owner_wallets WHERE owner_id = :oid");
    $stmt->execute([':oid' => $ownerId]);
    $row = $stmt->fetch() ?: [];
    $balance = round((float) ($row['balance'] ?? 0), 2);

    return [
        'balance'           => $balance,
        'available_balance' => $balance,
        'total_earned'      => round((float) ($row['total_earned'] ?? 0), 2),
        'total_withdrawn'   => round((float) ($row['total_withdrawn'] ?? 0), 2),
        'pending_hold'      => owner_wallet_pending_hold($db, $ownerId),
        'overdrawn'         => $balance < 0 ? round(-$balance, 2) : 0.0,
        'min_withdrawal'    => owner_wallet_min_amount(),
        'max_withdrawal'    => owner_wallet_max_amount(),
    ];
}

// ─── Earnings hook (called from helpers/payments.php) ─────────

/**
 * Credit the owner for every rent installment that a verified, captured
 * payment order actually paid.
 *
 * Called from payment_process_capture() INSIDE the capture transaction,
 * after payment_apply_ledger() has marked the installment(s) paid. Because
 * rent_generate_schedule() / rent_apply_paid() stamp `payment_order_id` on
 * exactly the installments the payment covered, the qualifying set is simply
 * "paid installments whose payment_order_id is this order".
 *
 * This is what structurally guarantees the earnings rules:
 *   * only status='paid' installments qualify (pending / overdue / waived
 *     never match),
 *   * the tenancy checkout amount mixes rent + deposit, but the deposit is
 *     not part of any installment's paid_amount, so it can never be credited,
 *   * tenancy_settlements and bookings.total_amount are never read.
 *
 * Idempotent: each installment is keyed by (source='rent_installment',
 * source_id=installment_id, kind='credit'), so a webhook retry cannot
 * double-credit - uk_owner_ledger_once rejects the second insert.
 *
 * @return int number of installments credited by this call
 */
function owner_wallet_credit_rent_paid(PDO $db, array $po, string $gatewayPaymentId, string $descriptionPrefix = 'Rent earned'): int
{
    $kind = (string) ($po['kind'] ?? '');
    if ($kind !== 'tenancy' && $kind !== 'rent_installment') {
        return 0; // only rent kinds produce owner earnings
    }
    $poId = (int) ($po['id'] ?? 0);
    if ($poId <= 0) {
        return 0;
    }

    // payment_orders.status='paid' is the AUTHORITATIVE signal. Re-read it
    // from the database instead of trusting the caller's array, because the
    // capture transaction may have updated the row after $po was fetched.
    $check = $db->prepare("SELECT status FROM payment_orders WHERE id = :id");
    $check->execute([':id' => $poId]);
    $status = $check->fetchColumn();
    if ($status !== 'paid') {
        error_log("[owner-wallet] credit skipped for payment_order #{$poId}: status is " . var_export($status, true) . ", expected 'paid'.");
        return 0;
    }

    $stmt = $db->prepare("
        SELECT ri.id, ri.tenancy_id, ri.month_number, ri.paid_amount, ri.amount,
               t.owner_id, p.title AS property_title
        FROM rent_installments ri
        JOIN tenancies t ON t.id = ri.tenancy_id
        LEFT JOIN properties p ON p.id = t.property_id
        WHERE ri.payment_order_id = :po
          AND ri.status = 'paid'
        ORDER BY ri.id
    ");
    $stmt->execute([':po' => $poId]);

    $credited = 0;
    foreach ($stmt->fetchAll() as $row) {
        $ownerId = (int) ($row['owner_id'] ?? 0);
        if ($ownerId <= 0) {
            continue;
        }
        // paid_amount is what the tenant actually paid for this installment
        // (rent + any collected late fee). Never falls back to a deposit.
        $amount = round((float) ($row['paid_amount'] ?? 0), 2);
        if ($amount <= 0) {
            continue;
        }

        owner_wallet_credit($db, $ownerId, $amount, 'rent_installment', (int) $row['id'], [
            'tenancy_id'         => (int) $row['tenancy_id'],
            'rent_installment_id' => (int) $row['id'],
            'payment_order_id'   => $poId,
            'gateway_payment_id' => $gatewayPaymentId !== '' ? $gatewayPaymentId : null,
            'description'        => sprintf(
                '%s - month %d%s (tenancy #%d)',
                $descriptionPrefix,
                (int) $row['month_number'],
                $row['property_title'] !== null ? ' - ' . $row['property_title'] : '',
                (int) $row['tenancy_id']
            ),
            'metadata'           => [
                'payment_order_kind' => $kind,
                'month_number'       => (int) $row['month_number'],
            ],
        ]);
        $credited++;
    }

    return $credited;
}

/**
 * Reverse the owner earnings for a fully refunded rent payment.
 *
 * The amounts are read from owner_ledger (the recorded 'credit' rows) rather
 * than from rent_installments, because payment_process_refund() reverts the
 * installment first - clearing paid_amount AND setting payment_order_id back
 * to NULL - before this reversal runs. Reading the ledger by its own immutable
 * payment_order_id therefore means the reversal always exactly offsets what
 * was actually credited, can never over- or under-reverse, and does not
 * depend on the ordering of the caller.
 *
 * Safety: a reversal is a 'debit' row under the SAME (source, source_id) as
 * the original credit, so uk_owner_ledger_once allows exactly one reversal
 * per credit. `balance` is allowed to go negative rather than being clamped,
 * so the wallet never disagrees with the ledger when the owner had already
 * spent the credit.
 *
 * @return int number of credits reversed by this call
 */
function owner_wallet_reverse_rent_paid(PDO $db, array $po, string $gatewayRefundId, string $gatewayPaymentId, float $refundAmount): int
{
    $kind = (string) ($po['kind'] ?? '');
    if ($kind !== 'tenancy' && $kind !== 'rent_installment') {
        return 0;
    }
    $poId = (int) ($po['id'] ?? 0);
    if ($poId <= 0) {
        return 0;
    }

    // Select the original credit rows straight out of the ledger. owner_ledger
    // is append-only, so these rows are permanent evidence of exactly what
    // was credited for this payment order.
    $stmt = $db->prepare("
        SELECT source_id, owner_id, amount, rent_installment_id, tenancy_id
        FROM owner_ledger
        WHERE payment_order_id = :po
          AND source = 'rent_installment'
          AND kind = 'credit'
        ORDER BY id
    ");
    $stmt->execute([':po' => $poId]);

    $reversed = 0;
    foreach ($stmt->fetchAll() as $row) {
        $ownerId       = (int) ($row['owner_id'] ?? 0);
        $installmentId = (int) ($row['source_id'] ?? 0);
        $tenancyId     = isset($row['tenancy_id']) && $row['tenancy_id'] !== null ? (int) $row['tenancy_id'] : null;
        $amount        = round((float) ($row['amount'] ?? 0), 2);
        if ($ownerId <= 0 || $amount <= 0 || $installmentId <= 0) {
            continue;
        }

        $ledgerId = isset($row['rent_installment_id']) && $row['rent_installment_id'] !== null
            ? (int) $row['rent_installment_id']
            : $installmentId;

        owner_wallet_debit($db, $ownerId, $amount, 'rent_installment', $installmentId, [
            'tenancy_id'         => $tenancyId,
            'rent_installment_id' => $ledgerId,
            'payment_order_id'   => $poId,
            'gateway_payment_id' => $gatewayPaymentId !== '' ? $gatewayPaymentId : null,
            'gateway_refund_id'  => $gatewayRefundId !== '' ? $gatewayRefundId : null,
            'description'        => 'Rent earnings reversed - rent payment refunded (tenancy #' . (int) $tenancyId . ')',
            'metadata'           => [
                'refund_id'      => $gatewayRefundId,
                'refund_amount'  => round($refundAmount, 2),
                'reason'         => 'rent_payment_refunded',
            ],
        ]);
        $reversed++;
    }

    return $reversed;
}

// ─── Admin audit trail ────────────────────────────────────────

/**
 * Record an admin state transition in admin_logs. Used for every owner
 * withdrawal lifecycle action and payout-account verification change, so the
 * operator identity is always attributable.
 */
function owner_admin_log(PDO $db, ?int $adminId, string $action, string $targetType, int $targetId, array $details): void
{
    try {
        $db->prepare("
            INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address, created_at)
            VALUES (:admin_id, :action, :target_type, :target_id, :details, :ip, NOW())
        ")->execute([
            ':admin_id'    => $adminId,
            ':action'      => $action,
            ':target_type' => $targetType,
            ':target_id'   => $targetId,
            ':details'     => json_encode($details, JSON_UNESCAPED_UNICODE),
            ':ip'          => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ]);
    } catch (Throwable $e) {
        // Never let the audit write break the transition it is recording.
        error_log('[owner-wallet] admin_logs insert failed: ' . $e->getMessage());
    }
}

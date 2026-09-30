<?php
/**
 * StayRent - Admin Owner Withdrawal Control (Phase 2)
 *
 * THE SINGLE SOURCE OF TRUTH for the admin-facing owner withdrawal state
 * machine. Both transports call into this file and nothing else:
 *
 *   1. /api/admin/owner-withdrawals.php  - JSON API, JWT + Auth::requireRole('admin')
 *      (the tested contract; also what any mobile/desktop client would call)
 *   2. /admin/api/owner_withdrawals.php  - admin-portal transport, PHP session + CSRF
 *      (what admin/pages/owner_withdrawals.php uses)
 *
 * Why two transports? The API layer authenticates exclusively by JWT
 * (Authorization: Bearer, or the HttpOnly stayrent_token cookie) and never
 * reads the admin portal's PHP session. The admin portal authenticates
 * exclusively by PHP session and never mints a JWT. So a page can talk to
 * exactly one of the two. Rather than duplicating the money-moving logic
 * (which is how the two implementations drift and double-pay), the lifecycle
 * lives here once and each transport only handles auth + serialisation.
 *
 * STATE MACHINE (enforced here, server-side, never trusted from the UI)
 *
 *        ┌──────────┐  approve/process  ┌────────────┐  complete  ┌───────────┐
 *        │ pending  │ ─────────────────► │ processing │ ──────────►│ completed │ (terminal)
 *        └────┬─────┘                    └─────┬──────┘   (reference_id
 *             │                                │            + remark required)
 *             │ cancel                          │ fail
 *             ▼                                ▼
 *        ┌───────────┐                    ┌──────────┐  (hold released)
 *        │ cancelled │ (terminal)         │  failed  │ (terminal)
 *        └───────────┘                    └──────────┘
 *
 *   cancel is also valid from processing, so:
 *        pending ──cancel──► cancelled      processing ──cancel──► cancelled
 *
 * MONEY SAFETY
 *   * request  -> owner_wallets.balance -= amount   + owner_ledger kind='hold'
 *     (done by the owner endpoint, api/owner-wallet/withdraw.php)
 *   * complete -> owner_wallets.total_withdrawn += amount + owner_ledger kind='debit'
 *     (the amount already left the balance at hold time, so balance is NOT
 *      touched again - otherwise the owner would be paid twice)
 *   * fail / cancel -> owner_wallets.balance += amount + owner_ledger kind='release'
 *   * Every action runs in ONE transaction that locks owner_withdrawals
 *     FOR UPDATE first and the owner wallet FOR UPDATE second - the same lock
 *     order the owner-facing endpoints use, so the two can never deadlock.
 *   * The status is re-read under the lock AND the UPDATE carries
 *     `WHERE id = :id AND status = :from_status`, so a replayed or concurrent
 *     transition loses the race at rowCount()==0 and is rejected with 409
 *     before any money moves.
 *   * uk_owner_ledger_once UNIQUE (source='withdrawal', source_id, kind) is the
 *     DB-level one-shot guard: a second hold/release/debit for the same
 *     withdrawal is impossible even if the application layer is bypassed.
 *   * Every transition writes an admin_logs row attributed to the acting admin.
 *
 * SENSITIVE DATA
 *   account_number / upi_id / ifsc_code are NEVER returned by this service, in
 *   any response, for any role, under any query parameter. Every projection
 *   goes through owner_wallet_public_withdrawal() / owner_wallet_public_account()
 *   which emit only masked_* fields. There is deliberately no unmasking
 *   escape hatch, no `?reveal=1`, and no admin-only raw field. A completed
 *   payout is reconciled against the owner's saved payout account out of band.
 */

require_once __DIR__ . '/owner_wallet.php';

/* Columns selected for a withdrawal row. Includes the RAW instrument because
   the masking helpers need it to build the masked projection; the raw values
   never leave this file. */
if (!defined('OWNER_WITHDRAWAL_COLUMNS')) {
    define('OWNER_WITHDRAWAL_COLUMNS',
        'w.id, w.owner_id, w.amount, w.status, w.payout_account_id, w.method, w.bank_name,
         w.account_holder, w.account_number, w.ifsc_code, w.upi_id, w.upi_holder,
         w.reference_id, w.admin_remark, w.admin_id, w.requested_at, w.processed_at'
    );
}

/**
 * A rejected admin request. Carries the HTTP status and optional per-field
 * errors so each transport can render it without re-deriving the rules.
 */
class OwnerWithdrawalAdminError extends RuntimeException
{
    public int $status;
    /** @var array<string,string> */
    public array $errors;

    public function __construct(string $message, int $status = 422, array $errors = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->errors = $errors;
    }
}

/**
 * The state machine, declared once. `from` is the set of statuses an action is
 * allowed to run from; `to` is the status it lands on.
 *
 * @return array<string, array{from: string[], to: string}>
 */
function owner_withdrawal_admin_state_map(): array
{
    return [
        'approve'  => ['from' => ['pending'],            'to' => 'processing'],
        'process'  => ['from' => ['pending'],            'to' => 'processing'],
        'complete' => ['from' => ['processing'],         'to' => 'completed'],
        'fail'     => ['from' => ['processing'],         'to' => 'failed'],
        'cancel'   => ['from' => ['pending', 'processing'], 'to' => 'cancelled'],
    ];
}

/** @return string[] Every status an admin action can be sent. */
function owner_withdrawal_admin_actions(): array
{
    return array_keys(owner_withdrawal_admin_state_map());
}

/** @return string[] Every status a withdrawal can be in. */
function owner_withdrawal_admin_statuses(): array
{
    return ['pending', 'processing', 'completed', 'failed', 'cancelled'];
}

/** @return string[] Payout methods a withdrawal can use. */
function owner_withdrawal_admin_methods(): array
{
    return ['bank', 'upi'];
}

/**
 * Validate a requested action's input BEFORE any row is locked.
 *
 * Ordering matters for the API contract: an unknown action is a 422, and a
 * complete/fail/cancel missing its required field is also a 422. The state
 * check is deliberately NOT done here - it needs the row lock.
 */
function owner_withdrawal_admin_validate(string $action, int $id, string $referenceId, string $adminRemark): void
{
    if (!in_array($action, owner_withdrawal_admin_actions(), true)) {
        throw new OwnerWithdrawalAdminError('Invalid action.', 422, [
            'action' => 'Invalid action. Allowed: ' . implode(', ', owner_withdrawal_admin_actions()) . '.',
        ]);
    }
    if ($id <= 0) {
        throw new OwnerWithdrawalAdminError('Validation failed.', 422, [
            'id' => 'A valid withdrawal id is required.',
        ]);
    }
    if ($action === 'complete' && $referenceId === '') {
        throw new OwnerWithdrawalAdminError('Validation failed.', 422, [
            'reference_id' => 'A reference/transaction ID is required when completing a withdrawal.',
        ]);
    }
    if (in_array($action, ['complete', 'fail', 'cancel'], true) && $adminRemark === '') {
        throw new OwnerWithdrawalAdminError('Validation failed.', 422, [
            'admin_remark' => 'A remark is required for this action.',
        ]);
    }
}

/**
 * Normalise + validate a filter set coming from a query string or a form post.
 * Unknown / malformed values are dropped rather than rejected, so a stale
 * bookmark can never 500 the page; an explicit `status=banana` is ignored.
 *
 * @return array{where: string[], params: array, status: ?string, owner_id: int,
 *               method: ?string, date_from: ?string, date_to: ?string}
 */
function owner_withdrawal_admin_build_filters(array $in): array
{
    $where  = [];
    $params = [];

    $status = trim((string) ($in['status'] ?? ''));
    $status = in_array($status, owner_withdrawal_admin_statuses(), true) ? $status : null;
    if ($status !== null) {
        $where[] = 'w.status = :status';
        $params[':status'] = $status;
    }

    $ownerId = (int) ($in['owner_id'] ?? 0);
    if ($ownerId > 0) {
        $where[] = 'w.owner_id = :owner_id';
        $params[':owner_id'] = $ownerId;
    }

    $method = strtolower(trim((string) ($in['method'] ?? '')));
    $method = in_array($method, owner_withdrawal_admin_methods(), true) ? $method : null;
    if ($method !== null) {
        $where[] = 'w.method = :method';
        $params[':method'] = $method;
    }

    // Date range on requested_at. A bare Y-m-dd is widened to the whole day so
    // "to = 2026-09-29" includes everything requested on the 29th.
    $dateFrom = owner_withdrawal_admin_parse_date($in['date_from'] ?? null, false);
    if ($dateFrom !== null) {
        $where[] = 'w.requested_at >= :date_from';
        $params[':date_from'] = $dateFrom;
    }
    $dateTo = owner_withdrawal_admin_parse_date($in['date_to'] ?? null, true);
    if ($dateTo !== null) {
        $where[] = 'w.requested_at <= :date_to';
        $params[':date_to'] = $dateTo;
    }

    return [
        'where'     => $where,
        'params'    => $params,
        'status'    => $status,
        'owner_id'  => $ownerId,
        'method'    => $method,
        'date_from' => $dateFrom,
        'date_to'   => $dateTo,
    ];
}

/**
 * Accept 'YYYY-MM-DD' or 'YYYY-MM-DD HH:MM[:SS]'. Returns a timestamp string for
 * SQL, or null when the input is absent/unparseable. $endOfDay widens a bare
 * date to 23:59:59 so an inclusive range works the way an admin expects.
 */
function owner_withdrawal_admin_parse_date($raw, bool $endOfDay = false): ?string
{
    $v = trim((string) $raw);
    if ($v === '') {
        return null;
    }
    $isBare     = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
    $isDatetime = (bool) preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $v);
    $hasSeconds = (bool) preg_match('/:\d{2}$/', $v);
    $fmt = $isBare ? 'Y-m-d' : ($isDatetime ? 'Y-m-d H:i' : 'Y-m-d H:i:s');
    $d = DateTime::createFromFormat($fmt, $isBare ? $v : str_replace('T', ' ', $v));
    $errors = DateTime::getLastErrors();
    if (!$d || (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
        return null;
    }
    /* createFromFormat fills missing parts from the CURRENT clock, so pin the
       time down explicitly: a bare date begins at 00:00:00 and, when the range
       is end-of-day, closes at 23:59:59; a minute-precision input has zero
       seconds. Without this, `date_from=2026-09-29` would silently exclude
       every row requested before the exact current second. */
    if ($isBare) {
        $d->setTime($endOfDay ? 23 : 0, $endOfDay ? 59 : 0, $endOfDay ? 59 : 0);
    } elseif (!$hasSeconds) {
        $d->setTime((int) $d->format('H'), (int) $d->format('i'), 0);
    }
    return $d->format('Y-m-d H:i:s');
}

/** Build a masked, admin-safe list item from a joined withdrawal row. */
function owner_withdrawal_admin_list_item(array $r): array
{
    $item = owner_wallet_public_withdrawal($r);
    $item['owner_id']   = (int) $r['owner_id'];
    $item['owner_name'] = $r['owner_name'] ?? null;
    $item['owner_email'] = $r['owner_email'] ?? null;
    $item['owner_phone'] = $r['owner_phone'] ?? null;
    $item['admin_id']   = isset($r['admin_id']) && $r['admin_id'] !== null ? (int) $r['admin_id'] : null;
    return $item;
}

/**
 * Paginated list + a status summary scoped to the SAME filter, so the stat
 * cards always describe exactly the rows on screen.
 */
function owner_withdrawal_admin_list(PDO $db, array $in): array
{
    $f = owner_withdrawal_admin_build_filters($in);
    $clause = $f['where'] ? ('WHERE ' . implode(' AND ', $f['where'])) : '';

    $page    = max(1, (int) ($in['page'] ?? 1));
    $perPage = min(100, max(1, (int) ($in['per_page'] ?? 20)));
    $offset  = ($page - 1) * $perPage;

    $count = $db->prepare("SELECT COUNT(*) FROM owner_withdrawals w {$clause}");
    $count->execute($f['params']);
    $total = (int) $count->fetchColumn();
    $pages = (int) ceil($total / $perPage);

    $stmt = $db->prepare("
        SELECT " . OWNER_WITHDRAWAL_COLUMNS . ",
               u.full_name AS owner_name, u.email AS owner_email, u.phone AS owner_phone
        FROM owner_withdrawals w
        LEFT JOIN users u ON u.id = w.owner_id
        {$clause}
        ORDER BY w.id DESC
        LIMIT {$perPage} OFFSET {$offset}
    ");
    $stmt->execute($f['params']);
    $rows = $stmt->fetchAll();

    // Per-status counts + amounts for the summary tiles, same filter.
    $sum = $db->prepare("
        SELECT w.status, COUNT(*) AS c, COALESCE(SUM(w.amount), 0) AS amt
        FROM owner_withdrawals w {$clause}
        GROUP BY w.status
    ");
    $sum->execute($f['params']);
    $summary = [];
    $totalAmount = 0.0;
    foreach ($sum->fetchAll() as $s) {
        $st = (string) $s['status'];
        $summary[$st] = ['count' => (int) $s['c'], 'amount' => round((float) $s['amt'], 2)];
        $totalAmount += (float) $s['amt'];
    }

    return [
        'withdrawals' => array_map('owner_withdrawal_admin_list_item', $rows),
        'summary'     => $summary,
        'total_amount' => round($totalAmount, 2),
        'pagination'  => [
            'current_page' => $page,
            'per_page'     => $perPage,
            'total_items'  => $total,
            'total_pages'  => $pages,
            'has_next'     => $page < $pages,
            'has_prev'     => $page > 1,
        ],
        'filters' => [
            'status'    => $f['status'],
            'owner_id'  => $f['owner_id'] ?: null,
            'method'    => $f['method'],
            'date_from' => $f['date_from'],
            'date_to'   => $f['date_to'],
        ],
    ];
}

/** Headline numbers for the stat cards (unfiltered, all-time). */
function owner_withdrawal_admin_overview(PDO $db): array
{
    $row = $db->query("
        SELECT
            COUNT(*)                                                        AS total_requests,
            COUNT(*) FILTER (WHERE status IN ('pending','processing'))      AS open_requests,
            COALESCE(SUM(amount) FILTER (WHERE status IN ('pending','processing')), 0) AS pending_hold,
            COALESCE(SUM(amount) FILTER (WHERE status = 'completed'), 0)     AS total_paid
        FROM owner_withdrawals
    ")->fetch() ?: [];

    $wallets = $db->query("
        SELECT COALESCE(SUM(balance), 0)          AS total_balance,
               COALESCE(SUM(total_earned), 0)     AS total_earned,
               COALESCE(SUM(total_withdrawn), 0)  AS total_withdrawn,
               COALESCE(SUM(balance) FILTER (WHERE balance < 0), 0) AS total_overdrawn
        FROM owner_wallets
    ")->fetch() ?: [];

    return [
        'total_requests'  => (int) ($row['total_requests'] ?? 0),
        'open_requests'   => (int) ($row['open_requests'] ?? 0),
        'pending_hold'    => round((float) ($row['pending_hold'] ?? 0), 2),
        'total_paid'      => round((float) ($row['total_paid'] ?? 0), 2),
        'total_balance'   => round((float) ($wallets['total_balance'] ?? 0), 2),
        'total_earned'    => round((float) ($wallets['total_earned'] ?? 0), 2),
        'total_withdrawn' => round((float) ($wallets['total_withdrawn'] ?? 0), 2),
        'total_overdrawn' => round((float) ($wallets['total_overdrawn'] ?? 0), 2),
    ];
}

/**
 * Full detail for one withdrawal: the masked withdrawal, the owner, the linked
 * payout account (masked, incl. its verification state so the admin can verify
 * it from this page) and the ledger trail for this withdrawal.
 */
function owner_withdrawal_admin_detail(PDO $db, int $id): array
{
    $stmt = $db->prepare("
        SELECT " . OWNER_WITHDRAWAL_COLUMNS . ",
               u.full_name AS owner_name, u.email AS owner_email, u.phone AS owner_phone,
               u.is_verified AS owner_is_verified
        FROM owner_withdrawals w
        LEFT JOIN users u ON u.id = w.owner_id
        WHERE w.id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new OwnerWithdrawalAdminError('Withdrawal request not found.', 404);
    }

    $ownerStmt = $db->prepare("SELECT id, full_name, email, phone, is_verified FROM users WHERE id = :id");
    $ownerStmt->execute([':id' => (int) $row['owner_id']]);
    $ownerRow = $ownerStmt->fetch() ?: [];

    // The payout account the withdrawal was snapshotted from, so the admin can
    // see whether the instrument behind this request is (still) verified.
    $account = null;
    if ($row['payout_account_id'] !== null) {
        $aStmt = $db->prepare("
            SELECT id, method, label, is_default, is_verified, verified_at, is_active,
                   bank_name, account_holder, account_number, ifsc_code, upi_id, upi_holder
            FROM owner_payout_accounts WHERE id = :id
        ");
        $aStmt->execute([':id' => (int) $row['payout_account_id']]);
        $aRow = $aStmt->fetch();
        if ($aRow) {
            $account = owner_wallet_public_account($aRow);
        }
    }

    // The owner's current wallet snapshot, so the admin can sanity-check that
    // the hold is actually reflected before releasing/completing.
    $wStmt = $db->prepare("SELECT balance, total_earned, total_withdrawn FROM owner_wallets WHERE owner_id = :id");
    $wStmt->execute([':id' => (int) $row['owner_id']]);
    $wallet = $wStmt->fetch() ?: null;

    $led = $db->prepare("
        SELECT kind, amount, balance_after, created_at
        FROM owner_ledger WHERE source = 'withdrawal' AND source_id = :sid ORDER BY id
    ");
    $led->execute([':sid' => $id]);

    return [
        'withdrawal' => owner_withdrawal_admin_list_item($row) + [
            'owner_is_verified' => (bool) ($ownerRow['is_verified'] ?? false),
        ],
        'owner' => [
            'id'           => (int) ($ownerRow['id'] ?? 0),
            'full_name'    => $ownerRow['full_name'] ?? null,
            'email'        => $ownerRow['email'] ?? null,
            'phone'        => $ownerRow['phone'] ?? null,
            'is_verified'  => (bool) ($ownerRow['is_verified'] ?? false),
        ],
        'payout_account' => $account,
        'owner_wallet'   => $wallet ? [
            'balance'         => (float) $wallet['balance'],
            'total_earned'    => (float) $wallet['total_earned'],
            'total_withdrawn' => (float) $wallet['total_withdrawn'],
        ] : null,
        'ledger' => array_map(fn($l) => [
            'kind'          => (string) $l['kind'],
            'amount'        => (float) $l['amount'],
            'balance_after' => (float) $l['balance_after'],
            'created_at'    => $l['created_at'],
        ], $led->fetchAll()),
    ];
}

/**
 * Run ONE admin lifecycle transition. Owns its own transaction.
 *
 * @throws OwnerWithdrawalAdminError on any rejection (404 / 409 / 422)
 * @return array{id:int,status:string,amount:float,new_balance:?float,from:string}
 */
function owner_withdrawal_admin_apply(PDO $db, int $adminId, string $action, int $id, string $referenceId, string $adminRemark): array
{
    owner_withdrawal_admin_validate($action, $id, $referenceId, $adminRemark);
    $map = owner_withdrawal_admin_state_map();
    $rule = $map[$action];

    $inTx = false;
    try {
        $db->beginTransaction();
        $inTx = true;

        // 1. Lock the withdrawal row, 2. lock the owner wallet. Same order as
        //    the owner-facing endpoints, so the two cannot deadlock.
        $stmt = $db->prepare("SELECT " . OWNER_WITHDRAWAL_COLUMNS . " FROM owner_withdrawals w WHERE w.id = :id FOR UPDATE");
        $stmt->execute([':id' => $id]);
        $wd = $stmt->fetch();

        if (!$wd) {
            throw new OwnerWithdrawalAdminError('Withdrawal request not found.', 404);
        }

        $fromStatus = (string) $wd['status'];

        // Re-check the transition under the lock. This is the real replay guard:
        // a second complete on an already-completed row never reaches the money.
        if (!in_array($fromStatus, $rule['from'], true)) {
            throw new OwnerWithdrawalAdminError(
                sprintf(
                    'Cannot %s: a withdrawal can only be %sed from "%s" (current: %s).',
                    $action,
                    $action,
                    implode('" or "', $rule['from']),
                    $fromStatus
                ),
                409
            );
        }

        $ownerId    = (int) $wd['owner_id'];
        $amount     = round((float) $wd['amount'], 2);
        $newBalance = null;

        if (in_array($action, ['fail', 'cancel'], true)) {
            // Give the held amount back, exactly once.
            $newBalance = owner_wallet_release($db, $ownerId, $amount, $id, [
                'description' => 'Withdrawal #' . $id . ' released (' . $action . ')',
                'metadata'    => ['admin_id' => $adminId, 'reason' => $action],
            ]);
        } elseif ($action === 'complete') {
            // The amount already left the balance at hold time. Only recognise
            // the payout and bump total_withdrawn; owner_wallet_settle()
            // re-locks the wallet FOR UPDATE so this is exactly-once.
            $newBalance = owner_wallet_settle($db, $ownerId, $amount, $id, [
                'description' => 'Withdrawal #' . $id . ' completed',
                'metadata'    => ['admin_id' => $adminId, 'reference_id' => $referenceId],
            ]);
        }

        // approve/process move no money - the hold was already taken at request
        // time - so they only flip the status.
        if ($action === 'complete') {
            $upd = $db->prepare("
                UPDATE owner_withdrawals
                SET status = 'completed', reference_id = :ref, admin_remark = :remark,
                    admin_id = :admin_id, processed_at = NOW()
                WHERE id = :id AND status = :from_status
            ");
            $upd->execute([
                ':ref' => $referenceId, ':remark' => $adminRemark,
                ':admin_id' => $adminId, ':id' => $id, ':from_status' => $fromStatus,
            ]);
        } else {
            $upd = $db->prepare("
                UPDATE owner_withdrawals
                SET status = :to, admin_remark = :remark, admin_id = :admin_id,
                    processed_at = NOW()
                WHERE id = :id AND status = :from_status
            ");
            $upd->execute([
                ':to' => $rule['to'],
                ':remark' => $adminRemark !== '' ? $adminRemark : ($wd['admin_remark'] ?: null),
                ':admin_id' => $adminId, ':id' => $id, ':from_status' => $fromStatus,
            ]);
        }

        if ($upd->rowCount() === 0) {
            // Lost a race against a concurrent transition. Nothing moved.
            throw new OwnerWithdrawalAdminError('This withdrawal was already processed.', 409);
        }

        owner_admin_log($db, $adminId, 'owner_withdrawal_' . $action, 'owner_withdrawal', $id, [
            'owner_id'      => $ownerId,
            'from'          => $fromStatus,
            'to'            => $rule['to'],
            'amount'        => $amount,
            'method'        => (string) $wd['method'],
            'reference_id'  => $referenceId !== '' ? $referenceId : null,
            'admin_remark'  => $adminRemark !== '' ? $adminRemark : null,
            'balance_after' => $newBalance,
        ]);

        $db->commit();
        $inTx = false;

        return [
            'id'          => $id,
            'status'      => $rule['to'],
            'amount'      => $amount,
            'new_balance' => $newBalance,
            'from'        => $fromStatus,
        ];
    } catch (OwnerWithdrawalAdminError $e) {
        if ($inTx && $db->inTransaction()) { $db->rollBack(); }
        throw $e;
    } catch (Throwable $e) {
        if ($inTx && $db->inTransaction()) { $db->rollBack(); }
        throw $e;
    }
}

/**
 * Verify / un-verify an owner's payout account. Also owns its transaction and
 * writes an admin_logs row. Used by both transports.
 */
function owner_withdrawal_admin_set_account_verified(PDO $db, int $adminId, int $accountId, bool $verified): array
{
    if ($accountId <= 0) {
        throw new OwnerWithdrawalAdminError('Validation failed.', 422, [
            'payout_account_id' => 'A valid payout account id is required.',
        ]);
    }

    $inTx = false;
    try {
        $db->beginTransaction();
        $inTx = true;

        $stmt = $db->prepare("SELECT id, owner_id, method FROM owner_payout_accounts WHERE id = :id FOR UPDATE");
        $stmt->execute([':id' => $accountId]);
        $acc = $stmt->fetch();
        if (!$acc) {
            throw new OwnerWithdrawalAdminError('Payout account not found.', 404);
        }

        $db->prepare("
            UPDATE owner_payout_accounts
            SET is_verified = :v, verified_by = :vid, verified_at = NOW()
            WHERE id = :id
        ")->execute([':v' => $verified ? 1 : 0, ':vid' => $adminId, ':id' => $accountId]);

        owner_admin_log($db, $adminId, $verified ? 'owner_payout_account_verify' : 'owner_payout_account_unverify',
            'owner_payout_account', $accountId, [
                'owner_id' => (int) $acc['owner_id'],
                'method'   => (string) $acc['method'],
            ]);

        $db->commit();
        $inTx = false;

        return ['payout_account_id' => $accountId, 'is_verified' => $verified];
    } catch (OwnerWithdrawalAdminError $e) {
        if ($inTx && $db->inTransaction()) { $db->rollBack(); }
        throw $e;
    } catch (Throwable $e) {
        if ($inTx && $db->inTransaction()) { $db->rollBack(); }
        throw $e;
    }
}

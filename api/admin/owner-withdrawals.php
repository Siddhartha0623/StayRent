<?php
/**
 * StayRent API - Admin Owner Withdrawals (Phase 2)
 *
 * Auth: Admin only (Auth::requireRole('admin')), bearer JWT.
 *
 * This endpoint is a THIN TRANSPORT. Every rule - the state machine, the money
 * movement, the locking order, the masking, the filters - lives in
 * api/helpers/owner_withdrawal_admin.php, which is shared with the admin
 * portal's session transport (admin/api/owner_withdrawals.php). Nothing about
 * the lifecycle is decided here, so the two transports cannot drift.
 *
 * GET  /api/admin/owner-withdrawals.php
 *      -> paginated list (instruments MASKED) + status summary + overview
 *   ?id=123
 *      -> one request in detail: withdrawal + owner + payout account + ledger
 *
 * Filters (all optional, combinable):
 *   status     pending | processing | completed | failed | cancelled
 *   owner_id   numeric users.id
 *   method     bank | upi
 *   date_from  YYYY-MM-DD or 'YYYY-MM-DD HH:MM'  (requested_at >=)
 *   date_to    YYYY-MM-DD or 'YYYY-MM-DD HH:MM'  (requested_at <=, a bare
 *              date widens to 23:59:59 so the range is inclusive)
 *   page       1-based
 *   per_page   1..100 (default 20)
 *
 * POST /api/admin/owner-withdrawals.php
 *   approve  { "action": "approve",  "id": 123 }                       pending  -> processing
 *   process  { "action": "process",  "id": 123 }                       pending  -> processing (alias)
 *   complete { "action": "complete", "id": 123, "reference_id": "...",
 *              "admin_remark": "..." }                                 processing -> completed
 *   fail     { "action": "fail",     "id": 123, "admin_remark": "..." } processing -> failed
 *   cancel   { "action": "cancel",   "id": 123, "admin_remark": "..." } pending|processing -> cancelled
 *   verify_account   { "action": "verify_account",   "payout_account_id": 5 }
 *   unverify_account { "action": "unverify_account", "payout_account_id": 5 }
 *
 * The state machine is enforced server-side under a row lock; the `action`
 * value sent by any client is re-validated against the withdrawal's CURRENT
 * status, so a stale or forged UI action can never move money.
 *
 * SENSITIVE DATA: account_number / upi_id / ifsc_code are never returned here
 * or anywhere else, for any role, under any query parameter. Only the
 * masked_* projections are serialised, and there is deliberately no unmasking
 * escape hatch (no ?reveal=1, no admin-only raw field). A completed payout is
 * reconciled against the owner's saved payout account out of band.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../helpers/owner_withdrawal_admin.php';

$user = Auth::requireRole('admin');
$adminId = (int) $user['id'];
$db = db();

/** Map a domain rejection onto the right HTTP responder, then stop. */
$reject = function (OwnerWithdrawalAdminError $e): void {
    if ($e->errors) {
        sendValidationErrors($e->errors, $e->getMessage());
    }
    if ($e->status === 404) {
        sendNotFound($e->getMessage());
    }
    sendError($e->getMessage(), $e->status);
};

$dbFail = function (PDOException $e): void {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to process owner withdrawal request.');
    }
};

/* ═══ GET ═══════════════════════════════════════════════════ */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $id = (int) ($_GET['id'] ?? 0);

    try {
        if ($id > 0) {
            sendSuccess(
                owner_withdrawal_admin_detail($db, $id),
                'Withdrawal request retrieved successfully.'
            );
        }

        $data = owner_withdrawal_admin_list($db, $_GET);
        $data['overview'] = owner_withdrawal_admin_overview($db);
        sendSuccess($data, 'Owner withdrawals retrieved successfully.');

    } catch (OwnerWithdrawalAdminError $e) {
        $reject($e);
    } catch (PDOException $e) {
        $dbFail($e);
    }
    return;
}

/* ═══ POST ══════════════════════════════════════════════════ */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    sendError('Method not allowed', 405);
}

$input       = getJsonInput();
$action      = trim((string) ($input['action'] ?? ''));
$id          = (int) ($input['id'] ?? 0);
$referenceId = trim((string) ($input['reference_id'] ?? ''));
$adminRemark = trim((string) ($input['admin_remark'] ?? ''));

/* ─── Payout-account verification ──────────────────────────── */
if (in_array($action, ['verify_account', 'unverify_account'], true)) {
    try {
        $result = owner_withdrawal_admin_set_account_verified(
            $db,
            $adminId,
            (int) ($input['payout_account_id'] ?? 0),
            $action === 'verify_account'
        );
        sendSuccess(
            $result,
            $action === 'verify_account'
                ? 'Payout account verified.'
                : 'Payout account verification revoked.'
        );
    } catch (OwnerWithdrawalAdminError $e) {
        $reject($e);
    } catch (PDOException $e) {
        $dbFail($e);
    }
    return;
}

/* ─── Withdrawal lifecycle ──────────────────────────────────── */
try {
    $result = owner_withdrawal_admin_apply($db, $adminId, $action, $id, $referenceId, $adminRemark);

    $past = [
        'approve'  => 'approved',
        'process'  => 'moved to processing',
        'complete' => 'completed',
        'fail'     => 'failed',
        'cancel'   => 'cancelled',
    ][$action] ?? $action;

    sendSuccess($result, "Withdrawal request {$past} successfully.");

} catch (OwnerWithdrawalAdminError $e) {
    $reject($e);
} catch (PDOException $e) {
    $dbFail($e);
} catch (Throwable $e) {
    if (APP_DEBUG) {
        sendServerError('Error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to process owner withdrawal request.');
    }
}

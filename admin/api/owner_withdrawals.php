<?php
/**
 * StayRent Admin - Owner Withdrawals (session transport)
 *
 * This is the transport used by admin/pages/owner_withdrawals.php. It
 * authenticates with the admin portal's PHP session + CSRF token, exactly like
 * every other admin/api/* endpoint, because the JWT API layer (api/*) never
 * reads the admin session and the admin portal never mints a JWT.
 *
 * It is a THIN transport: the state machine, money movement, locking, masking
 * and filters all live in api/helpers/owner_withdrawal_admin.php, shared with
 * /api/admin/owner-withdrawals.php. This file only does auth + serialisation,
 * so the browser and the API can never disagree about what a valid transition
 * is.
 *
 * GET  ?id=123                 -> one withdrawal in detail (instruments MASKED)
 * GET  ?status=&owner_id=&method=&date_from=&date_to=&page=&per_page=
 *                             -> paginated list + summary + overview
 * POST action=approve|process|complete|fail|cancel
 *      id, reference_id, admin_remark
 * POST action=verify_account|unverify_account
 *      payout_account_id
 *
 * Responses mirror the JWT API's shape (success/message/data) so the page's
 * rendering code is identical whichever transport it talks to.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../../api/helpers/owner_withdrawal_admin.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_samesite', 'Strict');
    session_start();
}

header('Content-Type: application/json');

/* Session guard. Mirrors admin/auth/check_auth.php exactly (same keys, same
   30 minute idle timeout) so this endpoint cannot be more permissive than the
   page that links to it. The session cookie alone is not enough for a state
   change, so CSRF is additionally enforced on every POST below. */
if (!isset($_SESSION['admin_id']) || ($_SESSION['admin_role'] ?? '') !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Please sign in again.']);
    exit;
}
if (isset($_SESSION['login_time']) && time() - (int) $_SESSION['login_time'] > 1800) {
    session_unset();
    session_destroy();
    echo json_encode(['success' => false, 'message' => 'Your session expired. Please sign in again.']);
    exit;
}
$_SESSION['login_time'] = time();

$adminId = (int) $_SESSION['admin_id'];
$db      = db();
$method  = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$fail = function (string $message, int $status = 400): void {
    http_response_code($status);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
};

$ok = function (array $data, string $message): void {
    echo json_encode(['success' => true, 'message' => $message, 'data' => $data]);
    exit;
};

/** Turn a domain rejection into the portal's JSON error shape. */
$reject = function (OwnerWithdrawalAdminError $e) use ($fail): void {
    $payload = ['success' => false, 'message' => $e->getMessage()];
    if ($e->errors) {
        $payload['errors'] = $e->errors;
    }
    http_response_code($e->status);
    echo json_encode($payload);
    exit;
};

/* ═══ GET ═══════════════════════════════════════════════════ */
if ($method === 'GET') {
    try {
        $id = (int) ($_GET['id'] ?? 0);
        if ($id > 0) {
            $ok(owner_withdrawal_admin_detail($db, $id), 'Withdrawal request retrieved successfully.');
        }

        $data = owner_withdrawal_admin_list($db, $_GET);
        $data['overview'] = owner_withdrawal_admin_overview($db);
        $ok($data, 'Owner withdrawals retrieved successfully.');

    } catch (OwnerWithdrawalAdminError $e) {
        $reject($e);
    } catch (Throwable $e) {
        error_log('[admin/owner_withdrawals] ' . $e->getMessage());
        $fail('Failed to load owner withdrawals.', 500);
    }
}

/* ═══ POST ══════════════════════════════════════════════════ */
if ($method !== 'POST') {
    $fail('Method not allowed', 405);
}

/* CSRF is mandatory for every state change. */
validateCsrfToken();

$in = array_merge($_GET, $_POST);

$action      = trim((string) ($in['action'] ?? ''));
$id          = (int) ($in['id'] ?? 0);
$referenceId = trim((string) ($in['reference_id'] ?? ''));
$adminRemark = trim((string) ($in['admin_remark'] ?? ''));

try {
    if (in_array($action, ['verify_account', 'unverify_account'], true)) {
        $result = owner_withdrawal_admin_set_account_verified(
            $db,
            $adminId,
            (int) ($in['payout_account_id'] ?? 0),
            $action === 'verify_account'
        );
        $ok(
            $result,
            $action === 'verify_account'
                ? 'Payout account verified.'
                : 'Payout account verification revoked.'
        );
    }

    $result = owner_withdrawal_admin_apply($db, $adminId, $action, $id, $referenceId, $adminRemark);

    $past = [
        'approve'  => 'approved',
        'process'  => 'moved to processing',
        'complete' => 'completed',
        'fail'     => 'failed',
        'cancel'   => 'cancelled',
    ][$action] ?? $action;

    $ok($result, "Withdrawal request {$past} successfully.");

} catch (OwnerWithdrawalAdminError $e) {
    $reject($e);
} catch (Throwable $e) {
    error_log('[admin/owner_withdrawals] ' . $e->getMessage());
    $fail('Failed to process owner withdrawal request.', 500);
}

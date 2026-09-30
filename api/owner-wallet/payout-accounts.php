<?php
/**
 * StayRent API - Owner Payout Accounts
 *
 * GET    /api/owner-wallet/payout-accounts.php
 *           -> the authenticated owner's bank / UPI instruments (masked)
 * POST   /api/owner-wallet/payout-accounts.php
 *           -> add a new instrument. The first one becomes the default.
 *           { "method": "bank",
 *             "bank_name": "...", "account_holder": "...",
 *             "account_number": "...", "ifsc_code": "...",
 *             "label": "Home account" }
 *           { "method": "upi", "upi_id": "name@bank", "upi_holder": "...",
 *             "label": "GPay" }
 * PUT    /api/owner-wallet/payout-accounts.php
 *           -> make one instrument the default   { "id": 12 }
 * DELETE /api/owner-wallet/payout-accounts.php
 *           -> deactivate one instrument         { "id": 12 }
 *
 * Auth: Owner only.
 *
 * SECURITY: the full account_number / upi_id / ifsc_code are stored but are
 * NEVER echoed back. Every response is built from owner_wallet_public_account()
 * which only emits masked_account_number / masked_upi_id / masked_ifsc. A
 * withdrawal request snapshots the instrument so later edits can never rewrite
 * payout history.
 *
 * A new instrument starts is_verified = FALSE. An admin must verify it via
 * api/admin/owner-withdrawals.php (action=verify_account) before it can be used
 * for a withdrawal.
 */

require_once __DIR__ . '/../bootstrap.php';

$user = Auth::requireRole('owner');
$uid  = (int) $user['id'];
$db   = db();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    switch ($method) {

        /* ─── GET: list the owner's instruments (masked) ─────────── */
        case 'GET': {
            $stmt = $db->prepare("
                SELECT id, method, bank_name, account_holder, account_number, ifsc_code,
                       upi_id, upi_holder, label, is_default, is_verified, verified_at,
                       is_active, created_at
                FROM owner_payout_accounts
                WHERE owner_id = :uid
                ORDER BY is_default DESC, id DESC
            ");
            $stmt->execute([':uid' => $uid]);

            $accounts = array_map('owner_wallet_public_account', $stmt->fetchAll());

            sendSuccess([
                'accounts'   => $accounts,
                'total'      => count($accounts),
                'can_withdraw_with' => $user['is_verified'],
            ], 'Payout accounts retrieved successfully.');
        }

        /* ─── POST: add an instrument ────────────────────────────── */
        case 'POST': {
            rateLimit('owner_payout_account_add', 10, 3600);

            $input = getJsonInput();

            $type   = strtolower(trim((string) ($input['method'] ?? '')));
            $label  = trim((string) ($input['label'] ?? ''));
            $errors = [];

            if (!in_array($type, ['bank', 'upi'], true)) {
                $errors['method'] = 'Method must be bank or upi.';
            }
            if ($label !== '' && mb_strlen($label) > 60) {
                $errors['label'] = 'Label must be 60 characters or fewer.';
            }

            $bankName  = trim((string) ($input['bank_name'] ?? ''));
            $holder    = trim((string) ($input['account_holder'] ?? ''));
            $accountNo = preg_replace('/\s+/', '', trim((string) ($input['account_number'] ?? '')));
            $ifsc      = strtoupper(trim((string) ($input['ifsc_code'] ?? '')));
            $upiId     = strtolower(trim((string) ($input['upi_id'] ?? '')));
            $upiHolder = trim((string) ($input['upi_holder'] ?? ''));

            if ($type === 'bank') {
                if ($bankName === '')                 { $errors['bank_name'] = 'Bank name is required.'; }
                if ($holder === '')                   { $errors['account_holder'] = 'Account holder name is required.'; }
                if (!preg_match('/^[0-9]{6,20}$/', (string) $accountNo)) {
                    $errors['account_number'] = 'Account number must be 6 to 20 digits.';
                }
                if (!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
                    $errors['ifsc_code'] = 'Invalid IFSC code (expected e.g. SBIN0001234).';
                }
            } elseif ($type === 'upi') {
                if (!preg_match('/^[a-z0-9._-]+@[a-z][a-z0-9._-]*$/', $upiId)) {
                    $errors['upi_id'] = 'Invalid UPI VPA format (expected user@provider).';
                }
                if ($upiHolder === '') { $errors['upi_holder'] = 'Account holder name is required.'; }
            }

            if ($errors) {
                sendValidationErrors($errors);
            }

            $db->beginTransaction();

            $cnt = $db->prepare("SELECT COUNT(*) FROM owner_payout_accounts WHERE owner_id = :uid AND is_active = TRUE");
            $cnt->execute([':uid' => $uid]);
            $activeCount = (int) $cnt->fetchColumn();
            if ($activeCount >= 5) {
                $db->rollBack();
                sendError('You can save at most 5 payout accounts.', 422);
            }

            // The very first instrument is the default automatically.
            $isFirst = ($activeCount === 0);
            if ($isFirst) {
                $db->prepare("UPDATE owner_payout_accounts SET is_default = FALSE WHERE owner_id = :uid AND is_default = TRUE")
                    ->execute([':uid' => $uid]);
            }

            $ins = $db->prepare("
                INSERT INTO owner_payout_accounts
                    (owner_id, method, bank_name, account_holder, account_number, ifsc_code,
                     upi_id, upi_holder, label, is_default, is_verified, is_active, created_at, updated_at)
                VALUES
                    (:uid, :method, :bank, :holder, :acc, :ifsc,
                     :upi, :upi_holder, :label, :is_default, FALSE, TRUE, NOW(), NOW())
                RETURNING id
            ");
            $ins->execute([
                ':uid'        => $uid,
                ':method'     => $type,
                ':bank'       => $type === 'bank' ? $bankName : null,
                ':holder'     => $type === 'bank' ? $holder : null,
                ':acc'        => $type === 'bank' ? $accountNo : null,
                ':ifsc'       => $type === 'bank' ? $ifsc : null,
                ':upi'        => $type === 'upi' ? $upiId : null,
                ':upi_holder' => $type === 'upi' ? $upiHolder : null,
                ':label'      => $label !== '' ? $label : null,
                // Cast to int, NOT a PHP bool: PDO_PGSQL binds PHP `false` as
                // an empty string, which PostgreSQL rejects for a boolean
                // column with 22P02 "invalid input syntax for type boolean".
                ':is_default' => (int) $isFirst,
            ]);
            $newId = (int) $ins->fetchColumn();

            $row = $db->prepare("
                SELECT id, method, bank_name, account_holder, account_number, ifsc_code,
                       upi_id, upi_holder, label, is_default, is_verified, verified_at,
                       is_active, created_at
                FROM owner_payout_accounts WHERE id = :id
            ");
            $row->execute([':id' => $newId]);

            $db->commit();

            sendCreated(
                owner_wallet_public_account($row->fetch()),
                'Payout account added. It must be verified by an admin before it can be used for a withdrawal.'
            );
        }

        /* ─── PUT: set the default instrument ────────────────────── */
        case 'PUT': {
            $input = getJsonInput();
            $id    = (int) ($input['id'] ?? 0);
            if ($id <= 0) {
                sendValidationErrors(['id' => 'A valid payout account id is required.']);
            }

            $db->beginTransaction();

            $own = $db->prepare("SELECT id, is_active FROM owner_payout_accounts WHERE id = :id AND owner_id = :uid FOR UPDATE");
            $own->execute([':id' => $id, ':uid' => $uid]);
            $account = $own->fetch();
            if (!$account) {
                $db->rollBack();
                sendNotFound('Payout account not found.');
            }
            if (!$account['is_active']) {
                $db->rollBack();
                sendError('This payout account has been removed.', 422);
            }

            $db->prepare("UPDATE owner_payout_accounts SET is_default = FALSE WHERE owner_id = :uid AND is_default = TRUE")
                ->execute([':uid' => $uid]);
            $db->prepare("UPDATE owner_payout_accounts SET is_default = TRUE WHERE id = :id")
                ->execute([':id' => $id]);

            $db->commit();

            sendSuccess(['id' => $id, 'is_default' => true], 'Default payout account updated.');
        }

        /* ─── DELETE: deactivate an instrument ───────────────────── */
        case 'DELETE': {
            $input = getJsonInput();
            $id    = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
            if ($id <= 0) {
                sendValidationErrors(['id' => 'A valid payout account id is required.']);
            }

            $db->beginTransaction();

            $own = $db->prepare("SELECT id, is_default FROM owner_payout_accounts WHERE id = :id AND owner_id = :uid FOR UPDATE");
            $own->execute([':id' => $id, ':uid' => $uid]);
            $account = $own->fetch();
            if (!$account) {
                $db->rollBack();
                sendNotFound('Payout account not found.');
            }

            // Soft delete: existing withdrawals keep referencing the row and
            // their snapshotted instrument for audit.
            $db->prepare("UPDATE owner_payout_accounts SET is_active = FALSE, is_default = FALSE WHERE id = :id")
                ->execute([':id' => $id]);

            // Promote another active instrument to default if one exists.
            if ($account['is_default']) {
                $next = $db->prepare("
                    SELECT id FROM owner_payout_accounts
                    WHERE owner_id = :uid AND is_active = TRUE AND id <> :id
                    ORDER BY id DESC LIMIT 1
                ");
                $next->execute([':uid' => $uid, ':id' => $id]);
                $nextId = $next->fetchColumn();
                if ($nextId) {
                    $db->prepare("UPDATE owner_payout_accounts SET is_default = TRUE WHERE id = :id")
                        ->execute([':id' => (int) $nextId]);
                }
            }

            $db->commit();

            sendSuccess(['id' => $id, 'is_active' => false], 'Payout account removed.');
        }

        default:
            sendError('Method not allowed', 405);
    }

} catch (PDOException $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to process payout account request.');
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    if (APP_DEBUG) {
        sendServerError('Error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to process payout account request.');
    }
}

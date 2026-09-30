<?php
/**
 * StayRent API - Create Tenancy Settlement (owner)
 *
 * POST /api/settlements/create.php
 * Body: {
 *   "tenancy_id": 1,
 *   "type": "security_deposit"|"late_fee"|"adjustment",
 *   "direction": "credit"|"debit",
 *   "amount": 500,
 *   "note": "Damage to wall"
 * }
 *
 * Auth: owner (own tenancy).
 *
 * Records a financial adjustment for a tenancy (deposit refund, late fee
 * charge, or ad-hoc debit/credit). These are audit rows for transparency; the
 * actual money settlement is an accounting/admin action.
 *
 * IDEMPOTENCY (see migration 025_tenancy_settlement_deposit_once.pg.sql)
 *   A refundable security-deposit credit is a one-shot event per tenancy, so
 *   type='security_deposit' + direction='credit' is guarded three ways while
 *   holding the tenancy row lock:
 *     1. state      - a 'completed' tenancy has already been credited by
 *                     tenancies/complete.php, so it is refused here.
 *     2. amount     - must equal tenancies.deposit_amount (compared in
 *                     integer paise, never raw float equality).
 *     3. one-shot   - refused if such a credit already exists.
 *   uk_settlement_deposit_credit_once is the DB-level final guard, so two
 *   simultaneous identical requests can never both commit.
 *
 *   'late_fee', 'adjustment' and every 'debit' row stay freely repeatable:
 *   they are genuine per-occurrence accounting entries.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$tenancyId = (int) ($input['tenancy_id'] ?? 0);
$type      = (string) ($input['type'] ?? '');
$direction = (string) ($input['direction'] ?? '');
$amount    = isset($input['amount']) ? (float) $input['amount'] : 0.0;

if ($tenancyId <= 0) {
    sendValidationErrors(['tenancy_id' => 'A valid tenancy id is required']);
}
if (!in_array($type, ['security_deposit', 'late_fee', 'adjustment'], true)) {
    sendValidationErrors(['type' => 'type must be "security_deposit", "late_fee" or "adjustment"']);
}
if (!in_array($direction, ['credit', 'debit'], true)) {
    sendValidationErrors(['direction' => 'direction must be "credit" or "debit"']);
}
if ($amount < 0) {
    sendValidationErrors(['amount' => 'amount must be positive']);
}
if ($amount <= 0) {
    sendValidationErrors(['amount' => 'amount is required']);
}

// The refundable security-deposit credit is the one settlement kind that is
// one-shot per tenancy; every other type/direction stays repeatable.
$isDepositCredit = ($type === 'security_deposit' && $direction === 'credit');

try {
    $db = db();
    $now = date('Y-m-d H:i:s');
    $db->beginTransaction();

    $stmt = $db->prepare("SELECT * FROM tenancies WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $tenancyId]);
    $t = $stmt->fetch();

    if (!$t) {
        $db->rollBack();
        sendNotFound('Tenancy not found');
    }
    if ((int) $t['owner_id'] !== (int) $user['id']) {
        $db->rollBack();
        sendForbidden('Access denied');
    }

    // ─── Refundable security-deposit credit: integrity guards ───
    // The tenancy row is already locked FOR UPDATE, so the checks below and
    // the insert are serialized against any other writer of this tenancy
    // (another create.php request, tenancies/complete.php, ...).
    if ($isDepositCredit) {
        // (1) State. 'completed' means tenancies/complete.php already
        // recorded the legitimate refund; 'active' and 'cancelled' are the
        // states where the owner still settles the deposit manually (see
        // tenancies/cancel.php, which deliberately does NOT auto-refund).
        if ($t['status'] === 'completed') {
            $db->rollBack();
            sendValidationErrors(['tenancy_id' => 'The security deposit for this completed tenancy has already been settled.']);
        }

        // (2) Amount. Must equal the tenancy's recorded deposit. Compared as
        // integer paise: deposit_amount is NUMERIC(10,2) so 2-decimal cents
        // are exact, and this avoids unsafe float equality on money.
        $depositCents = (int) round(((float) $t['deposit_amount']) * 100);
        $amountCents  = (int) round($amount * 100);
        if ($depositCents <= 0) {
            $db->rollBack();
            sendValidationErrors(['amount' => 'This tenancy has no security deposit to settle.']);
        }
        if ($amountCents !== $depositCents) {
            $db->rollBack();
            sendValidationErrors(['amount' => 'Security deposit settlement must equal the tenancy deposit of ' . number_format($depositCents / 100, 2) . '.']);
        }

        // (3) One-shot. Refuse if this tenancy already has a deposit credit.
        // uk_settlement_deposit_credit_once backs this at the DB level.
        $dupStmt = $db->prepare("
            SELECT id FROM tenancy_settlements
            WHERE tenancy_id = :tid AND type = 'security_deposit' AND direction = 'credit'
            LIMIT 1
        ");
        $dupStmt->execute([':tid' => $tenancyId]);
        if ($dupStmt->fetch()) {
            $db->rollBack();
            sendValidationErrors(['tenancy_id' => 'A security deposit credit has already been recorded for this tenancy.']);
        }
    }

    $ins = $db->prepare("
        INSERT INTO tenancy_settlements (tenancy_id, type, direction, amount, note, created_by, created_at)
        VALUES (:tid, :type, :direction, :amount, :note, :by, :now)
    ");
    $ins->execute([
        ':tid'       => $tenancyId,
        ':type'      => $type,
        ':direction' => $direction,
        ':amount'    => $amount,
        ':note'      => $input['note'] ?? null,
        ':by'        => $user['id'],
        ':now'       => $now,
    ]);
    $settlementId = (int) $db->lastInsertId();

    $db->commit();

    sendCreated([
        'id'         => $settlementId,
        'tenancy_id' => $tenancyId,
        'type'       => $type,
        'direction'  => $direction,
        'amount'     => $amount,
    ], 'Settlement recorded.');

} catch (PDOException $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    // 23505 = unique_violation. For a security-deposit credit this is the
    // DB-level one-shot guard firing (a race that slipped past the in-lock
    // duplicate check). Surface it as a normal validation error so the client
    // never sees a raw SQL error and the transaction stays rolled back.
    $sqlState = $e->getCode() ?: (string) ($e->errorInfo[0] ?? '');
    if ($isDepositCredit && $sqlState === '23505') {
        sendValidationErrors(['tenancy_id' => 'A security deposit credit has already been recorded for this tenancy.']);
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to record settlement.');
    }
}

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
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to record settlement.');
    }
}

<?php
/**
 * StayRent API - Complete Tenancy (owner)
 *
 * POST /api/tenancies/complete.php
 * Body: { "id": 1, "deposit_refund_note": "Optional" }
 *
 * Auth: owner (own tenancy).
 *
 * Marks an active tenancy as completed, releases the property for re-booking,
 * and records the refundable security deposit as a credit settlement (the
 * actual money movement is an admin/owner action tracked through
 * tenancy_settlements). Refuses to complete if any rent installment is still
 * unpaid or overdue.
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
$id = (int) ($input['id'] ?? 0);
if ($id <= 0) {
    sendValidationErrors(['id' => 'A valid tenancy id is required']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');
    $db->beginTransaction();

    $stmt = $db->prepare("SELECT * FROM tenancies WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $id]);
    $t = $stmt->fetch();

    if (!$t) {
        $db->rollBack();
        sendNotFound('Tenancy not found');
    }
    if ((int) $t['owner_id'] !== (int) $user['id']) {
        $db->rollBack();
        sendForbidden('Access denied');
    }
    if ($t['status'] !== 'active') {
        $db->rollBack();
        sendError('Only active tenancies can be completed');
    }

    // Ensure no unpaid / overdue rent remains.
    $dueStmt = $db->prepare("
        SELECT COUNT(*) AS cnt FROM rent_installments
        WHERE tenancy_id = :tid AND status IN ('pending', 'overdue')
    ");
    $dueStmt->execute([':tid' => $id]);
    if ((int) $dueStmt->fetch()['cnt'] > 0) {
        $db->rollBack();
        sendError('Cannot complete: there are unpaid rent installments.', 422);
    }

    // Mark tenancy complete and release the property.
    $upd = $db->prepare("UPDATE tenancies SET status = 'completed', completed_at = :now, updated_at = :now WHERE id = :id");
    $upd->execute([':now' => $now, ':id' => $id]);
    $upd = $db->prepare("UPDATE properties SET is_available = true, updated_at = :now WHERE id = :id");
    $upd->execute([':now' => $now, ':id' => (int) $t['property_id']]);

    // Record the refundable deposit as a credit settlement.
    $deposit = (float) $t['deposit_amount'];
    if ($deposit > 0) {
        $setStmt = $db->prepare("
            INSERT INTO tenancy_settlements (tenancy_id, type, direction, amount, note, created_by, created_at)
            VALUES (:tid, 'security_deposit', 'credit', :amt, :note, :by, :now)
        ");
        $setStmt->execute([
            ':tid' => $id,
            ':amt' => $deposit,
            ':note' => $input['deposit_refund_note'] ?? 'Refundable security deposit returned on tenancy completion.',
            ':by'  => $user['id'],
            ':now' => $now,
        ]);
    }

    $db->commit();

    // Notify the student (outside the transaction - best effort).
    try {
        $notifStmt = db()->prepare("
            INSERT INTO notifications (user_id, title, message, type, data, created_at)
            VALUES (:uid, :title, :message, 'tenancy', :data, :now)
        ");
        $notifStmt->execute([
            ':uid'     => (int) $t['student_id'],
            ':title'   => 'Tenancy Completed',
            ':message' => 'Your tenancy has been completed. ' . ($deposit > 0 ? 'Your security deposit refund has been initiated.' : 'Thank you for staying with us!'),
            ':data'    => json_encode(['tenancy_id' => $id]),
            ':now'     => $now,
        ]);
    } catch (Throwable $e) {
        // notifications must never break the response
    }

    sendSuccess([
        'id'                => $id,
        'status'            => 'completed',
        'deposit_refunded'  => $deposit,
    ], 'Tenancy completed successfully.');

} catch (PDOException $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to complete tenancy.');
    }
}

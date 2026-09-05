<?php
/**
 * StayRent API - Cancel Tenancy (owner)
 *
 * POST /api/tenancies/cancel.php
 * Body: { "id": 1, "reason": "Violation of house rules" }
 *
 * Auth: owner (own tenancy).
 *
 * Cancels an active tenancy early, releases the property, and marks the
 * booking cancelled. Any unpaid rent stays recorded as pending/overdue for
 * manual settlement; the deposit is NOT auto-refunded here (owner completes
 * the settlement separately) so the owner can whitelist damage deductions.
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
        sendError('Only active tenancies can be cancelled');
    }

    $upd = $db->prepare("UPDATE tenancies SET status = 'cancelled', cancelled_at = :now, updated_at = :now WHERE id = :id");
    $upd->execute([':now' => $now, ':id' => $id]);
    $upd = $db->prepare("UPDATE properties SET is_available = true, updated_at = :now WHERE id = :id");
    $upd->execute([':now' => $now, ':id' => (int) $t['property_id']]);
    $upd = $db->prepare("UPDATE bookings SET status = 'cancelled', cancellation_reason = :reason, updated_at = :now WHERE id = :id AND status = 'active'");
    $upd->execute([':reason' => $input['reason'] ?? null, ':now' => $now, ':id' => (int) $t['booking_id']]);

    $db->commit();

    try {
        $notifStmt = db()->prepare("
            INSERT INTO notifications (user_id, title, message, type, data, created_at)
            VALUES (:uid, :title, :message, 'tenancy', :data, :now)
        ");
        $notifStmt->execute([
            ':uid'     => (int) $t['student_id'],
            ':title'   => 'Tenancy Cancelled',
            ':message' => 'Your tenancy has been cancelled by the owner.' . (!empty($input['reason']) ? " Reason: {$input['reason']}" : ''),
            ':data'    => json_encode(['tenancy_id' => $id]),
            ':now'     => $now,
        ]);
    } catch (Throwable $e) {
        // best effort
    }

    sendSuccess(['id' => $id, 'status' => 'cancelled'], 'Tenancy cancelled.');

} catch (PDOException $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to cancel tenancy.');
    }
}

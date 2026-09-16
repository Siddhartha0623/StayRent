<?php
/**
 * StayRent API - Review Extension Request (owner)
 *
 * POST /api/extensions/review.php
 * Body: { "extension_id": 1, "action": "approve"|"reject", "note": "Optional" }
 *
 * Auth: owner (must own the tenancy). Approving extends the tenancy end date
 * and appends the extra rent installments (full months + prorated partial).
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
$extId  = (int) ($input['extension_id'] ?? 0);
$action = (string) ($input['action'] ?? '');
if ($extId <= 0) {
    sendValidationErrors(['extension_id' => 'A valid extension id is required']);
}
if (!in_array($action, ['approve', 'reject'], true)) {
    sendValidationErrors(['action' => 'action must be "approve" or "reject"']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');
    $db->beginTransaction();

    $stmt = $db->prepare("SELECT * FROM payment_extensions WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $extId]);
    $ext = $stmt->fetch();

    if (!$ext) {
        $db->rollBack();
        sendNotFound('Extension request not found');
    }
    if ($ext['status'] !== 'requested') {
        $db->rollBack();
        sendError('This extension request has already been reviewed');
    }

    $tStmt = $db->prepare("SELECT * FROM tenancies WHERE id = :id FOR UPDATE");
    $tStmt->execute([':id' => (int) $ext['tenancy_id']]);
    $t = $tStmt->fetch();
    if (!$t) {
        $db->rollBack();
        sendNotFound('Tenancy not found');
    }
    if ((int) $t['owner_id'] !== (int) $user['id']) {
        $db->rollBack();
        sendForbidden('Access denied');
    }

    if ($action === 'reject') {
        $upd = $db->prepare("UPDATE payment_extensions SET status = 'rejected', reviewed_by = :rb, reviewed_at = :now, updated_at = :now WHERE id = :id");
        $upd->execute([':rb' => $user['id'], ':now' => $now, ':id' => $extId]);
        $db->commit();
        try {
            $n = db()->prepare("INSERT INTO notifications (user_id, title, message, type, data, created_at) VALUES (:uid,:title,:msg,'extension',:data,:now)");
            $n->execute([':uid' => (int) $t['student_id'], ':title' => 'Extension Rejected', ':msg' => 'Your tenancy extension request was rejected by the owner.', ':data' => json_encode(['tenancy_id' => (int) $t['id']]), ':now' => $now]);
        } catch (Throwable $e) {}
        sendSuccess(['id' => $extId, 'status' => 'rejected'], 'Extension request rejected.');
        return;
    }

    // Approve: mark request approved, extend end date, append extra installments.
    $upd = $db->prepare("UPDATE payment_extensions SET status = 'approved', reviewed_by = :rb, reviewed_at = :now, updated_at = :now WHERE id = :id");
    $upd->execute([':rb' => $user['id'], ':now' => $now, ':id' => $extId]);

    $days     = max(1, (int) $ext['requested_days']);
    $oldEnd   = (string) $t['end_date'];
    $newEnd   = date('Y-m-d', strtotime($oldEnd . " +{$days} days"));
    $rent     = (float) $t['rent_per_month'];
    $lastMonthQ = $db->prepare("SELECT COALESCE(MAX(month_number), 0) AS m FROM rent_installments WHERE tenancy_id = :tid");
    $lastMonthQ->execute([':tid' => (int) $t['id']]);
    $lastMonth = (int) $lastMonthQ->fetch()['m'];

    $fullMonths    = intdiv($days, 30);
    $remainingDays = $days - ($fullMonths * 30);
    $dailyRent     = round($rent / 30, 2);
    $addedRent     = 0.0;

    for ($i = 1; $i <= $fullMonths; $i++) {
        $mo  = $lastMonth + $i;
        $due = rent_date_add_months((string) $t['start_date'], $mo - 1);
        $amt = round($rent, 2);
        $ins = $db->prepare("
            INSERT INTO rent_installments (tenancy_id, month_number, due_date, amount, status, created_at, updated_at)
            VALUES (:tid, :mo, :due, :amt, 'pending', :now, :now)
        ");
        $ins->execute([':tid' => (int) $t['id'], ':mo' => $mo, ':due' => $due, ':amt' => $amt, ':now' => $now]);
        $addedRent += $amt;
    }
    if ($remainingDays > 0) {
        $mo  = $lastMonth + $fullMonths + 1;
        $due = rent_date_add_months((string) $t['start_date'], $mo - 1);
        $amt = round($dailyRent * $remainingDays, 2);
        $ins = $db->prepare("
            INSERT INTO rent_installments (tenancy_id, month_number, due_date, amount, status, created_at, updated_at)
            VALUES (:tid, :mo, :due, :amt, 'pending', :now, :now)
        ");
        $ins->execute([':tid' => (int) $t['id'], ':mo' => $mo, ':due' => $due, ':amt' => $amt, ':now' => $now]);
        $addedRent += $amt;
    }

    // Update the tenancy's end date, total rent, and num_months so the
    // metadata matches the actual installment schedule. num_months is derived
    // from the real installments (last scheduled month number), never blindly
    // incremented, so a repeated/retried review cannot double-count months.
    $newNumMonths = $lastMonth + $fullMonths + ($remainingDays > 0 ? 1 : 0);
    $newTotalRent = round((float) $t['total_rent'] + $addedRent, 2);
    $upd = $db->prepare("UPDATE tenancies SET end_date = :end, total_rent = :total, num_months = :nm, updated_at = :now WHERE id = :id");
    $upd->execute([':end' => $newEnd, ':total' => $newTotalRent, ':nm' => $newNumMonths, ':now' => $now, ':id' => (int) $t['id']]);

    $db->commit();

    try {
        $n = db()->prepare("INSERT INTO notifications (user_id, title, message, type, data, created_at) VALUES (:uid,:title,:msg,'extension',:data,:now)");
        $n->execute([':uid' => (int) $t['student_id'], ':title' => 'Extension Approved', ':msg' => "Your tenancy has been extended by {$days} day(s) to {$newEnd}.", ':data' => json_encode(['tenancy_id' => (int) $t['id']]), ':now' => $now]);
    } catch (Throwable $e) {}

    sendSuccess([
        'id'           => $extId,
        'status'       => 'approved',
        'new_end_date' => $newEnd,
        'num_months'   => $newNumMonths,
    ], 'Extension approved.');
    return;

} catch (PDOException $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to review extension request.');
    }
}

<?php
/**
 * StayRent API - Request Tenancy Extension (student)
 *
 * POST /api/extensions/create.php
 * Body: { "tenancy_id": 1, "requested_days": 30, "reason": "Semester extended" }
 *
 * Auth: student (own tenancy). Only for an active tenancy.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('student');

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$tenancyId = (int) ($input['tenancy_id'] ?? 0);
$days      = (int) ($input['requested_days'] ?? 0);
if ($tenancyId <= 0) {
    sendValidationErrors(['tenancy_id' => 'A valid tenancy id is required']);
}
if ($days < 1 || $days > 365) {
    sendValidationErrors(['requested_days' => 'requested_days must be between 1 and 365']);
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
    if ((int) $t['student_id'] !== (int) $user['id']) {
        $db->rollBack();
        sendForbidden('Access denied');
    }
    if ($t['status'] !== 'active') {
        $db->rollBack();
        sendError('Only active tenancies can be extended');
    }

    // Reject if there's already a pending request.
    $pend = $db->prepare("SELECT COUNT(*) AS cnt FROM payment_extensions WHERE tenancy_id = :tid AND status = 'requested'");
    $pend->execute([':tid' => $tenancyId]);
    if ((int) $pend->fetch()['cnt'] > 0) {
        $db->rollBack();
        sendError('You already have a pending extension request.', 422);
    }

    $newEnd = date('Y-m-d', strtotime((string) $t['end_date'] . " +{$days} days"));

    $ins = $db->prepare("
        INSERT INTO payment_extensions (tenancy_id, requested_days, new_end_date, reason, status, requested_by, created_at, updated_at)
        VALUES (:tid, :days, :new_end, :reason, 'requested', :by, :now, :now)
    ");
    $ins->execute([
        ':tid'     => $tenancyId,
        ':days'    => $days,
        ':new_end' => $newEnd,
        ':reason'  => $input['reason'] ?? null,
        ':by'      => $user['id'],
        ':now'     => $now,
    ]);
    $extId = (int) $db->lastInsertId();

    $db->commit();

    try {
        $notifStmt = db()->prepare("
            INSERT INTO notifications (user_id, title, message, type, data, created_at)
            VALUES (:uid, :title, :message, 'extension', :data, :now)
        ");
        $notifStmt->execute([
            ':uid'     => (int) $t['owner_id'],
            ':title'   => 'Extension Request',
            ':message' => "Student requested to extend tenancy #{$tenancyId} by {$days} day(s).",
            ':data'    => json_encode(['tenancy_id' => $tenancyId, 'extension_id' => $extId]),
            ':now'     => $now,
        ]);
    } catch (Throwable $e) {
        // best effort
    }

    sendCreated([
        'id'             => $extId,
        'tenancy_id'     => $tenancyId,
        'requested_days' => $days,
        'new_end_date'   => $newEnd,
        'status'         => 'requested',
    ], 'Extension request submitted.');

} catch (PDOException $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to submit extension request.');
    }
}

<?php
/**
 * StayRent API - Tenancy Detail
 *
 * GET /api/tenancies/detail.php?id=1
 *
 * Auth: student (own tenancy) or owner (own tenancy). Includes the rent
 * schedule, settlements and extension requests.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    sendValidationErrors(['id' => 'A valid tenancy id is required']);
}

try {
    $db = db();

    $stmt = $db->prepare("
        SELECT t.*,
               p.title AS property_title,
               p.city AS property_city,
               s.full_name AS student_name,
               s.phone AS student_phone,
               o.full_name AS owner_name,
               b.status AS booking_status
        FROM tenancies t
        JOIN properties p ON p.id = t.property_id
        JOIN users s ON s.id = t.student_id
        JOIN users o ON o.id = t.owner_id
        LEFT JOIN bookings b ON b.id = t.booking_id
        WHERE t.id = :id LIMIT 1
    ");
    $stmt->execute([':id' => $id]);
    $t = $stmt->fetch();

    if (!$t) {
        sendNotFound('Tenancy not found');
    }

    $isStudent = (int) $t['student_id'] === (int) $user['id'];
    $isOwner   = (int) $t['owner_id'] === (int) $user['id'];
    if (!$isStudent && !$isOwner) {
        sendForbidden('Access denied');
    }

    // Rent schedule
    $scheduleStmt = $db->prepare("
        SELECT id, month_number, due_date, amount, late_fee, status, paid_amount, paid_at
        FROM rent_installments WHERE tenancy_id = :tid ORDER BY month_number ASC
    ");
    $scheduleStmt->execute([':tid' => $id]);
    $schedule = array_map(function ($r) {
        return [
            'id'          => (int) $r['id'],
            'month'       => (int) $r['month_number'],
            'due_date'    => $r['due_date'],
            'amount'      => (float) $r['amount'],
            'late_fee'    => (float) $r['late_fee'],
            'status'      => $r['status'],
            'paid_amount' => $r['paid_amount'] !== null ? (float) $r['paid_amount'] : null,
            'paid_at'     => $r['paid_at'],
        ];
    }, $scheduleStmt->fetchAll());

    // Settlements
    $setStmt = $db->prepare("
        SELECT id, type, direction, amount, note, created_at
        FROM tenancy_settlements WHERE tenancy_id = :tid ORDER BY created_at DESC
    ");
    $setStmt->execute([':tid' => $id]);
    $settlements = array_map(function ($r) {
        return [
            'id'         => (int) $r['id'],
            'type'       => $r['type'],
            'direction'  => $r['direction'],
            'amount'     => (float) $r['amount'],
            'note'       => $r['note'],
            'created_at' => $r['created_at'],
        ];
    }, $setStmt->fetchAll());

    // Extension requests
    $extStmt = $db->prepare("
        SELECT id, requested_days, new_end_date, reason, status, requested_by, reviewed_by, reviewed_at, created_at
        FROM payment_extensions WHERE tenancy_id = :tid ORDER BY created_at DESC
    ");
    $extStmt->execute([':tid' => $id]);
    $extensions = array_map(function ($r) {
        return [
            'id'              => (int) $r['id'],
            'requested_days'  => (int) $r['requested_days'],
            'new_end_date'    => $r['new_end_date'],
            'reason'          => $r['reason'],
            'status'          => $r['status'],
            'requested_by'    => $r['requested_by'] !== null ? (int) $r['requested_by'] : null,
            'reviewed_by'     => $r['reviewed_by'] !== null ? (int) $r['reviewed_by'] : null,
            'reviewed_at'     => $r['reviewed_at'],
            'created_at'      => $r['created_at'],
        ];
    }, $extStmt->fetchAll());

    sendSuccess([
        'id'              => (int) $t['id'],
        'booking_id'      => (int) $t['booking_id'],
        'booking_status'  => $t['booking_status'],
        'property'        => [
            'id'    => (int) $t['property_id'],
            'title' => $t['property_title'],
            'city'  => $t['property_city'],
        ],
        'student'         => [
            'id'    => (int) $t['student_id'],
            'name'  => $t['student_name'],
            'phone' => $isOwner ? $t['student_phone'] : null,
        ],
        'owner'           => [
            'id'   => (int) $t['owner_id'],
            'name' => $t['owner_name'],
        ],
        'payment_plan'    => $t['payment_plan'],
        'start_date'      => $t['start_date'],
        'end_date'        => $t['end_date'],
        'num_months'      => (int) $t['num_months'],
        'rent_per_month'  => (float) $t['rent_per_month'],
        'deposit_amount'  => (float) $t['deposit_amount'],
        'total_rent'      => (float) $t['total_rent'],
        'rent_paid'       => (float) $t['rent_paid'],
        'rent_due'        => round((float) $t['total_rent'] - (float) $t['rent_paid'], 2),
        'current_installment_id' => $t['current_installment_id'] !== null ? (int) $t['current_installment_id'] : null,
        'status'          => $t['status'],
        'created_at'      => $t['created_at'],
        'updated_at'      => $t['updated_at'],
        'schedule'        => $schedule,
        'settlements'     => $settlements,
        'extensions'      => $extensions,
    ], 'Tenancy detail.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load tenancy.');
    }
}

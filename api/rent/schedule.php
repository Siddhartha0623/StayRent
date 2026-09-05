<?php
/**
 * StayRent API - Rent Schedule (list installments)
 *
 * GET /api/rent/schedule.php?tenancy_id=1&status=pending
 *
 * Auth: student (own tenancy) or owner (own tenancy).
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$tenancyId = (int) ($_GET['tenancy_id'] ?? 0);
if ($tenancyId <= 0) {
    sendValidationErrors(['tenancy_id' => 'A valid tenancy id is required']);
}

$status = $_GET['status'] ?? null;

try {
    $db = db();

    $tStmt = $db->prepare("SELECT * FROM tenancies WHERE id = :id LIMIT 1");
    $tStmt->execute([':id' => $tenancyId]);
    $t = $tStmt->fetch();

    if (!$t) {
        sendNotFound('Tenancy not found');
    }
    $isStudent = (int) $t['student_id'] === (int) $user['id'];
    $isOwner   = (int) $t['owner_id'] === (int) $user['id'];
    if (!$isStudent && !$isOwner) {
        sendForbidden('Access denied');
    }

    $where = 'WHERE tenancy_id = :tid';
    $params = [':tid' => $tenancyId];
    if ($status && in_array($status, ['pending', 'paid', 'overdue', 'waived'], true)) {
        $where .= ' AND status = :status';
        $params[':status'] = $status;
    }

    $stmt = $db->prepare("
        SELECT id, month_number, due_date, amount, late_fee, status, paid_amount, paid_at
        FROM rent_installments $where
        ORDER BY month_number ASC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $paid = 0.0;
    $dueAmt = 0.0;
    foreach ($rows as $r) {
        if ($r['status'] === 'paid') {
            $paid += (float) ($r['paid_amount'] ?? $r['amount']);
        } else {
            $dueAmt += (float) $r['amount'] + (float) $r['late_fee'];
        }
    }

    sendSuccess([
        'tenancy_id' => $tenancyId,
        'summary'    => ['paid' => round($paid, 2), 'due' => round($dueAmt, 2)],
        'items'      => array_map(function ($r) {
            return [
                'id'          => (int) $r['id'],
                'month'       => (int) $r['month_number'],
                'due_date'    => $r['due_date'],
                'amount'      => (float) $r['amount'],
                'late_fee'    => (float) $r['late_fee'],
                'total_due'   => round((float) $r['amount'] + (float) $r['late_fee'], 2),
                'status'      => $r['status'],
                'paid_amount' => $r['paid_amount'] !== null ? (float) $r['paid_amount'] : null,
                'paid_at'     => $r['paid_at'],
            ];
        }, $rows),
    ], 'Rent schedule.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load rent schedule.');
    }
}

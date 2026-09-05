<?php
/**
 * StayRent API - List Tenancy Settlements
 *
 * GET /api/settlements/list.php?tenancy_id=1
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

    $stmt = $db->prepare("
        SELECT id, type, direction, amount, note, created_by, created_at
        FROM tenancy_settlements WHERE tenancy_id = :tid ORDER BY created_at DESC
    ");
    $stmt->execute([':tid' => $tenancyId]);
    $rows = $stmt->fetchAll();

    $creditSum = 0.0;
    $debitSum  = 0.0;
    foreach ($rows as $r) {
        if ($r['direction'] === 'credit') {
            $creditSum += (float) $r['amount'];
        } else {
            $debitSum += (float) $r['amount'];
        }
    }

    sendSuccess([
        'tenancy_id' => $tenancyId,
        'summary'    => ['credit' => round($creditSum, 2), 'debit' => round($debitSum, 2), 'net' => round($creditSum - $debitSum, 2)],
        'items'      => array_map(function ($r) {
            return [
                'id'         => (int) $r['id'],
                'type'       => $r['type'],
                'direction'  => $r['direction'],
                'amount'     => (float) $r['amount'],
                'note'       => $r['note'],
                'created_by' => $r['created_by'] !== null ? (int) $r['created_by'] : null,
                'created_at' => $r['created_at'],
            ];
        }, $rows),
    ], 'Settlements.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load settlements.');
    }
}

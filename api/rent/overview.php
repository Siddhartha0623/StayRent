<?php
/**
 * StayRent API - Rent Overview (dashboard)
 *
 * GET /api/rent/overview.php
 *
 * Auth: student (their tenancies) or owner (their properties' tenancies).
 * Returns count of upcoming/overdue installments and the next payment amount.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();
$role = (string) $user['role'];
if ($role !== 'student' && $role !== 'owner') {
    sendForbidden('Access denied');
}

try {
    $db = db();
    $today = date('Y-m-d');

    if ($role === 'student') {
        $scope = 't.student_id = :uid';
    } else {
        $scope = 't.owner_id = :uid';
    }
    $params = [':uid' => $user['id']];

    // Upcoming (pending) and overdue installments across active tenancies.
    $stmt = $db->prepare("
        SELECT ri.id, ri.tenancy_id, ri.month_number, ri.due_date, ri.amount, ri.late_fee, ri.status,
               t.payment_plan, t.property_id, p.title AS property_title
        FROM rent_installments ri
        JOIN tenancies t ON t.id = ri.tenancy_id
        JOIN properties p ON p.id = t.property_id
        WHERE {$scope} AND t.status = 'active' AND ri.status IN ('pending', 'overdue')
        ORDER BY ri.due_date ASC
        LIMIT 50
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $items = [];
    $overdueCount = 0;
    $upcomingCount = 0;
    $totalDue = 0.0;
    foreach ($rows as $r) {
        $isOverdue = $r['status'] === 'overdue' || ($r['status'] === 'pending' && $r['due_date'] < $today);
        if ($isOverdue) {
            $overdueCount++;
        } else {
            $upcomingCount++;
        }
        $due = (float) $r['amount'] + (float) $r['late_fee'];
        $totalDue += $due;
        $items[] = [
            'installment_id'  => (int) $r['id'],
            'tenancy_id'      => (int) $r['tenancy_id'],
            'month'           => (int) $r['month_number'],
            'due_date'        => $r['due_date'],
            'amount'          => (float) $r['amount'],
            'late_fee'        => (float) $r['late_fee'],
            'total_due'       => round($due, 2),
            'status'          => $isOverdue ? 'overdue' : 'pending',
            'property'        => ['id' => (int) $r['property_id'], 'title' => $r['property_title']],
            'payment_plan'    => $r['payment_plan'],
        ];
    }

    sendSuccess([
        'summary' => [
            'overdue_count'   => $overdueCount,
            'upcoming_count'  => $upcomingCount,
            'total_due'       => round($totalDue, 2),
        ],
        'items'   => $items,
    ], 'Rent overview.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load rent overview.');
    }
}

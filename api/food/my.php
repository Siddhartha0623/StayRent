<?php
/**
 * StayRent API - My Food (subscriptions + orders)
 *
 * GET /api/food/my.php
 *
 * Auth: Student, Citizen or Owner
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole(['student', 'citizen', 'owner']);

try {
    $db = db();
    $uid = (int) $user['id'];

    $subStmt = $db->prepare("
        SELECT fs.*, sp.business_name AS provider_name, mp.plan_name, mp.duration
        FROM food_subscriptions fs
        JOIN service_providers sp ON sp.id = fs.provider_id
        JOIN meal_plans mp ON mp.id = fs.plan_id
        WHERE fs.student_id = :uid
        ORDER BY fs.created_at DESC
        LIMIT 50
    ");
    $subStmt->execute([':uid' => $uid]);
    $subscriptions = array_map(function ($s) {
        return [
            'kind'          => 'subscription',
            'id'            => (int) $s['id'],
            'provider_id'   => (int) $s['provider_id'],
            'provider_name' => $s['provider_name'],
            'plan_name'     => $s['plan_name'],
            'duration'      => $s['duration'],
            'status'        => $s['status'],
            'payment_status'=> $s['payment_status'],
            'start_date'    => $s['start_date'],
            'end_date'      => $s['end_date'],
            'total_amount'  => (float) $s['total_amount'],
            'address'       => $s['address'],
            'created_at'    => $s['created_at'],
        ];
    }, $subStmt->fetchAll());

    $ordStmt = $db->prepare("
        SELECT fo.*, sp.business_name AS provider_name
        FROM food_orders fo
        JOIN service_providers sp ON sp.id = fo.provider_id
        WHERE fo.student_id = :uid
        ORDER BY fo.created_at DESC
        LIMIT 50
    ");
    $ordStmt->execute([':uid' => $uid]);
    $orders = array_map(function ($o) {
        return [
            'kind'            => 'order',
            'id'              => (int) $o['id'],
            'provider_id'     => (int) $o['provider_id'],
            'provider_name'   => $o['provider_name'],
            'meal'            => $o['meal'],
            'item_name'       => $o['item_name'],
            'quantity'        => (int) $o['quantity'],
            'scheduled_date'  => $o['scheduled_date'],
            'scheduled_time'  => $o['scheduled_time'],
            'amount'          => (float) $o['amount'],
            'status'          => $o['status'],
            'payment_status'  => $o['payment_status'],
            'address'         => $o['address'],
            'created_at'      => $o['created_at'],
        ];
    }, $ordStmt->fetchAll());

    sendSuccess([
        'subscriptions' => $subscriptions,
        'orders'        => $orders,
    ]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load your food orders.');
    }
}

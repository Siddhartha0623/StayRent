<?php
/**
 * StayRent Service Provider Portal - Food Orders & Subscriptions
 *
 * GET /services/api/food/orders.php
 *   ?status=active        optional status filter (default all)
 *   ?scope=orders|subscriptions   optional kind filter
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/food.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$pid = svc_provider_id();

if (!svc_is_food_provider()) {
    sendError('The Food module is available for Home Cook and Home Kitchen providers only.', 403);
}

$status = trim((string) ($_GET['status'] ?? ''));
$scope  = (string) ($_GET['scope'] ?? '');

$subscriptions = [];
if ($scope === '' || $scope === 'subscriptions') {
    $sql = "SELECT fs.*, u.full_name AS student_name, u.phone AS student_phone, mp.plan_name
            FROM food_subscriptions fs
            JOIN users u ON u.id = fs.student_id
            JOIN meal_plans mp ON mp.id = fs.plan_id
            WHERE fs.provider_id = " . (int) $pid;
    if ($status !== '') {
        $sql .= " AND fs.status = " . db()->quote($status);
    }
    $sql .= " ORDER BY fs.created_at DESC LIMIT 200";
    $subscriptions = array_map(function ($s) {
        return [
            'kind'           => 'subscription',
            'id'             => (int) $s['id'],
            'student_name'   => $s['student_name'],
            'student_phone'  => $s['student_phone'],
            'plan_name'      => $s['plan_name'],
            'status'         => $s['status'],
            'payment_status' => $s['payment_status'],
            'start_date'     => $s['start_date'],
            'end_date'       => $s['end_date'],
            'total_amount'   => (float) $s['total_amount'],
            'address'        => $s['address'],
            'created_at'     => $s['created_at'],
        ];
    }, db()->query($sql)->fetchAll());
}

$orders = [];
if ($scope === '' || $scope === 'orders') {
    $sql = "SELECT fo.*, u.full_name AS student_name, u.phone AS student_phone, mp.plan_name
            FROM food_orders fo
            JOIN users u ON u.id = fo.student_id
            LEFT JOIN meal_plans mp ON mp.id = fo.plan_id
            WHERE fo.provider_id = " . (int) $pid;
    if ($status !== '') {
        $sql .= " AND fo.status = " . db()->quote($status);
    }
    $sql .= " ORDER BY fo.created_at DESC LIMIT 200";
    $orders = array_map(function ($o) {
        return [
            'kind'           => 'order',
            'id'             => (int) $o['id'],
            'student_name'   => $o['student_name'],
            'student_phone'  => $o['student_phone'],
            'plan_name'      => $o['plan_name'],
            'meal'           => $o['meal'],
            'item_name'      => $o['item_name'],
            'quantity'       => (int) $o['quantity'],
            'scheduled_date' => $o['scheduled_date'],
            'scheduled_time' => $o['scheduled_time'],
            'amount'         => (float) $o['amount'],
            'status'         => $o['status'],
            'payment_status' => $o['payment_status'],
            'address'        => $o['address'],
            'created_at'     => $o['created_at'],
        ];
    }, db()->query($sql)->fetchAll());
}

sendSuccess([
    'items' => array_merge($orders, $subscriptions),
], 'Food orders loaded.');

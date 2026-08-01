<?php
session_start();
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['admin_id']) || $_SESSION['admin_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid ID']);
    exit;
}

$pdo = db();
$stmt = $pdo->prepare("
    SELECT sub.id, sp.name AS plan_name, sub.payment_amount, sub.start_date, sub.end_date, sub.status, sub.created_at,
           u.full_name AS owner_name, u.email AS owner_email, u.phone AS owner_phone
    FROM owner_subscriptions sub
    LEFT JOIN users u ON sub.owner_id = u.id
    LEFT JOIN subscription_plans sp ON sub.plan_id = sp.id
    WHERE sub.id = :id
");
$stmt->execute([':id' => $id]);
$subscription = $stmt->fetch();

if ($subscription) {
    echo json_encode(['success' => true, 'data' => $subscription]);
} else {
    echo json_encode(['success' => false, 'message' => 'Subscription not found']);
}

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
$stmt = $pdo->prepare("SELECT id, full_name, email, phone, is_verified, created_at FROM users WHERE id = :id AND role = 'owner'");
$stmt->execute([':id' => $id]);
$owner = $stmt->fetch();

if (!$owner) {
    echo json_encode(['success' => false, 'message' => 'Owner not found']);
    exit;
}

$propStmt = $pdo->prepare("SELECT COUNT(*) FROM properties WHERE owner_id = :id");
$propStmt->execute([':id' => $id]);
$owner['properties_count'] = $propStmt->fetchColumn();

$subStmt = $pdo->prepare("SELECT sub.*, sp.name AS plan_name FROM owner_subscriptions sub LEFT JOIN subscription_plans sp ON sub.plan_id = sp.id WHERE sub.owner_id = :id ORDER BY sub.end_date DESC LIMIT 1");
$subStmt->execute([':id' => $id]);
$owner['subscription'] = $subStmt->fetch();

echo json_encode(['success' => true, 'data' => $owner]);

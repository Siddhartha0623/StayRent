<?php
session_start();
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['admin_id']) || $_SESSION['admin_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$ownerId = (int)($_GET['owner_id'] ?? 0);
if ($ownerId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid owner ID']);
    exit;
}

$pdo = db();
$stmt = $pdo->prepare("SELECT id, title, city, rent_amount, status, is_available, created_at FROM properties WHERE owner_id = :owner_id ORDER BY id DESC");
$stmt->execute([':owner_id' => $ownerId]);
$properties = $stmt->fetchAll();

echo json_encode(['success' => true, 'data' => $properties]);

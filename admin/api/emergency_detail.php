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
    SELECT ea.id, ea.user_id, ea.alert_type, ea.latitude, ea.longitude, ea.message, ea.status, ea.resolved_at, ea.created_at,
           u.full_name AS user_name, u.email AS user_email
    FROM emergency_alerts ea
    LEFT JOIN users u ON ea.user_id = u.id
    WHERE ea.id = :id
");
$stmt->execute([':id' => $id]);
$alert = $stmt->fetch();

if ($alert) {
    echo json_encode(['success' => true, 'data' => $alert]);
} else {
    echo json_encode(['success' => false, 'message' => 'Alert not found']);
}

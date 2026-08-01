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
    SELECT sp.*, u.full_name, u.email, u.phone, sc.name AS category_name
    FROM service_providers sp
    JOIN users u ON sp.user_id = u.id
    LEFT JOIN service_categories sc ON sp.category_id = sc.id
    WHERE sp.id = :id
");
$stmt->execute([':id' => $id]);
$provider = $stmt->fetch();

if ($provider) {
    echo json_encode(['success' => true, 'data' => $provider]);
} else {
    echo json_encode(['success' => false, 'message' => 'Provider not found']);
}

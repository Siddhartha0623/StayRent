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
    SELECT s.id, s.title, s.description, sc.name AS category_name, s.service_amount, s.platform_commission, s.status, s.created_at,
           st.full_name AS student_name, st.email AS student_email, st.phone AS student_phone,
           sp.business_name AS provider_name, u.email AS provider_email, u.phone AS provider_phone
    FROM service_requests s
    LEFT JOIN users st ON s.student_id = st.id
    LEFT JOIN service_providers sp ON s.provider_id = sp.id
    LEFT JOIN users u ON sp.user_id = u.id
    LEFT JOIN service_categories sc ON s.category_id = sc.id
    WHERE s.id = :id
");
$stmt->execute([':id' => $id]);
$service = $stmt->fetch();

if ($service) {
    echo json_encode(['success' => true, 'data' => $service]);
} else {
    echo json_encode(['success' => false, 'message' => 'Service request not found']);
}

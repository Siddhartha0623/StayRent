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
    SELECT c.id, c.user_id, c.target_type, c.target_id, c.subject, c.description, c.status, c.admin_remarks, c.resolved_at, c.created_at, c.updated_at,
           u.full_name AS user_name, u.email AS user_email
    FROM complaints c
    LEFT JOIN users u ON c.user_id = u.id
    WHERE c.id = :id
");
$stmt->execute([':id' => $id]);
$complaint = $stmt->fetch();

if ($complaint) {
    echo json_encode(['success' => true, 'data' => $complaint]);
} else {
    echo json_encode(['success' => false, 'message' => 'Complaint not found']);
}

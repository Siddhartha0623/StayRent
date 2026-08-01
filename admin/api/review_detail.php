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
    SELECT r.id, r.rating, r.comment, r.created_at,
           p.title AS property_title, p.city AS property_city,
           u.full_name AS student_name, u.email AS student_email
    FROM reviews r
    LEFT JOIN properties p ON r.property_id = p.id
    LEFT JOIN users u ON r.student_id = u.id
    WHERE r.id = :id
");
$stmt->execute([':id' => $id]);
$review = $stmt->fetch();

if ($review) {
    echo json_encode(['success' => true, 'data' => $review]);
} else {
    echo json_encode(['success' => false, 'message' => 'Review not found']);
}

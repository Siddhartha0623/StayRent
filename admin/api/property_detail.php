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
    SELECT p.*, pt.name AS property_type, rt.name AS room_type, u.full_name AS owner_name, u.email AS owner_email
    FROM properties p
    LEFT JOIN property_types pt ON p.property_type_id = pt.id
    LEFT JOIN room_types rt ON p.room_type_id = rt.id
    LEFT JOIN users u ON p.owner_id = u.id
    WHERE p.id = :id
");
$stmt->execute([':id' => $id]);
$property = $stmt->fetch();

if ($property) {
    $images = [];
    $imgStmt = $pdo->prepare("SELECT image_path FROM property_images WHERE property_id = :id ORDER BY display_order ASC");
    $imgStmt->execute([':id' => $id]);
    $images = $imgStmt->fetchAll(PDO::FETCH_COLUMN);
    $property['images'] = $images;
    echo json_encode(['success' => true, 'data' => $property]);
} else {
    echo json_encode(['success' => false, 'message' => 'Property not found']);
}

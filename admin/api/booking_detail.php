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
    SELECT b.id, b.start_date, b.end_date, b.total_amount, b.status, b.notes, b.created_at,
           p.title AS property_title, p.city AS property_city, p.address AS property_address, p.rent_amount AS property_rent,
           s.full_name AS student_name, s.email AS student_email, s.phone AS student_phone,
           o.full_name AS owner_name, o.email AS owner_email, o.phone AS owner_phone
    FROM bookings b
    LEFT JOIN properties p ON b.property_id = p.id
    LEFT JOIN users s ON b.student_id = s.id
    LEFT JOIN users o ON b.owner_id = o.id
    WHERE b.id = :id
");
$stmt->execute([':id' => $id]);
$booking = $stmt->fetch();

if ($booking) {
    echo json_encode(['success' => true, 'data' => $booking]);
} else {
    echo json_encode(['success' => false, 'message' => 'Booking not found']);
}

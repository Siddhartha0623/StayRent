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
    SELECT ov.id, ov.government_id_type, ov.government_id_number, ov.government_id_photo,
           ov.ownership_proof_photo, ov.police_verification_status, ov.admin_remarks,
           ov.verified_at, ov.created_at,
           u.full_name AS owner_name, u.email AS owner_email
    FROM owner_verifications ov
    LEFT JOIN users u ON ov.user_id = u.id
    WHERE ov.id = :id
");
$stmt->execute([':id' => $id]);
$verification = $stmt->fetch();

if ($verification) {
    echo json_encode(['success' => true, 'data' => $verification]);
} else {
    echo json_encode(['success' => false, 'message' => 'Verification not found']);
}

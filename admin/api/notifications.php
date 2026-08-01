<?php
session_start();
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['admin_id']) || $_SESSION['admin_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$pdo = db();

try {
    $count = 0;
    $items = [];

    $stmt = $pdo->query("SELECT COUNT(*) as c FROM owner_verifications WHERE police_verification_status = 'pending'");
    $pendingVerifications = $stmt->fetch()['c'] ?? 0;
    $count += $pendingVerifications;

    $recentUsers = $pdo->query("SELECT id, full_name, created_at FROM users ORDER BY created_at DESC LIMIT 5")->fetchAll();
    foreach ($recentUsers as $u) {
        $items[] = ['type' => 'user', 'text' => "New user: {$u['full_name']}", 'time' => $u['created_at']];
    }

    echo json_encode(['success' => true, 'count' => $count, 'items' => $items]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'count' => 0, 'items' => []]);
}

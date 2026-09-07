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

    $unreadMessages = (int) $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
    $count += $unreadMessages;

    if ($unreadMessages > 0) {
        $unreadList = $pdo->query(
            "SELECT id, name, subject, created_at FROM contact_messages WHERE status = 'unread' ORDER BY created_at DESC LIMIT 5"
        )->fetchAll();
        foreach ($unreadList as $m) {
            $items[] = ['type' => 'message', 'text' => "New message from {$m['name']}: {$m['subject']}", 'time' => $m['created_at']];
        }
    }

    $recentUsers = $pdo->query("SELECT id, full_name, created_at FROM users ORDER BY created_at DESC LIMIT 5")->fetchAll();
    foreach ($recentUsers as $u) {
        $items[] = ['type' => 'user', 'text' => "New user: {$u['full_name']}", 'time' => $u['created_at']];
    }

    echo json_encode(['success' => true, 'count' => $count, 'items' => $items]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'count' => 0, 'items' => []]);
}

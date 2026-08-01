<?php
/**
 * StayRent API - Admin Toggle User Active
 *
 * POST /api/admin/users/toggle-active.php
 *
 * Body: { "id": 2 }
 *
 * Auth: Admin only
 */

require_once __DIR__ . '/../../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('admin');

$input = getJsonInput();
if ($input === null || empty($input['id'])) {
    sendValidationErrors(['id' => 'User ID is required']);
}

$targetId = (int) $input['id'];

if ($targetId === $user['id']) {
    sendError('You cannot deactivate your own account');
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $stmt = $db->prepare("SELECT id, full_name, is_active FROM users WHERE id = :id");
    $stmt->execute([':id' => $targetId]);
    $target = $stmt->fetch();

    if (!$target) {
        sendNotFound('User not found');
    }

    $newStatus = $target['is_active'] ? 0 : 1;
    $upd = $db->prepare("UPDATE users SET is_active = :active, updated_at = :now WHERE id = :id");
    $upd->execute([':active' => $newStatus, ':now' => $now, ':id' => $targetId]);

    // Notify user
    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'system', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $targetId,
        ':title'   => $newStatus ? 'Account Activated' : 'Account Deactivated',
        ':message' => $newStatus ? 'Your account has been reactivated.' : 'Your account has been deactivated. Please contact support.',
        ':data'    => json_encode(['admin_action' => 'toggle_active', 'is_active' => $newStatus]),
        ':now'     => $now,
    ]);

    sendSuccess([
        'id'        => $targetId,
        'is_active' => (bool) $newStatus,
    ], "User {$target['full_name']} has been " . ($newStatus ? 'activated' : 'deactivated') . ".");

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to toggle user.');
    }
}

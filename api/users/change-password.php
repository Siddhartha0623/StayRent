<?php
/**
 * StayRent API - Change Password
 *
 * POST /api/users/change-password.php
 *
 * Body: { "current_password": "old123", "new_password": "new456" }
 *
 * Auth: Any authenticated user
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

// Rate limit: 3 password changes per hour per IP
rateLimit('password_change', 3, 3600);

$user = Auth::authenticate();

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$errors = [];
if (empty($input['current_password'])) $errors['current_password'] = 'Current password is required';
if (empty($input['new_password'])) $errors['new_password'] = 'New password is required';
elseif (strlen($input['new_password']) < 8) $errors['new_password'] = 'Password must be at least 8 characters';
elseif (!preg_match('/[A-Z]/', $input['new_password']) || !preg_match('/[0-9]/', $input['new_password']) || !preg_match('/[^A-Za-z0-9]/', $input['new_password'])) {
    $errors['new_password'] = 'Password must contain uppercase, number, and special character';
}

if (!empty($errors)) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // Verify current password
    $stmt = $db->prepare("SELECT password_hash FROM users WHERE id = :uid");
    $stmt->execute([':uid' => $user['id']]);
    $row = $stmt->fetch();

    if (!password_verify($input['current_password'], $row['password_hash'])) {
        sendError('Current password is incorrect');
    }

    // Update
    $newHash = password_hash($input['new_password'], PASSWORD_BCRYPT);
    $upd = $db->prepare("UPDATE users SET password_hash = :hash, updated_at = :now WHERE id = :uid");
    $upd->execute([':hash' => $newHash, ':now' => $now, ':uid' => $user['id']]);

    // Revoke all other tokens
    $revStmt = $db->prepare("
        UPDATE jwt_tokens SET is_revoked = 1 WHERE user_id = :uid AND token != :current
    ");
    $currentToken = Auth::getTokenFromHeader();
    if ($currentToken) {
        $revStmt->execute([':uid' => $user['id'], ':current' => $currentToken]);
    }

    sendSuccess([], 'Password changed successfully. Other sessions have been logged out.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to change password.');
    }
}

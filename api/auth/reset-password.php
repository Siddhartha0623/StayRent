<?php
/**
 * StayRent API - Reset Password
 *
 * POST /api/auth/reset-password.php
 *
 * Body: {
 *   "token": "a1b2c3d4...",
 *   "password": "NewP@ssw0rd",
 *   "password_confirm": "NewP@ssw0rd"
 * }
 *
 * Accepts a password reset token and sets a new password.
 * Token must be valid, not expired, and not already used.
 * After successful reset, all existing JWT sessions for the user are revoked.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

// Rate limit: 3 reset attempts per hour per IP
rateLimit('reset_password', 3, 3600);

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

// ─── Validate input ────────────────────────────────────────
$errors = [];

$token = trim($input['token'] ?? '');
$password = $input['password'] ?? '';
$passwordConfirm = $input['password_confirm'] ?? '';

if (empty($token)) {
    $errors['token'] = 'Reset token is required';
} elseif (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    $errors['token'] = 'Invalid reset token format';
}

if (empty($password)) {
    $errors['password'] = 'New password is required';
} elseif (!validatePassword($password)) {
    $errors['password'] = 'Password must be at least 8 characters with uppercase, lowercase, and a number';
}

if (empty($passwordConfirm)) {
    $errors['password_confirm'] = 'Password confirmation is required';
} elseif ($password !== $passwordConfirm) {
    $errors['password_confirm'] = 'Passwords do not match';
}

if (!empty($errors)) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // Hash the incoming token and look it up
    $tokenHash = hash('sha256', $token);

    $stmt = $db->prepare("
        SELECT pr.id, pr.user_id, pr.expires_at, pr.used_at,
               u.is_active, u.id AS uid
        FROM password_resets pr
        JOIN users u ON u.id = pr.user_id
        WHERE pr.token = :token
        LIMIT 1
    ");
    $stmt->execute([':token' => $tokenHash]);
    $reset = $stmt->fetch();

    if (!$reset) {
        sendError('Invalid or expired reset token', 404);
    }

    // Check if account is active
    if (!$reset['is_active']) {
        sendError('Invalid or expired reset token', 404);
    }

    // Check expiry
    $expiresAt = strtotime($reset['expires_at']);
    if ($expiresAt < time()) {
        sendError('Reset token has expired. Please request a new one.', 410);
    }

    // Check if already used
    if ($reset['used_at'] !== null) {
        sendError('Reset token has already been used. Please request a new one.', 410);
    }

    // ─── Update password ────────────────────────────────────
    $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

    $upd = $db->prepare("UPDATE users SET password_hash = :hash, updated_at = :now WHERE id = :uid");
    $upd->execute([':hash' => $newHash, ':now' => $now, ':uid' => $reset['user_id']]);

    // ─── Mark token as used ─────────────────────────────────
    $useStmt = $db->prepare("UPDATE password_resets SET used_at = :now WHERE id = :id");
    $useStmt->execute([':now' => $now, ':id' => $reset['id']]);

    // ─── Revoke ALL existing JWT sessions for this user ─────
    $revStmt = $db->prepare("UPDATE jwt_tokens SET is_revoked = TRUE WHERE user_id = :uid AND is_revoked = FALSE");
    $revStmt->execute([':uid' => $reset['user_id']]);
    $revokedCount = $revStmt->rowCount();

    sendSuccess([
        'revoked_sessions' => $revokedCount,
    ], 'Password reset successful. Please login with your new password.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to reset password.');
    }
}

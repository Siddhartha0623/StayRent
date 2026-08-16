<?php
/**
 * StayRent API - Forgot Password
 *
 * POST /api/auth/forgot-password.php
 *
 * Body: { "email": "user@example.com" }
 *
 * Sends a password reset token. Returns success even if email not found (prevents enumeration).
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$input = getJsonInput();
if (empty($input['email']) || !validateEmail($input['email'])) {
    sendSuccess(null, 'If the email exists, a reset link has been sent');
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $stmt = $db->prepare("SELECT id FROM users WHERE email = :email AND is_active = 1 LIMIT 1");
    $stmt->execute([':email' => $input['email']]);
    $user = $stmt->fetch();

    if ($user) {
        $token  = bin2hex(random_bytes(32));
        $expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));

        // Only a SHA-256 hash of the token is stored, so a database read or
        // log leak cannot be used to reset a password. The raw token is
        // delivered out-of-band (email/link), never in the API response.
        $tokenHash = hash('sha256', $token);

        // Invalidate any previous tokens for this user
        $delStmt = $db->prepare("DELETE FROM password_resets WHERE user_id = :uid");
        $delStmt->execute([':uid' => $user['id']]);

        $insStmt = $db->prepare("
            INSERT INTO password_resets (user_id, token, expires_at, created_at)
            VALUES (:uid, :token, :expires, :now)
        ");
        $insStmt->execute([
            ':uid'     => $user['id'],
            ':token'   => $tokenHash,
            ':expires' => $expiry,
            ':now'     => $now,
        ]);

        sendSuccess(null, 'If the email exists, a reset link has been sent');
    }

    sendSuccess(null, 'If the email exists, a reset link has been sent');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to process request.');
    }
}

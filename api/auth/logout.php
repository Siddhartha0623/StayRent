<?php
/**
 * StayRent API - User Logout
 *
 * POST /api/auth/logout.php
 *
 * Headers:
 *   Authorization: Bearer {token}
 *
 * Response (200):
 *   { "success": true, "message": "Logged out successfully" }
 *
 * What it does:
 *   1. Extracts JWT from Authorization header
 *   2. Marks the token as revoked in jwt_tokens table
 *   3. Returns success
 */

require_once __DIR__ . '/../bootstrap.php';

// Only POST allowed
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

// ─── Authenticate ───────────────────────────────────────────
$user = requireAuth(); // Sends 401 if not authenticated

// ─── Database ───────────────────────────────────────────────
try {
    $db = db();

    // Get the current token from header
    $token = getTokenFromHeader();

    // Mark token as revoked in database
    $stmt = $db->prepare("
        UPDATE jwt_tokens
        SET is_revoked = TRUE
        WHERE user_id = :user_id AND is_revoked = FALSE
    ");
    $stmt->execute([':user_id' => $user['user_id']]);

    $revokedCount = $stmt->rowCount();

    // ─── Clear the HttpOnly auth cookie ─────────────────────
    setcookie('stayrent_token', '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'secure'   => (APP_ENV === 'production'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    sendSuccess([
        'tokens_revoked' => $revokedCount,
    ], 'Logged out successfully');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Logout failed. Please try again.');
    }
}

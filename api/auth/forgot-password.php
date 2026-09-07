<?php
/**
 * StayRent API - Forgot Password
 *
 * POST /api/auth/forgot-password.php
 *
 * Body: { "email": "user@example.com" }
 *
 * Sends a password reset token via email. Returns the same generic response
 * whether or not the account exists (anti-enumeration).
 *
 * Development mode (MAIL_DEV_MODE=true + APP_ENV=development):
 *   Returns the raw reset token in the response for local testing.
 *   The token is ALSO sent via email (mock driver logs it).
 *
 * Production mode:
 *   Never exposes the token. Sends email only.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

// Rate limit: 3 forgot-password requests per hour per IP
rateLimit('forgot_password', 3, 3600);

$genericMessage = 'If the email exists, a reset link has been sent';

$input = getJsonInput();
if (empty($input['email']) || !validateEmail($input['email'])) {
    sendSuccess(null, $genericMessage);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // Look up user — only active accounts
    $stmt = $db->prepare("SELECT id, full_name, email FROM users WHERE email = :email AND is_active = TRUE LIMIT 1");
    $stmt->execute([':email' => $input['email']]);
    $user = $stmt->fetch();

    if ($user) {
        // Generate cryptographically secure reset token
        $token     = bin2hex(random_bytes(32));  // 64-char hex, 128 bits of entropy
        $tokenHash = hash('sha256', $token);     // Only hash stored in DB
        $expiry    = date('Y-m-d H:i:s', time() + RESET_TOKEN_EXPIRY);

        // Invalidate any previous unused tokens for this user
        $delStmt = $db->prepare("DELETE FROM password_resets WHERE user_id = :uid");
        $delStmt->execute([':uid' => $user['id']]);

        // Store hashed token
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

        // Build the reset URL
        $resetUrl = APP_URL . '/reset-password?token=' . $token;

        // Build email HTML
        $emailHtml = emailPasswordResetHtml($user['full_name'], $resetUrl);

        // Send email (mock in dev, SMTP in production)
        emailSend($user['email'], 'StayRent — Reset Your Password', $emailHtml);

        // Production: always return generic message
        // Development: also return the token for local testing
        $data = null;
        if (MAIL_DEV_MODE !== false && APP_ENV !== 'production') {
            $data = ['dev_reset_token' => $token, 'dev_reset_url' => $resetUrl];
        }

        sendSuccess($data, $genericMessage);
    }

    // User not found — return identical response (anti-enumeration)
    sendSuccess(null, $genericMessage);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to process request.');
    }
}

// ─── Email HTML builder ─────────────────────────────────────
function emailPasswordResetHtml(string $name, string $resetUrl): string
{
    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $safeUrl  = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');

    return <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="margin:0;padding:0;background:#f4f5f7;font-family:Inter,system-ui,-apple-system,sans-serif;">
<div style="max-width:480px;margin:40px auto;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">
  <div style="background:#4F46E5;padding:32px 24px;text-align:center;">
    <h1 style="color:#ffffff;font-size:22px;margin:0;">StayRent</h1>
  </div>
  <div style="padding:32px 24px;">
    <h2 style="color:#1e293b;font-size:18px;margin:0 0 16px;">Reset Your Password</h2>
    <p style="color:#475569;font-size:14px;line-height:1.6;margin:0 0 24px;">
      Hi {$safeName},<br><br>
      We received a request to reset your StayRent password. Click the button below to choose a new password.
    </p>
    <div style="text-align:center;margin:0 0 24px;">
      <a href="{$safeUrl}" style="display:inline-block;background:#4F46E5;color:#ffffff;text-decoration:none;padding:14px 32px;border-radius:8px;font-weight:600;font-size:14px;">Reset Password</a>
    </div>
    <p style="color:#94a3b8;font-size:12px;line-height:1.6;margin:0;">
      This link expires in 1 hour. If you didn't request a password reset, you can safely ignore this email.
    </p>
  </div>
</div>
</body>
</html>
HTML;
}

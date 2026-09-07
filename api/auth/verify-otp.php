<?php
/**
 * StayRent API - Verify OTP (phone verification for registration)
 *
 * POST /api/auth/verify-otp.php
 *
 * Body (JSON):
 *   { "phone": "+917365056607", "otp": "483920" }
 *
 * Response (200):
 *   { "success": true, "message": "Phone verified successfully", "data": { "phone": "...", "verified": true } }
 *
 * On success the verification row is marked verified. The register
 * endpoint consumes it (deletes after use) so it cannot be replayed.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

rateLimit('verify_otp', 10, 900);

$input = getJsonInput();
$phone = trim($input['phone'] ?? '');
$otp   = trim($input['otp'] ?? '');

if (!validatePhone($phone)) {
    sendValidationErrors(['phone' => 'Invalid phone number']);
}
if (!preg_match('/^\d{6}$/', $otp)) {
    sendValidationErrors(['otp' => 'OTP must be a 6-digit code']);
}

$phone = normalizeIndianPhone($phone);

try {
    $db = db();

    $stmt = $db->prepare("
        SELECT id, otp_hash, attempts, is_verified, expires_at
        FROM phone_verifications
        WHERE phone = :phone
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->execute([':phone' => $phone]);
    $row = $stmt->fetch();

    if (!$row) {
        sendError('No OTP request found. Please request a new OTP.', 404);
    }

    if ((int) $row['is_verified'] === 1) {
        sendSuccess(['phone' => $phone, 'verified' => true], 'Phone already verified');
    }

    if (strtotime($row['expires_at']) < time()) {
        sendError('This OTP has expired. Please request a new one.', 410);
    }

    if ((int) $row['attempts'] >= OTP_MAX_ATTEMPTS) {
        sendError('Too many incorrect attempts. Please request a new OTP.', 429);
    }

    if (!password_verify($otp, $row['otp_hash'])) {
        $newAttempts = (int) $row['attempts'] + 1;
        $update = $db->prepare("UPDATE phone_verifications SET attempts = :attempts WHERE id = :id");
        $update->execute([':attempts' => $newAttempts, ':id' => $row['id']]);
        if ($newAttempts >= OTP_MAX_ATTEMPTS) {
            sendError('Too many incorrect attempts. Please request a new OTP.', 429);
        }
        sendError('Incorrect OTP. Please try again.', 422);
    }

    // Mark verified — single-use enforced by register's DELETE.
    $mark = $db->prepare("UPDATE phone_verifications SET is_verified = TRUE, attempts = 0 WHERE id = :id");
    $mark->execute([':id' => $row['id']]);

    sendSuccess(['phone' => $phone, 'verified' => true], 'Phone verified successfully');

} catch (PDOException $e) {
    if (defined('APP_DEBUG') && APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to verify OTP.');
    }
}

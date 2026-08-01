<?php
/**
 * StayRent API - Send OTP (phone verification for registration)
 *
 * POST /api/auth/send-otp.php
 *
 * Body (JSON):
 *   { "phone": "+917365056607" }
 *
 * Response (200):
 *   {
 *     "success": true,
 *     "message": "OTP sent successfully",
 *     "data": { "phone": "+917365056607", "resend_in": 30 }
 *   }
 *
 * In development (APP_ENV=development) the OTP is included as
 * "dev_otp" so local testing works without an SMS gateway.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

rateLimit('send_otp', 5, 900);

$input = getJsonInput();
$phone = trim($input['phone'] ?? '');

if (!validatePhone($phone)) {
    sendValidationErrors(['phone' => 'Invalid phone number (Indian format: 10 digits)']);
}

$phone = normalizeIndianPhone($phone);

try {
    $db = db();

    // Block if the phone is already registered
    $stmt = $db->prepare("SELECT id FROM users WHERE phone = :phone LIMIT 1");
    $stmt->execute([':phone' => $phone]);
    if ($stmt->fetch()) {
        sendError('This phone number is already registered. Please sign in instead.', 409);
    }

    // Cooldown: max one OTP per 30 seconds per phone
    $cooldownStmt = $db->prepare("
        SELECT created_at FROM phone_verifications
        WHERE phone = :phone
        ORDER BY id DESC LIMIT 1
    ");
    $cooldownStmt->execute([':phone' => $phone]);
    $last = $cooldownStmt->fetch();
    if ($last && (time() - strtotime($last['created_at'])) < 30) {
        sendError('Please wait a moment before requesting a new OTP.', 429);
    }

    // Generate 6-digit OTP
    $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $otpHash = password_hash($otp, PASSWORD_BCRYPT, ['cost' => 10]);
    $expiresAt = date('Y-m-d H:i:s', time() + 300); // 5 minutes

    // One active request per phone at a time: delete any previous, then insert
    $del = $db->prepare("DELETE FROM phone_verifications WHERE phone = :phone");
    $del->execute([':phone' => $phone]);

    $ins = $db->prepare("
        INSERT INTO phone_verifications (phone, otp_hash, attempts, is_verified, expires_at, created_at)
        VALUES (:phone, :hash, 0, 0, :expires, NOW())
    ");
    $ins->execute([':phone' => $phone, ':hash' => $otpHash, ':expires' => $expiresAt]);

    // ─── Deliver OTP ─────────────────────────────────────────
    // Production: integrate an SMS gateway here (Msg91, Twilio, AWS SNS, ...).
    // Development: echo it back so the flow can be tested locally.
    if (defined('APP_ENV') && APP_ENV === 'development') {
        error_log("[StayRent] OTP for {$phone}: {$otp}");
    } else {
        // @todo: sendOtpSms($phone, $otp);
        error_log("[StayRent] OTP for {$phone}: {$otp}");
    }

    $data = [
        'phone'      => $phone,
        'resend_in'  => 30,
        'expires_in' => 300,
    ];
    if (defined('APP_ENV') && APP_ENV === 'development') {
        $data['dev_otp'] = $otp;
    }

    sendSuccess($data, 'OTP sent successfully');

} catch (PDOException $e) {
    if (defined('APP_DEBUG') && APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to send OTP.');
    }
}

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
 *     "data": { "phone": "+917365056607", "resend_in": 30, "expires_in": 300 }
 *   }
 *
 * In development (APP_ENV=development && OTP_DEV_MODE=true) the OTP is
 * included as "dev_otp" so local testing works without an SMS gateway.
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

// Determine client IP for auditing (same logic as rate limiter)
if (env('TRUST_PROXY', false)) {
    $clientIp = $_SERVER['HTTP_X_FORWARDED_FOR']
        ?? $_SERVER['HTTP_X_REAL_IP']
        ?? $_SERVER['REMOTE_ADDR']
        ?? '0.0.0.0';
} else {
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}
if (str_contains($clientIp, ',')) {
    $clientIp = trim(explode(',', $clientIp)[0]);
}

$devMode = (APP_ENV === 'development' && OTP_DEV_MODE);

try {
    $db = db();

    // ─── Avoid enumeration: return success for already-registered phones ──
    $stmt = $db->prepare("SELECT id FROM users WHERE phone = :phone LIMIT 1");
    $stmt->execute([':phone' => $phone]);
    $alreadyRegistered = (bool) $stmt->fetch();

    // ─── Cooldown: max one OTP per N seconds per phone ────────────────────
    $cooldownStmt = $db->prepare("
        SELECT created_at FROM phone_verifications
        WHERE phone = :phone
        ORDER BY id DESC LIMIT 1
    ");
    $cooldownStmt->execute([':phone' => $phone]);
    $last = $cooldownStmt->fetch();
    if ($last && (time() - strtotime($last['created_at'])) < OTP_RESEND_COOLDOWN) {
        $remaining = OTP_RESEND_COOLDOWN - (time() - strtotime($last['created_at']));
        sendError("Please wait {$remaining} seconds before requesting a new OTP.", 429);
    }

    // ─── Per-phone daily send cap ──────────────────────────────────────────
    $capStmt = $db->prepare("
        SELECT COUNT(*) AS cnt FROM otp_sends
        WHERE phone = :phone AND sent_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
    ");
    $capStmt->execute([':phone' => $phone]);
    $sendCount = (int) $capStmt->fetch()['cnt'];
    if ($sendCount >= OTP_MAX_SENDS_PER_PHONE) {
        sendError('You have reached the maximum number of OTP requests for today. Please try again tomorrow.', 429);
    }

    // If already registered we return success but skip OTP creation and SMS.
    if ($alreadyRegistered) {
        // Build a generic success response (same shape as a real send) to
        // prevent enumeration via response differences.
        $data = [
            'phone'      => $phone,
            'resend_in'  => OTP_RESEND_COOLDOWN,
            'expires_in' => OTP_EXPIRY_SECONDS,
        ];
        if ($devMode) {
            // Give a dev OTP so tests that hit this path still see dev_otp
            $dummyOtp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $data['dev_otp'] = $dummyOtp;
        }
        sendSuccess($data, 'OTP sent successfully');
    }

    // ─── Generate secure 6-digit OTP ──────────────────────────────────────
    $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $otpHash   = password_hash($otp, PASSWORD_BCRYPT, ['cost' => 10]);
    $expiresAt = date('Y-m-d H:i:s', time() + OTP_EXPIRY_SECONDS);

    // ─── Invalidate previous OTP for this phone ───────────────────────────
    $del = $db->prepare("DELETE FROM phone_verifications WHERE phone = :phone");
    $del->execute([':phone' => $phone]);

    // ─── Store new OTP ────────────────────────────────────────────────────
    $ins = $db->prepare("
        INSERT INTO phone_verifications (phone, ip_address, device_info, otp_hash, attempts, is_verified, expires_at, created_at)
        VALUES (:phone, :ip, :device, :hash, 0, 0, :expires, NOW())
    ");
    $ins->execute([
        ':phone'   => $phone,
        ':ip'      => $clientIp,
        ':device'  => null,
        ':hash'    => $otpHash,
        ':expires' => $expiresAt,
    ]);

    // ─── Track send for daily cap ─────────────────────────────────────────
    $track = $db->prepare("
        INSERT INTO otp_sends (phone, ip_address, sent_at)
        VALUES (:phone, :ip, NOW())
    ");
    $track->execute([':phone' => $phone, ':ip' => $clientIp]);

    // ─── Deliver OTP via SMS abstraction ──────────────────────────────────
    if ($devMode) {
        // Mock driver is already configured by env; sendOtpSms logs it.
        // We also expose dev_otp in the response for local testing.
        sendOtpSms($phone, $otp);
        $data = [
            'phone'      => $phone,
            'resend_in'  => OTP_RESEND_COOLDOWN,
            'expires_in' => OTP_EXPIRY_SECONDS,
            'dev_otp'    => $otp,
        ];
        sendSuccess($data, 'OTP sent successfully');
    } else {
        $result = sendOtpSms($phone, $otp);
        if ($result['success']) {
            $data = [
                'phone'      => $phone,
                'resend_in'  => OTP_RESEND_COOLDOWN,
                'expires_in' => OTP_EXPIRY_SECONDS,
            ];
            sendSuccess($data, 'OTP sent successfully');
        } else {
            error_log("[StayRent] SMS delivery failed for {$phone}: " . ($result['error'] ?? 'unknown'));
            sendError('Failed to send OTP. Please try again.', 502);
        }
    }

} catch (PDOException $e) {
    if (defined('APP_DEBUG') && APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to send OTP.');
    }
}

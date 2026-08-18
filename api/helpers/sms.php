<?php
/**
 * StayRent API - SMS Abstraction Layer
 *
 * Provider-agnostic SMS delivery for OTP. Auth code calls sendOtpSms()
 * and never depends on a specific provider.
 *
 * Drivers:
 *   - mock  : development/testing — logs OTP, no real SMS sent
 *   - msg91 : MSG91 transactional OTP (production-ready when configured)
 *
 * Credentials are read from environment variables only (server-side .env).
 */

/**
 * Send an OTP via the configured SMS driver.
 *
 * @param string $phone  Normalized phone number (e.g. +917365056607)
 * @param string $otp    6-digit OTP plaintext (never stored by this layer)
 * @return array         ['success' => bool, 'provider' => string, 'message' => string]
 */
function sendOtpSms(string $phone, string $otp): array
{
    $driver = SMS_DRIVER;

    if ($driver === 'mock') {
        return smsMockSend($phone, $otp);
    }

    if ($driver === 'msg91') {
        return smsMsg91Send($phone, $otp);
    }

    error_log("[StayRent SMS] Unknown driver: {$driver}");
    return ['success' => false, 'provider' => $driver, 'error' => 'Unknown SMS driver'];
}

// ─── Mock Driver ───────────────────────────────────────────────

/**
 * Development mock driver. Logs the OTP server-side; no real SMS.
 * From the application's perspective it behaves identically to a real
 * provider (returns structured success/failure).
 */
function smsMockSend(string $phone, string $otp): array
{
    error_log("[StayRent SMS Mock] OTP for {$phone}: {$otp}");
    return [
        'success'  => true,
        'provider' => 'mock',
        'message'  => 'OTP delivered via mock driver',
    ];
}

// ─── MSG91 Driver ──────────────────────────────────────────────

/**
 * MSG91 OTP API v5 — sends a transactional OTP.
 *
 * Required env vars (server-side only):
 *   SMS_API_KEY      — MSG91 auth key
 *   SMS_SENDER_ID    — DLT-registered sender ID (optional, provider default)
 *   SMS_TEMPLATE_ID  — DLT-approved template ID
 *   SMS_TIMEOUT_MS   — request timeout (default 10000)
 *
 * Reference: https://docs.msg91.com/reference/send-otp
 */
function smsMsg91Send(string $phone, string $otp): array
{
    $apiKey    = env('SMS_API_KEY', '');
    $templateId = env('SMS_TEMPLATE_ID', '');
    $timeoutMs = (int) env('SMS_TIMEOUT_MS', 10000);

    if ($apiKey === '' || $templateId === '') {
        return [
            'success'  => false,
            'provider' => 'msg91',
            'error'    => 'SMS_API_KEY and SMS_TEMPLATE_ID must be configured for MSG91',
        ];
    }

    $otpExpiryMin = (int) env('OTP_EXPIRY_SECONDS', 300) / 60;

    $payload = json_encode([
        'otp'         => $otp,
        'mobile'      => $phone,
        'template_id' => $templateId,
        'otp_expiry'  => max(1, (int) ceil($otpExpiryMin)),
    ]);

    $ch = curl_init('https://control.msg91.com/api/v5/otp');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'authkey: ' . $apiKey,
        ],
        CURLOPT_TIMEOUT_MS     => $timeoutMs,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($response === false || $curlErr !== '') {
        error_log("[StayRent SMS MSG91] cURL error for {$phone}: {$curlErr}");
        return [
            'success'  => false,
            'provider' => 'msg91',
            'error'    => 'Network error: ' . $curlErr,
        ];
    }

    $data = json_decode($response, true) ?: [];

    if ($httpCode === 200 && isset($data['type']) && $data['type'] === 'success') {
        return [
            'success'  => true,
            'provider' => 'msg91',
            'message'  => 'OTP sent',
        ];
    }

    $msg = $data['message'] ?? $data['msg'] ?? 'Unknown MSG91 error';
    error_log("[StayRent SMS MSG91] Failed (HTTP {$httpCode}) for {$phone}: {$msg}");
    return [
        'success'  => false,
        'provider' => 'msg91',
        'error'    => $msg,
    ];
}

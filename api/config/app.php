<?php
/**
 * StayRent API - Application Configuration
 *
 * Central config: URLs, JWT secrets, upload limits, timezones.
 * Loaded by every API endpoint.
 */

// Prevent direct access
if (!defined('STAYRENT_APP')) {
    // Allow access when included from endpoints
}

// ─── Environment ────────────────────────────────────────────
define('APP_NAME',      env('APP_NAME', 'StayRent'));
define('APP_ENV',       env('APP_ENV', 'development'));  // production | development
define('APP_DEBUG',     env('APP_DEBUG', false));        // false in production
define('APP_URL',       env('APP_URL', 'http://localhost:8000'));
define('API_URL',       APP_URL . '/api');

// ─── Timezone ───────────────────────────────────────────────
date_default_timezone_set('Asia/Kolkata');

// ─── JWT Configuration ──────────────────────────────────────
define('JWT_SECRET',    env('JWT_SECRET', ''));
define('JWT_EXPIRY',    env('JWT_EXPIRY', 86400));       // 24 hours in seconds
define('JWT_ISSUER',    env('JWT_ISSUER', 'stayrent-api'));

// Never run in production with a missing/placeholder JWT secret — a known
// secret lets anyone forge auth tokens. Fail loudly instead of signing with it.
$defaultSecrets = ['', 'CHANGE_ME_IN_PRODUCTION', 'dev_only_local_stayrent_secret_change_in_prod_2026'];
if (APP_ENV === 'production' && (in_array(JWT_SECRET, $defaultSecrets, true) || strlen(JWT_SECRET) < 32)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Server misconfigured: JWT_SECRET must be a strong, unique value in production.']);
    exit;
}

// ─── Payment Gateway Configuration ─────────────────────────
// PAYMENT_DRIVER controls how payments are verified:
//   * 'manual'   - dev/test only: the legacy pay endpoints confirm payments
//                  immediately (no real money). NEVER allowed in production.
//   * 'razorpay' - production: payments go through the Razorpay Orders API +
//                  signed webhook (api/payments/webhook.php). Client-provided
//                  transaction ids are never treated as proof of payment.
define('PAYMENT_DRIVER', env('PAYMENT_DRIVER', APP_ENV === 'production' ? 'razorpay' : 'manual'));
define('RAZORPAY_KEY_ID', env('RAZORPAY_KEY_ID', ''));
define('RAZORPAY_KEY_SECRET', env('RAZORPAY_KEY_SECRET', ''));
define('RAZORPAY_WEBHOOK_SECRET', env('RAZORPAY_WEBHOOK_SECRET', ''));
define('RAZORPAY_CURRENCY', env('RAZORPAY_CURRENCY', 'INR'));
define('RAZORPAY_API_BASE', 'https://api.razorpay.com/v1');

// Never run in production without a real payment gateway. A production deploy
// with the manual driver (or missing gateway credentials) would let anyone
// mark payments as complete and drain the wallet via withdrawals. Fail loudly.
if (APP_ENV === 'production' && (
    PAYMENT_DRIVER !== 'razorpay'
    || RAZORPAY_KEY_ID === ''
    || RAZORPAY_KEY_SECRET === ''
    || RAZORPAY_WEBHOOK_SECRET === ''
)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Server misconfigured: PAYMENT_DRIVER must be "razorpay" with RAZORPAY_KEY_ID, RAZORPAY_KEY_SECRET and RAZORPAY_WEBHOOK_SECRET set in production.']);
    exit;
}

// ─── SMS / OTP Configuration ────────────────────────────────
// SMS_DRIVER controls OTP delivery:
//   * 'mock'  - dev/test only: OTP logged, never sent. NEVER allowed in production.
//   * 'msg91' - production: MSG91 transactional OTP API. Requires SMS_API_KEY + SMS_TEMPLATE_ID.
define('SMS_DRIVER',       env('SMS_DRIVER', APP_ENV === 'production' ? 'msg91' : 'mock'));
define('SMS_API_KEY',      env('SMS_API_KEY', ''));
define('SMS_SENDER_ID',    env('SMS_SENDER_ID', ''));
define('SMS_TEMPLATE_ID',  env('SMS_TEMPLATE_ID', ''));
define('SMS_TIMEOUT_MS',   (int) env('SMS_TIMEOUT_MS', 10000));

define('OTP_EXPIRY_SECONDS',       (int) env('OTP_EXPIRY_SECONDS', 300));      // 5 min
define('OTP_MAX_ATTEMPTS',         (int) env('OTP_MAX_ATTEMPTS', 5));          // per OTP row
define('OTP_RESEND_COOLDOWN',      (int) env('OTP_RESEND_COOLDOWN', 30));      // seconds
define('OTP_MAX_SENDS_PER_PHONE',  (int) env('OTP_MAX_SENDS_PER_PHONE', 10)); // per 24h
// Coerce OTP_DEV_MODE to a boolean so that the string "false" from .env is
// correctly treated as false (not truthy).  The env() helper already coerces
// "true"/"false" strings, but the inline default here may bypass env() when
// the variable is not set at all, so we normalise explicitly.
$otpDevRaw = env('OTP_DEV_MODE', APP_ENV === 'production' ? false : true);
define('OTP_DEV_MODE', filter_var($otpDevRaw, FILTER_VALIDATE_BOOLEAN));

// Never run in production with mock SMS or missing credentials. A production
// deploy with mock driver would silently drop every OTP, breaking registration
// and phone verification. Fail loudly.
if (APP_ENV === 'production') {
    if (SMS_DRIVER === 'mock') {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Server misconfigured: SMS_DRIVER cannot be "mock" in production.']);
        exit;
    }
    if (OTP_DEV_MODE !== false) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Server misconfigured: OTP_DEV_MODE must be false in production.']);
        exit;
    }
    if (SMS_DRIVER === 'msg91' && (SMS_API_KEY === '' || SMS_TEMPLATE_ID === '')) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Server misconfigured: SMS_API_KEY and SMS_TEMPLATE_ID must be set for MSG91 in production.']);
        exit;
    }
}

// ─── Email / Mail Configuration ─────────────────────────────
// MAIL_DRIVER controls email delivery:
//   * 'mock'  - dev/test only: emails logged to temp file. NEVER allowed in production.
//   * 'smtp'  - production: PHPMailer via SMTP (Composer) or native mail() fallback.
define('MAIL_DRIVER',      env('MAIL_DRIVER', APP_ENV === 'production' ? 'smtp' : 'mock'));
define('MAIL_HOST',        env('MAIL_HOST', 'smtp.gmail.com'));
define('MAIL_PORT',        (int) env('MAIL_PORT', 587));
define('MAIL_USERNAME',    env('MAIL_USERNAME', ''));
define('MAIL_PASSWORD',    env('MAIL_PASSWORD', ''));
define('MAIL_ENCRYPTION',  env('MAIL_ENCRYPTION', 'tls'));
define('MAIL_FROM_ADDRESS', env('MAIL_FROM_ADDRESS', 'noreply@stayrent.com'));
define('MAIL_FROM_NAME',    env('MAIL_FROM_NAME', 'StayRent'));
define('MAIL_DEV_MODE',     filter_var(env('MAIL_DEV_MODE', APP_ENV === 'production' ? false : true), FILTER_VALIDATE_BOOLEAN));

// Password reset token expiry (seconds). Default 1 hour.
define('RESET_TOKEN_EXPIRY', (int) env('RESET_TOKEN_EXPIRY', 3600));

// Never run in production with mock email or missing SMTP credentials.
if (APP_ENV === 'production') {
    if (MAIL_DRIVER === 'mock') {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Server misconfigured: MAIL_DRIVER cannot be "mock" in production.']);
        exit;
    }
    if (MAIL_DRIVER === 'smtp' && (MAIL_USERNAME === '' || MAIL_PASSWORD === '')) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Server misconfigured: MAIL_USERNAME and MAIL_PASSWORD must be set for SMTP in production.']);
        exit;
    }
}

// ─── Firebase Cloud Messaging ───────────────────────────────
// FCM_PROJECT_ID / FCM_CLIENT_EMAIL / FCM_PRIVATE_KEY come from a
// Firebase service-account JSON (Project settings -> Service accounts ->
// "Generate new private key"). Paste the three fields into .env. Push is a
// complement to the in-app notifications table: when these are unset, all
// notification_push() calls are silent no-ops and DB notifications still work.
define('FCM_PROJECT_ID',    env('FCM_PROJECT_ID', ''));
define('FCM_CLIENT_EMAIL',  env('FCM_CLIENT_EMAIL', ''));
define('FCM_PRIVATE_KEY',   env('FCM_PRIVATE_KEY', ''));
define('FCM_API_BASE',      env('FCM_API_BASE', 'https://fcm.googleapis.com/v1/projects/' . (env('FCM_PROJECT_ID', '') ?: 'stayrent-fb0a9') . '/messages:send'));
define('FCM_TIMEOUT_SECS',  (int) env('FCM_TIMEOUT_SECS', 10));

// ─── Google Maps ─────────────────────────────────────────────
// Server key (GOOGLE_MAPS_API_KEY): IP-restricted, used for server-side geocoding.
// Browser key (GOOGLE_MAPS_BROWSER_KEY): referrer-restricted, injected into HTML
//   for Google Places autocomplete on the registration/profile pages.
define('GOOGLE_MAPS_API_KEY',       env('GOOGLE_MAPS_API_KEY', ''));
define('GOOGLE_MAPS_BROWSER_KEY',   env('GOOGLE_MAPS_BROWSER_KEY', ''));

// ─── Upload Configuration ───────────────────────────────────
define('UPLOAD_PATH',   env('UPLOAD_PATH', __DIR__ . '/../uploads'));
define('UPLOAD_URL',    APP_URL . '/api/uploads');
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5MB

define('ALLOWED_IMAGE_TYPES', [
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/gif',
]);

define('ALLOWED_IMAGE_EXTENSIONS', ['jpg', 'jpeg', 'png', 'webp', 'gif']);

// ─── Pagination ─────────────────────────────────────────────
define('DEFAULT_PAGE',      1);
define('DEFAULT_PER_PAGE',  20);
define('MAX_PER_PAGE',      100);

// ─── Commission ─────────────────────────────────────────────
// Commission rates are explicit per provider type:
//   * General service providers            -> 5%
//   * Food providers (Home Cook/Kitchen)   -> 10%
define('SERVICE_COMMISSION_RATE', env('SERVICE_COMMISSION_RATE', 5.00));
define('FOOD_COMMISSION_RATE',     env('FOOD_COMMISSION_RATE', 10.00));
define('DEFAULT_COMMISSION_RATE',  SERVICE_COMMISSION_RATE); // legacy alias

// ─── CORS ───────────────────────────────────────────────────
// CORS headers are handled by middleware/cors.php
// Content-Type is set by api/bootstrap.php for API endpoints. This file is
// also loaded by the services portal (HTML pages + AJAX), so only emit the
// JSON header when the request actually expects JSON — otherwise portal HTML
// pages would render as raw text.
$srAccept = $_SERVER['HTTP_ACCEPT'] ?? '';
$srXrw    = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
if (str_contains($srAccept, 'application/json') || strtolower($srXrw) === 'xmlhttprequest') {
    header('Content-Type: application/json; charset=utf-8');
}

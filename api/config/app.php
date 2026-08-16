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

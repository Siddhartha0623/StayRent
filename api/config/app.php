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
define('JWT_SECRET',    env('JWT_SECRET', 'CHANGE_ME_IN_PRODUCTION'));
define('JWT_EXPIRY',    env('JWT_EXPIRY', 86400));       // 24 hours in seconds
define('JWT_ISSUER',    env('JWT_ISSUER', 'stayrent-api'));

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
define('DEFAULT_COMMISSION_RATE', 10.00); // 10%

// ─── CORS ───────────────────────────────────────────────────
// CORS headers are handled by middleware/cors.php
// Only set Content-Type here
header('Content-Type: application/json; charset=utf-8');

// Content-Type header set above; CORS handled by middleware/cors.php

<?php
/**
 * StayRent API - Bootstrap
 *
 * Include this file at the top of every API endpoint.
 *
 * Usage:
 * require_once __DIR__ . '/../bootstrap.php';
 */

// Prevent double loading
if (defined('STAYRENT_BOOTSTRAP')) {
    return;
}
define('STAYRENT_BOOTSTRAP', true);

/*
|--------------------------------------------------------------------------
| CORS
|--------------------------------------------------------------------------
|
| CORS headers are handled by middleware/cors.php below, which only
| echoes the origin when it is on the allowlist. Reflecting an arbitrary
| Origin with Access-Control-Allow-Credentials would let any site read
| authenticated responses.
*/

header("Content-Type: application/json; charset=UTF-8");

/*
|--------------------------------------------------------------------------
| Load Environment
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/helpers/env.php';

/*
|--------------------------------------------------------------------------
| Configuration
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/helpers/response.php';
require_once __DIR__ . '/helpers/validation.php';
require_once __DIR__ . '/helpers/jwt.php';
require_once __DIR__ . '/helpers/upload.php';
require_once __DIR__ . '/helpers/rate_limit.php';
require_once __DIR__ . '/helpers/geo.php';
require_once __DIR__ . '/helpers/commission.php';
require_once __DIR__ . '/helpers/provider_services.php';
require_once __DIR__ . '/helpers/payments.php';
require_once __DIR__ . '/helpers/owner_wallet.php';
require_once __DIR__ . '/helpers/sms.php';
require_once __DIR__ . '/helpers/email.php';
require_once __DIR__ . '/helpers/fcm.php';

/*
|--------------------------------------------------------------------------
| Middleware
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/middleware/cors.php';

require_once __DIR__ . '/middleware/auth.php';

/*
|--------------------------------------------------------------------------
| Global Rate Limit
|--------------------------------------------------------------------------
*/

rateLimit('global', 120, 60);
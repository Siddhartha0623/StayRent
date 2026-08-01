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
| CORS (Development)
|--------------------------------------------------------------------------
*/

$origin = $_SERVER['HTTP_ORIGIN'] ?? '*';

header("Access-Control-Allow-Origin: $origin");
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Headers: Origin, X-Requested-With, Content-Type, Accept, Authorization");
header("Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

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

/*
|--------------------------------------------------------------------------
| Middleware
|--------------------------------------------------------------------------
*/

// Comment this line temporarily if cors.php also sends headers.
// require_once __DIR__ . '/middleware/cors.php';

require_once __DIR__ . '/middleware/auth.php';

/*
|--------------------------------------------------------------------------
| Global Rate Limit
|--------------------------------------------------------------------------
*/

rateLimit('global', 120, 60);
<?php
/**
 * StayRent API - CORS Middleware
 *
 * Handles Cross-Origin Resource Sharing headers.
 * In production, only allows specific origins.
 * In development, allows localhost and emulator origins.
 */

$allowedOrigins = [
    'http://localhost:8000',
    'http://localhost:3000',
    'http://localhost:8080',
    'http://10.0.2.2:8000',      // Android emulator
    'http://10.0.3.2:8000',      // Genymotion
    'http://127.0.0.1:8000',
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (APP_ENV === 'development') {
    // In development, allow specific localhost/emulator origins only
    if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
        header("Access-Control-Allow-Origin: {$origin}");
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, PATCH, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Accept');
        header('Access-Control-Allow-Credentials: true');
    }
} else {
    // In production, allow only the app URL
    $prodOrigins = [APP_URL, 'https://stayrent.com', 'https://www.stayrent.com'];
    if ($origin !== '' && in_array($origin, $prodOrigins, true)) {
        header("Access-Control-Allow-Origin: {$origin}");
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, PATCH, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Accept');
        header('Access-Control-Allow-Credentials: true');
    }
}

header('Access-Control-Max-Age: 86400');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

<?php
/**
 * StayRent API - Health Check
 *
 * GET /api/health.php
 *
 * In development: returns full server info (useful for debugging).
 * In production: returns minimal status only (no info leakage).
 */

require_once __DIR__ . '/bootstrap.php';

if (APP_ENV === 'production') {
    // Production: minimal info, no DB version, no PHP version, no server software
    try {
        $pdo = db();
        $pdo->query("SELECT 1");
        sendSuccess(['status' => 'healthy'], 'API is healthy');
    } catch (Exception $e) {
        sendServerError('Service unavailable');
    }
} else {
    // Development: full diagnostic info
    $dbStatus = 'connected';
    $dbTables = 0;
    try {
        $pdo = db();
        $result = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'");
        $dbTables = $result->fetchColumn();
    } catch (Exception $e) {
        $dbStatus = 'disconnected: ' . $e->getMessage();
    }

    $uploadsWritable = is_writable(UPLOAD_PATH);

    $response = [
        'status'    => 'healthy',
        'app'       => APP_NAME,
        'env'       => APP_ENV,
        'php'       => phpversion(),
        'database'  => [
            'status'     => $dbStatus,
            'tables'     => $dbTables,
        ],
        'uploads_writable' => $uploadsWritable,
        'timestamp'  => date('Y-m-d H:i:s'),
        'timezone'   => date_default_timezone_get(),
    ];

    sendSuccess($response, 'API is healthy');
}

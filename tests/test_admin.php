<?php
$pages = [
    'index.php',
    'pages/users.php',
    'pages/properties.php',
    'pages/bookings.php',
    'pages/services.php',
    'pages/subscriptions.php',
    'pages/reviews.php',
    'pages/complaints.php',
    'pages/messages.php',
    'pages/emergency.php',
    'pages/verifications.php',
    'pages/service_providers.php',
    'pages/service_categories.php',
    'pages/settings.php',
];

// Unique per-run jar so stale sessions from prior runs can't break the test.
// Pre-create the file: some PHP/curl builds silently skip cookie-jar
// persistence when the jar does not already exist.
$cookieFile = sys_get_temp_dir() . '/stayrent_admin_' . getmypid() . '_' . uniqid() . '.jar';
fclose(fopen($cookieFile, 'w'));
register_shutdown_function(function () use ($cookieFile) { @unlink($cookieFile); });

// First login (CUSTOMREQUEST + POSTFIELDS; plain CURLOPT_POST can
// silently skip cookie-jar persistence on some PHP/curl builds)
$ch = curl_init('http://localhost:8000/admin/auth/login.php');
curl_setopt_array($ch, array(
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_COOKIEFILE => $cookieFile,
    CURLOPT_COOKIEJAR => $cookieFile,
    CURLOPT_CUSTOMREQUEST => 'POST',
    CURLOPT_POSTFIELDS => http_build_query(array('email' => 'admin@stayrent.com', 'password' => 'Admin@123')),
    CURLOPT_FOLLOWLOCATION => true,
));
curl_exec($ch);
curl_close($ch);

echo "=== Admin Page Tests ===\n\n";
$passed = 0;
$failed = 0;

foreach ($pages as $page) {
    $url = 'http://localhost:8000/admin/' . $page;
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_NOBODY => false,
    ));
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // Check for fatal errors
    $hasFatal = (stripos($response, 'Fatal error') !== false) || (stripos($response, 'Unknown column') !== false) || (stripos($response, 'Parse error') !== false);
    $hasDbError = (stripos($response, 'SQLSTATE') !== false);
    $isLoginPage = (stripos($response, 'StayRent Admin - Login') !== false);

    if ($hasFatal || $hasDbError || $httpCode >= 500 || $isLoginPage) {
        $why = $isLoginPage ? ' (session lost — redirected to login)' : '';
        echo "FAIL: {$page} (HTTP {$httpCode}){$why}\n";
        // Extract error message
        if (preg_match('/(Fatal error|Unknown column|SQLSTATE[^<]*)/i', $response, $m)) {
            echo "  Error: " . substr($m[0], 0, 200) . "\n";
        }
        $failed++;
    } else {
        echo "OK: {$page} (HTTP {$httpCode})\n";
        $passed++;
    }
}

// Targeted content check: the active catalog must include Home Kitchen
$ch = curl_init('http://localhost:8000/admin/pages/service_categories.php');
curl_setopt_array($ch, array(
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_COOKIEFILE => $cookieFile,
    CURLOPT_FOLLOWLOCATION => true,
));
$catsBody = curl_exec($ch);
curl_close($ch);
if (stripos($catsBody, 'Home Kitchen') !== false && stripos($catsBody, 'home-kitchen') !== false) {
    echo "OK: service_categories lists Home Kitchen (slug home-kitchen)\n";
    $passed++;
} else {
    echo "FAIL: service_categories missing Home Kitchen category\n";
    $failed++;
}

// Test API detail endpoints
$apiTests = array(
    'api/dashboard.php?action=monthly_signups',
    'api/dashboard.php?action=properties_by_city',
    'api/dashboard.php?action=users_by_role',
    'api/dashboard.php?action=monthly_bookings',
    'api/dashboard.php?action=monthly_commissions',
    'api/notifications.php',
    'api/user_detail.php?id=1',
    'api/property_detail.php?id=1',
    'api/booking_detail.php?id=1',
    'api/service_detail.php?id=1',
    'api/subscription_detail.php?id=1',
    'api/review_detail.php?id=1',
    'api/complaint_detail.php?id=1',
    'api/emergency_detail.php?id=1',
    'api/verification_detail.php?id=1',
    'api/owner_detail.php?id=1',
    'api/provider_detail.php?id=1',
);

echo "\n=== API Detail Endpoint Tests ===\n\n";

foreach ($apiTests as $api) {
    $url = 'http://localhost:8000/admin/' . $api;
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_FOLLOWLOCATION => true,
    ));
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $hasFatal = (stripos($response, 'Fatal error') !== false) || (stripos($response, 'Unknown column') !== false) || (stripos($response, 'Parse error') !== false);
    $hasDbError = (stripos($response, 'SQLSTATE') !== false);
    $hasError = (stripos($response, '"success":false') !== false) || (stripos($response, '"success": false') !== false);

    if ($hasFatal || $hasDbError || $httpCode >= 500) {
        echo "FAIL: {$api} (HTTP {$httpCode})\n";
        if (preg_match('/(Fatal error|Unknown column|SQLSTATE[^<]*)/i', $response, $m)) {
            echo "  Error: " . substr($m[0], 0, 200) . "\n";
        }
        $failed++;
    } else {
        $status = $hasError ? 'OK (no data)' : 'OK';
        echo "{$status}: {$api} (HTTP {$httpCode})\n";
        $passed++;
    }
}

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";

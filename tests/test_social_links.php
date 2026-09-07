<?php
/**
 * StayRent — Social Media Links + Contact Email test suite
 *
 * Scenarios:
 *   1.  Admin authentication required
 *   2.  Admin CSRF required
 *   3.  Admin can save social links + email via settings page
 *   4.  Admin can update social links
 *   5.  Admin can remove/disable links
 *   6-11. Invalid URL schemes rejected
 *  12.  Wrong social domain rejected
 *  13-14. Valid social URLs accepted
 *  15.  Contact email saved and returned
 *  16.  Invalid email rejected
 *  17.  Public endpoint requires no authentication
 *  18.  Public endpoint returns valid keys only
 *  19.  Empty settings omitted
 *  20.  Configured settings returned correctly
 *  21.  No unrelated platform_settings exposed
 *  22-27. Public routing tests (no admin redirect)
 *
 * Requires the dev server on http://localhost:8000.
 */
$base = 'http://localhost:8000';
$passed = 0;
$failed = 0;

function api_call($url, $opts = [], $method = 'POST') {
    $ch = curl_init($url);
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    $defaults = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CUSTOMREQUEST  => $method,
    ];
    if ($opts !== []) {
        $defaults[CURLOPT_POSTFIELDS] = json_encode($opts);
    }
    curl_setopt_array($ch, $defaults);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['http' => $http, 'json' => json_decode($body, true), 'raw' => $body];
}

function admin_api_call($path, $opts = [], $method = 'POST') {
    global $base, $adminSid;
    $ch = curl_init($base . $path);
    $headers = ['Content-Type: application/json', 'Accept: application/json', 'Cookie: PHPSESSID=' . $adminSid];
    $defaults = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CUSTOMREQUEST  => $method,
    ];
    if ($opts !== []) {
        $defaults[CURLOPT_POSTFIELDS] = json_encode($opts);
    }
    curl_setopt_array($ch, $defaults);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['http' => $http, 'json' => json_decode($body, true), 'raw' => $body];
}

function admin_form_call($path, $fields) {
    global $base, $adminSid;
    $ch = curl_init($base . $path);
    $headers = ['Cookie: PHPSESSID=' . $adminSid];
    $defaults = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($fields),
        CURLOPT_FOLLOWLOCATION => false,
    ];
    curl_setopt_array($ch, $defaults);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['http' => $http, 'body' => $body];
}

function check($label, $ok, $detail = '') {
    global $passed, $failed;
    if ($ok) { $passed++; echo "  OK: $label\n"; }
    else { $failed++; echo "  FAIL: $label — " . ($detail !== '' ? $detail : '') . "\n"; }
}

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

echo "StayRent Social Links — " . date('Y-m-d H:i:s') . "\n";
echo str_repeat('=', 72) . "\n";

// Helper: login as admin and get session ID
function loginAdmin() {
    global $base;
    $ch = curl_init($base . '/admin/auth/login.php');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query(['email' => 'admin@stayrent.com', 'password' => 'Admin@123']),
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    if (preg_match('/Set-Cookie:\s*PHPSESSID=(\w+)/i', $response, $m)) {
        return $m[1];
    }
    return null;
}

// Default settings for POST
$defaultSettings = [
    'platform_name' => 'StayRent',
    'platform_email' => 'admin@stayrent.com',
    'platform_phone' => '+91-9999999999',
    'platform_commission_rate' => '5',
    'min_booking_amount' => '1000',
    'subscription_basic' => '99',
    'subscription_premium' => '299',
    'subscription_enterprise' => '999',
];

// Helper: save settings via POST form (with CSRF)
function saveSettings($fields) {
    global $base, $adminSid, $defaultSettings;
    $ch = curl_init($base . '/admin/pages/settings.php');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Cookie: PHPSESSID=' . $adminSid],
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    $csrfToken = '';
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        $csrfToken = $m[1];
    }
    $merged = array_merge($defaultSettings, $fields);
    $merged['csrf_token'] = $csrfToken;
    return admin_form_call('/admin/pages/settings.php', $merged);
}

$adminSid = loginAdmin();
check('Admin login', $adminSid !== null, 'Could not get admin session');

// Save current DB values so we can restore them after testing
$socialKeys = ['social_facebook_url', 'social_instagram_url', 'social_youtube_url', 'social_linkedin_url', 'social_twitter_url', 'contact_email'];
$origSettings = [];
foreach ($socialKeys as $key) {
    $stmt = $pdo->prepare("SELECT setting_value FROM platform_settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $origSettings[$key] = $row ? $row['setting_value'] : '';
}

$validKeys = ['facebook', 'instagram', 'youtube', 'linkedin', 'twitter', 'email'];

// ═══════════════════════════════════════════════════════════════
// 1. Admin auth required
// ═══════════════════════════════════════════════════════════════
echo "\n=== 1. Admin auth required ===\n";
$r1 = api_call("$base/admin/api/actions.php", ['action' => 'save_settings', 'settings' => ['social_facebook_url' => 'https://facebook.com/test']]);
check('1a unauthenticated rejected', ($r1['json']['success'] ?? true) === false, $r1['raw']);

// ═══════════════════════════════════════════════════════════════
// 2. CSRF required
// ═══════════════════════════════════════════════════════════════
echo "\n=== 2. CSRF required ===\n";
$r2 = admin_form_call('/admin/pages/settings.php', [
    'platform_name' => 'StayRent', 'platform_email' => 'a@b.com', 'platform_phone' => '',
    'platform_commission_rate' => '5', 'min_booking_amount' => '1000',
    'subscription_basic' => '99', 'subscription_premium' => '299', 'subscription_enterprise' => '999',
    'social_facebook_url' => 'https://facebook.com/test2',
]);
$hasCsrfError = stripos($r2['body'], 'CSRF') !== false || stripos($r2['body'], 'Invalid') !== false || stripos($r2['body'], '403') !== false;
check('2a CSRF validation enforced', $hasCsrfError, substr($r2['body'], 0, 200));

// ═══════════════════════════════════════════════════════════════
// 3. Admin saves social links
// ═══════════════════════════════════════════════════════════════
echo "\n=== 3. Admin saves social links ===\n";
$r3 = saveSettings([
    'social_facebook_url' => 'https://facebook.com/stayrent',
    'social_instagram_url' => 'https://instagram.com/stayrent',
    'social_youtube_url' => 'https://youtube.com/@stayrent',
    'social_linkedin_url' => 'https://linkedin.com/company/stayrent',
    'social_twitter_url' => 'https://x.com/stayrent',
    'contact_email' => 'support@stayrent.com',
]);
$hasSuccess = stripos($r3['body'], 'Settings saved successfully') !== false;
check('3a settings saved', $hasSuccess, substr($r3['body'], 0, 200));

// ═══════════════════════════════════════════════════════════════
// 4. Admin updates social links
// ═══════════════════════════════════════════════════════════════
echo "\n=== 4. Admin updates social links ===\n";
$r4 = saveSettings([
    'social_facebook_url' => 'https://facebook.com/stayrentupdated',
    'social_instagram_url' => '',
    'social_youtube_url' => 'https://youtube.com/@stayrent',
    'social_linkedin_url' => '',
    'social_twitter_url' => 'https://x.com/stayrent',
    'contact_email' => 'help@stayrent.com',
]);
$hasSuccess4 = stripos($r4['body'], 'Settings saved successfully') !== false;
check('4a settings updated', $hasSuccess4, substr($r4['body'], 0, 200));

// ═══════════════════════════════════════════════════════════════
// 5. Admin clears links
// ═══════════════════════════════════════════════════════════════
echo "\n=== 5. Disable links (empty = hidden) ===\n";
$r5 = saveSettings([
    'social_facebook_url' => '', 'social_instagram_url' => '', 'social_youtube_url' => '',
    'social_linkedin_url' => '', 'social_twitter_url' => '', 'contact_email' => '',
]);
$hasSuccess5 = stripos($r5['body'], 'Settings saved successfully') !== false;
check('5a all social links cleared', $hasSuccess5, substr($r5['body'], 0, 200));

// ═══════════════════════════════════════════════════════════════
// 6-11. Invalid URL schemes rejected
// ═══════════════════════════════════════════════════════════════
echo "\n=== 6-11. Invalid URL schemes ===\n";
$badSchemes = [
    'javascript:alert(1)' => 'javascript:',
    'data:text/html,<h1>hi</h1>' => 'data:',
    'file:///etc/passwd' => 'file:',
    'ftp://ftp.example.com' => 'ftp:',
    'vbscript:MsgBox(1)' => 'vbscript:',
];
foreach ($badSchemes as $badUrl => $label) {
    $r6 = saveSettings(['social_facebook_url' => $badUrl]);
    $hasError = stripos($r6['body'], 'Invalid') !== false;
    check("6 reject $label", $hasError, substr($r6['body'], 0, 200));
}

// ═══════════════════════════════════════════════════════════════
// 12. Wrong domain rejected
// ═══════════════════════════════════════════════════════════════
echo "\n=== 12. Wrong domain rejected ===\n";
$r12 = saveSettings(['social_facebook_url' => 'https://evil.com/phish']);
check('12a wrong facebook domain', stripos($r12['body'], 'Invalid') !== false, substr($r12['body'], 0, 200));

$r12b = saveSettings(['social_twitter_url' => 'https://not-twitter.com/handle']);
check('12b wrong twitter domain', stripos($r12b['body'], 'Invalid') !== false, substr($r12b['body'], 0, 200));

// ═══════════════════════════════════════════════════════════════
// 13-14. Valid social URLs accepted
// ═══════════════════════════════════════════════════════════════
echo "\n=== 13-14. Valid social URLs ===\n";
$r13 = saveSettings([
    'social_facebook_url' => 'https://www.facebook.com/stayrent',
    'social_instagram_url' => 'https://www.instagram.com/stayrent',
    'social_youtube_url' => 'https://www.youtube.com/@stayrent',
    'social_linkedin_url' => 'https://www.linkedin.com/company/stayrent',
    'social_twitter_url' => 'https://x.com/stayrent',
]);
check('13a all valid URLs accepted', stripos($r13['body'], 'Settings saved successfully') !== false, substr($r13['body'], 0, 200));

$r13b = saveSettings([
    'social_facebook_url' => 'https://m.facebook.com/stayrent',
    'social_youtube_url' => 'https://youtu.be/abc123',
    'social_twitter_url' => 'https://twitter.com/stayrent',
]);
check('13b subdomain/variant URLs', stripos($r13b['body'], 'Settings saved successfully') !== false, substr($r13b['body'], 0, 200));

// ═══════════════════════════════════════════════════════════════
// 15. Contact email saved and returned
// ═══════════════════════════════════════════════════════════════
echo "\n=== 15. Contact email ===\n";
saveSettings(['contact_email' => 'support@stayrent.com']);
$r15 = api_call("$base/api/public/social-links.php", [], 'GET');
$data15 = $r15['json']['data'] ?? [];
check('15a email in API response', isset($data15['email']), json_encode($data15));
check('15b correct email value', ($data15['email'] ?? '') === 'support@stayrent.com', json_encode($data15));

// ═══════════════════════════════════════════════════════════════
// 16. Invalid email rejected
// ═══════════════════════════════════════════════════════════════
echo "\n=== 16. Invalid email rejected ===\n";
$r16 = saveSettings(['contact_email' => 'not-an-email']);
check('16a invalid email rejected', stripos($r16['body'], 'Invalid') !== false, substr($r16['body'], 0, 200));

// ═══════════════════════════════════════════════════════════════
// 17. Public endpoint no auth
// ═══════════════════════════════════════════════════════════════
echo "\n=== 17. Public endpoint no auth ===\n";
$r17 = api_call("$base/api/public/social-links.php", [], 'GET');
check('17a returns 200', $r17['http'] === 200, $r17['raw']);
check('17b success is true', ($r17['json']['success'] ?? false) === true, $r17['raw']);

// ═══════════════════════════════════════════════════════════════
// 18. Public returns valid keys only
// ═══════════════════════════════════════════════════════════════
echo "\n=== 18. Public returns valid keys only ===\n";
saveSettings([
    'social_facebook_url' => 'https://www.facebook.com/stayrent',
    'social_instagram_url' => 'https://www.instagram.com/stayrent',
    'social_youtube_url' => 'https://www.youtube.com/@stayrent',
    'social_linkedin_url' => 'https://www.linkedin.com/company/stayrent',
    'social_twitter_url' => 'https://x.com/stayrent',
    'contact_email' => 'support@stayrent.com',
]);
$r18 = api_call("$base/api/public/social-links.php", [], 'GET');
$data18 = $r18['json']['data'] ?? [];
$allValid = true;
foreach (array_keys($data18) as $k) {
    if (!in_array($k, $validKeys)) { $allValid = false; break; }
}
check('18a only valid keys', $allValid, json_encode(array_keys($data18)));
check('18b has facebook', isset($data18['facebook']), $r18['raw']);
check('18c has email', isset($data18['email']), $r18['raw']);

// ═══════════════════════════════════════════════════════════════
// 19. Empty settings omitted
// ═══════════════════════════════════════════════════════════════
echo "\n=== 19. Empty settings omitted ===\n";
saveSettings([
    'social_facebook_url' => '', 'social_instagram_url' => '', 'social_youtube_url' => '',
    'social_linkedin_url' => '', 'social_twitter_url' => '', 'contact_email' => '',
]);
$r19 = api_call("$base/api/public/social-links.php", [], 'GET');
$data19 = $r19['json']['data'] ?? [];
check('19a empty data when nothing set', empty($data19), json_encode($data19));

// ═══════════════════════════════════════════════════════════════
// 20. Configured settings returned correctly
// ═══════════════════════════════════════════════════════════════
echo "\n=== 20. Configured settings returned ===\n";
saveSettings(['social_instagram_url' => 'https://instagram.com/stayrent']);
$r20 = api_call("$base/api/public/social-links.php", [], 'GET');
$data20 = $r20['json']['data'] ?? [];
check('20a only instagram returned', count($data20) === 1 && isset($data20['instagram']), json_encode($data20));
check('20b correct URL', ($data20['instagram'] ?? '') === 'https://instagram.com/stayrent', json_encode($data20));

// ═══════════════════════════════════════════════════════════════
// 21. No unrelated settings exposed
// ═══════════════════════════════════════════════════════════════
echo "\n=== 21. No unrelated settings exposed ===\n";
$r21 = api_call("$base/api/public/social-links.php", [], 'GET');
$data21 = $r21['json']['data'] ?? [];
$leakedKeys = array_diff(array_keys($data21), $validKeys);
check('21a no platform_name leaked', !isset($data21['platform_name']), json_encode($data21));
check('21b no platform_email leaked', !isset($data21['platform_email']), json_encode($data21));
check('21c no commission_rate leaked', !isset($data21['platform_commission_rate']), json_encode($data21));
check('21d only valid keys present', empty($leakedKeys), json_encode($leakedKeys));

// ═══════════════════════════════════════════════════════════════
// 22-27. Public routing tests
// ═══════════════════════════════════════════════════════════════
echo "\n=== 22-27. Public routing ===\n";
$publicRoutes = [
    '/'             => 'StayRent',
    '/services'     => 'Services',
    '/about'        => 'About',
    '/contact'      => 'Contact',
    '/privacy'      => 'Privacy',
    '/terms'        => 'Terms',
];
foreach ($publicRoutes as $route => $expectedTitlePart) {
    $ch = curl_init($base . $route);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_NOBODY         => false,
        CURLOPT_HEADER         => false,
    ]);
    $html = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $hasTitle = (stripos($html, $expectedTitlePart) !== false);
    $noAdmin = (stripos($html, 'admin-dashboard') === false && stripos($html, 'Admin Panel') === false);
    check("$route returns 200 with public content", $http === 200 && $hasTitle && $noAdmin, "HTTP=$http title_match=$hasTitle no_admin=$noAdmin");
}

// 28. /website/index.php redirects to /
echo "\n=== 28. /website/index.php redirect ===\n";
$ch28 = curl_init($base . '/website/index.php');
curl_setopt_array($ch28, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_HEADER         => true,
]);
$resp28 = curl_exec($ch28);
$http28 = curl_getinfo($ch28, CURLINFO_HTTP_CODE);
curl_close($ch28);
preg_match('/Location:\s*(\S+)/i', $resp28, $m28);
$loc28 = $m28[1] ?? '';
check('28a /website/index.php returns 301', $http28 === 301, "HTTP=$http28");
check('28b redirects to /', $loc28 === '/', "Location=$loc28");

// 29. Redirect chain follows to homepage
$ch29 = curl_init($base . '/website/index.php');
curl_setopt_array($ch29, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
]);
$html29 = curl_exec($ch29);
$http29 = curl_getinfo($ch29, CURLINFO_HTTP_CODE);
$url29 = curl_getinfo($ch29, CURLINFO_EFFECTIVE_URL);
curl_close($ch29);
check('29a follow redirect lands on homepage', $http29 === 200 && $url29 === $base . '/', "HTTP=$http29 URL=$url29");
check('29b homepage has StayRent content', stripos($html29, 'StayRent') !== false);

// Verify /admin still works (not broken by routing changes)
echo "\n=== Admin still works ===\n";
$rAdmin = api_call("$base/admin/auth/login.php", ['email' => 'admin@stayrent.com', 'password' => 'Admin@123']);
$rAdminPage = api_call("$base/admin/pages/settings.php", [], 'GET');
$adminOk = $rAdminPage['http'] === 200 || $rAdminPage['http'] === 302;
check('/admin pages still accessible', $adminOk, 'HTTP=' . $rAdminPage['http']);

// Restore original admin-configured settings (don't overwrite with test data)
saveSettings($origSettings);

// ═══════════════════════════════════════════════════════════════
// Summary
// ═══════════════════════════════════════════════════════════════
echo "\n" . str_repeat('=', 72) . "\n";
$total = $passed + $failed;
echo "Results: $passed/$total passed, $failed failed\n";
if ($failed > 0) {
    echo "FAILURES DETECTED — review output above.\n";
    exit(1);
}
echo "All social links tests passed!\n";
exit(0);

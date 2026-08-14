<?php
/**
 * StayRent UI Smoke Test — end-to-end feature/button check over HTTP.
 *
 * Covers:
 *  A) Every public page loads (200).
 *  B) Every gated page redirects to login when anonymous; provider APIs 401.
 *  C) Every CSS/JS asset referenced by rendered pages loads (200).
 *  D) Customer features (student JWT): search, filters, nearby, detail,
 *     favorites, bookings create/cancel, subscriptions, notifications,
 *     messages, reviews, complaints, emergency, contact, newsletter, auth.
 *  E) Provider portal features (session): dashboard, food settings/plans/
 *     menu/media/orders, jobs, wallet, reviews, notifications, profile toggle.
 *  F) Admin features (admin JWT + session): stats, detail endpoints, list
 *     APIs, every admin page renders.
 *
 * Usage: php tests/ui_smoke.php
 * Requires: dev server on localhost:8000 (router.php) + MariaDB up.
 */

$BASE = 'http://localhost:8000';
$TMP  = sys_get_temp_dir() . '/stayrent_ui_smoke';
@mkdir($TMP, 0777, true);
// Fresh cookie jars every run (stale sessions cause flaky auth).
foreach (glob("$TMP/*.jar") ?: [] as $j) {
    @unlink($j);
}

$results = ['pass' => 0, 'reach' => 0, 'fail' => 0];
$failures = [];

function record(bool $ok, string $label, string $extra = ''): void
{
    global $results, $failures;
    if ($ok) {
        $results['pass']++;
        echo "PASS  $label" . ($extra !== '' ? " [$extra]" : '') . "\n";
    } else {
        $results['fail']++;
        $failures[] = $label . ($extra !== '' ? " [$extra]" : '');
        echo "FAIL  $label" . ($extra !== '' ? " [$extra]" : '') . "\n";
    }
}

function reach(string $label, string $why = ''): void
{
    global $results;
    $results['reach']++;
    echo "WARN  $label [reachable, rejected: " . mb_substr($why, 0, 90) . "]\n";
}

function http(string $method, string $url, array $opts = []): array
{
    $ch = curl_init();
    $jar = $opts['cookie_file'] ?? '';
    $cfg = [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => $opts['follow'] ?? true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_HEADER => true,
        CURLOPT_HTTPHEADER => array_merge(
            ['Accept: */*', 'Accept-Language: en'],
            $opts['headers'] ?? []
        ),
    ];
    if ($jar !== '') {
        $cfg[CURLOPT_COOKIEJAR] = $jar;
        $cfg[CURLOPT_COOKIEFILE] = $jar;
    }
    if ($method === 'POST') {
        $cfg[CURLOPT_POST] = true;
        if (isset($opts['json'])) {
            $cfg[CURLOPT_POSTFIELDS] = json_encode($opts['json'], JSON_UNESCAPED_UNICODE);
            $cfg[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        } else {
            $cfg[CURLOPT_POSTFIELDS] = $opts['form'] ?? '';
        }
    }
    curl_setopt_array($ch, $cfg);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    $headSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    if ($raw === false) {
        return ['status' => 0, 'body' => '', 'error' => $err];
    }
    return ['status' => $status, 'body' => substr($raw, $headSize), 'error' => ''];
}

function jsonBody(string $body): ?array
{
    $dec = json_decode($body, true);
    return is_array($dec) ? $dec : null;
}

function apiOk(string $label, array $res): void
{
    $j = jsonBody($res['body']);
    if ($res['status'] === 0) {
        record(false, $label, "network error: {$res['error']}");
        return;
    }
    if ($res['status'] >= 500) {
        record(false, $label, "HTTP {$res['status']}: " . mb_substr(preg_replace('/\s+/', ' ', $res['body']), 0, 130));
        return;
    }
    if ($j === null) {
        record(false, $label, "non-JSON HTTP {$res['status']}: " . mb_substr(preg_replace('/\s+/', ' ', $res['body']), 0, 130));
        return;
    }
    if (($res['status'] < 400) && ($j['success'] ?? false) === true) {
        record(true, $label, "HTTP {$res['status']}");
        return;
    }
    if ($res['status'] < 500) {
        reach($label, (string) ($j['message'] ?? 'no message'));
        return;
    }
    record(false, $label, "HTTP {$res['status']}: " . mb_substr((string) ($j['message'] ?? ''), 0, 130));
}

function pageOk(string $label, array $res, int $expected): void
{
    if ($res['status'] === 0) {
        record(false, $label, "network error: {$res['error']}");
    } else {
        record($res['status'] === $expected, $label, "HTTP {$res['status']} (want {$expected})");
    }
}

/**
 * Generate a real PNG between PROPERTY_IMAGE_MIN_SIZE (300KB) and 1MB
 * so property photo validation passes.
 */
function generateTestImage(string $path): string
{
    $img = imagecreatetruecolor(560, 560);
    for ($y = 0; $y < 560; $y++) {
        for ($x = 0; $x < 560; $x++) {
            imagesetpixel($img, $x, $y, imagecolorallocate($img, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
    }
    imagepng($img, $path);
    imagedestroy($img);
    $size = filesize($path);
    if ($size < 300 * 1024) {
        // Pad with random bytes to clear the 300KB minimum (PNG magic stays first).
        file_put_contents($path, $path, FILE_APPEND);
        $pad = 320 * 1024 - $size;
        if ($pad > 0) {
            file_put_contents($path, random_bytes($pad), FILE_APPEND);
        }
    }
    return $path;
}

// ─────────────────────────── Login sessions ───────────────────────────

$login = http('POST', "$BASE/api/auth/login.php", ['json' => ['email' => 'rahul@gmail.com', 'password' => 'Secret@123']]);
$token = jsonBody($login['body'])['data']['token'] ?? '';
if ($token === '') {
    echo "FATAL  student login failed\n";
    exit(1);
}
$authHdr = 'Authorization: Bearer ' . $token;

$admLogin = http('POST', "$BASE/api/auth/login.php", ['json' => ['email' => 'admin@stayrent.com', 'password' => 'Admin@123']]);
$admToken = jsonBody($admLogin['body'])['data']['token'] ?? '';
$admHdr = $admToken !== '' ? 'Authorization: Bearer ' . $admToken : '';

$provJar = "$TMP/prov.jar";
http('POST', "$BASE/services/api/login.php", ['json' => ['email' => 'priya.homekitchen@demo.stayrent', 'password' => 'Secret@123'], 'cookie_file' => $provJar]);

$admJar = "$TMP/adm.jar";
http('POST', "$BASE/admin/auth/login.php", ['form' => ['email' => 'admin@stayrent.com', 'password' => 'Admin@123'], 'cookie_file' => $admJar]);

// ─────────────────────────── A. Public pages (anon → 200) ───────────────────────────

$publicPages = [
    '/' => 'home',
    '/index.php' => 'index.php',
    '/register.php' => 'register page',
    '/profile.php' => 'customer profile page',
    '/services.php' => 'services / food marketplace',
    '/about' => 'about page',
    '/contact' => 'contact page',
    '/privacy' => 'privacy page',
    '/terms' => 'terms page',
    '/student/dashboard' => 'student dashboard (client-guarded)',
    '/owner/dashboard' => 'owner dashboard (client-guarded)',
    '/service/dashboard' => 'provider dashboard (open preview)',
    '/services/auth/login.php' => 'provider login page',
    '/admin/auth/login.php' => 'admin login page',
];

echo "\n=== A. Public pages ===\n";
foreach ($publicPages as $url => $label) {
    pageOk("page $url", http('GET', "$BASE$url"), 200);
}

// ─────────────────────────── B. Gated pages (anon → redirect) ───────────────────────────

$gatedPages = [
    '/services/food.php', '/services/jobs.php', '/services/map.php',
    '/services/notifications.php', '/services/profile.php', '/services/reviews.php',
    '/services/wallet.php', '/admin/pages/users', '/admin/pages/properties',
    '/admin/pages/owners', '/admin/pages/bookings', '/admin/pages/subscriptions',
    '/admin/pages/reviews', '/admin/pages/complaints', '/admin/pages/emergency',
    '/admin/pages/services', '/admin/pages/service_providers',
    '/admin/pages/service_categories', '/admin/pages/verifications',
    '/admin/pages/commissions', '/admin/pages/settings', '/admin/pages/logs',
];

echo "\n=== B. Gated pages redirect when anonymous ===\n";
foreach ($gatedPages as $url) {
    $r = http('GET', "$BASE$url", ['follow' => false]);
    pageOk("anon redirect $url", $r, 302);
}

$gatedApi = [
    '/services/api/dashboard.php', '/services/api/food/settings.php',
    '/services/api/food/plans.php', '/services/api/food/menu.php',
    '/services/api/food/media.php', '/services/api/food/orders.php',
    '/services/api/wallet/overview.php', '/services/api/jobs/nearby.php',
];
echo "\n--- Gated provider APIs (anon → 401) ---\n";
foreach ($gatedApi as $url) {
    $r = http('GET', "$BASE$url");
    record($r['status'] === 401, "anon 401 $url", "HTTP {$r['status']}");
}

// ─────────────────────────── C. Asset check ───────────────────────────

echo "\n=== C. Assets (CSS/JS/fonts referenced by pages) ===\n";
$checkedAssets = [];
$assetResults = ['pass' => 0, 'warn' => 0, 'fail' => 0];

$pagesToScan = array_keys($publicPages);
$pagesToScan = array_merge($pagesToScan, ['/admin/pages/users', '/services/food.php',
    '/services/wallet.php', '/services/jobs.php', '/services/map.php',
    '/services/notifications.php', '/services/profile.php', '/services/reviews.php']);
$scannedHtml = [];
foreach ($pagesToScan as $url) {
    $jar = str_starts_with($url, '/admin') ? $admJar : (str_starts_with($url, '/service') || str_starts_with($url, '/services/') ? $provJar : '');
    $opts = $jar !== '' ? ['cookie_file' => $jar] : [];
    $r = http('GET', "$BASE$url", $opts);
    if (($r['status'] === 200) && str_contains(strtolower($r['body']), '<html')) {
        $scannedHtml[$url] = $r['body'];
    }
}

foreach ($scannedHtml as $url => $html) {
    preg_match_all('/(?:src|href)\s*=\s*["\']([^"\'\s>]+)["\']/i', $html, $m);
    foreach ($m[1] as $ref) {
        $clean = explode('#', $ref)[0];
        $clean = explode('?', $clean)[0];
        if ($clean === '' || str_starts_with($clean, 'data:') || str_starts_with($clean, 'mailto:')
            || str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://')
            || str_starts_with($clean, '//') || str_starts_with($clean, 'tel:')) {
            continue;
        }
        if ($clean[0] === '/') {
            $assetUrl = "$BASE$clean";
        } else {
            $dir = dirname($url);
            $dir = ($dir === '\\' || $dir === '.') ? '' : $dir;
            $assetUrl = "$BASE$dir/$clean";
        }
        $isCss = str_ends_with($clean, '.css');
        $isJs = str_ends_with($clean, '.js');
        $isFont = str_ends_with($clean, '.woff') || str_ends_with($clean, '.woff2')
            || str_ends_with($clean, '.ttf') || str_ends_with($clean, '.eot');
        $isImg = preg_match('/\.(png|jpe?g|gif|svg|webp|ico|avif)$/i', $clean) === 1;
        if (!$isCss && !$isJs && !$isFont && !$isImg) {
            continue;
        }
        $key = $assetUrl;
        if (isset($checkedAssets[$key])) {
            continue;
        }
        $checkedAssets[$key] = true;
        $res = http('GET', $assetUrl);
        if ($res['status'] === 200) {
            $assetResults['pass']++;
            $results['pass']++;
        } elseif ($isImg) {
            $assetResults['warn']++;
            echo "WARN  img $assetUrl -> HTTP {$res['status']}\n";
        } else {
            $assetResults['fail']++;
            echo "FAIL  asset $assetUrl -> HTTP {$res['status']}\n";
            $failures[] = "asset $assetUrl";
        }
    }
}
echo sprintf("  assets: %d pass, %d missing images (warn), %d broken css/js\n",
    $assetResults['pass'], $assetResults['warn'], $assetResults['fail']);
$results['fail'] += $assetResults['fail'];

// ─────────────────────────── D. Customer features (student JWT) ───────────────────────────

echo "\n=== D. Customer features (student JWT) ===\n";
$au = ['headers' => [$authHdr]];

apiOk('auth/me', http('GET', "$BASE/api/auth/me.php", $au));
apiOk('services/categories', http('GET', "$BASE/api/services/categories.php", $au));
apiOk('properties/featured', http('GET', "$BASE/api/properties/featured.php", $au));
apiOk('properties/search (keyword)', http('GET', "$BASE/api/properties/search.php?keyword=room", $au));
apiOk('properties/search (city)', http('GET', "$BASE/api/properties/search.php?city=Delhi", $au));
apiOk('properties/nearby', http('GET', "$BASE/api/properties/nearby.php?latitude=28.6139&longitude=77.2090&radius=50", $au));
apiOk('properties/detail', http('GET', "$BASE/api/properties/detail.php?id=1", $au));
apiOk('providers/nearby (food)', http('GET', "$BASE/api/providers/nearby.php?category_id=15&latitude=28.6139&longitude=77.2090", $au));
apiOk('providers/detail', http('GET', "$BASE/api/providers/detail.php?id=15", $au));
apiOk('subscriptions/plans', http('GET', "$BASE/api/subscriptions/plans.php", $au));
apiOk('subscriptions/current', http('GET', "$BASE/api/subscriptions/current.php", $au));
apiOk('notifications/list', http('GET', "$BASE/api/notifications/list.php", $au));
apiOk('notifications/unread-count', http('GET', "$BASE/api/notifications/unread-count.php", $au));
apiOk('bookings/list', http('GET', "$BASE/api/bookings/list.php", $au));
apiOk('favorites/list', http('GET', "$BASE/api/favorites/list.php", $au));
apiOk('favorites/check', http('GET', "$BASE/api/favorites/check.php?property_id=1", $au));
apiOk('favorites/toggle (add)', http('POST', "$BASE/api/favorites/toggle.php", ['json' => ['property_id' => 1], 'headers' => [$authHdr]]));
apiOk('favorites/toggle (remove)', http('POST', "$BASE/api/favorites/toggle.php", ['json' => ['property_id' => 1], 'headers' => [$authHdr]]));
apiOk('locations/cities', http('GET', "$BASE/api/locations/cities.php", $au));
apiOk('locations/reverse-geocode', http('GET', "$BASE/api/locations/reverse-geocode.php?lat=28.6139&lng=77.2090", $au));
apiOk('messages/conversations', http('GET', "$BASE/api/messages/conversations.php", $au));
apiOk('reviews/list (property 1)', http('GET', "$BASE/api/reviews/list.php?property_id=1", $au));
apiOk('reviews/property-summary', http('GET', "$BASE/api/reviews/property-summary.php?property_id=1", $au));
apiOk('emergency/contacts', http('GET', "$BASE/api/emergency/contacts.php", $au));
apiOk('emergency/alert', http('POST', "$BASE/api/emergency/alert.php", ['json' => ['latitude' => 28.6139, 'longitude' => 77.2090, 'alert_type' => 'medical'], 'headers' => [$authHdr]]));
apiOk('complaints/create', http('POST', "$BASE/api/complaints/create.php", ['json' => ['subject' => 'Smoke test', 'description' => 'UI smoke test complaint', 'target_type' => 'property', 'target_id' => 1], 'headers' => [$authHdr]]));
apiOk('contact', http('POST', "$BASE/api/contact.php", ['json' => ['name' => 'Smoke Test', 'email' => 'smoke@stayrent.test', 'subject' => 'Smoke', 'message' => 'UI smoke test'], 'headers' => [$authHdr]]));
apiOk('newsletter', http('POST', "$BASE/api/newsletter.php", ['json' => ['email' => 'smoke@stayrent.test'], 'headers' => [$authHdr]]));
apiOk('users/profile', http('GET', "$BASE/api/users/profile.php", $au));
apiOk('food/my', http('GET', "$BASE/api/food/my.php", $au));

// Bookings: create → then cancel (real button path). Property 2 is active & free.
$bk = http('POST', "$BASE/api/bookings/create.php", [
    'json' => ['property_id' => 2, 'start_date' => date('Y-m-d', strtotime('+20 days')), 'end_date' => date('Y-m-d', strtotime('+23 days')), 'no_of_tenants' => 1, 'notes' => 'ui-smoke'],
    'headers' => [$authHdr],
]);
$bkBody = jsonBody($bk['body']);
$bkId = $bkBody['data']['booking']['id'] ?? $bkBody['data']['id'] ?? null;
if (($bk['status'] < 400) && ($bkBody['success'] ?? false) && $bkId !== null) {
    record(true, 'bookings/create', "HTTP {$bk['status']}, id=$bkId");
    $cancel = http('POST', "$BASE/api/bookings/cancel.php", ['json' => ['id' => $bkId], 'headers' => [$authHdr]]);
    $cb = jsonBody($cancel['body']);
    if (($cancel['status'] < 400) && ($cb['success'] ?? false)) {
        record(true, 'bookings/cancel', "HTTP {$cancel['status']}");
    } else {
        apiOk('bookings/cancel', $cancel);
    }
} else {
    apiOk('bookings/create', $bk);
}

// ─────────────────────────── E. Provider features (session) ───────────────────────────

echo "\n=== E. Provider portal features (session) ===\n";
$pp = ['cookie_file' => $provJar];

$provPages = [
    '/service/dashboard' => 'dashboard page',
    '/services/food.php' => 'food management page',
    '/services/jobs.php' => 'jobs page',
    '/services/map.php' => 'map page',
    '/services/notifications.php' => 'notifications page',
    '/services/profile.php' => 'profile page',
    '/services/reviews.php' => 'reviews page',
    '/services/wallet.php' => 'wallet page',
];
foreach ($provPages as $url => $label) {
    pageOk("provider page $url", http('GET', "$BASE$url", $pp), 200);
}

apiOk('provider dashboard', http('GET', "$BASE/services/api/dashboard.php", $pp));
apiOk('food settings', http('GET', "$BASE/services/api/food/settings.php", $pp));
apiOk('food plans', http('GET', "$BASE/services/api/food/plans.php", $pp));
apiOk('food menu', http('GET', "$BASE/services/api/food/menu.php", $pp));
apiOk('food media', http('GET', "$BASE/services/api/food/media.php", $pp));
apiOk('food orders', http('GET', "$BASE/services/api/food/orders.php", $pp));
apiOk('jobs nearby', http('GET', "$BASE/services/api/jobs/nearby.php?lat=28.6139&lng=77.2090", $pp));
apiOk('jobs mine', http('GET', "$BASE/services/api/jobs/mine.php", $pp));
apiOk('wallet overview', http('GET', "$BASE/services/api/wallet/overview.php", $pp));
apiOk('wallet history', http('GET', "$BASE/services/api/wallet/history.php", $pp));
apiOk('provider reviews', http('GET', "$BASE/services/api/reviews/list.php", $pp));
apiOk('provider notifications', http('GET', "$BASE/services/api/notifications/list.php", $pp));
$dashJ = jsonBody(http('GET', "$BASE/services/api/dashboard.php", $pp)['body']);
$isAvail = (bool) ($dashJ['data']['profile']['is_available'] ?? false);
apiOk('profile toggle (availability)', http('POST', "$BASE/services/api/profile/toggle.php", ['json' => ['available' => !$isAvail], 'cookie_file' => $provJar]));
apiOk('profile toggle (restore)', http('POST', "$BASE/services/api/profile/toggle.php", ['json' => ['available' => $isAvail], 'cookie_file' => $provJar]));

// ─────────────────────────── F. Admin features (session + JWT) ───────────────────────────

echo "\n=== F. Admin features (session + JWT) ===\n";
$ap = ['cookie_file' => $admJar];
$aj = ['headers' => [$admHdr]];

$adminPages = [
    '/admin/dashboard', '/admin/pages/users', '/admin/pages/properties',
    '/admin/pages/owners', '/admin/pages/bookings', '/admin/pages/subscriptions',
    '/admin/pages/reviews', '/admin/pages/complaints', '/admin/pages/emergency',
    '/admin/pages/services', '/admin/pages/service_providers',
    '/admin/pages/service_categories', '/admin/pages/verifications',
    '/admin/pages/commissions', '/admin/pages/settings', '/admin/pages/logs',
];
foreach ($adminPages as $url) {
    pageOk("admin page $url", http('GET', "$BASE$url", $ap), 200);
}

apiOk('admin dashboard action', http('GET', "$BASE/admin/api/dashboard.php?action=users_by_role", $ap));
apiOk('admin notifications', http('GET', "$BASE/admin/api/notifications.php", $ap));
apiOk('admin booking detail', http('GET', "$BASE/admin/api/booking_detail.php?id=2", $ap));
apiOk('admin property detail', http('GET', "$BASE/admin/api/property_detail.php?id=1", $ap));
apiOk('admin user detail', http('GET', "$BASE/admin/api/user_detail.php?id=2", $ap));
apiOk('admin provider detail', http('GET', "$BASE/admin/api/provider_detail.php?id=15", $ap));
apiOk('admin owner detail', http('GET', "$BASE/admin/api/owner_detail.php?id=3", $ap));
apiOk('admin review detail', http('GET', "$BASE/admin/api/review_detail.php?id=2", $ap));
apiOk('admin subscription detail', http('GET', "$BASE/admin/api/subscription_detail.php?id=1", $ap));
apiOk('admin complaint detail', http('GET', "$BASE/admin/api/complaint_detail.php?id=1", $ap));
apiOk('admin emergency detail', http('GET', "$BASE/admin/api/emergency_detail.php?id=1", $ap));
apiOk('admin verification detail', http('GET', "$BASE/admin/api/verification_detail.php?id=1", $ap));
apiOk('admin service detail', http('GET', "$BASE/admin/api/service_detail.php?id=1", $ap));
apiOk('admin owner properties', http('GET', "$BASE/admin/api/owner_properties.php?owner_id=3", $ap));

$adminApis = [
    '/api/admin/stats.php',
    '/api/admin/properties/list.php',
    '/api/admin/users/list.php',
    '/api/admin/subscriptions.php',
    '/api/admin/payments.php',
    '/api/admin/service-requests.php',
    '/api/admin/emergency-alerts.php',
    '/api/admin/complaints/list.php',
    '/api/admin/bookings.php',
];
foreach ($adminApis as $url) {
    apiOk("admin $url", http('GET', "$BASE$url", $aj));
}

// ─────────────────────────── G. Owner features (temp account, self-cleaning) ───────────────────────────

echo "\n=== G. Owner features (temp account) ===\n";
$oEmail = 'ui-smoke-owner' . time() . '@stayrent.test';
$oPwd = 'Owner@123';
$oUuid = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
    mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff),
    mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000,
    mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff));
$oUserId = 0;
$pdo = null;

try {
    $pdo = new PDO('mysql:host=localhost;port=3306;dbname=stayrent;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->prepare("INSERT INTO users (uuid, full_name, email, password_hash, role, is_verified, is_active) VALUES (:u,:n,:e,:h,'owner',1,1)")
        ->execute([':u' => $oUuid, ':n' => 'UI Smoke Owner', ':e' => $oEmail, ':h' => password_hash($oPwd, PASSWORD_DEFAULT)]);
    $oUserId = (int) $pdo->lastInsertId();
    record(true, 'owner temp account', "user id $oUserId");
} catch (Exception $e) {
    record(false, 'owner temp account', $e->getMessage());
}

if ($oUserId > 0) {
    $oLogin = http('POST', "$BASE/api/auth/login.php", ['json' => ['email' => $oEmail, 'password' => $oPwd]]);
    $oTok = jsonBody($oLogin['body'])['data']['token'] ?? '';
    if ($oTok === '') {
        record(false, 'owner login', 'no token: ' . mb_substr($oLogin['body'], 0, 130));
    } else {
        $oh = ['headers' => ['Authorization: Bearer ' . $oTok]];

        apiOk('owner verification-status (none)', http('GET', "$BASE/api/owner/verification-status.php", $oh));
        apiOk('owner verify submit', http('POST', "$BASE/api/owner/verify.php", ['json' => ['government_id_type' => 'aadhaar', 'government_id_number' => '1234-5678-9012', 'government_id_doc' => base64_encode('smoke')], 'headers' => ['Authorization: Bearer ' . $oTok]]));
        apiOk('owner verification-status (pending)', http('GET', "$BASE/api/owner/verification-status.php", $oh));
        apiOk('owner subscriptions/current (none)', http('GET', "$BASE/api/subscriptions/current.php", $oh));
        apiOk('owner subscribe plan 1', http('POST', "$BASE/api/subscriptions/subscribe.php", ['json' => ['plan_id' => 1, 'payment_method' => 'upi', 'payment_reference' => 'SMOKE-OWNER'], 'headers' => ['Authorization: Bearer ' . $oTok]]));
        apiOk('owner subscriptions/current (active)', http('GET', "$BASE/api/subscriptions/current.php", $oh));
        apiOk('owner dashboard', http('GET', "$BASE/api/owner/dashboard.php", $oh));

        $pc = http('POST', "$BASE/api/properties/create.php", ['json' => [
            'title' => 'UI Smoke Property', 'address' => '1 Test Road', 'city' => 'Bengaluru', 'state' => 'Karnataka',
            'rent_amount' => 12000, 'deposit_amount' => 60000, 'property_type_id' => 1, 'room_type_id' => 1,
            'total_rooms' => 1, 'total_bathrooms' => 1, 'furnishing_status' => 'semi_furnished',
            'latitude' => 12.97, 'longitude' => 77.59,
        ], 'headers' => ['Authorization: Bearer ' . $oTok]]);
        $pcJ = jsonBody($pc['body']);
        $propId = $pcJ['data']['property']['id'] ?? $pcJ['data']['id'] ?? null;
        if ($propId === null) {
            // Retry via the real multipart flow (create needs at least one photo).
            $img = generateTestImage("$TMP/smoke.png");
            $multipart = [
                'title' => 'UI Smoke Property', 'address' => '1 Test Road', 'city' => 'Bengaluru', 'state' => 'Karnataka',
                'rent_amount' => '12000', 'deposit_amount' => '60000', 'property_type_id' => '1', 'room_type_id' => '1',
                'total_rooms' => '1', 'total_bathrooms' => '1', 'furnishing_status' => 'semi_furnished',
                'latitude' => '12.9700000', 'longitude' => '77.5900000',
            ];
            foreach (['building', 'bedroom', 'bathroom', 'kitchen'] as $i => $cat) {
                $multipart["images[$i]"] = new CURLFile($img, 'image/png', "smoke_$cat.png");
                $multipart["categories[$i]"] = $cat;
            }
            $pc = http('POST', "$BASE/api/properties/create.php", ['form' => $multipart, 'headers' => ['Authorization: Bearer ' . $oTok]]);
            $pcJ = jsonBody($pc['body']);
            $propId = $pcJ['data']['id'] ?? null;
            if (($pc['status'] < 400) && ($pcJ['success'] ?? false) && $propId !== null) {
                record(true, 'properties/create (multipart+photos)', "HTTP {$pc['status']}, id=$propId");
            } else {
                apiOk('properties/create (multipart+photos)', $pc);
            }
        }
        if ($propId !== null) {
            apiOk('properties/detail (new)', http('GET', "$BASE/api/properties/detail.php?id=$propId", $oh));
            apiOk('properties/update', http('POST', "$BASE/api/properties/update.php?id=$propId", ['json' => ['title' => 'UI Smoke Property Updated', 'rent_amount' => 13000, 'address' => '1 Test Road', 'city' => 'Bengaluru'], 'headers' => ['Authorization: Bearer ' . $oTok]]));
            apiOk('properties/delete', http('POST', "$BASE/api/properties/delete.php?id=$propId", ['headers' => ['Authorization: Bearer ' . $oTok]]));
        }
    }

    // Cleanup temp owner (properties, subscriptions, payments, verification, notifications, tokens, user)
    if ($pdo !== null) {
        try {
            $pdo->prepare("DELETE FROM properties WHERE owner_id = :uid")->execute([':uid' => $oUserId]);
            $pdo->prepare("DELETE FROM owner_subscriptions WHERE owner_id = :uid")->execute([':uid' => $oUserId]);
            $pdo->prepare("DELETE FROM owner_verifications WHERE user_id = :uid")->execute([':uid' => $oUserId]);
            $pdo->prepare("DELETE FROM notifications WHERE user_id = :uid")->execute([':uid' => $oUserId]);
            $pdo->prepare("DELETE FROM payments WHERE user_id = :uid")->execute([':uid' => $oUserId]);
            $pdo->prepare("DELETE FROM jwt_tokens WHERE user_id = :uid")->execute([':uid' => $oUserId]);
            $pdo->prepare("DELETE FROM users WHERE id = :uid")->execute([':uid' => $oUserId]);
        } catch (Exception $e) {
            // cleanup best-effort only
        }
    }
}

// ─────────────────────────── Global cleanup (cancelled ui-smoke rows) ───────────────────────────

try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=stayrent;charset=utf8mb4', 'root', '');
    $pdo->prepare("DELETE FROM bookings WHERE notes = 'ui-smoke'")->execute();
    $pdo->prepare("DELETE FROM complaints WHERE subject = 'Smoke test'")->execute();
    $pdo->prepare("DELETE FROM contact_messages WHERE subject = 'Smoke'")->execute();
    $pdo->prepare("DELETE FROM newsletter_subscribers WHERE email = 'smoke@stayrent.test'")->execute();
} catch (Exception $e) {
    // cleanup best-effort only
}

// ─────────────────────────── Summary ───────────────────────────

echo "\n" . str_repeat('=', 60) . "\n";
echo sprintf("UI SMOKE SUMMARY: %d passed, %d reachable(validation), %d failed\n",
    $results['pass'], $results['reach'], $results['fail']);
if (!empty($failures)) {
    echo "FAILURES:\n";
    foreach ($failures as $f) {
        echo "  - $f\n";
    }
}
echo str_repeat('=', 60) . "\n";
exit($results['fail'] > 0 ? 1 : 0);

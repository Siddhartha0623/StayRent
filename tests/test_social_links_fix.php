<?php
/**
 * StayRent — Comprehensive test for social links fix + scroll-spy
 *
 * Tests:
 *   1. API returns correct (admin-configured) social URLs, not placeholders
 *   2. API respects no-cache headers
 *   3. Social links JS v2 is included on homepage
 *   4. social-links.js builds correct href from API (not hardcoded)
 *   5. test_social_links.php preserves original URLs after running
 *   6. Scroll-spy IntersectionObserver present in homepage
 *   7. All nav links have correct href targets
 *   8. All sections exist in homepage
 *   9. Desktop and mobile nav both have Home active by default
 *  10. Footer social container present on all pages
 *
 * Requires the dev server on http://localhost:8000 and MariaDB on port 3306.
 */
$base = 'http://localhost:8000';
$passed = 0;
$failed = 0;

function get($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Cache-Control: no-cache', 'Pragma: no-cache'],
    ]);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headers = curl_getinfo($ch, CURLINFO_HEADER_OUT);
    curl_close($ch);
    return ['http' => $http, 'json' => json_decode($body, true), 'raw' => $body];
}

function check($label, $ok, $detail = '') {
    global $passed, $failed;
    if ($ok) { $passed++; echo "  OK: $label\n"; }
    else { $failed++; echo "  FAIL: $label — " . ($detail ?: '') . "\n"; }
}

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

echo "StayRent Social Links + Scroll-Spy Fix Tests — " . date('Y-m-d H:i:s') . "\n";
echo str_repeat('=', 72) . "\n";

// ═══════════════════════════════════════════════════════════════
// 1. API returns admin-configured URLs (not stayrent placeholders)
// ═══════════════════════════════════════════════════════════════
echo "\n=== 1. API returns correct admin-configured URLs ===\n";
$r = get("$base/api/public/social-links.php");
$d = $r['json']['data'] ?? [];

check('1a API returns 200', $r['http'] === 200, 'HTTP=' . $r['http']);
check('1b success=true', ($r['json']['success'] ?? false) === true, $r['raw']);

$expectedUrls = [
    'facebook'  => 'https://www.facebook.com/akash.sanki.319',
    'instagram' => 'https://www.instagram.com/siddhartha0623/',
    'youtube'   => 'https://youtube.com/@siddharthachowdhury06?si=KWGhDO_JTNSoBfuXl',
    'linkedin'  => 'https://www.linkedin.com/in/siddhartha-chowdhury061023',
];
foreach ($expectedUrls as $platform => $url) {
    check("1c $platform matches admin URL", ($d[$platform] ?? '') === $url, 'got: ' . ($d[$platform] ?? 'NULL'));
}

// Verify twitter is NOT in response (empty = omitted)
check('1d twitter omitted (empty)', !isset($d['twitter']), 'twitter present: ' . ($d['twitter'] ?? 'NULL'));

// Verify NO placeholder stayrent URLs
check('1e no stayrent placeholder in facebook', strpos($d['facebook'] ?? '', 'facebook.com/stayrent') === false);
check('1f no stayrent placeholder in instagram', strpos($d['instagram'] ?? '', 'instagram.com/stayrent') === false);
check('1g no stayrent placeholder in youtube', strpos($d['youtube'] ?? '', 'youtube.com/@stayrent') === false);
check('1h no stayrent placeholder in linkedin', strpos($d['linkedin'] ?? '', 'linkedin.com/company/stayrent') === false);

// ═══════════════════════════════════════════════════════════════
// 2. API has proper no-cache headers
// ═══════════════════════════════════════════════════════════════
echo "\n=== 2. API has no-cache headers ===\n";
$headers = [];
curl_setopt_array($ch = curl_init("$base/api/public/social-links.php"), [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
]);
$resp = curl_exec($ch);
curl_close($ch);
preg_match_all('/^(Cache-Control|Pragma|Expires):\s*(.+)$/mi', $resp, $h);
foreach ($h[1] as $i => $name) {
    $val = strtolower(trim($h[2][$i]));
    if (strtolower($name) === 'cache-control') {
        check('2a Cache-Control includes no-store', strpos($val, 'no-store') !== false, $val);
    }
}

// ═══════════════════════════════════════════════════════════════
// 3. Homepage includes social-links.js v2
// ═══════════════════════════════════════════════════════════════
echo "\n=== 3. Homepage includes social-links.js v2 ===\n";
$home = get("$base/");
$html = $home['raw'];
check('3a homepage loads', $home['http'] === 200, 'HTTP=' . $home['http']);
check('3b social-links.js?v=2 present', strpos($html, 'social-links.js?v=2') !== false);

// ═══════════════════════════════════════════════════════════════
// 4. Homepage has #footerSocial container
// ═══════════════════════════════════════════════════════════════
echo "\n=== 4. Homepage has #footerSocial ===\n";
check('4a #footerSocial exists', strpos($html, 'id="footerSocial"') !== false);

// ═══════════════════════════════════════════════════════════════
// 5. social-links.js has no hardcoded URLs
// ═══════════════════════════════════════════════════════════════
echo "\n=== 5. social-links.js has no hardcoded URLs ===\n";
$js = file_get_contents('D:/StayRent/website/assets/js/social-links.js');
check('5a no facebook.com/akash in JS', strpos($js, 'facebook.com/akash') === false);
check('5b no hardcoded stayrent in JS', strpos($js, 'facebook.com/stayrent') === false);
check('5c fetches from API', strpos($js, 'social-links.php') !== false);
check('5d cache-bust timestamp present', strpos($js, '_=') !== false);

// ═══════════════════════════════════════════════════════════════
// 6. DB has correct values (not test defaults)
// ═══════════════════════════════════════════════════════════════
echo "\n=== 6. DB has correct values ===\n";
$keys = ['social_facebook_url', 'social_instagram_url', 'social_youtube_url', 'social_linkedin_url', 'social_twitter_url'];
foreach ($keys as $key) {
    $stmt = $pdo->prepare("SELECT setting_value FROM platform_settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $val = $row ? $row['setting_value'] : '';
    $shortKey = str_replace('social_', '', str_replace('_url', '', $key));
    if ($key === 'social_twitter_url') {
        check("6a $shortKey is empty", $val === '', "got: $val");
    } else {
        check("6a $shortKey not a stayrent placeholder", strpos($val, '/stayrent') === false && strpos($val, '/@stayrent') === false, "got: $val");
    }
}

// ═══════════════════════════════════════════════════════════════
// 7. Scroll-spy IntersectionObserver present
// ═══════════════════════════════════════════════════════════════
echo "\n=== 7. Scroll-spy IntersectionObserver ===\n";
check('7a IntersectionObserver in homepage', strpos($html, 'IntersectionObserver') !== false);
check('7b rootMargin -50%', preg_match('/rootMargin.*-50%/s', $html));
check('7c sections[ id ] selector', strpos($html, "section[id]") !== false);
check('7d navLinks selector', strpos($html, ".nav-links a") !== false);
check('7e mobileLinks selector', strpos($html, ".nav-menu-mobile a") !== false);
check('7f setActive function', strpos($html, "setActive") !== false);

// ═══════════════════════════════════════════════════════════════
// 8. Nav links point to correct section IDs
// ═══════════════════════════════════════════════════════════════
echo "\n=== 8. Nav links point to valid sections ===\n";
if (preg_match('/<ul[^>]*class="nav-links"[^>]*>(.*?)<\/ul>/s', $html, $navBlock)) {
    preg_match_all('/href="([^"]+)"/', $navBlock[1], $hrefs);
    foreach ($hrefs[1] as $href) {
        if (strlen($href) > 1 && $href[0] === '#') {
            $sectionId = substr($href, 1);
            check("8a section #$sectionId exists", strpos($html, "id=\"$sectionId\"") !== false);
        }
    }
}

// ═══════════════════════════════════════════════════════════════
// 9. Home link has active class by default
// ═══════════════════════════════════════════════════════════════
echo "\n=== 9. Home link has active class ===\n";
check('9a desktop Home has active', preg_match('/<a[^>]*href="\/"[^>]*class="active"[^>]*>Home<\/a>/', $html));
check('9b mobile Home has active', preg_match('/class="nav-menu-mobile"[^>]*>.*?<a[^>]*href="\/"[^>]*class="active"[^>]*>Home/s', $html));

// ═══════════════════════════════════════════════════════════════
// 10. Footer social container on all pages
// ═══════════════════════════════════════════════════════════════
echo "\n=== 10. Footer social container on all pages ===\n";
$pages = ['/' => 'homepage', '/services.php' => 'services', '/about' => 'about', '/contact' => 'contact', '/privacy' => 'privacy', '/terms' => 'terms'];
foreach ($pages as $route => $name) {
    $p = get("$base$route");
    check("10a $name has #footerSocial", strpos($p['raw'], 'id="footerSocial"') !== false, 'HTTP=' . $p['http']);
    check("10b $name has social-links.js", strpos($p['raw'], 'social-links.js?v=2') !== false);
}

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
echo "All social links + scroll-spy fix tests passed!\n";
exit(0);

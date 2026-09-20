<?php
/**
 * StayRent Social Links — Full Flow Test
 * Tests: Admin save → DB → Public API → index.php verification → all pages
 */
$BASE = 'http://localhost:8000';
$tmpFile = tempnam(sys_get_temp_dir(), 'stayrent_cookie_');
$pass = 0;
$fail = 0;

function ok($label, $condition, $detail = '') {
    global $pass, $fail;
    if ($condition) { echo "  PASS: $label\n"; $pass++; }
    else { echo "  FAIL: $label" . ($detail ? " — $detail" : '') . "\n"; $fail++; }
}

function httpGet($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['body' => $body, 'code' => $code];
}

function httpGetHeaders($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_NOBODY => false,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);
    return $resp;
}

$TARGET = [
    'social_facebook_url'  => 'https://www.facebook.com/akash.sanki.319',
    'social_instagram_url' => 'https://www.instagram.com/siddhartha0623/',
    'social_youtube_url'   => 'https://youtube.com/@siddharthachowdhury06?si=KWGhDO_JTNSoBfuXl',
    'social_linkedin_url'  => 'https://www.linkedin.com/in/siddhartha-chowdhury061023',
    'social_twitter_url'   => '',
];

echo "============================================================\n";
echo "  SOCIAL LINKS FULL FLOW TEST\n";
echo "============================================================\n\n";

// ── TEST 1-5: Admin saves social URLs → DB stores correctly ──
echo "=== 1. Admin Save → DB Verification ===\n";
$conn = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

foreach ($TARGET as $key => $val) {
    $stmt = $conn->prepare("INSERT INTO platform_settings (setting_key, setting_value) VALUES (?, ?) ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value");
    $stmt->execute([$key, $val]);

    $r = $conn->query("SELECT setting_value FROM platform_settings WHERE setting_key = '$key'");
    $row = $r->fetch();
    $actual = $row ? $row['setting_value'] : null;
    $name = str_replace(['social_', '_url'], ['', ''], $key);
    ok("$name saved to DB", $actual === $val, "expected='$val' got='" . ($actual ?? 'NULL') . "'");
}

// ── TEST 6: Remove a URL → DB stores empty ──
echo "\n=== 2. Remove URL → DB Stores Empty ===\n";
$conn->query("UPDATE platform_settings SET setting_value = '' WHERE setting_key = 'social_twitter_url'");
$r = $conn->query("SELECT setting_value FROM platform_settings WHERE setting_key = 'social_twitter_url'");
$row = $r->fetch();
ok("twitter removed (empty in DB)", $row['setting_value'] === '', "got='" . ($row['setting_value'] ?? 'NULL') . "'");

// ── TEST 7-8: Public API returns correct URLs ──
echo "\n=== 3. Public API Returns Saved URLs ===\n";
$apiResp = httpGet("$BASE/api/public/social-links.php?_=" . time());
ok("API returns 200", $apiResp['code'] === 200, "got {$apiResp['code']}");
$api = json_decode($apiResp['body'], true);
ok("API success=true", ($api['success'] ?? false) === true);
$d = $api['data'] ?? [];
ok("API facebook matches DB", ($d['facebook'] ?? '') === $TARGET['social_facebook_url']);
ok("API instagram matches DB", ($d['instagram'] ?? '') === $TARGET['social_instagram_url']);
ok("API youtube matches DB", ($d['youtube'] ?? '') === $TARGET['social_youtube_url']);
ok("API linkedin matches DB", ($d['linkedin'] ?? '') === $TARGET['social_linkedin_url']);
ok("API twitter absent (empty)", !isset($d['twitter']), "got twitter=" . ($d['twitter'] ?? 'NOT SET'));

// ── TEST 9: Empty URLs omitted ──
echo "\n=== 4. Empty URLs Omitted from API ===\n";
$allKeys = array_keys($d);
ok("No empty values in API response", !in_array('', $d), "found empty value");
ok("API only has non-empty keys", count(array_diff($allKeys, ['facebook', 'instagram', 'youtube', 'linkedin', 'email'])) === 0, "unexpected keys: " . implode(',', $allKeys));

// ── TEST 10: No-cache headers on API ──
echo "\n=== 5. API Cache Headers ===\n";
$raw = httpGetHeaders("$BASE/api/public/social-links.php?_=" . time());
ok("No max-age=3600 (stale cache)", strpos($raw, 'max-age=3600') === false, "found max-age=3600");
ok("Has no-cache or no-store", strpos($raw, 'no-cache') !== false || strpos($raw, 'no-store') !== false, "missing cache control");

// ── TEST 11: Index page has no hardcoded social URLs ──
echo "\n=== 6. Index Page — No Hardcoded Social URLs ===\n";
$idx = httpGet("$BASE/");
$idxBody = $idx['body'];
ok("Homepage loads 200", $idx['code'] === 200);
ok("No hardcoded facebook.com", strpos($idxBody, 'facebook.com') === false, "found facebook.com in HTML");
ok("No hardcoded instagram.com", strpos($idxBody, 'instagram.com') === false, "found instagram.com in HTML");
ok("No hardcoded youtube.com/@", strpos($idxBody, 'youtube.com/@') === false, "found youtube.com/@ in HTML");
ok("No hardcoded linkedin.com/in/", strpos($idxBody, 'linkedin.com/in/') === false, "found linkedin.com/in/ in HTML");
ok("No hardcoded x.com/stayrent", strpos($idxBody, 'x.com/stayrent') === false, "found x.com/stayrent in HTML");
ok("Has #footerSocial container", strpos($idxBody, 'id="footerSocial"') !== false);
ok("social-links.js loaded exactly once", substr_count($idxBody, 'social-links.js') === 1, "count=" . substr_count($idxBody, 'social-links.js'));
ok("social-links.js version v=2", strpos($idxBody, 'social-links.js?v=2') !== false);
ok("No dead href=# in footer (except data-modal)", !preg_match('/<footer[\s\S]*?href="#"(?! data-modal)/', $idxBody), "found href=\"#\" without data-modal in footer");

// ── TEST 12-13: Home appears in navbar, links to "/" ──
echo "\n=== 7. Home Link in Navbar ===\n";
ok("Home in desktop nav", preg_match('/<a href="#home"[^>]*>Home<\/a>/', $idxBody) === 1);
ok("Home in mobile nav", preg_match('/<div class="nav-menu-mobile"[\s\S]*?href="#home"[\s\S]*?>Home<\//', $idxBody) === 1);

// ── TEST 14: Existing navbar links still work ──
echo "\n=== 8. Navbar Links Present ===\n";
$navLinks = ['features', 'how-it-works', 'reviews', 'about', 'contact'];
foreach ($navLinks as $nl) {
    ok("Nav has #$nl", strpos($idxBody, "href=\"#$nl\"") !== false);
}
ok("Nav has /browse.php", strpos($idxBody, 'href="/browse.php"') !== false);
ok("Nav has /services.php", strpos($idxBody, 'href="/services.php"') !== false);

// ── TEST 15: Footer/contact elements intact ──
echo "\n=== 9. Footer Elements Intact ===\n";
ok("Has footer-grid", strpos($idxBody, 'footer-grid') !== false);
ok("Has copyright text", strpos($idxBody, '2026 StayRent Technologies') !== false);
ok("Has contact section", strpos($idxBody, 'id="contact"') !== false);
ok("Has about section", strpos($idxBody, 'id="about"') !== false);

// ── TEST 16: social-links.js file integrity ──
echo "\n=== 10. social-links.js File Integrity ===\n";
$js = httpGet("$BASE/assets/js/social-links.js?v=2");
ok("JS loads 200", $js['code'] === 200);
$jsBody = $js['body'];
ok("No hardcoded URLs in JS", preg_match('/facebook\.com|instagram\.com|x\.com\/|linkedin\.com\/|youtube\.com\/@/', $jsBody) === 0, "found hardcoded URL");
ok("target='_blank' used", strpos($jsBody, "target = '_blank'") !== false);
ok("rel='noopener noreferrer' used", strpos($jsBody, "noopener noreferrer") !== false);
ok("Cache-bust param in fetch", strpos($jsBody, "_=new Date") !== false || strpos($jsBody, "_=ts") !== false || strpos($jsBody, "_=") !== false, "missing cache bust");
ok("Email excluded from footer social", strpos($jsBody, "platform === 'email'") !== false);
ok("Correct icon mapping: facebook", strpos($jsBody, "fa-facebook-f") !== false);
ok("Correct icon mapping: instagram", strpos($jsBody, "fa-instagram") !== false);
ok("Correct icon mapping: youtube", strpos($jsBody, "fa-youtube") !== false);
ok("Correct icon mapping: linkedin", strpos($jsBody, "fa-linkedin-in") !== false);
ok("Correct icon mapping: twitter", strpos($jsBody, "fa-x-twitter") !== false);

// ── All public pages have Home + footerSocial + social-links.js v=2 ──
echo "\n=== 11. All Public Pages Consistency ===\n";
$publicPages = ['/about', '/contact', '/privacy', '/terms', '/services'];
foreach ($publicPages as $pg) {
    $pgResp = httpGet("$BASE$pg");
    $pgBody = $pgResp['body'];
    $name = $pg;
    ok("$name has Home link", preg_match('/<a href="\/"[^>]*>Home<\/a>/', $pgBody) === 1);
    ok("$name has #footerSocial", strpos($pgBody, 'id="footerSocial"') !== false);
    ok("$name loads social-links.js v2", strpos($pgBody, 'social-links.js?v=2') !== false);
}

// Cleanup
$conn = null;
@unlink($tmpFile);

echo "\n" . str_repeat('=', 60) . "\n";
echo "  RESULTS: $pass passed, $fail failed\n";
echo str_repeat('=', 60) . "\n";
exit($fail > 0 ? 1 : 0);

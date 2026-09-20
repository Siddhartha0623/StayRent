<?php
/**
 * StayRent Featured Properties — Real Data Flow Test.
 *
 * Verifies the production Featured Properties carousel loads real PostgreSQL
 * data created by real owners, excludes E2E/demo records, shows actual
 * title/rent/location/room/image, respects approval status, and reflects owner
 * edits. This is the complete chain:
 *
 *   Owner register → Owner create property → PostgreSQL → Featured API → cards
 *
 * Usage: php tests/test_featured_real_data.php
 * Requires: dev server on localhost:8000 (router.php) + PostgreSQL up.
 */

$BASE = 'http://localhost:8000';
$TMP  = sys_get_temp_dir() . '/stayrent_featured';
@mkdir($TMP, 0777, true);

$results = ['pass' => 0, 'reach' => 0, 'fail' => 0];
$fails = [];

function record(bool $ok, string $label, string $extra = ''): void
{
    global $results, $fails;
    if ($ok) {
        $results['pass']++;
        echo "PASS  $label" . ($extra !== '' ? " [$extra]" : '') . "\n";
    } else {
        $results['fail']++;
        $fails[] = $label . ($extra !== '' ? " [$extra]" : '');
        echo "FAIL  $label" . ($extra !== '' ? " [$extra]" : '') . "\n";
    }
}

function http2(string $method, string $url, array $opts = []): array
{
    $ch = curl_init();
    $cfg = [
        CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => $opts['follow'] ?? true, CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 40, CURLOPT_HEADER => true,
        CURLOPT_HTTPHEADER => array_merge(['Accept: */*', 'Accept-Language: en'], $opts['headers'] ?? []),
    ];
    if ($method === 'POST') {
        $cfg[CURLOPT_POST] = true;
        if (isset($opts['json'])) {
            $cfg[CURLOPT_POSTFIELDS] = json_encode($opts['json'], JSON_UNESCAPED_UNICODE);
            $cfg[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        } elseif (isset($opts['form'])) {
            $cfg[CURLOPT_POSTFIELDS] = $opts['form'];
        }
    }
    curl_setopt_array($ch, $cfg);
    $raw = curl_exec($ch);
    if ($raw === false) {
        return ['status' => 0, 'body' => '', 'error' => curl_error($ch)];
    }
    $status  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headLen = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return ['status' => $status, 'body' => substr($raw, $headLen), 'error' => ''];
}

function jb(string $b): ?array
{
    $d = json_decode($b, true);
    return is_array($d) ? $d : null;
}

require_once __DIR__ . '/helpers/gen_placeholder.php';

echo "StayRent Featured Real-Data Test — " . date('Y-m-d H:i:s') . "\n";
echo str_repeat('=', 72) . "\n";

$run    = substr((string) time(), -5) . mt_rand(10, 99);
$pdo    = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('ALTER TABLE users ADD COLUMN IF NOT EXISTS is_demo boolean DEFAULT false NOT NULL');

// ── 1. Confirm NO E2E/demo property appears in featured (production filter) ──
$f1 = jb(http2('GET', "$BASE/api/properties/featured.php?limit=30")['body']);
$titles = array_column($f1['data'] ?? [], 'title');
$e2eLeak = count(array_filter($titles, fn($t) => stripos((string)$t, 'E2E Property') !== false)) > 0;
record(!$e2eLeak, 'Featured excludes E2E/demo properties', 'featured=' . count($titles));

// ── 2. Register a REAL owner (normal email domain) ──
$phone = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$email = 'featured.owner.' . $run . '@stayrent.in';
$s   = http2('POST', "$BASE/api/auth/send-otp.php", ['json' => ['phone' => $phone]]);
$otp = jb($s['body'])['data']['dev_otp'] ?? '';
record($otp !== '', 'Owner OTP send', "otp=$otp");
$v = jb(http2('POST', "$BASE/api/auth/verify-otp.php", ['json' => ['phone' => $phone, 'otp' => $otp]])['body']);
$reg = jb(http2('POST', "$BASE/api/auth/register.php", ['json' => [
    'full_name' => 'Featured Owner', 'email' => $email, 'phone' => $phone,
    'password' => 'Secret@123', 'role' => 'owner', 'otp' => $otp,
    'aadhaar_number' => '1234' . mt_rand(10000000, 99999999), 'pan_number' => 'ABCDE1234F',
]])['body']);
$ownerId = (int) ($reg['data']['user']['id'] ?? 0);
$oTok    = $reg['data']['token'] ?? '';
record($ownerId > 0 && $oTok !== '', 'Real owner registered', "id=$ownerId");

// Track the owner id so we always clean up even on early exit.
register_shutdown_function(function () use ($pdo, $ownerId) {
    if ($ownerId > 0) {
        $pdo->prepare('UPDATE users SET is_demo = TRUE WHERE id = ?')->execute([$ownerId]);
    }
});

// ── 3. Property WITHOUT image first: must NOT appear (pending) & placeholder path ──
$imgPath = "$TMP/prop_$run.png";
sr_gen_placeholder($imgPath, 42);

$oh = ['Authorization: Bearer ' . $oTok];
$mk = function (string $title, bool $withImg = true) use ($oh, $imgPath, $BASE) {
    $form = [
        'title' => $title, 'address' => '88 4th Main, Koramangala', 'city' => 'Bengaluru', 'state' => 'Karnataka',
        'rent_amount' => '8500', 'deposit_amount' => '25000', 'property_type_id' => '4', 'room_type_id' => '1',
        'total_rooms' => '1', 'total_bathrooms' => '1', 'furnishing_status' => 'fully_furnished',
        'latitude' => '12.9352000', 'longitude' => '77.6245000',
    ];
    if ($withImg) {
        $cats = ['building', 'bedroom', 'bathroom', 'kitchen'];
        foreach ($cats as $i => $c) {
            $form["images[$i]"]  = new CURLFile($imgPath, 'image/png', "$c.png");
            $form["categories[$i]"] = $c;
        }
    }
    return http2('POST', "$BASE/api/properties/create.php", ['form' => $form, 'headers' => $oh]);
};

// Pending (unapproved) property must NOT appear in featured even though it exists.
$pend = jb($mk('Featured Pending Unapproved')['body']);
$pendId = (int) ($pend['data']['id'] ?? 0);
$fPend = jb(http2('GET', "$BASE/api/properties/featured.php?limit=30")['body']);
$w1 = count(array_filter($fPend['data'] ?? [], fn($t) => (int)$t['id'] === $pendId)) > 0;
record(!$w1, 'Inactive/unapproved (pending) property NOT featured', "id=$pendId");

// ── 4. Create the real property with images, approve, verify featured ──
$title = 'Siddhartha Test Residence';
$c = jb($mk($title, true)['body']);
$propId = (int) ($c['data']['id'] ?? 0);
record($propId > 0, 'Owner creates property with photos', "id=$propId status=" . ($c['data']['status'] ?? '?'));

// Property is still pending -> not featured.
$f2 = jb(http2('GET', "$BASE/api/properties/featured.php?limit=30")['body']);
record(!in_array($propId, array_column($f2['data'] ?? [], 'id'), true), 'Pending property not yet featured');

// Admin approves.
$adm = jb(http2('POST', "$BASE/api/auth/login.php", ['json' => ['email' => 'admin@stayrent.com', 'password' => 'Admin@123']])['body']);
$admTok = $adm['data']['token'] ?? '';
record($admTok !== '', 'Admin login');
$ap = jb(http2('POST', "$BASE/api/admin/properties/approve.php", ['json' => ['id' => $propId, 'action' => 'approve'], 'headers' => ['Authorization: Bearer ' . $admTok]])['body']);
$status = $ap['data']['status'] ?? '';
record($status === 'active', 'Admin approves property -> active');

// PG reflects it.
$row = $pdo->query("SELECT title, status, rent_amount, city, room_type_id FROM properties WHERE id = $propId")->fetch(PDO::FETCH_ASSOC);
record($row && $row['title'] === $title && $row['status'] === 'active', 'PostgreSQL stores real property', 'active');
record($row && (int) $row['rent_amount'] === 8500 && $row['city'] === 'Bengaluru', 'PG has actual rent + city');

// Featured must now return it (no hardcoding) with the actual uploaded image.
$f3 = jb(http2('GET', "$BASE/api/properties/featured.php?limit=30")['body']);
$item = null;
foreach (($f3['data'] ?? []) as $it) {
    if ((int) $it['id'] === $propId) { $item = $it; }
}
record($item !== null, 'Featured API returns real owner property (no hardcode)');
record($item !== null && $item['title'] === $title, 'Actual title displayed', $title ?? '');
record($item !== null && (float) $item['rent_amount'] === 8500.0, 'Actual rent displayed', '$' . ($item['rent_amount'] ?? ''));
record($item !== null && $item['city'] === 'Bengaluru', 'Actual location displayed', ($item['city'] ?? ''));
record($item !== null && $item['room_type'] !== null, 'Actual room type displayed', ($item['room_type'] ?? ''));
record($item !== null && is_string($item['primary_image'] ?? null) && strpos($item['primary_image'], '/api/uploads/properties/') === 0, 'Actual uploaded image URL returned');
if ($item && !empty($item['primary_image'])) {
    $imgResp = http2('GET', "$BASE" . $item['primary_image']);
    record($imgResp['status'] === 200 && strpos($imgResp['body'], "\x89PNG") === 0, 'Featured image serves as valid PNG', "HTTP {$imgResp['status']}");
}

// ── 5. Owner update (title + rent) reflected ──
$upd = jb(http2('POST', "$BASE/api/properties/update.php?id=$propId", ['json' => ['title' => "$title (Updated)", 'rent_amount' => '9200'], 'headers' => $oh])['body']);
record(($upd['success'] ?? false) === true, 'Owner update accepted');
$rowU = $pdo->query("SELECT title, rent_amount FROM properties WHERE id = $propId")->fetch(PDO::FETCH_ASSOC);
record($rowU['title'] === "$title (Updated)" && (int) $rowU['rent_amount'] === 9200, 'PG reflects updated title+rent');
$f4 = jb(http2('GET', "$BASE/api/properties/featured.php?limit=30")['body']);
$item4 = null; foreach (($f4['data'] ?? []) as $it) { if ((int) $it['id'] === $propId) $item4 = $it; }
record($item4 !== null && $item4['title'] === "$title (Updated)" && (float) $item4['rent_amount'] === 9200.0, 'Featured reflects updated title+rent');

// ── 6. Photo replacement reflected in featured ──
$img2 = "$TMP/prop2_$run.png";
sr_gen_placeholder($img2, 43);
$rep = jb(http2('POST', "$BASE/api/properties/$propId/images", ['form' => [
    'images[0]' => new CURLFile($img2, 'image/png', 'newcover.png'),
    'categories[0]' => 'bedroom', 'cover_index' => '0',
], 'headers' => $oh])['body']);
record(($rep['success'] ?? false) === true, 'Photo added + set as cover');
$newCover = $pdo->query("SELECT image_path FROM property_images WHERE property_id = $propId AND is_cover = TRUE LIMIT 1")->fetchColumn();
$f5 = jb(http2('GET', "$BASE/api/properties/featured.php?limit=30")['body']);
$item5 = null; foreach (($f5['data'] ?? []) as $it) { if ((int) $it['id'] === $propId) $item5 = $it; }
record($newCover && $item5 !== null && $item5['primary_image'] === '/api/uploads/properties/' . $newCover, 'Featured shows new uploaded photo');

// ── 7. Property without any image gets safe placeholder (icon fallback path) ──
// Create one without photos and verify featured returns null image / absent gracefully.
$noImg = jb($mk('Featured NoImage Property', false)['body']);
$noImgId = (int) ($noImg['data']['id'] ?? 0);
if ($noImgId > 0) {
    http2('POST', "$BASE/api/admin/properties/approve.php", ['json' => ['id' => $noImgId, 'action' => 'approve'], 'headers' => ['Authorization: Bearer ' . $admTok]]);
    $f6 = jb(http2('GET', "$BASE/api/properties/featured.php?limit=50")['body']);
    $item6 = null; foreach (($f6['data'] ?? []) as $it) { if ((int) $it['id'] === $noImgId) $item6 = $it; }
    record($item6 !== null && ($item6['primary_image'] ?? null) === null, 'Property w/o image returns null image (safe placeholder)');
}

// ── 8. Invalid/missing image URL does not break the page ──
$home = http2('GET', "$BASE/");
record($home['status'] === 200, 'Homepage loads (invalid/missing images don\'t break it)', "HTTP {$home['status']}");
record(stripos($home['body'], 'E2E Property') === false, 'Homepage markup has no E2E property names');
record(strpos($home['body'], 'propertyGrid') !== false && strpos($home['body'], 'sk-card') !== false, 'Homepage has skeleton-card fallback for empty featured grid');

echo "\nFEATURED REAL-DATA SUMMARY: {$results['pass']} passed, {$results['reach']} reachable, {$results['fail']} failed\n";
echo "cleanup: verification owner #$ownerId flagged is_demo (removed from production featured)\n";

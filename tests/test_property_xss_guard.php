<?php
/**
 * StayRent Property Stored-XSS Guard Tests.
 *
 * Verifies the input-boundary hardening added to property create/update:
 *   title, description, address, city, state must never persist raw markup
 *   on EITHER the JSON or multipart path, legit content must round-trip
 *   un-encoded, and DB column length caps must be enforced up front.
 *
 * Usage: php tests/test_property_xss_guard.php
 * Requires: dev server (localhost:8000) + Postgres up.
 *     PHP GD (extension=gd) only for the multipart CREATE-with-photos cases;
 *     when GD is unavailable those cases are skipped and the JSON/UPDATE
 *     coverage still runs.
 */
$BASE = 'http://localhost:8000';

$PASS = 0;
$FAIL = 0;
$SKIP = 0;
function ok(bool $cond, string $label): void
{
    global $PASS, $FAIL;
    if ($cond) { $PASS++; echo "PASS  $label\n"; }
    else       { $FAIL++; echo "FAIL  $label\n"; }
}
function skip(string $label): void
{
    global $SKIP;
    $SKIP++;
    echo "SKIP  $label\n";
}

function request(string $method, string $url, array $fields, array $headers = [], bool $multipart = false): array
{
    $ch = curl_init($url);
    $cfg = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HEADER => true,
    ];
    if ($fields !== []) {
        $cfg[CURLOPT_POST] = true;
        $cfg[CURLOPT_POSTFIELDS] = $multipart ? $fields : json_encode($fields);
    }
    if ($method === 'GET') {
        $cfg[CURLOPT_HTTPGET] = true;
    }
    if (!$multipart) {
        $headers[] = 'Content-Type: application/json';
    }
    if ($headers !== []) {
        $cfg[CURLOPT_HTTPHEADER] = $headers;
    }
    curl_setopt_array($ch, $cfg);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [$code, (string) (is_string($raw) ? substr($raw, $headSize) : '')];
}

function jb(string $body): array
{
    $d = json_decode($body, true);
    return is_array($d) ? $d : ['success' => false, 'message' => 'bad json: ' . substr($body, 0, 140)];
}

require_once dirname(__DIR__) . '/api/helpers/env.php';
require_once dirname(__DIR__) . '/api/config/database.php';
$pdo = db();

echo "StayRent Property Stored-XSS Guard Test — " . date('Y-m-d H:i:s') . "\n";
echo str_repeat('=', 72) . "\n";

// ── Preflight ────────────────────────────────────────────────
[$preCode] = request('POST', "$BASE/api/auth/send-otp.php", ['phone' => '9999999999']);
if ($preCode === 0) {
    echo "FATAL: dev server not reachable at $BASE (localhost:8000). Start it and retry.\n";
    exit(2);
}

// ── 1. Register an owner (auto-creates an active FREE subscription) ──
$run = substr(bin2hex(random_bytes(4)), 0, 8);
$phone = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$email = "xssguard.{$run}@stayrent.test";
$pw = 'Secret@123';

[$sCode, $sBody] = request('POST', "$BASE/api/auth/send-otp.php", ['phone' => $phone]);
$otp = (string) (jb($sBody)['data']['dev_otp'] ?? '');
ok($otp !== '', '1 owner OTP issued', "otp=$otp");
request('POST', "$BASE/api/auth/verify-otp.php", ['phone' => $phone, 'otp' => $otp]);
[$rCode, $rBody] = request('POST', "$BASE/api/auth/register.php", [
    'full_name' => 'Xss Guard Owner', 'email' => $email, 'phone' => $phone,
    'password' => $pw, 'role' => 'owner', 'otp' => $otp,
    'aadhaar_number' => '1234' . mt_rand(10000000, 99999999), 'pan_number' => 'ABCDE1234F',
]);
$reg = jb($rBody);
$ownerId = (int) ($reg['data']['user']['id'] ?? 0);
$oTok = (string) ($reg['data']['token'] ?? '');
ok($ownerId > 0 && $oTok !== '', '1 owner registered with token', "id=$ownerId");

$props = [];
$oh = ['Authorization: Bearer ' . $oTok];

register_shutdown_function(function () use ($pdo, $ownerId) {
    if ($ownerId > 0) {
        $pdo->prepare('UPDATE users SET is_demo = TRUE WHERE id = ?')->execute([$ownerId]);
    }
});

function fetchProp(PDO $pdo, int $id): array
{
    $st = $pdo->prepare("SELECT id, title, description, address, city, state FROM properties WHERE id = :id");
    $st->execute([':id' => $id]);
    return $st->fetch() ?: [];
}

function trackProp(PDO $pdo, int $id, &$props): void
{
    $props[] = $id;
}

$FIELDS = ['title' => false, 'description' => true, 'address' => false, 'city' => false, 'state' => false]; // name => multiline
$MAL = [
    'script'   => "<script>document.body.dataset.hacked='1'</script>",
    'img'      => '<img src=x onerror=alert(1)>',
    'svg'      => '<svg onload=alert(2)>',
    'iframe'   => '"><iframe src=//evil.test>',
    'javascript' => 'javascript:alert(3)',
];

// Base legit fields for property creation.
function baseFields(array $overrides = []): array
{
    return array_merge([
        'title' => 'Secure Flat Core',
        'description' => 'Core description',
        'address' => '22 4th Main, Indiranagar',
        'city' => 'Bengaluru',
        'state' => 'Karnataka',
        'rent_amount' => '9500',
        'deposit_amount' => '30000',
        'property_type_id' => '4',
        'room_type_id' => '1',
        'total_rooms' => '1',
        'total_bathrooms' => '1',
        'furnishing_status' => 'fully_furnished',
        'latitude' => '12.9783700',
        'longitude' => '77.6408200',
    ], $overrides);
}

// Multipart create with the four required photo categories.
$GD = extension_loaded('gd');
$imgPath = '';
if ($GD) {
    require_once __DIR__ . '/helpers/gen_placeholder.php';
    $imgPath = sys_get_temp_dir() . '/xssguard_' . $run . '.png';
    sr_gen_placeholder($imgPath, 7);
}

function createMultipart(array $textFields, string $imgPath): array
{
    global $BASE, $oh;
    $form = baseFields($textFields);
    foreach (['building', 'bedroom', 'bathroom', 'kitchen'] as $i => $cat) {
        $form["images[$i]"] = new CURLFile($imgPath, 'image/png', $cat . '.png');
        $form["categories[$i]"] = $cat;
    }
    return request('POST', "$BASE/api/properties/create.php", $form, $oh, true);
}

// Direct-DB property (used when GD is unavailable / for one-off fixtures).
function insertProp(PDO $pdo, int $ownerId): int
{
    $st = $pdo->prepare("
        INSERT INTO properties (owner_id, title, description, property_type_id, room_type_id,
            address, city, state, latitude, longitude, rent_amount, deposit_amount,
            is_available, status, total_rooms, total_bathrooms, furnishing_status, created_at, updated_at)
        VALUES (:o, 'Secure Core', 'Core description', 4, 1, '22 4th Main, Indiranagar', 'Bengaluru',
            'Karnataka', 12.9783700, 77.6408200, 9500, 30000, TRUE, 'pending', 1, 1, 'fully_furnished',
            NOW(), NOW())
    ");
    $st->execute([':o' => $ownerId]);
    return (int) $pdo->lastInsertId();
}

// ── 2. CREATE multipart: malicious payload matrix, per field ──
echo "\n=== A. CREATE (multipart) rejects persisted markup per field ===\n";
if (!$GD) {
    skip('A multipart CREATE matrix (GD missing)');
}
$jsFieldNote = 'inert plain-text preserved (documented)';
foreach ($FIELDS as $field => $multiline) {
    foreach ($MAL as $what => $payload) {
        if (!$GD) break 2;
        $prefix = "XSS-A {$field}";
        $over = [$field => "$prefix $payload"];
        [$code, $body] = createMultipart($over, $imgPath);
        $json = jb($body);
        $pid = (int) ($json['data']['id'] ?? 0);
        if ($code !== 201 || $pid <= 0) {
            ok(false, "A create field=$field payload=$what -> expected 201, got $code " . ($json['message'] ?? substr($body, 0, 80)));
            continue;
        }
        trackProp($pdo, $pid, $props);
        $row = fetchProp($pdo, $pid);
        $stored = (string) ($row[$field] ?? '');
        $noTags = strpos($stored, '<') === false;
        $prefixOk = strpos($stored, $prefix) !== false;
        if ($what === 'script')    $tokenOk = stripos($stored, '<script') === false && stripos($stored, 'onerror') === false;
        if ($what === 'img')       $tokenOk = stripos($stored, '<img') === false && stripos($stored, 'onerror=') === false;
        if ($what === 'svg')       $tokenOk = stripos($stored, '<svg') === false && stripos($stored, 'onload=') === false;
        if ($what === 'iframe')    $tokenOk = stripos($stored, '<iframe') === false;
        if ($what === 'javascript') $tokenOk = stripos($stored, 'javascript:alert(3)') !== false; // inert text kept w/o tags
        ok($code === 201 && $noTags && $prefixOk && $tokenOk,
            "A create field=$field payload=$what stored-safely",
            ($what === 'javascript' ? $jsFieldNote : '') . " stored='" . substr($stored, 0, 60) . "'");
    }
}

// ── 3. UPDATE (JSON) stealth: persist a malicious base property then xss it ──
echo "\n=== B. UPDATE (JSON) sanitizes persisted markup ===\n";
$baseId = 0;
if ($GD) {
    [$c, $b] = createMultipart([], $imgPath);
    $baseId = (int) (jb($b)['data']['id'] ?? 0);
} else {
    $baseId = insertProp($pdo, $ownerId);
}
trackProp($pdo, $baseId, $props);
ok($baseId > 0, 'B base property ready', "id=$baseId");

$updFields = [];
foreach ($FIELDS as $field => $multiline) {
    $updFields[$field] = "XSS-B {$field} {$MAL['img']}";
}
$updFields['description'] = "XSS-B description {$MAL['script']}";
[$uCode, $uBody] = request('POST', "$BASE/api/properties/update.php?id=$baseId", $updFields, $oh);
ok($uCode === 200, 'B update accepted', jb($uBody)['message'] ?? '');
$rowB = fetchProp($pdo, $baseId);
$bOk = $uCode === 200;
foreach (['title', 'description', 'address', 'city', 'state'] as $field) {
    $stored = (string) ($rowB[$field] ?? '');
    $clean = strpos($stored, '<') === false
        && stripos($stored, 'onerror') === false
        && stripos($stored, 'onload') === false
        && strpos($stored, 'XSS-B') !== false;
    $bOk = $bOk && $clean;
}
ok($bOk, 'B all 5 fields sanitized on JSON update');
// Partial update: unsupplied fields untouched.
[$c2, $b2] = request('POST', "$BASE/api/properties/update.php?id=$baseId", ['city' => 'Mysuru'], $oh);
$rowB2 = fetchProp($pdo, $baseId);
ok($c2 === 200 && $rowB2['title'] === $rowB['title'] && $rowB2['address'] === $rowB['address'] && $rowB2['city'] === 'Mysuru',
    'B partial update leaves unsupplied fields intact');

// ── 4. Legit round-trip (JSON update): exact, un-encoded ──
echo "\n=== C. Legit content round-trips un-encoded ===\n";
$legit = [
    'title' => "2BHK & \"Lake View\" 'Premium' ₹28,000",
    'address' => "88 4th Main, KORAMANGALA, Bengaluru 560034, India",
    'city' => "बेंगलुरु",
    'state' => "Karnataka & Beyond",
    'description' => "Spacious 2BHK with full amenities.\n\nWalkable to metro & market (₹ 25,000 rent negotiable).\tParking available.\nEast-facing balcony.",
];
[$c3, $b3] = request('POST', "$BASE/api/properties/update.php?id=$baseId", $legit, $oh);
$rowC = fetchProp($pdo, $baseId);
$cOk = $c3 === 200;
foreach ($legit as $field => $expected) {
    $stored = (string) ($rowC[$field] ?? '');
    $okNow = $stored === $expected;
    $cOk = $cOk && $okNow;
    ok($okNow, "C round-trip field=$field exact match");
}
$cOk = $cOk
    && strpos($rowC['description'], '&amp;') === false
    && strpos($rowC['description'], '&quot;') === false
    && strpos($rowC['title'], '&amp;') === false
    && strpos($rowC['title'], '&#039;') === false;
ok($cOk, 'C no HTML-entity encoding introduced at storage');

// Multipart create round-trip (documented: sanitizeArray collapses newlines pre-existing).
echo "\n=== C2. Legit round-trip (multipart CREATE) ===\n";
if ($GD) {
    $mText = [
        'title' => "2BHK & \"Ready\" 'Immediate' ₹22,000",
        'address' => '12 MG Road, Pune 411001, Maharashtra',
        'city' => 'Pune',
        'state' => 'Maharashtra',
        'description' => "Line one.\nLine two.",
    ];
    [$c4, $b4] = createMultipart($mText, $imgPath);
    $pid4 = (int) (jb($b4)['data']['id'] ?? 0);
    trackProp($pdo, $pid4, $props);
    $row4 = fetchProp($pdo, $pid4);
    $mOk = $c4 === 201
        && $row4['title'] === $mText['title']
        && $row4['address'] === $mText['address']
        && $row4['city'] === 'Pune'
        && $row4['state'] === 'Maharashtra'
        && $row4['description'] === 'Line one. Line two.'; // newlines normalized (pre-existing multipart behavior)
    ok($mOk, 'C2 multipart create round-trips (desc newlines normalized as before)', "desc='" . ($row4['description'] ?? '') . "'");
    ok(strpos((string) ($row4['description'] ?? ''), '&amp;') === false, 'C2 no entity encoding');
} else {
    skip('C2 multipart create round-trip (GD missing)');
}

// ── 5. Length caps ──
echo "\n=== D. DB column length caps enforced ===\n";
if ($GD) {
    $over = ['title' => str_repeat('T', 260)];
    [$c5, $b5] = createMultipart($over, $imgPath);
    ok($c5 === 422 && stripos($b5, 'must be at most 255 characters') !== false, 'D create title 260 rejected 422');
    $over = ['city' => str_repeat('C', 110)];
    [$c6, $b6] = createMultipart($over, $imgPath);
    ok($c6 === 422 && stripos($b6, 'must be at most 100 characters') !== false, 'D create city 110 rejected 422');
    $over = ['state' => str_repeat('S', 110)];
    [$c7, $b7] = createMultipart($over, $imgPath);
    ok($c7 === 422 && stripos($b7, 'must be at most 100 characters') !== false, 'D create state 110 rejected 422');
    // Boundary: exactly 255 is allowed.
    [$c8, $b8] = createMultipart(['title' => str_repeat('T', 255)], $imgPath);
    $pid8 = (int) (jb($b8)['data']['id'] ?? 0);
    trackProp($pdo, $pid8, $props);
    ok($c8 === 201 && $pid8 > 0, 'D create title exactly 255 accepted', "id=$pid8");
} else {
    skip('D create length caps (GD missing)');
}
[$c9, $b9] = request('POST', "$BASE/api/properties/update.php?id=$baseId", ['title' => str_repeat('U', 256)], $oh);
ok($c9 === 422 && stripos($b9, 'must be at most 255 characters') !== false, 'D update title 256 rejected 422');

// ── 6. JSON-path CREATE exercise + multipart UPDATE ──
echo "\n=== E. JSON vs multipart paths ===\n";
// JSON create (no files) still sanitizes text then hits the mandatory-photo gate;
// it must never 500 or persist raw markup.
[$cE, $bE] = request('POST', "$BASE/api/properties/create.php",
    baseFields(['title' => "JSONPath <script>alert(3)</script>", 'description' => "Desc {$MAL['img']}"]), $oh);
$jE = jb($bE);
$countJson = (int) $pdo->query("SELECT COUNT(*) FROM properties WHERE owner_id = $ownerId AND title LIKE '%JSONPath%'")->fetchColumn();
ok($cE === 422 && ($jE['errors']['images'] ?? '') !== '' && $countJson === 0,
    'E JSON create sanitizes text + still enforces photo gate (no raw persistence)', "http=$cE");

// Multipart UPDATE with malicious title/address.
[$cE2] = request('POST', "$BASE/api/properties/update.php?id=$baseId",
    baseFields(['title' => "Multipart <svg onload=alert(9)> title", 'address' => "Addr {$MAL['iframe']}"]), $oh, true);
$rowE = fetchProp($pdo, $baseId);
ok($cE2 === 200 && strpos($rowE['title'], '<') === false && stripos($rowE['title'], 'onload') === false
    && strpos($rowE['address'], '<iframe') === false,
    'E multipart update sanitized title/address');

// ── Cleanup ──
echo "\n=== Cleanup ===\n";
try {
    if ($props) {
        $in = implode(',', array_fill(0, count($props), '?'));
        $imgSt = $pdo->prepare("SELECT image_path FROM property_images WHERE property_id IN ($in)");
        $imgSt->execute($props);
        $rows = $imgSt->fetchAll(PDO::FETCH_ASSOC);
        $pdo->prepare("DELETE FROM property_amenities WHERE property_id IN ($in)")->execute($props);
        $pdo->prepare("DELETE FROM property_images WHERE property_id IN ($in)")->execute($props);
        $pdo->prepare("DELETE FROM properties WHERE id IN ($in)")->execute($props);
        foreach ($rows as $img) {
            $f = dirname(__DIR__) . '/api/uploads/properties/' . $img['image_path'];
            if (is_file($f)) { @unlink($f); }
        }
    }
    $pdo->prepare('DELETE FROM owner_verifications WHERE user_id = ?')->execute([$ownerId]);
    $pdo->prepare('DELETE FROM owner_subscriptions WHERE owner_id = ?')->execute([$ownerId]);
    $pdo->prepare('DELETE FROM jwt_tokens WHERE user_id = ?')->execute([$ownerId]);
    $pdo->prepare('DELETE FROM user_profiles WHERE user_id = ?')->execute([$ownerId]);
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$ownerId]);
    echo "cleanup done\n";
} catch (Throwable $e) {
    echo "WARN: cleanup partial: " . $e->getMessage() . "\n";
}
if ($GD && is_file($imgPath)) {
    @unlink($imgPath);
}

echo "\n$PASS passed, $FAIL failed, $SKIP skipped\n";
exit($FAIL > 0 ? 1 : 0);
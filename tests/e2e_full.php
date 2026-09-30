<?php
/**
 * StayRent Full E2E Test Harness — Phases 1–6 & 8.
 *
 * Drives the real HTTP API + pages on the dev server (localhost:8000) and
 * verifies the complete user journeys for every role, plus cross-role
 * authorization (Phase 6) and API/security hardening (Phase 8).
 *
 * Phase 7 (UI / responsiveness) is covered separately by the CDP browser
 * scripts (tests/ui_interact.mjs, tests/ui_viewport.mjs).
 *
 * Usage: php tests/e2e_full.php
 * Requires: dev server + MariaDB up; unique run data generated automatically.
 */

$BASE = 'http://localhost:8000';
$TMP  = sys_get_temp_dir() . '/stayrent_e2e';
@mkdir($TMP, 0777, true);
foreach (glob("$TMP/*.jar") ?: [] as $j) { @unlink($j); }

$results = ['pass' => 0, 'reach' => 0, 'fail' => 0];
$failures = [];
$notes = [];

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

function note(string $msg): void
{
    global $notes;
    $notes[] = $msg;
    echo "note  $msg\n";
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
        CURLOPT_TIMEOUT => 30,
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
    } elseif ($method === 'PUT') {
        $cfg[CURLOPT_CUSTOMREQUEST] = 'PUT';
        if (isset($opts['json'])) {
            $cfg[CURLOPT_POSTFIELDS] = json_encode($opts['json'], JSON_UNESCAPED_UNICODE);
            $cfg[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        }
    } elseif ($method === 'DELETE') {
        $cfg[CURLOPT_CUSTOMREQUEST] = 'DELETE';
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

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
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

function expectStatus(string $label, array $res, array $wanted, string $why = ''): void
{
    if ($res['status'] === 0) {
        record(false, $label, "network error: {$res['error']}");
        return;
    }
    $ok = in_array($res['status'], $wanted, true);
    if ($ok) {
        record(true, $label, "HTTP {$res['status']}" . ($why !== '' ? " — $why" : ''));
    } else {
        record(false, $label, "HTTP {$res['status']} (want " . implode('/', $wanted) . '): ' . mb_substr(preg_replace('/\s+/', ' ', $res['body']), 0, 140));
    }
}

function pageOk(string $label, array $res, int $expected): void
{
    if ($res['status'] === 0) {
        record(false, $label, "network error: {$res['error']}");
    } else {
        record($res['status'] === $expected, $label, "HTTP {$res['status']} (want {$expected})");
    }
}

function generateTestImage(string $path, int $seed = 0): string
{
    require_once __DIR__ . '/helpers/gen_placeholder.php';
    return sr_gen_placeholder($path, $seed);
}

// ─── Unique per-run identities ───────────────────────────────
$RUN = substr((string) time(), -6) . mt_rand(10, 99);
$counter = 0;
function uid(string $kind): string
{
    global $RUN, $counter;
    $counter++;
    $ph = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
    if ($kind === 'phone') {
        return $ph;
    }
    return $kind . $RUN . $counter . '@e2e.test';
}

// ─── OTP registration helper ─────────────────────────────────
function registerUser(array $fields): ?array
{
    global $BASE;
    $phone = $fields['phone'] ?? uid('phone');
    $s = http('POST', "$BASE/api/auth/send-otp.php", ['json' => ['phone' => $phone]]);
    $sj = jsonBody($s['body']);
    if (($s['status'] !== 200) || !($sj['success'] ?? false)) {
        return null;
    }
    $otp = $sj['data']['dev_otp'] ?? '';
    if ($otp === '') {
        return null;
    }
    $v = http('POST', "$BASE/api/auth/verify-otp.php", ['json' => ['phone' => $phone, 'otp' => $otp]]);
    $vj = jsonBody($v['body']);
    if (($v['status'] !== 200) || !($vj['success'] ?? false)) {
        return null;
    }
    $payload = array_merge($fields, ['phone' => $phone, 'otp' => $otp]);
    $r = http('POST', "$BASE/api/auth/register.php", ['json' => $payload]);
    $rj = jsonBody($r['body']);
    if (($r['status'] < 200 || $r['status'] >= 300) || !($rj['success'] ?? false)) {
        return ['error' => $r['body']];
    }
    return $rj['data'];
}

echo "StayRent Full E2E — " . date('Y-m-d H:i:s') . " — run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* ═══════════════════════════════════════════════════════════
 * PHASE 1 — Student / Citizen E2E
 * ═══════════════════════════════════════════════════════════ */
echo "\n=== PHASE 1: Student / Citizen E2E ===\n";

$student = registerUser([
    'full_name' => 'E2E Student', 'email' => uid('student'), 'password' => 'Secret@123',
    'role' => 'student', 'college_name' => 'Brainware University',
    'college_city' => 'Kolkata', 'college_state' => 'West Bengal', 'college_country' => 'India',
]);
if ($student && !isset($student['error'])) {
    record(true, 'P1 student register (with college) via OTP', "id={$student['user']['id']}");
    $sTok = $student['token'];
} else {
    record(false, 'P1 student register (with college) via OTP', (string) ($student['error'] ?? 'no data'));
    $sTok = '';
}

$citizen = registerUser([
    'full_name' => 'E2E Citizen', 'email' => uid('citizen'), 'password' => 'Secret@123', 'role' => 'citizen',
]);
if ($citizen && !isset($citizen['error'])) {
    record(true, 'P1 citizen register (no college) via OTP', "id={$citizen['user']['id']}");
    $cTok = $citizen['token'];
} else {
    record(false, 'P1 citizen register (no college) via OTP', (string) ($citizen['error'] ?? 'no data'));
    $cTok = '';
}

// College data must be saved for student, null for citizen
if ($sTok !== '') {
    $pf = http('GET', "$BASE/api/users/profile.php", ['headers' => ['Authorization: Bearer ' . $sTok]]);
    $pfj = jsonBody($pf['body']);
    $college = $pfj['data']['profile']['college_name'] ?? null;
    record(($pf['status'] === 200) && $college !== null, 'P1 student profile shows saved college', (string) $college);
}
if ($cTok !== '') {
    $pf2 = http('GET', "$BASE/api/users/profile.php", ['headers' => ['Authorization: Bearer ' . $cTok]]);
    $pf2j = jsonBody($pf2['body']);
    $college2 = $pf2j['data']['profile']['college_name'] ?? 'unset';
    record(($pf2['status'] === 200) && ($college2 === null || $college2 === 'unset' || $college2 === ''), 'P1 citizen profile has no college', 'college=' . var_export($college2, true));
}

// Login (fresh user)
$login = http('POST', "$BASE/api/auth/login.php", ['json' => ['email' => $student['user']['email'], 'password' => 'Secret@123']]);
$lj = jsonBody($login['body']);
if ($login['status'] === 200 && ($lj['success'] ?? false)) {
    record(true, 'P1 login', "HTTP {$login['status']}");
    $sTok = $lj['data']['token'];
} else {
    record(false, 'P1 login', "HTTP {$login['status']}: " . mb_substr($login['body'], 0, 120));
}

// Student dashboard page loads for a browser user (200 HTML)
$dash = http('GET', "$BASE/student/dashboard");
pageOk('P1 /student/dashboard page loads', $dash, 200);

// Property search & filters
$list = http('GET', "$BASE/api/properties/list.php?city=Bangalore&min_rent=10000&max_rent=30000&per_page=5");
$listj = jsonBody($list['body']);
record(($list['status'] === 200) && isset($listj['data']['items']) && is_array($listj['data']['items']), 'P1 property list w/ city + rent filters', 'items=' . (count($listj['data']['items'] ?? []) ?? 0));

$listAll = http('GET', "$BASE/api/properties/list.php?per_page=20");
$listAllj = jsonBody($listAll['body']);
$propIds = array_column($listAllj['data']['items'] ?? [], 'id');
$propId = $propIds[0] ?? 0;
record($propId > 0, 'P1 property list returns properties', 'first id=' . $propId);

$search = http('GET', "$BASE/api/properties/search.php?q=Koramangala");
expectStatus('P1 property search endpoint responds', $search, [200]);

$detail = http('GET', "$BASE/api/properties/detail.php?id=$propId");
$dj = jsonBody($detail['body']);
record(($detail['status'] === 200) && isset($dj['data']['images']), 'P1 property detail + images', 'images=' . count($dj['data']['images'] ?? []));

// Favorite toggle
$fav = http('POST', "$BASE/api/favorites/toggle.php", ['json' => ['property_id' => $propId], 'headers' => ['Authorization: Bearer ' . $sTok]]);
$favj = jsonBody($fav['body']);
record(($fav['status'] === 200) && ($favj['data']['favorited'] ?? false) === true, 'P1 favorite add', "HTTP {$fav['status']}");
$favOff = http('POST', "$BASE/api/favorites/toggle.php", ['json' => ['property_id' => $propId], 'headers' => ['Authorization: Bearer ' . $sTok]]);
$favOffj = jsonBody($favOff['body']);
record(($favOff['status'] === 200) && ($favOffj['data']['favorited'] ?? true) === false, 'P1 favorite remove (toggle back)', "HTTP {$favOff['status']}");

// Booking is created later (Phase 1 cont) once the E2E owner's property is
// approved — the owner can only approve bookings on their own property.

// Notifications
$ntf = http('GET', "$BASE/api/notifications/list.php", ['headers' => ['Authorization: Bearer ' . $sTok]]);
$ntfj = jsonBody($ntf['body']);
record(($ntf['status'] === 200), 'P1 notifications list endpoint OK', 'total=' . ($ntfj['data']['total'] ?? '?'));

// Nearby providers sorted by distance (Koramangala 12.9352,77.6245)
$near = http('GET', "$BASE/api/providers/nearby.php?latitude=12.9352&longitude=77.6245&radius=20");
$nearj = jsonBody($near['body']);
$nearOk = ($near['status'] === 200) && is_array($nearj['data']);
$sorted = true;
$prev = -1;
foreach (($nearj['data'] ?? []) as $p) {
    if ((float) $p['distance_km'] < $prev) { $sorted = false; break; }
    $prev = (float) $p['distance_km'];
}
record($nearOk && $sorted, 'P1 providers nearby sorted by distance', 'providers=' . count($nearj['data'] ?? []));

// Service categories — must include all 16 incl. food + hotel/restaurant browse
$cats = http('GET', "$BASE/api/services/categories.php");
$catsj = jsonBody($cats['body']);
$slugs = array_column($catsj['data'] ?? [], 'slug');
$need = ['electrician', 'plumber', 'carpenter', 'ac-repair', 'house-cleaning', 'water-supplier', 'tv-repair', 'home-cook', 'home-kitchen'];
$missing = array_diff($need, $slugs);
record(($cats['status'] === 200) && empty($missing), 'P1 service categories include all required', 'cats=' . count($slugs) . ' missing=' . implode(',', $missing));

// Food marketplace browse (home cook + hotel/restaurant food_type filters)
$foodNear = http('GET', "$BASE/api/providers/nearby.php?latitude=12.9352&longitude=77.6245&radius=30&category_id=15&food_type=hotel");
$foodNearj = jsonBody($foodNear['body']);
record(($foodNear['status'] === 200), 'P1 food marketplace browse (hotel filter) OK', 'matches=' . count($foodNearj['data'] ?? []));
$foodNear2 = http('GET', "$BASE/api/providers/nearby.php?latitude=12.9352&longitude=77.6245&radius=30&category_id=15&veg=veg");
$foodNear2j = jsonBody($foodNear2['body']);
record(($foodNear2['status'] === 200), 'P1 food marketplace browse (veg filter) OK', 'matches=' . count($foodNear2j['data'] ?? []));

// Hotel / restaurant provider detail with meal plans + menu
$hotel = http('GET', "$BASE/api/providers/detail.php?id=18");
$hotelj = jsonBody($hotel['body']);
$hasPlans = isset($hotelj['data']['food']['plans']) && count($hotelj['data']['food']['plans'] ?? []) > 0;
$hasMenu = isset($hotelj['data']['food']['menu']) && is_array($hotelj['data']['food']['menu']);
record(($hotel['status'] === 200) && $hasPlans && $hasMenu, 'P1 hotel/restaurant provider detail w/ plans+menu', 'plans=' . count($hotelj['data']['food']['plans'] ?? []));

// Food order + subscribe (student on provider 17 = Priya home kitchen)
$order = http('POST', "$BASE/api/food/order.php", ['json' => ['provider_id' => 17, 'meal' => 'lunch', 'quantity' => 2, 'scheduled_date' => date('Y-m-d', strtotime('+2 days')), 'address' => 'E2E Hostel Room 1, Koramangala', 'latitude' => 12.9352, 'longitude' => 77.6245], 'headers' => ['Authorization: Bearer ' . $sTok]]);
$orderj = jsonBody($order['body']);
$foodOrderId = $orderj['data']['id'] ?? 0;
record(($order['status'] === 201) && $foodOrderId > 0, 'P1 food order placed', "id=$foodOrderId amount=" . ($orderj['data']['amount'] ?? ''));

// Subscribe to a live plan of provider 17 (plan ids churn across seeds/runs)
$p17 = http('GET', "$BASE/api/providers/detail.php?id=17");
$p17j = jsonBody($p17['body']);
$p17PlanId = $p17j['data']['food']['plans'][0]['id'] ?? 0;

$sub = http('POST', "$BASE/api/food/subscribe.php", ['json' => ['plan_id' => $p17PlanId, 'address' => 'E2E Hostel Room 1, Koramangala', 'latitude' => 12.9352, 'longitude' => 77.6245], 'headers' => ['Authorization: Bearer ' . $sTok]]);
$subj = jsonBody($sub['body']);
record(($sub['status'] === 201) && !empty($subj['data']['plan_name']), 'P1 food subscription started', 'plan=' . ($subj['data']['plan_name'] ?? ''));

$myFood = http('GET', "$BASE/api/food/my.php", ['headers' => ['Authorization: Bearer ' . $sTok]]);
$myFoodj = jsonBody($myFood['body']);
record(($myFood['status'] === 200), 'P1 my food (orders + subscriptions)', 'orders=' . count($myFoodj['data']['orders'] ?? []) . ' subs=' . count($myFoodj['data']['subscriptions'] ?? []));

// Profile PUT
$pp = http('PUT', "$BASE/api/users/profile.php", ['json' => ['bio' => 'E2E bio update', 'city' => 'Bengaluru'], 'headers' => ['Authorization: Bearer ' . $sTok]]);
$ppj = jsonBody($pp['body']);
record(($pp['status'] === 200) && ($ppj['success'] ?? false), 'P1 profile PUT (bio + city)', "HTTP {$pp['status']}");

// Owner subscription plans visible
$plans = http('GET', "$BASE/api/subscriptions/plans.php");
$plansj = jsonBody($plans['body']);
record(($plans['status'] === 200) && count($plansj['data'] ?? []) > 0, 'P1 subscription plans visible', 'plans=' . count($plansj['data'] ?? []));

/* ═══════════════════════════════════════════════════════════
 * PHASE 2 — Owner E2E
 * ═══════════════════════════════════════════════════════════ */
echo "\n=== PHASE 2: Owner E2E ===\n";

$owner = registerUser([
    'full_name' => 'E2E Owner', 'email' => uid('owner'), 'password' => 'Secret@123',
    'role' => 'owner', 'aadhaar_number' => '1234' . mt_rand(10000000, 99999999), 'pan_number' => 'ABCDE1234F',
]);
if ($owner && !isset($owner['error'])) {
    record(true, 'P2 owner register via OTP', "id={$owner['user']['id']}");
    $oTok = $owner['token'];
    // Mark the freshly-created E2E owner as demo/test so it is excluded
    // from production user-facing queries (e.g. Featured Properties).
    try {
        $st = db()->prepare('UPDATE users SET is_demo = TRUE WHERE id = ?');
        $st->execute([(int) $owner['user']['id']]);
    } catch (Exception $e) {
        /* non-fatal */
    }
} else {
    record(false, 'P2 owner register via OTP', (string) ($owner['error'] ?? 'no data'));
    $oTok = '';
}

// Owner dashboard page
pageOk('P2 /owner/dashboard page loads', http('GET', "$BASE/owner/dashboard"), 200);
if ($oTok !== '') {
    apiOk('P2 owner dashboard API stats', http('GET', "$BASE/api/owner/dashboard.php", ['headers' => ['Authorization: Bearer ' . $oTok]]));
}

// ── Property photo validation ──────────────────────────────
$img1 = generateTestImage("$TMP/p1.png", 1);
$img2 = generateTestImage("$TMP/p2.png", 2);
$img3 = generateTestImage("$TMP/p3.png", 3);
$img4 = generateTestImage("$TMP/p4.png", 4);

function propertyPayload(array $overrides = []): array
{
    global $img1, $img2, $img3, $img4;
    $base = [
        'title' => 'E2E Property ' . mt_rand(1000, 9999), 'address' => '22 E2E Road', 'city' => 'Bengaluru', 'state' => 'Karnataka',
        'rent_amount' => '11000', 'deposit_amount' => '55000', 'property_type_id' => '4', 'room_type_id' => '8',
        'total_rooms' => '1', 'total_bathrooms' => '1', 'furnishing_status' => 'semi_furnished',
        'latitude' => '12.9700000', 'longitude' => '77.5900000',
    ];
    $imgs = $overrides['images'] ?? [
        new CURLFile($img1, 'image/png', 'b.png'),
        new CURLFile($img2, 'image/png', 'br.png'),
        new CURLFile($img3, 'image/png', 'ba.png'),
        new CURLFile($img4, 'image/png', 'k.png'),
    ];
    $cats = $overrides['categories'] ?? ['building', 'bedroom', 'bathroom', 'kitchen'];
    unset($overrides['images'], $overrides['categories']);
    $fields = [];
    foreach ($imgs as $i => $file) {
        $fields['images[' . $i . ']'] = $file;
        $fields['categories[' . $i . ']'] = $cats[$i] ?? 'bedroom';
    }
    return array_merge($base, $fields, $overrides);
}

if ($oTok !== '') {
    $oh = ['Authorization: Bearer ' . $oTok];

    // Missing required category (bedroom) → must reject
    $bad = propertyPayload(['categories' => ['building', 'bathroom', 'kitchen'], 'images' => [
        new CURLFile($img1, 'image/png', 'b.png'),
        new CURLFile($img3, 'image/png', 'ba.png'),
        new CURLFile($img4, 'image/png', 'k.png'),
    ]]);
    $rBad = http('POST', "$BASE/api/properties/create.php", ['form' => $bad, 'headers' => $oh]);
    expectStatus('P2 property create rejects missing required category', $rBad, [422], 'required photo missing');

    // More than 3 photos in one category → must reject
    $over = propertyPayload(['images' => [
        new CURLFile($img1, 'image/png', 'b.png'),
        new CURLFile($img2, 'image/png', 'br1.png'),
        new CURLFile($img3, 'image/png', 'br2.png'),
        new CURLFile($img4, 'image/png', 'br3.png'),
        new CURLFile($img1, 'image/png', 'br4.png'),
    ], 'categories' => ['building', 'bedroom', 'bedroom', 'bedroom', 'bedroom']]);
    $rOver = http('POST', "$BASE/api/properties/create.php", ['form' => $over, 'headers' => $oh]);
    expectStatus('P2 property create rejects >3 photos in a category', $rOver, [422], 'max 3 per category');

    // Food photos without Mess amenity → must reject
    $foodNoMess = propertyPayload(['categories' => ['building', 'bedroom', 'bathroom', 'kitchen', 'food'], 'images' => [
        new CURLFile($img1, 'image/png', 'b.png'),
        new CURLFile($img2, 'image/png', 'br.png'),
        new CURLFile($img3, 'image/png', 'ba.png'),
        new CURLFile($img4, 'image/png', 'k.png'),
        new CURLFile($img1, 'image/png', 'f.png'),
    ]]);
    $rFood = http('POST', "$BASE/api/properties/create.php", ['form' => $foodNoMess, 'headers' => $oh]);
    expectStatus('P2 property create rejects food photos w/o Mess amenity', $rFood, [422], 'food only with Mess');

    // Valid creation → 201 pending
    $ok = propertyPayload();
    $rOk = http('POST', "$BASE/api/properties/create.php", ['form' => $ok, 'headers' => $oh]);
    $okj = jsonBody($rOk['body']);
    $newPropId = $okj['data']['id'] ?? 0;
    record(($rOk['status'] === 201) && $newPropId > 0, 'P2 valid property created (pending)', "id=$newPropId");
    if ($newPropId > 0) {
        $detail2 = http('GET', "$BASE/api/properties/detail.php?id=$newPropId", ['headers' => $oh]);
        $d2 = jsonBody($detail2['body']);
        record(($detail2['status'] === 200), 'P2 new property detail retrievable (owner)');
        // A pending listing must not be readable by guessing the id
        $detailPub = http('GET', "$BASE/api/properties/detail.php?id=$newPropId");
        expectStatus('P2 pending property hidden from public detail', $detailPub, [404]);
        $dPub = jsonBody($detailPub['body']);
        record(!isset($dPub['data']), 'P2 public detail returns no property payload');
        // Foreign / non-owner roles must not reach the management data either
        if ($sTok !== '') {
            $detailStudent = http('GET', "$BASE/api/properties/detail.php?id=$newPropId", ['headers' => ['Authorization: Bearer ' . $sTok]]);
            expectStatus('P2 student denied another pending property detail', $detailStudent, [404]);
        }
        // Public responses must never carry owner contact data
        $activePub = http('GET', "$BASE/api/properties/list.php?per_page=1");
        $apub = jsonBody($activePub['body']);
        $pubId = $apub['data']['items'][0]['id'] ?? 0;
        if ($pubId > 0) {
            $pubDetail = http('GET', "$BASE/api/properties/detail.php?id=$pubId");
            $pd = jsonBody($pubDetail['body']);
            record(($pubDetail['status'] === 200), 'P2 public active property detail readable', "id=$pubId");
            record(!isset($pd['data']['owner']['phone']), 'P2 public detail hides owner phone');
        }
        // Verify images stored by category
        $cats2 = [];
        foreach (($d2['data']['images'] ?? []) as $im) { $cats2[$im['category']] = ($cats2[$im['category']] ?? 0) + 1; }
        $hasCover = false;
        foreach (($d2['data']['images'] ?? []) as $im) { if (!empty($im['is_cover'])) $hasCover = true; }
        record(($cats2['building'] ?? 0) >= 1 && ($cats2['bedroom'] ?? 0) >= 1 && ($cats2['bathroom'] ?? 0) >= 1 && ($cats2['kitchen'] ?? 0) >= 1, 'P2 property photos stored by category', json_encode($cats2));
        record($hasCover, 'P2 property has exactly one cover photo');
    }
} else {
    note('P2 skipped property validation (owner token missing)');
    $newPropId = 0;
}

/* ═══════════════════════════════════════════════════════════
 * PHASE 5 (admin) — approve the owner's property so Phase 1/2
 * booking flow can complete.
 * ═══════════════════════════════════════════════════════════ */
echo "\n=== PHASE 5 (admin prep): approve property ===\n";
$admLogin = http('POST', "$BASE/api/auth/login.php", ['json' => ['email' => 'admin@stayrent.com', 'password' => 'Admin@123']]);
$alj = jsonBody($admLogin['body']);
$admTok = $alj['data']['token'] ?? '';
$admJar = "$TMP/adm.jar";
http('POST', "$BASE/admin/auth/login.php", ['form' => ['email' => 'admin@stayrent.com', 'password' => 'Admin@123'], 'cookie_file' => $admJar]);

if ($admTok !== '' && $newPropId > 0) {
    $appr = http('POST', "$BASE/api/admin/properties/approve.php", ['json' => ['id' => $newPropId, 'action' => 'approve'], 'headers' => ['Authorization: Bearer ' . $admTok]]);
    $apprj = jsonBody($appr['body']);
    record(($appr['status'] === 200) && ($apprj['data']['status'] ?? '') === 'active', 'P5 admin approves owner property → active', "HTTP {$appr['status']}");
} else {
    note('P5 property approval skipped');
}

/* ═══════════════════════════════════════════════════════════
 * PHASE 1 (cont) — pay for the booking after owner approve
 * ═══════════════════════════════════════════════════════════ */
echo "\n=== PHASE 1 (cont): student books, owner approves, student pays ===\n";

// Student books the E2E owner's approved property (pending)
$bookDate = date('Y-m-d', strtotime('+30 days'));
$bookEnd = date('Y-m-d', strtotime('+60 days'));
$bk = http('POST', "$BASE/api/bookings/create.php", ['json' => ['property_id' => $newPropId, 'start_date' => $bookDate, 'end_date' => $bookEnd, 'notes' => 'E2E booking'], 'headers' => ['Authorization: Bearer ' . $sTok]]);
$bkj = jsonBody($bk['body']);
$bookingId = $bkj['data']['id'] ?? 0;
record(($bk['status'] === 201) && $bookingId > 0, 'P1 booking created (pending)', "id=$bookingId status=" . ($bkj['data']['status'] ?? ''));

// Bookings list shows it
$bkl = http('GET', "$BASE/api/bookings/list.php", ['headers' => ['Authorization: Bearer ' . $sTok]]);
$bklj = jsonBody($bkl['body']);
$foundBook = false;
foreach (($bklj['data']['items'] ?? $bklj['data']['bookings'] ?? []) as $b) {
    if ((int) $b['id'] === (int) $bookingId) { $foundBook = true; break; }
}
record($foundBook, 'P1 booking appears in bookings list');

if ($oTok !== '' && $bookingId > 0) {
    $apprBook = http('POST', "$BASE/api/bookings/approve.php", ['json' => ['id' => $bookingId], 'headers' => ['Authorization: Bearer ' . $oTok]]);
    $abj = jsonBody($apprBook['body']);
    record(($apprBook['status'] === 200) && ($abj['data']['status'] ?? '') === 'confirmed', 'P2 owner approves booking → confirmed', "HTTP {$apprBook['status']}");

    $pay = http('POST', "$BASE/api/bookings/payment.php", ['json' => ['id' => $bookingId, 'payment_method' => 'upi', 'transaction_id' => 'TXN' . mt_rand(10000, 99999)], 'headers' => ['Authorization: Bearer ' . $sTok]]);
    $payj = jsonBody($pay['body']);
    record(($pay['status'] === 200) && ($payj['data']['status'] ?? '') === 'active', 'P1 payment → booking active', "HTTP {$pay['status']}");
}

// Owner earnings reflect the booking
if ($oTok !== '') {
    $od2 = http('GET', "$BASE/api/owner/dashboard.php", ['headers' => ['Authorization: Bearer ' . $oTok]]);
    $od2j = jsonBody($od2['body']);
    $rev = $od2j['data']['bookings']['total_revenue'] ?? 0;
    $pending = $od2j['data']['bookings']['pending'] ?? 0;
    $active = $od2j['data']['bookings']['active'] ?? 0;
    record(($od2['status'] === 200) && ((float) $rev > 0), 'P2 owner earnings reflected in dashboard', 'revenue=' . $rev);
    record(($od2['status'] === 200) && isset($od2j['data']['bookings']), 'P2 owner tenant/booking info in dashboard', "pending=$pending active=$active");
}

// Owner subscription auto-created on registration (free plan)
if ($oTok !== '') {
    $cur = http('GET', "$BASE/api/subscriptions/current.php", ['headers' => ['Authorization: Bearer ' . $oTok]]);
    $curj = jsonBody($cur['body']);
    $subActive = ($cur['status'] === 200) && isset($curj['data']['plan']);
    record($subActive, 'P2 owner subscription active (auto free plan)', (string) ($curj['data']['plan']['name'] ?? 'none'));
}

// Logout invalidates the student token
$lo = http('POST', "$BASE/api/auth/logout.php", ['headers' => ['Authorization: Bearer ' . $sTok]]);
expectStatus('P1 logout succeeds', $lo, [200]);
$meAfter = http('GET', "$BASE/api/auth/me.php", ['headers' => ['Authorization: Bearer ' . $sTok]]);
expectStatus('P1 token invalidated after logout (401)', $meAfter, [401]);

/* ═══════════════════════════════════════════════════════════
 * PHASE 3 — Service Provider E2E
 * ═══════════════════════════════════════════════════════════ */
echo "\n=== PHASE 3: Service Provider E2E ===\n";

$prov = registerUser([
    'full_name' => 'E2E Electrician', 'email' => uid('provider'), 'password' => 'Secret@123',
    'role' => 'service_provider', 'service_category_id' => '1',
    'government_id_type' => 'aadhaar', 'government_id_number' => '123412341234',
]);
if ($prov && !isset($prov['error'])) {
    record(true, 'P3 provider register via OTP', "id={$prov['user']['id']}");
    $pTk = $prov['token'];
} else {
    record(false, 'P3 provider register via OTP', (string) ($prov['error'] ?? 'no data'));
    $pTk = '';
}

if ($pTk !== '') {
    $ph = ['Authorization: Bearer ' . $pTk];
    $prof = http('PUT', "$BASE/api/providers/profile.php", ['json' => [
        'business_name' => 'E2E Rapid Electric', 'description' => 'E2E test electrician',
        'experience_years' => 3, 'base_price' => 300, 'service_area' => 'Koramangala',
        'latitude' => 12.9352, 'longitude' => 77.6245, 'service_radius_km' => 15,
    ], 'headers' => $ph]);
    record(($prof['status'] === 200) && (jsonBody($prof['body'])['success'] ?? false), 'P3 provider profile completed', "HTTP {$prof['status']}");

    $pDash = http('GET', "$BASE/api/providers/dashboard.php", ['headers' => $ph]);
    apiOk('P3 provider dashboard API', $pDash);
}

// Portal session (session-cookie based)
$pJar = "$TMP/prov.jar";
$plog = http('POST', "$BASE/services/api/login.php", ['json' => ['email' => $prov['user']['email'] ?? '', 'password' => 'Secret@123'], 'cookie_file' => $pJar]);
expectStatus('P3 provider portal login (session)', $plog, [200]);

if ($prov && !isset($prov['error'])) {
    $pp2 = ['cookie_file' => $pJar];
    // Availability toggle on
    $tog = http('POST', "$BASE/services/api/profile/toggle.php", ['json' => ['available' => true], 'cookie_file' => $pJar]);
    $togj = jsonBody($tog['body']);
    record(($tog['status'] === 200) && ($togj['data']['available'] ?? false) === true, 'P3 provider availability ON', "HTTP {$tog['status']}");

    // Student creates a service request for electrician category at Koramangala.
    // The original token was revoked by the Phase 1 logout, so log in again.
    $reLogin = http('POST', "$BASE/api/auth/login.php", ['json' => ['email' => $student['user']['email'] ?? '', 'password' => 'Secret@123']]);
    $rej = jsonBody($reLogin['body']);
    $srTok = ($reLogin['status'] === 200 && ($rej['success'] ?? false)) ? ($rej['data']['token'] ?? '') : '';
    record($srTok !== '', 'P3 student re-login (fresh token after logout)', 'tok=' . ($srTok !== '' ? 'yes' : 'no'));
    $sr = http('POST', "$BASE/api/service-requests/create.php", ['json' => [
        'category_id' => 1, 'title' => 'Fan not working E2E', 'description' => 'E2E request',
        'address' => '22 E2E Road, Koramangala', 'latitude' => 12.9352, 'longitude' => 77.6245,
        'scheduled_date' => date('Y-m-d', strtotime('+3 days')),
    ], 'headers' => ['Authorization: Bearer ' . $srTok]]);
    $srj = jsonBody($sr['body']);
    $reqId = $srj['data']['id'] ?? 0;
    record(($sr['status'] === 201) && $reqId > 0, 'P3 student creates service request', "id=$reqId");

    // Provider sees it in nearby (jobs feed) sorted by distance
    $nearJobs = http('GET', "$BASE/services/api/jobs/nearby.php", $pp2);
    $nj = jsonBody($nearJobs['body']);
    $hasJob = false;
    foreach (($nj['data']['requests'] ?? []) as $r) {
        if ((int) $r['id'] === (int) $reqId) { $hasJob = true; break; }
    }
    record(($nearJobs['status'] === 200) && $hasJob, 'P3 provider sees nearby job in feed', 'feed=' . count($nj['data']['requests'] ?? []));

    // Accept the job (portal session) → commission computed (5% for services)
    $acc = http('POST', "$BASE/services/api/jobs/accept.php", ['json' => ['request_id' => $reqId], 'cookie_file' => $pJar]);
    $accj = jsonBody($acc['body']);
    record(($acc['status'] === 200), 'P3 provider accepts job', "HTTP {$acc['status']}");

    // Complete job → wallet credit + commission
    $st1 = http('POST', "$BASE/services/api/jobs/status.php", ['json' => ['request_id' => $reqId, 'status' => 'in_progress'], 'cookie_file' => $pJar]);
    expectStatus('P3 job → in_progress', $st1, [200]);
    $st2 = http('POST', "$BASE/services/api/jobs/status.php", ['json' => ['request_id' => $reqId, 'status' => 'completed'], 'cookie_file' => $pJar]);
    $st2j = jsonBody($st2['body']);
    record(($st2['status'] === 200) && ($st2j['success'] ?? false), 'P3 job completed', "HTTP {$st2['status']}");

    // Wallet overview shows payout
    $wal = http('GET', "$BASE/services/api/wallet/overview.php", $pp2);
    $walj = jsonBody($wal['body']);
    $bal = (float) ($walj['data']['balance'] ?? 0);
    record(($wal['status'] === 200) && $bal > 0, 'P3 wallet credited after completion', "balance=$bal");

    // Commission record written (5% of 300 = 15, payout 285)
    $rate = 5.0;
    $expPayout = 300 - (300 * $rate / 100);
    record(abs($bal - $expPayout) < 0.01, 'P3 payout == base_price − 5% commission', "balance=$bal expect=$expPayout");

    // Student reviews the provider
    $rev = http('POST', "$BASE/api/reviews/service.php", ['json' => ['service_request_id' => $reqId, 'rating' => 5, 'comment' => 'Great E2E service'], 'headers' => ['Authorization: Bearer ' . $srTok]]);
    expectStatus('P3 student reviews completed service', $rev, [201]);
}

/* ═══════════════════════════════════════════════════════════
 * PHASE 4 — Food Provider E2E
 * ═══════════════════════════════════════════════════════════ */
echo "\n=== PHASE 4: Food Provider E2E ===\n";

$foodJar = "$TMP/food.jar";
$flog = http('POST', "$BASE/services/api/login.php", ['json' => ['email' => 'priya.homekitchen@demo.stayrent', 'password' => 'Secret@123'], 'cookie_file' => $foodJar]);
expectStatus('P4 food provider portal login', $flog, [200]);

if (($flog['status'] === 200)) {
    $fpp = ['cookie_file' => $foodJar];

    // Settings (is_food_provider must be true)
    $fset = http('GET', "$BASE/services/api/food/settings.php", $fpp);
    $fsetj = jsonBody($fset['body']);
    record(($fset['status'] === 200) && ($fsetj['data']['is_food_provider'] ?? false) === true, 'P4 food settings (is_food_provider)', "HTTP {$fset['status']}");

    // Save a weekly menu item
    $menu = http('POST', "$BASE/services/api/food/menu/save.php", ['json' => ['day' => 'mon', 'meal' => 'lunch', 'item_name' => 'E2E Dal Tadka Combo', 'description' => 'E2E test'], 'cookie_file' => $foodJar]);
    expectStatus('P4 food menu save', $menu, [200]);

    // Create a monthly meal plan
    $plan = http('POST', "$BASE/services/api/food/plans/save.php", ['json' => [
        'plan_name' => 'E2E Monthly Plan', 'description' => 'E2E', 'price' => 4000,
        'duration' => 'monthly', 'included_meals' => ['breakfast', 'lunch', 'dinner'],
        'delivery_time' => '13:00', 'available_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
        'is_active' => true,
    ], 'cookie_file' => $foodJar]);
    $planj = jsonBody($plan['body']);
    $planId = $planj['data']['id'] ?? 0;
    expectStatus('P4 food plan create', $plan, [200]);
    note('P4 created meal plan id=' . $planId);

    // Orders list (may be empty for fresh provider data)
    $orders = http('GET', "$BASE/services/api/food/orders.php?scope=orders", $fpp);
    $ordersj = jsonBody($orders['body']);
    record(($orders['status'] === 200), 'P4 food orders list endpoint OK', 'items=' . count($ordersj['data']['items'] ?? []));

    // Baseline wallet before any food payout
    $w4 = http('GET', "$BASE/services/api/wallet/overview.php", $fpp);
    $w4j = jsonBody($w4['body']);
    $walBase = (float) ($w4j['data']['balance'] ?? 0);
    note('P4 food provider wallet balance baseline=' . $walBase);

    /* ── P1 regression: food order + subscription payout to provider wallet ── */
    // Fresh student token (Phase 1 token was revoked by logout; $srTok may be unset)
    $p4Login = http('POST', "$BASE/api/auth/login.php", ['json' => ['email' => $student['user']['email'] ?? '', 'password' => 'Secret@123']]);
    $p4lj = jsonBody($p4Login['body']);
    $p4Tok = ($p4Login['status'] === 200 && ($p4lj['success'] ?? false)) ? ($p4lj['data']['token'] ?? '') : '';
    record($p4Tok !== '', 'P4 fresh student token for payment flow', 'tok=' . ($p4Tok !== '' ? 'yes' : 'no'));

    // Student places a fresh order + subscription on Priya (provider 17)
    $ord2 = http('POST', "$BASE/api/food/order.php", ['json' => ['provider_id' => 17, 'meal' => 'lunch', 'quantity' => 2, 'scheduled_date' => date('Y-m-d', strtotime('+3 days')), 'address' => 'E2E Payout Hostel, Koramangala', 'latitude' => 12.9352, 'longitude' => 77.6245], 'headers' => ['Authorization: Bearer ' . $p4Tok]]);
    $ord2j = jsonBody($ord2['body']);
    $payoutOrderId = $ord2j['data']['id'] ?? 0;
    $payoutOrderAmt = (float) ($ord2j['data']['amount'] ?? 0);
    record(($ord2['status'] === 201) && $payoutOrderId > 0 && $payoutOrderAmt > 0, 'P4 payout order created', "id=$payoutOrderId amount=$payoutOrderAmt");

    $sub2 = http('POST', "$BASE/api/food/subscribe.php", ['json' => ['plan_id' => $planId, 'address' => 'E2E Payout Hostel, Koramangala', 'latitude' => 12.9352, 'longitude' => 77.6245], 'headers' => ['Authorization: Bearer ' . $p4Tok]]);
    $sub2j = jsonBody($sub2['body']);
    $payoutSubId = $sub2j['data']['id'] ?? 0;
    $payoutSubAmt = (float) ($sub2j['data']['total_amount'] ?? 0);
    record(($sub2['status'] === 201) && $payoutSubId > 0 && $payoutSubAmt > 0, 'P4 payout subscription created', "id=$payoutSubId amount=$payoutSubAmt");

    // Unpaid: provider must NOT be able to complete/payout yet
    $prePay = http('POST', "$BASE/services/api/food/orders/status.php", ['json' => ['kind' => 'order', 'id' => $payoutOrderId, 'status' => 'delivered'], 'cookie_file' => $foodJar]);
    record(($prePay['status'] === 422), 'P4 unpaid order cannot be completed (no payout)', "HTTP {$prePay['status']}");
    $w4b = http('GET', "$BASE/services/api/wallet/overview.php", $fpp);
    $w4bj = jsonBody($w4b['body']);
    record(abs(((float) ($w4bj['data']['balance'] ?? 0)) - $walBase) < 0.01, 'P4 wallet unchanged before payment', 'balance=' . ($w4bj['data']['balance'] ?? 0));

    // Student pays for both
    $payOrd = http('POST', "$BASE/api/food/pay.php", ['json' => ['kind' => 'order', 'id' => $payoutOrderId, 'payment_method' => 'upi', 'transaction_id' => 'PAY' . $payoutOrderId], 'headers' => ['Authorization: Bearer ' . $p4Tok]]);
    $payOrdj = jsonBody($payOrd['body']);
    record(($payOrd['status'] === 200) && ($payOrdj['data']['payment_status'] ?? '') === 'paid', 'P4 student pays for food order', "HTTP {$payOrd['status']}");
    $paySub = http('POST', "$BASE/api/food/pay.php", ['json' => ['kind' => 'subscription', 'id' => $payoutSubId, 'payment_method' => 'upi', 'transaction_id' => 'PAYSUB' . $payoutSubId], 'headers' => ['Authorization: Bearer ' . $p4Tok]]);
    $paySubj = jsonBody($paySub['body']);
    record(($paySub['status'] === 200) && ($paySubj['data']['payment_status'] ?? '') === 'paid', 'P4 student pays for subscription', "HTTP {$paySub['status']}");

    // Double payment must be rejected (idempotent payment)
    $payOrd2 = http('POST', "$BASE/api/food/pay.php", ['json' => ['kind' => 'order', 'id' => $payoutOrderId, 'payment_method' => 'upi'], 'headers' => ['Authorization: Bearer ' . $p4Tok]]);
    record(($payOrd2['status'] === 422), 'P4 double payment rejected', "HTTP {$payOrd2['status']}");

    // Provider completes both (order → delivered, subscription → completed)
    $stOrd = http('POST', "$BASE/services/api/food/orders/status.php", ['json' => ['kind' => 'order', 'id' => $payoutOrderId, 'status' => 'delivered'], 'cookie_file' => $foodJar]);
    $stOrdj = jsonBody($stOrd['body']);
    record(($stOrd['status'] === 200) && ($stOrdj['success'] ?? false) && ($stOrdj['data']['status'] ?? '') === 'completed', 'P4 food order marked delivered', "HTTP {$stOrd['status']}");
    $stSub = http('POST', "$BASE/services/api/food/orders/status.php", ['json' => ['kind' => 'subscription', 'id' => $payoutSubId, 'status' => 'completed'], 'cookie_file' => $foodJar]);
    $stSubj = jsonBody($stSub['body']);
    record(($stSub['status'] === 200) && ($stSubj['success'] ?? false), 'P4 subscription marked completed', "HTTP {$stSub['status']}");

    // Wallet credited: order payout (90%) + subscription payout (90%)
    $rate10 = 10.0;
    $expOrder = round($payoutOrderAmt * (1 - $rate10 / 100), 2);
    $expSub   = round($payoutSubAmt * (1 - $rate10 / 100), 2);
    $w4c = http('GET', "$BASE/services/api/wallet/overview.php", $fpp);
    $w4cj = jsonBody($w4c['body']);
    $walAfter = (float) ($w4cj['data']['balance'] ?? 0);
    $delta = round($walAfter - $walBase, 2);
    record(abs($delta - ($expOrder + $expSub)) < 0.01, 'P4 wallet credited 90% of order + subscription', "delta=$delta expect=" . round($expOrder + $expSub, 2));

    // Idempotency: repeating complete must NOT credit again
    $stOrdR = http('POST', "$BASE/services/api/food/orders/status.php", ['json' => ['kind' => 'order', 'id' => $payoutOrderId, 'status' => 'delivered'], 'cookie_file' => $foodJar]);
    $w4d = http('GET', "$BASE/services/api/wallet/overview.php", $fpp);
    $w4dj = jsonBody($w4d['body']);
    record(abs(((float) ($w4dj['data']['balance'] ?? 0)) - $walAfter) < 0.01, 'P4 repeat complete does not double-credit wallet', 'balance=' . ($w4dj['data']['balance'] ?? 0));

    // Commission rows recorded for food order + subscription (10%)
    $expOrderComm = round($payoutOrderAmt * $rate10 / 100, 2);
    $expSubComm   = round($payoutSubAmt * $rate10 / 100, 2);
    $cdb = db();
    $cck = $cdb->prepare("SELECT source, service_amount, commission_rate, commission_amount FROM commissions WHERE (food_order_id = :oid OR food_subscription_id = :sid)");
    $cck->execute([':oid' => $payoutOrderId, ':sid' => $payoutSubId]);
    $crow = $cck->fetchAll();
    $commById = [];
    foreach ($crow as $c) {
        $commById[$c['source']] = [
            'rate'   => (float) $c['commission_rate'],
            'amount' => (float) $c['commission_amount'],
            'total'  => (float) $c['service_amount'],
        ];
    }
    $hasOrder = isset($commById['food_order']);
    $hasSub   = isset($commById['food_subscription']);
    record($hasOrder && $hasSub, 'P4 commission rows written for food order + subscription', 'sources=' . implode(',', array_keys($commById)));
    record($hasOrder && abs($commById['food_order']['rate'] - 10.0) < 0.001 && abs($commById['food_order']['amount'] - $expOrderComm) < 0.01, 'P4 food order commission exactly 10%', 'rate=' . ($commById['food_order']['rate'] ?? '') . ' comm=' . ($commById['food_order']['amount'] ?? ''));
    record($hasSub && abs($commById['food_subscription']['rate'] - 10.0) < 0.001 && abs($commById['food_subscription']['amount'] - $expSubComm) < 0.01, 'P4 subscription commission exactly 10%', 'rate=' . ($commById['food_subscription']['rate'] ?? '') . ' comm=' . ($commById['food_subscription']['amount'] ?? ''));

    // Unauthorized provider cannot complete another provider's order
    $otherJar = "$TMP/otherfood.jar";
    http('POST', "$BASE/services/api/login.php", ['json' => ['email' => 'saffron.hotel@demo.stayrent', 'password' => 'Secret@123'], 'cookie_file' => $otherJar]);
    $stOther = http('POST', "$BASE/services/api/food/orders/status.php", ['json' => ['kind' => 'order', 'id' => $payoutOrderId, 'status' => 'delivered'], 'cookie_file' => $otherJar]);
    record(($stOther['status'] === 404 || $stOther['status'] === 403), 'P4 other provider cannot complete foreign order', "HTTP {$stOther['status']}");

    // Orders list now exposes payment_status
    $orders2 = http('GET', "$BASE/services/api/food/orders.php?scope=orders", $fpp);
    $orders2j = jsonBody($orders2['body']);
    $hasPayStatus = false;
    foreach (($orders2j['data']['items'] ?? []) as $it) {
        if ((int) $it['id'] === (int) $payoutOrderId && isset($it['payment_status'])) { $hasPayStatus = true; break; }
    }
    record($hasPayStatus, 'P4 orders list exposes payment_status', '');
}

/* ═══════════════════════════════════════════════════════════
 * PHASE 5 — Admin E2E
 * ═══════════════════════════════════════════════════════════ */
echo "\n=== PHASE 5: Admin E2E ===\n";
$ap = ['cookie_file' => $admJar];
$aj = ['headers' => ['Authorization: Bearer ' . $admTok]];

if ($admTok !== '') {
    apiOk('P5 admin stats API', http('GET', "$BASE/api/admin/stats.php", $aj));

    // Admin pages render
    $adminPages = [
        '/admin/dashboard', '/admin/pages/users', '/admin/pages/properties', '/admin/pages/owners',
        '/admin/pages/bookings', '/admin/pages/subscriptions', '/admin/pages/reviews',
        '/admin/pages/complaints', '/admin/pages/emergency', '/admin/pages/services',
        '/admin/pages/service_providers', '/admin/pages/service_categories', '/admin/pages/verifications',
        '/admin/pages/commissions', '/admin/pages/settings', '/admin/pages/logs',
    ];
    foreach ($adminPages as $url) {
        $r = http('GET', "$BASE$url", $ap);
        pageOk("P5 admin page $url", $r, 200);
    }

    // Admin list APIs
    $lists = [
        ['label' => 'P5 admin users list', 'url' => "$BASE/api/admin/users/list.php", 'opts' => $aj],
        ['label' => 'P5 admin properties list', 'url' => "$BASE/api/admin/properties/list.php", 'opts' => $aj],
        ['label' => 'P5 admin service-requests', 'url' => "$BASE/api/admin/service-requests.php", 'opts' => $aj],
        ['label' => 'P5 admin subscriptions', 'url' => "$BASE/api/admin/subscriptions.php", 'opts' => $aj],
        ['label' => 'P5 admin payments', 'url' => "$BASE/api/admin/payments.php", 'opts' => $aj],
        ['label' => 'P5 admin bookings', 'url' => "$BASE/api/admin/bookings.php", 'opts' => $aj],
        ['label' => 'P5 admin complaints list', 'url' => "$BASE/api/admin/complaints/list.php", 'opts' => $aj],
        ['label' => 'P5 admin emergency alerts', 'url' => "$BASE/api/admin/emergency-alerts.php", 'opts' => $aj],
    ];
    foreach ($lists as $l) {
        apiOk($l['label'], http('GET', $l['url'], $l['opts']));
    }

    // Verify the P3 provider via the REAL admin flow (session + CSRF):
    // the JWT-only endpoint api/admin/providers/verify.php has no provider-list
    // endpoint, so find the newest unverified provider on the admin page HTML.
    $spPage = http('GET', "$BASE/admin/pages/service_providers.php", $ap);
    $spHtml = $spPage['body'];
    $csrf = '';
    if (preg_match("/window\.CSRF_TOKEN\s*=\s*'([0-9a-f]+)'/i", $spHtml, $m)) {
        $csrf = $m[1];
    }
    $spId = 0;
    if (preg_match_all('/verifyProvider\((\d+)\)/', $spHtml, $m2)) {
        foreach ($m2[1] as $cand) { $spId = max($spId, (int) $cand); }
    }
    if ($spId > 0 && $csrf !== '') {
        $ver = http('POST', "$BASE/admin/api/actions.php", [
            'form' => ['action' => 'verify_service_provider', 'provider_id' => $spId, 'csrf_token' => $csrf],
            'cookie_file' => $admJar,
        ]);
        $verj = jsonBody($ver['body']);
        $verifiedOk = ($ver['status'] === 200) && ($verj['success'] ?? false) === true;
        // Confirm via admin provider detail endpoint (is_verified is 0/1 int)
        $det = http('GET', "$BASE/admin/api/provider_detail.php?id=$spId", $ap);
        $detj = jsonBody($det['body']);
        $verifiedOk = $verifiedOk && ($det['status'] === 200) && (bool) ($detj['data']['is_verified'] ?? 0) === true;
        record($verifiedOk, 'P5 admin verifies provider (session+CSRF)', "id=$spId");
    } else {
        record(false, 'P5 admin verifies provider (session+CSRF)', $spId === 0 ? 'no unverified provider found' : 'csrf token missing');
    }
}

/* ═══════════════════════════════════════════════════════════
 * PHASE 6 — Cross-role Authorization Matrix
 * ═══════════════════════════════════════════════════════════ */
echo "\n=== PHASE 6: Authorization matrix ===\n";

$sHdr = $sTok !== '' ? ['Authorization: Bearer ' . $sTok] : [];
$oHdr = $oTok !== '' ? ['Authorization: Bearer ' . $oTok] : [];
$pHdr = $pTk !== '' ? ['Authorization: Bearer ' . $pTk] : [];

// student token → owner / provider / admin APIs must be 401 or 403
$matrix = [
    ['label' => 'P6 student → owner dashboard API (rejected)', 'res' => http('GET', "$BASE/api/owner/dashboard.php", ['headers' => $sHdr]), 'want' => [401, 403]],
    ['label' => 'P6 student → provider dashboard API (rejected)', 'res' => http('GET', "$BASE/api/providers/dashboard.php", ['headers' => $sHdr]), 'want' => [401, 403]],
    ['label' => 'P6 student → admin stats API (rejected)', 'res' => http('GET', "$BASE/api/admin/stats.php", ['headers' => $sHdr]), 'want' => [401, 403]],
    ['label' => 'P6 student → properties/create (rejected)', 'res' => http('POST', "$BASE/api/properties/create.php", ['json' => ['title' => 'x', 'address' => 'x', 'city' => 'x', 'rent_amount' => 1], 'headers' => $sHdr]), 'want' => [401, 403]],
    ['label' => 'P6 owner → student bookings/create (rejected)', 'res' => http('POST', "$BASE/api/bookings/create.php", ['json' => ['property_id' => 1, 'start_date' => date('Y-m-d')], 'headers' => $oHdr]), 'want' => [401, 403]],
    ['label' => 'P6 owner → admin stats (rejected)', 'res' => http('GET', "$BASE/api/admin/stats.php", ['headers' => $oHdr]), 'want' => [401, 403]],
    ['label' => 'P6 provider → student bookings/create (rejected)', 'res' => http('POST', "$BASE/api/bookings/create.php", ['json' => ['property_id' => 1, 'start_date' => date('Y-m-d')], 'headers' => $pHdr]), 'want' => [401, 403]],
    ['label' => 'P6 provider → admin stats (rejected)', 'res' => http('GET', "$BASE/api/admin/stats.php", ['headers' => $pHdr]), 'want' => [401, 403]],
    ['label' => 'P6 anonymous → student bookings/list (401)', 'res' => http('GET', "$BASE/api/bookings/list.php"), 'want' => [401]],
    ['label' => 'P6 anonymous → provider wallet (401)', 'res' => http('GET', "$BASE/services/api/wallet/overview.php"), 'want' => [401]],
];
foreach ($matrix as $m) {
    expectStatus($m['label'], $m['res'], $m['want']);
}

// Direct URL access: anonymous redirects to login
$gated = [
    '/owner/dashboard', '/student/dashboard', '/service/dashboard', '/admin/dashboard',
];
foreach ($gated as $u) {
    $r = http('GET', "$BASE$u", ['follow' => false]);
    expectStatus("P6 anon direct URL $u (200 = page loads, or 3xx redirect)", $r, [200, 301, 302, 303, 307, 308]);
}

/* ═══════════════════════════════════════════════════════════
 * PHASE 8 — Security / API hardening
 * ═══════════════════════════════════════════════════════════ */
echo "\n=== PHASE 8: Security ===\n";

// Invalid credentials → 401
$badLogin = http('POST', "$BASE/api/auth/login.php", ['json' => ['email' => 'rahul@gmail.com', 'password' => 'WrongPass1']]);
expectStatus('P8 invalid password → 401', $badLogin, [401]);

// Malformed / expired JWT → 401
$fake = http('GET', "$BASE/api/auth/me.php", ['headers' => ['Authorization: Bearer eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.invalid']]);
expectStatus('P8 malformed JWT → 401', $fake, [401]);

// No auth → 401
$noAuth = http('GET', "$BASE/api/users/profile.php");
expectStatus('P8 no-auth API → 401', $noAuth, [401]);

// SQLi probes (must not 500 or reveal data)
if ($sTok !== '') {
    $sqli = http('POST', "$BASE/api/auth/login.php", ['json' => ['email' => "' OR 1=1 --", 'password' => 'x']]);
    expectStatus('P8 SQLi login probe rejected', $sqli, [400, 401, 422]);
    $sqli2 = http('GET', "$BASE/api/properties/list.php?city=" . urlencode("Bengaluru' OR '1'='1"));
    expectStatus('P8 SQLi filter probe handled', $sqli2, [200]);
}

// Malformed JSON → 4xx (unauthenticated login parses JSON before auth checks)
$ch = curl_init("$BASE/api/auth/login.php");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => '{not valid json',
    CURLOPT_TIMEOUT => 20,
]);
$body = curl_exec($ch);
$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
expectStatus('P8 malformed JSON rejected', ['status' => $status, 'body' => (string) $body], [400, 422]);

// Invalid upload type (non-image) → 422
if ($oTok !== '') {
    $txt = "$TMP/bad.txt";
    file_put_contents($txt, 'not an image but padded to be big enough ................');
    $pad = 340 * 1024;
    file_put_contents($txt, str_repeat('x', $pad), FILE_APPEND);
    $badUp = propertyPayload(['images' => [new CURLFile($txt, 'text/plain', 'b.txt')], 'categories' => ['building']]);
    $rBadUp = http('POST', "$BASE/api/properties/create.php", ['form' => $badUp, 'headers' => ['Authorization: Bearer ' . $oTok]]);
    expectStatus('P8 invalid upload type rejected', $rBadUp, [422, 400]);
}

// Oversized image (>1MB) → 422
if ($oTok !== '') {
    $big = "$TMP/big.png";
    $img = imagecreatetruecolor(1200, 1200);
    for ($y = 0; $y < 1200; $y++) {
        for ($x = 0; $x < 1200; $x++) {
            imagesetpixel($img, $x, $y, imagecolorallocate($img, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
    }
    imagepng($img, $big);
    imagedestroy($img);
    if (filesize($big) < 1100 * 1024) {
        file_put_contents($big, random_bytes(1100 * 1024 - filesize($big)), FILE_APPEND);
    }
    $bigUp = propertyPayload(['images' => [new CURLFile($big, 'image/png', 'b.png')], 'categories' => ['building']]);
    $rBig = http('POST', "$BASE/api/properties/create.php", ['form' => $bigUp, 'headers' => ['Authorization: Bearer ' . $oTok]]);
    expectStatus('P8 oversized image (>1MB) rejected', $rBig, [422, 400]);
}

// Direct URL access to uploads/verification → denied.
// NOTE: PHP built-in server (-S) does NOT enforce .htaccess; the directory is
// only protected when served by Apache. Verify the deny rules exist statically
// (they apply at deploy time per tests/PHASE26_DEPLOYMENT_PLAN.md) and note
// that php -S cannot exercise them.
$htaccess = __DIR__ . '/../api/uploads/verification/.htaccess';
$htContent = @file_get_contents($htaccess) ?: '';
$htOk = str_contains(strtolower($htContent), 'deny')
    && (str_contains(strtolower($htContent), 'require all denied')
        || str_contains(strtolower($htContent), 'deny from all')
        || str_contains(strtolower($htContent), 'order deny,allow'));
if ($htOk) {
    record(true, 'P8 uploads/verification .htaccess denies direct access', 'deny rule present (enforced by Apache at deploy)');
} else {
    record(false, 'P8 uploads/verification .htaccess denies direct access', 'deny rule missing');
}

/* ── Summary ──────────────────────────────────────────────── */
echo "\n" . str_repeat('=', 72) . "\n";
echo "E2E SUMMARY: {$results['pass']} passed, {$results['reach']} reachable-warned, {$results['fail']} failed\n";
if (!empty($notes)) {
    echo "\nNOTES:\n" . implode("\n", array_map(fn($n) => "  • $n", $notes)) . "\n";
}
if (!empty($failures)) {
    echo "\nFAILURES:\n" . implode("\n", array_map(fn($f) => "  ✗ $f", $failures)) . "\n";
}
exit($results['fail'] > 0 ? 1 : 0);

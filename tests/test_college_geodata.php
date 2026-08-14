<?php
/**
 * StayRent — College geodata E2E test
 *
 * Verifies the Google Places-style College/University field end-to-end:
 *
 *   send-otp -> register (student with full college geodata)
 *   -> register (citizen with just college_name)
 *   -> register (student with no college — field stays optional)
 *   -> register (owner — college columns must be NULL)
 *   -> me.php returns the stored college_* fields
 *   -> profile PUT round-trips new college_* values
 *   -> profile PUT clears the college back to NULL
 *   -> completion.php still counts college for students
 *   -> completion.php never requires college for citizens
 *   -> cleanup
 *
 * Uses the real OTP flow (dev_otp is returned in development mode).
 */
$base = 'http://localhost:8000';
$passed = 0;
$failed = 0;

$pdo = new PDO('mysql:host=localhost;port=3306;dbname=stayrent;charset=utf8mb4', 'root', '', array(
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
));

$USERS = array(
    'college.student@test.stayrent',
    'college.citizen@test.stayrent',
    'college.none@test.stayrent',
    'college.owner@test.stayrent',
    'college.nearby@test.stayrent',
);
foreach ($USERS as $email) {
    $pdo->exec("DELETE FROM users WHERE email = '$email'");
}

function api_call($url, $opts = array(), $token = null, $method = 'POST') {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json', 'Accept: application/json');
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    $defaults = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CUSTOMREQUEST => $method,
    );
    if ($opts !== array()) $defaults[CURLOPT_POSTFIELDS] = json_encode($opts);
    curl_setopt_array($ch, $defaults);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return array('http' => $http, 'json' => json_decode($body, true), 'raw' => $body);
}

function check($label, $ok, $detail = '') {
    global $passed, $failed;
    if ($ok) { $passed++; echo "OK: $label\n"; }
    else { $failed++; echo "FAIL: $label" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

/* Register a fresh user through the full OTP flow. Returns token. */
function register_user($email, $phone, $role, $extra) {
    global $base;
    $so = api_call("$base/api/auth/send-otp.php", array('phone' => $phone));
    $otp = $so['json']['data']['dev_otp'] ?? '';
    if ($so['http'] !== 200 || $otp === '') {
        return array('token' => '', 'raw' => $so['raw']);
    }
    $vo = api_call("$base/api/auth/verify-otp.php", array('phone' => $phone, 'otp' => $otp));
    if (($vo['json']['data']['verified'] ?? false) !== true) {
        return array('token' => '', 'raw' => $vo['raw']);
    }
    $reg = api_call("$base/api/auth/register.php", array_merge(array(
        'full_name' => 'College Test User',
        'email'     => $email,
        'phone'     => $phone,
        'password'  => 'Secret@123',
        'role'      => $role,
        'otp'       => $otp,
    ), $extra));
    return array('token' => $reg['json']['data']['token'] ?? '', 'http' => $reg['http'], 'raw' => $reg['raw']);
}

function me($token) {
    global $base;
    $r = api_call("$base/api/auth/me.php", array(), $token, 'GET');
    return $r['json']['data']['profile'] ?? array();
}

function put_profile($token, $body) {
    global $base;
    return api_call("$base/api/users/profile.php", $body, $token, 'PUT');
}

/* ══════════════════ 1. STUDENT with full college geodata ══════════════════ */
$stu = register_user('college.student@test.stayrent', '+919876502111', 'student', array(
    'college_name'      => 'Jadavpur University',
    'college_place_id'  => 'ChIJtTUJVf5_AjoRVfHk5tD0aMo',
    'college_address'   => '188, Raja Subodh Chandra Mallick Rd, Jadavpur, Kolkata, West Bengal 700032, India',
    'college_latitude'  => 22.501111,
    'college_longitude' => 88.395556,
    'college_city'      => 'Kolkata',
    'college_state'     => 'West Bengal',
    'college_country'   => 'India',
));
check('student register succeeds', $stu['http'] === 201 && $stu['token'] !== '', $stu['raw']);
$p = me($stu['token']);
check('student college_name stored', ($p['college_name'] ?? '') === 'Jadavpur University', json_encode($p));
check('student college_place_id stored', ($p['college_place_id'] ?? '') === 'ChIJtTUJVf5_AjoRVfHk5tD0aMo', json_encode($p));
check('student college_latitude stored', abs((float) ($p['college_latitude'] ?? 0) - 22.501111) < 0.000001, json_encode($p));
check('student college_longitude stored', abs((float) ($p['college_longitude'] ?? 0) - 88.395556) < 0.000001, json_encode($p));
check('student college_address stored', ($p['college_address'] ?? '') === '188, Raja Subodh Chandra Mallick Rd, Jadavpur, Kolkata, West Bengal 700032, India', json_encode($p));
check('student college_city/state/country stored', ($p['college_city'] ?? '') === 'Kolkata' && ($p['college_state'] ?? '') === 'West Bengal' && ($p['college_country'] ?? '') === 'India', json_encode($p));

/* ══════════════════ 2. CITIZEN with just a college name ══════════════════ */
$cit = register_user('college.citizen@test.stayrent', '+919876502112', 'citizen', array(
    'college_name' => 'Brainware University',
));
check('citizen register succeeds', $cit['http'] === 201 && $cit['token'] !== '', $cit['raw']);
$p = me($cit['token']);
check('citizen college_name stored', ($p['college_name'] ?? '') === 'Brainware University', json_encode($p));
check('citizen college_place_id stays null', ($p['college_place_id'] ?? null) === null, json_encode($p));
check('citizen college_latitude stays null', ($p['college_latitude'] ?? null) === null, json_encode($p));

/* ══════════════════ 3. STUDENT with no college (optional) ══════════════════ */
$none = register_user('college.none@test.stayrent', '+919876502113', 'student', array());
check('student without college registers', $none['http'] === 201 && $none['token'] !== '', $none['raw']);
$p = me($none['token']);
check('no-college student has null college_name', ($p['college_name'] ?? null) === null, json_encode($p));
check('no-college student has null college_place_id', ($p['college_place_id'] ?? null) === null, json_encode($p));

/* ══════════════════ 4. OWNER — college must stay NULL ══════════════════ */
$own = register_user('college.owner@test.stayrent', '+919876502114', 'owner', array(
    'aadhaar_number' => '123456789012',
    'college_name'   => 'Hacked University',
    'college_place_id' => 'ChIJ-fake',
));
check('owner register succeeds', $own['http'] === 201 && $own['token'] !== '', $own['raw']);
$p = me($own['token']);
check('owner college fields are ignored', ($p['college_name'] ?? null) === null && ($p['college_place_id'] ?? null) === null, json_encode($p));

/* ══════════════════ 5. Profile PUT round-trip (student) ══════════════════ */
$up = put_profile($stu['token'], array(
    'college_name'      => 'IIT Kharagpur',
    'college_place_id'  => 'ChIJQ9rJ0xveAjoRU3Tt4e3bWuY',
    'college_latitude'  => 22.3149,
    'college_longitude' => 87.3105,
    'college_address'   => 'Kharagpur, West Bengal 721302, India',
    'college_city'      => 'Kharagpur',
    'college_state'     => 'West Bengal',
    'college_country'   => 'India',
));
check('profile PUT updates college geodata', $up['http'] === 200 && !empty($up['json']['success']), $up['raw']);
$p = me($stu['token']);
check('updated college_name persisted', ($p['college_name'] ?? '') === 'IIT Kharagpur', json_encode($p));
check('updated college_place_id persisted', ($p['college_place_id'] ?? '') === 'ChIJQ9rJ0xveAjoRU3Tt4e3bWuY', json_encode($p));
check('updated coordinates persisted', abs((float) ($p['college_latitude'] ?? 0) - 22.3149) < 0.000001 && abs((float) ($p['college_longitude'] ?? 0) - 87.3105) < 0.000001, json_encode($p));
check('updated address/city/state/country persisted', ($p['college_address'] ?? '') === 'Kharagpur, West Bengal 721302, India' && ($p['college_city'] ?? '') === 'Kharagpur' && ($p['college_state'] ?? '') === 'West Bengal' && ($p['college_country'] ?? '') === 'India', json_encode($p));

/* ══════════════════ 6. Profile PUT clears the college ══════════════════ */
$cl = put_profile($stu['token'], array(
    'college_name'      => '',
    'college_place_id'  => '',
    'college_latitude'  => '',
    'college_longitude' => '',
    'college_address'   => '',
    'college_city'      => '',
    'college_state'     => '',
    'college_country'   => '',
));
check('profile PUT clears college', $cl['http'] === 200 && !empty($cl['json']['success']), $cl['raw']);
$p = me($stu['token']);
check('cleared college_name is null', ($p['college_name'] ?? null) === null, json_encode($p));
check('cleared college_place_id is null', ($p['college_place_id'] ?? null) === null, json_encode($p));

/* ══════════════════ 7. Completion still counts college for students ══════════════════ */
$comp = api_call("$base/api/users/completion.php", array(), $stu['token'], 'GET');
$missingKeys = array();
foreach (($comp['json']['data']['missing'] ?? array()) as $m) $missingKeys[] = $m['key'];
check('student completion lists college as missing', in_array('college_name', $missingKeys, true), $comp['raw']);
check('student completion labels college correctly', $comp['http'] === 200 && !empty($comp['json']['data']['progress']), $comp['raw']);

/* ══════════════════ 8. Completion never requires college for citizens ══════════════════ */
$compCit = api_call("$base/api/users/completion.php", array(), $cit['token'], 'GET');
$citMissing = array();
foreach (($compCit['json']['data']['missing'] ?? array()) as $m) $citMissing[] = $m['key'];
check('citizen completion excludes college', !in_array('college_name', $citMissing, true), $compCit['raw']);

/* ══════════════════ 9. The four target colleges (offline fallback + Places wiring) ══════════════════ */
$js = file_get_contents(__DIR__ . '/../website/assets/js/college-autocomplete.js');
check('offline list includes Brainware University', strpos($js, 'Brainware University') !== false);
check('offline list includes IIT Kharagpur', strpos($js, 'IIT Kharagpur') !== false);
check('offline list includes Jadavpur University', strpos($js, 'Jadavpur University') !== false);
check('offline list includes Presidency University Kolkata', strpos($js, 'Presidency University Kolkata') !== false);
check('Places search restricted to universities', strpos($js, 'includedPrimaryTypes: ["university"]') !== false, 'includedPrimaryTypes param missing');
check('Places search restricted to India', strpos($js, 'includedRegionCodes: ["in"]') !== false);
check('Places uses importLibrary(places)', strpos($js, 'importLibrary("places")') !== false);
check('Places uses AutocompleteSuggestion (new API)', strpos($js, 'AutocompleteSuggestion') !== false);
check('Places details use Place.fetchFields', strpos($js, 'fetchFields') !== false);
check('Places call carries a session token', strpos($js, 'sessionToken') !== false && strpos($js, 'getSessionToken()') !== false);
check('no legacy places classes referenced', strpos($js, 'PlacesService') === false && strpos($js, 'AutocompleteService') === false, 'legacy API still referenced');
check('no hardcoded Google API key in module', preg_match('/AIza[0-9A-Za-z_\\-]{20,}/', $js) !== 1);
$regPage = file_get_contents(__DIR__ . '/../website/register.php');
check('register.php injects key from env only', preg_match('/STAYRENT_KEYS\s*=\s*\{\s*googleMaps:\s*<\?php\s+echo\s+json_encode\(env\(\'GOOGLE_MAPS_API_KEY\',\s*\'\'\)\);\s*\?\>/', $regPage) === 1);

/* ══════════════════ 10. Nearby rooms & services reuse stored college coords ══════════════════ */
// Use the coordinates of a real seeded property so the nearby-rooms API
// returns actual results from the stored college geodata.
$prop = $pdo->query("
    SELECT latitude, longitude FROM properties
    WHERE status = 'active' AND latitude IS NOT NULL AND longitude IS NOT NULL
    ORDER BY id LIMIT 1
")->fetch(PDO::FETCH_ASSOC);
check('a seeded property with coordinates exists', (bool) $prop, json_encode($prop));
$propLat = (float) $prop['latitude'];
$propLng = (float) $prop['longitude'];

$nb = register_user('college.nearby@test.stayrent', '+919876502115', 'student', array(
    'college_name'      => 'Brainware University',
    'college_place_id'  => 'ChIJuVqE4YQ_AjoROXbHvQpKfsk',
    'college_latitude'  => $propLat,
    'college_longitude' => $propLng,
    'college_city'      => 'Kolkata',
    'college_state'     => 'West Bengal',
    'college_country'   => 'India',
));
check('nearby-test student register succeeds', $nb['http'] === 201 && $nb['token'] !== '', $nb['raw']);
$p = me($nb['token']);
$lat = $p['college_latitude'];
$lng = $p['college_longitude'];
check('nearby-test student has stored coordinates', is_numeric($lat) && is_numeric($lng) && abs((float) $lat - $propLat) < 0.000001 && abs((float) $lng - $propLng) < 0.000001, json_encode($p));

// Rooms near the stored college coordinates (paginated: data.items)
$rooms = api_call("$base/api/properties/nearby.php?latitude=$lat&longitude=$lng&radius=10", array(), null, 'GET');
$roomItems = $rooms['json']['data']['items'] ?? null;
check('nearby rooms API accepts stored college coords', $rooms['http'] === 200 && is_array($roomItems), $rooms['raw']);
$roomShapeOk = is_array($roomItems) && count($roomItems) > 0;
foreach (is_array($roomItems) ? $roomItems : array() as $r) {
    if (!array_key_exists('distance_km', $r)) { $roomShapeOk = false; break; }
}
check('nearby rooms return results with distance_km', $roomShapeOk, $rooms['raw']);

// Services near the stored college coordinates (food category, resolved dynamically)
$foodCat = (int) $pdo->query("SELECT id FROM service_categories WHERE slug IN ('home-cook', 'home-kitchen') ORDER BY id LIMIT 1")->fetchColumn();
check('food service category exists', $foodCat > 0, "category id: $foodCat");
$svcs = api_call("$base/api/providers/nearby.php?latitude=$lat&longitude=$lng&radius=15&category_id=$foodCat", array(), null, 'GET');
$svcData = $svcs['json']['data'] ?? null;
check('nearby services API accepts stored college coords', $svcs['http'] === 200 && is_array($svcData), $svcs['raw']);
$svcShapeOk = is_array($svcData) && count($svcData) > 0;
foreach (is_array($svcData) ? $svcData : array() as $s) {
    if (!array_key_exists('distance_km', $s)) { $svcShapeOk = false; break; }
}
check('nearby services return results with distance_km', $svcShapeOk, $svcs['raw']);

/* ══════════════════ CLEANUP ══════════════════ */
foreach ($USERS as $email) {
    $pdo->exec("DELETE FROM users WHERE email = '$email'");
}
$leftovers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE email IN ('" . implode("','", $USERS) . "')")->fetchColumn();
check('all college test users cleaned up', $leftovers === 0, "leftover rows: $leftovers");
$pdo = null;

echo "\n=== College Geodata Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);

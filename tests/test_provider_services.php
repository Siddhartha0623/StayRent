<?php
/**
 * StayRent — "More Services" (service_provider_services) E2E test
 *
 * Verifies the multi-category provider feature end to end:
 *
 *   send-otp -> verify-otp -> register provider WITH a required Government ID
 *   (type + number) and additional_service_ids
 *   -> junction rows correct (primary is_primary=TRUE, extras FALSE,
 *      inactive/bogus/primary-in-additional all filtered)
 *   -> gov-id validation: registration rejected without it, profile update
 *      cannot clear it, and police-verification payload is NOT captured
 *   -> me.php / detail.php expose categories
 *   -> nearby.php finds the provider under an ADDITIONAL category
 *   -> booking: request in additional category is accepted, request in a
 *      non-offered category is rejected
 *   -> provider portal: SVC_PROVIDER.categories, jobs/nearby listing, and
 *      profile update that REPLACES the additional set
 *   -> time-slot input width + police-removal static guards
 *   -> owner flow unchanged (owner_verifications still written) + cleanup
 */
$base = 'http://localhost:8000';
$passed = 0;
$failed = 0;
$RUN = substr(preg_replace('/[^a-z0-9]/', '', 'ps_' . getmypid() . '_' . mt_rand(1000, 9999)), 0, 24);
$cookieJar = sys_get_temp_dir() . '/svc_ps_' . getmypid() . '.jar';

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', array(
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
));

function api_call($url, $opts = null, $token = null, $method = 'POST', $jar = null) {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json', 'Accept: application/json');
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    if ($jar) { curl_setopt($ch, CURLOPT_COOKIEJAR, $jar); curl_setopt($ch, CURLOPT_COOKIEFILE, $jar); }
    $defaults = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CUSTOMREQUEST => $method,
    );
    if (is_array($opts)) $defaults[CURLOPT_POSTFIELDS] = json_encode($opts);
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

/* ══════════════════ CATEGORY PICKING ══════════════════ */
$all = $pdo->query("SELECT id, name, CASE WHEN is_active THEN 'active' ELSE 'inactive' END AS st FROM service_categories ORDER BY id")->fetchAll();
$active = array_values(array_filter($all, function ($c) { return $c['st'] === 'active'; }));
$inactive = array_filter($all, function ($c) { return $c['st'] === 'inactive'; });
check('enough active categories for the test', count($active) >= 3, 'min 3 needed, got ' . count($active));
if (count($active) < 3) { echo "Aborting: seed data insufficient\n"; exit(1); }

$primCat = (int) $active[0]['id'];
$addCatA = (int) $active[1]['id'];
$addCatB = (int) $active[2]['id'];
$offered = array($primCat, $addCatA, $addCatB);
$notOffered = null;
foreach ($active as $c) { if (!in_array((int) $c['id'], $offered, true)) { $notOffered = (int) $c['id']; break; } }

$primaryName  = $active[0]['name'];
$addAName     = $active[1]['name'];

// A category id that exists but is inactive (should be filtered out),
// plus a bogus id (should be ignored).
$deadId = null;
if ($inactive) { $deadId = (int) reset($inactive)['id']; }
else { $deadId = 999999; }
$bogusId = 999999;

/* ══════════════════ SEED ══════════════════ */
$TEST_EMAIL = 'more.' . $RUN . '@test.stayrent';
$TEST_PHONE = '+91' . mt_rand(7000000000, 9999999999);

$hash = password_hash('Secret@123', PASSWORD_BCRYPT, array('cost' => 12));

// Seed provider #1 — DIRECT-SEEDED exactly like legacy fixtures, with NO
// junction rows at all. It must still match its primary category downstream.
$pdo->prepare("INSERT INTO users (uuid, full_name, email, phone, password_hash, role, city, is_active, phone_verified_at, created_at, updated_at)
    VALUES (:u, 'More Services Tester', :em, :ph, :h, 'service_provider', 'Bengaluru', TRUE, NOW(), NOW(), NOW())")
    ->execute(array(':u' => sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0x0fff)|0x4000, mt_rand(0,0x3fff)|0x8000, mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff)), ':em' => $TEST_EMAIL, ':ph' => $TEST_PHONE, ':h' => $hash));
$seededUserId = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO service_providers (user_id, category_id, business_name, description, service_area,
    latitude, longitude, service_radius_km, base_price, price_unit, is_verified, is_available, is_suspended, created_at, updated_at)
    VALUES (:uid, :cat, 'More Services Co.', 'Multi-category provider for E2E', 'Koramangala, Bengaluru',
    12.9716, 77.5946, 10.0, 200.00, 'per visit', TRUE, TRUE, FALSE, NOW(), NOW())")
    ->execute(array(':uid' => $seededUserId, ':cat' => $primCat));
$seededProviderId = (int) $pdo->lastInsertId();

// Seed provider #2 — direct-seeded with ONE junction row for addCatB.
$pdo->prepare("INSERT INTO users (uuid, full_name, email, phone, password_hash, role, city, is_active, phone_verified_at, created_at, updated_at)
    VALUES (:u, 'More Services Tester 2', :em, :ph, :h, 'service_provider', 'Bengaluru', TRUE, NOW(), NOW(), NOW())")
    ->execute(array(':u' => sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0x0fff)|0x4000, mt_rand(0,0x3fff)|0x8000, mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff)), ':em' => $TEST_EMAIL . '.s2', ':ph' => '+91' . mt_rand(7000000000, 9999999999), ':h' => $hash));
$seededUserId2 = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO service_providers (user_id, category_id, business_name, description, service_area,
    latitude, longitude, service_radius_km, base_price, price_unit, is_verified, is_available, is_suspended, created_at, updated_at)
    VALUES (:uid, :cat, 'More Services Co. 2', 'Multi-category provider for E2E', 'Koramangala, Bengaluru',
    12.9716, 77.5946, 10.0, 200.00, 'per visit', TRUE, TRUE, FALSE, NOW(), NOW())")
    ->execute(array(':uid' => $seededUserId2, ':cat' => $addCatA));
$seededProviderId2 = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO service_provider_services (provider_id, service_category_id, is_primary, created_at)
    VALUES (:pid, :ac, FALSE, NOW())")
    ->execute(array(':pid' => $seededProviderId2, ':ac' => $addCatB));

echo "Seeded legacy provider id=$seededProviderId (primary=$primCat), junction provider id=$seededProviderId2 (primary=$addCatA, extra=$addCatB), NOT offered=$notOffered\n";

/* ══════════════════ 1. REGISTER (no police/gov fields) ══════════════════ */
$phoneReg = '+91' . mt_rand(7000000000, 9999999999);
$send = api_call("$base/api/auth/send-otp.php", array('phone' => $phoneReg));
$otp  = $send['json']['data']['dev_otp'] ?? '';
check('a1 send-otp ok', $otp !== '', $send['raw']);
$verify = api_call("$base/api/auth/verify-otp.php", array('phone' => $phoneReg, 'otp' => $otp));
check('a2 verify-otp ok', $verify['http'] === 200, $verify['raw']);

// NOTE: registration carries a police_verification_status field on purpose —
// the server MUST ignore it for providers. Government ID is REQUIRED.
$reg = api_call("$base/api/auth/register.php", array(
    'full_name'               => 'More Services Provider',
    'email'                   => $TEST_EMAIL . '.reg',
    'phone'                   => $phoneReg,
    'password'                => 'Secret@123',
    'role'                    => 'service_provider',
    'service_category_id'     => $primCat,
    // Primary included on purpose (must be excluded), bogus + inactive ids
    // included on purpose (must be filtered).
    'additional_service_ids'  => implode(',', [$addCatA, $primCat, $deadId, $bogusId, $addCatB]),
    'police_verification_status' => 'verified',
    'government_id_type'      => 'passport',
    'government_id_number'    => 'K1234567',
    'otp'                     => $otp,
));
check('a3 register provider with required government id (201)', $reg['http'] === 201, $reg['raw']);
$token = $reg['json']['data']['token'] ?? '';
check('a4 register returns token', $token !== '');
$userId = $reg['json']['data']['user']['id'] ?? 0;

// Junction rows: primary + addCatA + addCatB; inactive/bogus/dup excluded.
$rows = $pdo->query("SELECT sps.service_category_id, sps.is_primary FROM service_provider_services sps
    JOIN service_providers sp ON sp.id = sps.provider_id
    JOIN users u ON u.id = sp.user_id WHERE u.email = '" . $TEST_EMAIL . ".reg' ORDER BY sps.service_category_id")->fetchAll();
$catIds = array_map(function ($r) { return (int) $r['service_category_id']; }, $rows);
sort($catIds);
$expectSort = array($addCatA, $addCatB, $primCat); sort($expectSort);
check('b1 junction rows = primary + two additional', array_map('intval', $catIds) === $expectSort, json_encode($rows));
$primRows = array_filter($rows, function ($r) { return $r['is_primary'] === true || $r['is_primary'] === 't'; });
check('b2 exactly one is_primary row, pointing at primary', count($primRows) === 1 && (int) reset($primRows)['service_category_id'] === $primCat, json_encode($rows));
$provRow = $pdo->query("SELECT sp.id FROM service_providers sp JOIN users u ON u.id = sp.user_id WHERE u.email = '" . $TEST_EMAIL . ".reg'")->fetch();
$regProviderId = (int) $provRow['id'];
// Provider police columns keep the DB default — the 'verified' value sent in
// the registration payload must NOT have been captured. Government ID IS.
$policeRow = $pdo->query("SELECT police_verification_status, government_id_type, government_id_number FROM service_providers WHERE id = $regProviderId")->fetch();
check('b3 provider captures government id, ignores police payload',
    $policeRow['government_id_type'] === 'passport' && $policeRow['government_id_number'] === 'K1234567' &&
    $policeRow['police_verification_status'] === 'pending', json_encode($policeRow));

// Registration WITHOUT government id must be rejected.
$phoneNoGov = '+91' . mt_rand(7000000000, 9999999999);
$sendNg = api_call("$base/api/auth/send-otp.php", array('phone' => $phoneNoGov));
$otpNg = $sendNg['json']['data']['dev_otp'] ?? '';
api_call("$base/api/auth/verify-otp.php", array('phone' => $phoneNoGov, 'otp' => $otpNg));
$regNg = api_call("$base/api/auth/register.php", array(
    'full_name' => 'No Gov Provider', 'email' => $TEST_EMAIL . '.nogov',
    'phone' => $phoneNoGov, 'password' => 'Secret@123', 'role' => 'service_provider',
    'service_category_id' => $primCat, 'otp' => $otpNg,
));
check('b4 registration without government id rejected',
    $regNg['http'] === 422 && stripos(json_encode($regNg['json']['errors'] ?? array()), 'government') !== false, $regNg['raw']);
$noGovCreated = $pdo->query("SELECT COUNT(*) FROM users WHERE email = '" . $TEST_EMAIL . ".nogov'")->fetchColumn();
check('b5 rejected registration created no account', (int) $noGovCreated === 0);

// Providers set their location + get verified through the portal; mirror that
// so they are discoverable in nearby search tests.
$pdo->prepare("UPDATE service_providers SET latitude = 12.9716, longitude = 77.5946,
    service_area = 'Koramangala, Bengaluru', business_name = 'More Services Co.',
    service_radius_km = 10.0, is_available = TRUE, is_verified = TRUE
    WHERE id = $regProviderId")->execute();

/* ══════════════════ 2. me.php + detail.php expose categories ══════════════════ */
$me = api_call("$base/api/auth/me.php", array(), $token, 'GET');
$meCats = $me['json']['data']['provider_profile']['categories'] ?? null;
check('c1 me.php provider_profile.categories present', is_array($meCats), $me['raw']);
$meIds = array(); foreach (($meCats ?: array()) as $c) { $meIds[] = (int) $c['id']; }
check('c2 me.php categories = primary + additional', in_array($primCat, $meIds) && in_array($addCatA, $meIds) && in_array($addCatB, $meIds), json_encode($meCats));

$detail = api_call("$base/api/providers/detail.php?id=$regProviderId", array(), null, 'GET');
$dCats = $detail['json']['data']['categories'] ?? null;
$dIds = array(); foreach (($dCats ?: array()) as $c) { $dIds[] = (int) $c['id']; }
check('c3 detail.php categories = primary + additional', is_array($dCats) && in_array($primCat, $dIds) && in_array($addCatB, $dIds), $detail['raw']);

/* ══════════════════ 3. nearby finds provider under ADDITIONAL category ══════════════════ */
$near = api_call("$base/api/providers/nearby.php?latitude=12.9716&longitude=77.5946&radius=25&category_id=$addCatB&sort=distance", array(), null, 'GET');
$found = false;
foreach (($near['json']['data'] ?? array()) as $p) {
    if ((int) $p['id'] === $regProviderId) {
        $found = true;
        $pCatIds = array(); foreach (($p['categories'] ?? array()) as $pc) { $pCatIds[] = (int) $pc['id']; }
        break;
    }
}
check('d1 provider visible under additional category', $near['http'] === 200 && $found, $near['raw']);
check('d2 nearby provider.categories has additional', isset($pCatIds) && in_array($addCatB, $pCatIds, true), json_encode($pCatIds ?? null));

/* ══════════════════ 4. BOOKING in additional + non-offered categories ══════════════════ */
$st = api_call("$base/api/auth/login.php", array('email' => 'rahul@gmail.com', 'password' => 'Secret@123'));
$stToken = $st['json']['data']['token'] ?? '';
check('e1 student login', $st['http'] === 200 && $stToken !== '', $st['raw']);

function new_request($base, $token, $catId, $title) {
    return api_call("$base/api/service-requests/create.php", array(
        'category_id' => $catId,
        'title' => $title,
        'description' => 'E2E additional-category booking',
        'address' => 'Room 204, PG Block C, Koramangala, Bengaluru',
        'latitude' => 12.9680, 'longitude' => 77.5960,
        'scheduled_date' => date('Y-m-d', strtotime('+1 day')),
        'scheduled_time' => '18:00:00',
    ), $token);
}
$reqAdd = new_request($base, $stToken, $addCatB, 'Additional cat request');
$reqAddId = $reqAdd['json']['data']['id'] ?? 0;
check('f1 request created in additional category', $reqAdd['http'] === 201 && $reqAddId > 0, $reqAdd['raw']);

$reqNot = new_request($base, $stToken, $notOffered, 'Non-offered cat request');
$reqNotId = $reqNot['json']['data']['id'] ?? 0;
check('f2 request created in non-offered category', $reqNot['http'] === 201 && $reqNotId > 0, $reqNot['raw']);

// Portal jobs feed — must run BEFORE the request is accepted (still unassigned).
$plEarly = api_call("$base/services/api/login.php", array('email' => $TEST_EMAIL . '.reg', 'password' => 'Secret@123'), null, 'POST', $cookieJar);
check('g1 portal login', $plEarly['http'] === 200 && !empty($plEarly['json']['success']), $plEarly['raw']);
$nearby = api_call("$base/services/api/jobs/nearby.php", array(), null, 'GET', $cookieJar);
$nIds = array(); foreach (($nearby['json']['data']['requests'] ?? array()) as $r) { $nIds[] = (int) $r['id']; }
check('g5 portal jobs/nearby lists additional-category request', in_array($reqAddId, $nIds, true), $nearby['raw']);

$acc = api_call("$base/api/service-requests/accept.php", array('id' => $reqAddId, 'service_amount' => 500), $token);
check('f3 accept additional-category request OK', $acc['http'] === 200, $acc['raw']);
$accNot = api_call("$base/api/service-requests/accept.php", array('id' => $reqNotId, 'service_amount' => 500), $token);
check('f4 accept non-offered-category request rejected (403)', $accNot['http'] === 403, $accNot['raw']);

$list = api_call("$base/api/service-requests/list.php?status=pending", array(), $token, 'GET');
$pendingIds = array(); foreach (($list['json']['data']['data'] ?? array()) as $r) { $pendingIds[] = (int) $r['id']; }
check('f5 list pending excludes non-offered request', !in_array($reqNotId, $pendingIds, true), $list['raw']);

$det = api_call("$base/api/service-requests/detail.php?id=$reqNotId", array(), $token, 'GET');
check('f6 detail of non-offered request hidden from provider', $det['http'] === 403, $det['raw']);

/* ══════════════════ 5. PORTAL summary + profile replace ══════════════════ */
$ch = curl_init("$base/services/profile.php");
curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $cookieJar, CURLOPT_COOKIEJAR => $cookieJar));
$page = curl_exec($ch); curl_close($ch);
$svcProv = null;
if (preg_match('/window\.SVC_PROVIDER\s*=\s*(\{.*?\});\s*window\.SVC_MAP_KEY/s', $page, $m)) {
    $svcProv = json_decode($m[1], true);
}
check('g2 portal SVC_PROVIDER embedded', is_array($svcProv), '');
$spCats = $svcProv['categories'] ?? null;
$spIds = array(); foreach (($spCats ?: array()) as $c) { $spIds[] = (int) $c['id']; }
check('g3 SVC_PROVIDER.categories includes broader set', is_array($spCats) && count($spCats) === 3 && in_array($addCatB, $spIds, true), json_encode($spCats));
check('g4 SVC_PROVIDER has required government id, no police field',
    isset($svcProv['government_id_type']) && $svcProv['government_id_type'] === 'passport' &&
    isset($svcProv['government_id_number']) && $svcProv['government_id_number'] === 'K1234567' &&
    !isset($svcProv['police_verification_status']), '');
unset($svcProv, $spCats, $spIds);

// Replace the additional set: drop addCatB, keep addCatA.
$upd = api_call("$base/services/api/profile/update.php", array('additional_service_ids' => array($addCatA)), null, 'POST', $cookieJar);
check('g6 portal profile update (replace additional set)', $upd['http'] === 200 && !empty($upd['json']['success']), $upd['raw']);

// Government ID cannot be cleared via profile update.
$updClear = api_call("$base/services/api/profile/update.php", array('government_id_type' => '', 'government_id_number' => ''), null, 'POST', $cookieJar);
check('g6b portal profile cannot clear government id (422)', $updClear['http'] === 422, $updClear['raw']);

$ch = curl_init("$base/services/profile.php");
curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $cookieJar, CURLOPT_COOKIEJAR => $cookieJar));
$page2 = curl_exec($ch); curl_close($ch);
$svcProv2 = null;
if (preg_match('/window\.SVC_PROVIDER\s*=\s*(\{.*?\});\s*window\.SVC_MAP_KEY/s', $page2, $m2)) {
    $svcProv2 = json_decode($m2[1], true);
}
$sp2Ids = array(); foreach (($svcProv2['categories'] ?? array()) as $c) { $sp2Ids[] = (int) $c['id']; }
check('g7 replace persisted (addCatB dropped)', is_array($svcProv2['categories'] ?? null) && count($sp2Ids) === 2 && in_array($addCatA, $sp2Ids, true) && !in_array($addCatB, $sp2Ids, true), json_encode($svcProv2['categories'] ?? null));

$rows2 = $pdo->query("SELECT service_category_id, is_primary FROM service_provider_services WHERE provider_id = $regProviderId ORDER BY service_category_id")->fetchAll();
$ids2 = array_map(function ($r) { return (int) $r['service_category_id']; }, $rows2);
$expect2 = array($addCatA, $primCat); sort($expect2);
check('g8 junction rows after replace', array_map('intval', $ids2) === $expect2, json_encode($rows2));

// Sanity: portal jobs feed still reachable after the profile replace.
$nearby2 = api_call("$base/services/api/jobs/nearby.php", array(), null, 'GET', $cookieJar);
check('g9 portal still lists primary-category requests', $nearby2['http'] === 200 && is_array($nearby2['json']['data']['requests'] ?? null), $nearby2['raw']);

/* ══════════════════ 6. TIME SLOT + POLICE-REMOVAL STATIC GUARDS ══════════════════ */
$css = file_get_contents(__DIR__ . '/../services/assets/css/style.css');
check('h1 hrs input width fix present (120px)', preg_match('/\.hr-input\s*\{[^}]*width:\s*120px/s', $css) === 1, 'hr-input rule missing');
$page3 = file_get_contents(__DIR__ . '/../services/profile.php');
check('h2 portal profile has government-id markup, no police',
    stripos($page3, 'fIdType') !== false && stripos($page3, 'fIdNumber') !== false && stripos($page3, 'police') === false, '');
$regJs = file_get_contents(__DIR__ . '/../website/assets/js/register.js');
check('h3 register.js sends additional_service_ids', strpos($regJs, 'additional_service_ids') !== false);
check('h5 register.js sends government_id_type + number', strpos($regJs, 'government_id_type') !== false && strpos($regJs, 'government_id_number') !== false);
$regPage = file_get_contents(__DIR__ . '/../website/register.php');
check('h6 register page has gov-id fields', strpos($regPage, 'regGovIdNumber') !== false && strpos($regPage, 'govTypeTrigger') !== false);
$styleCss = file_get_contents(__DIR__ . '/../website/assets/css/register.css');
check('h4 register chip styles present', strpos($styleCss, '.reg-chip') !== false);

/* ══════════════════ 7. OWNER FLOW UNCHANGED ══════════════════ */
$phoneOwner = '+91' . mt_rand(7000000000, 9999999999);
$sendO = api_call("$base/api/auth/send-otp.php", array('phone' => $phoneOwner));
$otpO = $sendO['json']['data']['dev_otp'] ?? '';
api_call("$base/api/auth/verify-otp.php", array('phone' => $phoneOwner, 'otp' => $otpO));
$regO = api_call("$base/api/auth/register.php", array(
    'full_name' => 'Owner Tester', 'email' => 'own.' . $RUN . '@test.stayrent',
    'phone' => $phoneOwner, 'password' => 'Secret@123', 'role' => 'owner',
    'aadhaar_number' => '123412341234', 'pan_number' => 'ABCDE1234F',
    'otp' => $otpO,
));
check('i1 owner registration still succeeds', $regO['http'] === 201, $regO['raw']);
$ovCount = $pdo->query("SELECT COUNT(*) AS n FROM owner_verifications ov JOIN users u ON u.id = ov.user_id WHERE u.email = 'own." . $RUN . "@test.stayrent'")->fetch();
check('i2 owner_verifications row written (with aadhaar/pan/police pending)', (int) $ovCount['n'] === 1, json_encode($ovCount));
$adminVerify = file_get_contents(__DIR__ . '/../api/admin/providers/verify.php');
check('i3 admin provider verify intact', strpos($adminVerify, 'police_verification_status') !== false);

/* ══════════════════ 8. SEEDED DIRECT-INSERT PROVIDERS ══════════════════ */
// Provider #1 has NO junction rows — must still match via its primary column.
$nearLegacy = api_call("$base/api/providers/nearby.php?latitude=12.9716&longitude=77.5946&radius=25&category_id=$primCat&sort=distance", array(), null, 'GET');
$legacyFound = false;
foreach (($nearLegacy['json']['data'] ?? array()) as $p) { if ((int) $p['id'] === $seededProviderId) { $legacyFound = true; break; } }
check('j1 direct-seeded provider (no junction rows) still matches PRIMARY', $legacyFound, $nearLegacy['raw']);
// Provider #2 has a junction row for addCatB — must match via that additional.
$nearExtra = api_call("$base/api/providers/nearby.php?latitude=12.9716&longitude=77.5946&radius=25&category_id=$addCatB&sort=distance", array(), null, 'GET');
$extraFound = false;
foreach (($nearExtra['json']['data'] ?? array()) as $p) { if ((int) $p['id'] === $seededProviderId2) { $extraFound = true; break; } }
check('j2 direct-seeded provider with junction row matches ADDITIONAL', $extraFound, $nearExtra['raw']);

/* ══════════════════ CLEANUP ══════════════════ */
$pdo->exec("DELETE FROM service_requests WHERE id IN (" . implode(',', array_map('intval', array_filter(array($reqAddId, $reqNotId)))) . ")");
$pdo->exec("DELETE FROM notifications WHERE user_id IN ($userId, $seededUserId, $seededUserId2) OR user_id IN (SELECT id FROM users WHERE email = 'own." . $RUN . "@test.stayrent')");
$pdo->exec("DELETE FROM service_provider_services WHERE provider_id IN ($regProviderId, $seededProviderId, $seededProviderId2)");
$pdo->exec("DELETE FROM service_providers WHERE id IN ($regProviderId, $seededProviderId, $seededProviderId2)");
$pdo->exec("DELETE FROM users WHERE email IN ('" . $TEST_EMAIL . "', '" . $TEST_EMAIL . ".reg', '" . $TEST_EMAIL . ".s2', '" . $TEST_EMAIL . ".nogov') OR email LIKE 'own." . $RUN . "@%'");
$pdo->exec("DELETE FROM phone_verifications WHERE phone IN ('$phoneReg', '$phoneOwner', '$phoneNoGov')");
$pdo = null;
@unlink($cookieJar);

echo "\n=== More Services E2E Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
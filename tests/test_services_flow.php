<?php
/**
 * StayRent — Customer Services Flow E2E test
 * Covers the premium services marketplace:
 *   login -> categories -> nearby providers -> create request -> list -> detail -> cancel
 */
$base = 'http://localhost:8000/api';
$passed = 0;
$failed = 0;

function api_call($url, $opts = array(), $token = null, $method = 'POST') {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json');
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

/* ─── 1. Login as student ─── */
$login = api_call("$base/auth/login.php", array('email' => 'rahul@gmail.com', 'password' => 'Secret@123'));
check('login student', $login['http'] === 200 && !empty($login['json']['data']['token']), $login['raw']);
$token = $login['json']['data']['token'] ?? '';
$userId = $login['json']['data']['user']['id'] ?? null;

/* ─── 2. Categories (public, cached) ─── */
$cats = api_call("$base/services/categories.php", array(), null, 'GET');
$catList = $cats['json']['data'] ?? array();
check('categories list', $cats['http'] === 200 && count($catList) >= 8, 'got ' . count($catList));
check('electrician category present', count(array_filter($catList, function ($c) { return $c['slug'] === 'electrician'; })) === 1);

/* ─── 3. Nearby providers ─── */
$nearby = api_call("$base/providers/nearby.php?latitude=12.9716&longitude=77.5946&radius=50", array(), null, 'GET');
check('nearby providers flat list', $nearby['http'] === 200 && is_array($nearby['json']['data']), $nearby['raw']);
$providers = $nearby['json']['data'] ?? array();
check('electrician provider visible', count(array_filter($providers, function ($p) {
    return isset($p['category']['slug']) && $p['category']['slug'] === 'electrician';
})) >= 1, json_encode($providers));

/* ─── 4. Provider detail ─── */
$firstProvider = $providers[0] ?? null;
$pd = array();
if ($firstProvider) {
    $pd = api_call("$base/providers/detail.php?id=" . $firstProvider['id'], array(), null, 'GET');
    check('provider detail', $pd['http'] === 200 && $pd['json']['success'], $pd['raw']);
} else {
    check('provider detail (skipped, no providers)', false, 'no providers returned');
}

/* ─── 5. Create service request ─── */
$req = array();
if ($firstProvider) {
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $create = api_call("$base/service-requests/create.php", array(
        'category_id' => $firstProvider['category']['id'],
        'title' => 'Electrician service',
        'provider_id' => $firstProvider['id'],
        'scheduled_date' => $tomorrow,
        'scheduled_time' => '10:00:00',
        'address' => 'Test Hostel, 5th Block, Bengaluru',
        'description' => 'E2E test booking',
        'latitude' => 12.9716,
        'longitude' => 77.5946,
    ), $token);
    check('create service request', $create['http'] === 201 && !empty($create['json']['data']['id']), $create['raw']);
    $req = $create['json']['data'];
} else {
    check('create service request (skipped)', false, 'no provider to book');
}
$reqId = $req['id'] ?? null;

/* ─── 6. List my requests (roles: student) ─── */
$list = api_call("$base/service-requests/list.php", array(), $token, 'GET');
$listItems = $list['json']['data']['items'] ?? array();
check('list service requests', $list['http'] === 200 && is_array($listItems), $list['raw']);
check('created request in list', $reqId !== null && in_array((int) $reqId, array_map(function ($r) { return (int) $r['id']; }, $listItems)), 'req ' . $reqId);

/* ─── 7. Detail ─── */
if ($reqId) {
    $detail = api_call("$base/service-requests/detail.php?id=$reqId", array(), $token, 'GET');
    check('request detail', $detail['http'] === 200 && $detail['json']['success'], $detail['raw']);
} else {
    check('request detail (skipped)', false, 'no request id');
}

/* ─── 8. Cancel ─── */
if ($reqId) {
    $cancel = api_call("$base/service-requests/cancel.php", array('id' => $reqId, 'reason' => 'E2E test cleanup'), $token);
    check('cancel request', $cancel['http'] === 200 && $cancel['json']['success'], $cancel['raw']);
} else {
    check('cancel request (skipped)', false, 'no request id');
}

/* ─── 9. Unauthenticated booking blocked ─── */
if ($firstProvider) {
    $anon = api_call("$base/service-requests/create.php", array(
        'category_id' => $firstProvider['category']['id'],
        'title' => 'Anon test',
        'provider_id' => $firstProvider['id'],
        'scheduled_date' => date('Y-m-d', strtotime('+1 day')),
        'scheduled_time' => '11:00:00',
        'address' => 'x',
    ), null);
    check('anon booking blocked', $anon['http'] === 401, $anon['raw']);
} else {
    check('anon booking blocked (skipped)', false, 'no provider');
}

/* ─── 10. Reverse geocode has area/pincode ─── */
$geo = api_call("$base/locations/reverse-geocode.php?lat=12.9716&lng=77.5946", array(), null, 'GET');
$geoData = $geo['json']['data'] ?? array();
check('reverse geocode area+pincode', $geo['http'] === 200 && isset($geoData['area']) && array_key_exists('pincode', $geoData), $geo['raw']);

echo "\n=== Services Flow Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);

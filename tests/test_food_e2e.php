<?php
/**
 * StayRent — Food Module E2E test
 *
 * Customer (JWT) flow:
 *   login -> food category -> nearby (all + new-type filters) -> provider detail
 *   -> subscribe to four_meals plan -> direct order -> my food -> anon blocked
 *
 * Provider portal (session) flow:
 *   login -> food settings (new constants) -> plans -> settings round-trip
 *   -> invalid food_type rejected -> four_meals weekly menu save/delete
 *   -> orders list -> plan with retired meal rejected
 *
 * Cleanup: created subscription/order rows are deleted so the suite is re-runnable.
 */
$base = 'http://localhost:8000';
$passed = 0;
$failed = 0;
$cookieJar = sys_get_temp_dir() . '/svc_food_e2e_' . getmypid() . '.jar';

function api_call($url, $opts = array(), $token = null, $method = 'POST', $jar = null) {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json', 'Accept: application/json');
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    if ($jar) { curl_setopt($ch, CURLOPT_COOKIEJAR, $jar); curl_setopt($ch, CURLOPT_COOKIEFILE, $jar); }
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

/* ══════════════════ CUSTOMER FLOW ══════════════════ */

/* 1. Login as student */
$login = api_call("$base/api/auth/login.php", array('email' => 'rahul@gmail.com', 'password' => 'Secret@123'));
check('student login', $login['http'] === 200 && !empty($login['json']['data']['token']), $login['raw']);
$token = $login['json']['data']['token'] ?? '';
$uid = $login['json']['data']['user']['id'] ?? null;

/* 2. Food category id */
$cats = api_call("$base/api/services/categories.php", array(), null, 'GET');
$foodCat = null;
foreach (($cats['json']['data'] ?? array()) as $c) {
    if (($c['slug'] ?? '') === 'home-cook') { $foodCat = $c; break; }
}
check('home-cook category found', $cats['http'] === 200 && $foodCat !== null, json_encode($cats['json']['data'] ?? null));
$foodCatId = $foodCat['id'] ?? null;

/* 3. Nearby food providers + new-type filters */
$near = api_call("$base/api/providers/nearby.php?latitude=12.9716&longitude=77.5946&radius=25&category_id=$foodCatId&sort=distance", array(), null, 'GET');
$foodProviders = $near['json']['data'] ?? array();
$types = array_map(function ($p) { return $p['food']['food_type'] ?? ''; }, $foodProviders);
check('food providers listed', $near['http'] === 200 && count($foodProviders) >= 3, $near['raw']);
check('has home_kitchen provider', in_array('home_kitchen', $types, true), implode(',', $types));
check('has hotel provider', in_array('hotel', $types, true), implode(',', $types));

$hk = api_call("$base/api/providers/nearby.php?latitude=12.9716&longitude=77.5946&radius=25&category_id=$foodCatId&food_type=home_kitchen", array(), null, 'GET');
check('filter food_type=home_kitchen', ($hk['json']['data'] ?? array()) === array_filter($hk['json']['data'] ?? array(), function ($p) { return ($p['food']['food_type'] ?? '') === 'home_kitchen'; }) && count($hk['json']['data'] ?? array()) === 1, $hk['raw']);

$hot = api_call("$base/api/providers/nearby.php?latitude=12.9716&longitude=77.5946&radius=25&category_id=$foodCatId&food_type=hotel", array(), null, 'GET');
check('filter food_type=hotel', count($hot['json']['data'] ?? array()) === 1 && ($hot['json']['data'][0]['food']['food_type'] ?? '') === 'hotel', $hot['raw']);

$veg = api_call("$base/api/providers/nearby.php?latitude=12.9716&longitude=77.5946&radius=25&category_id=$foodCatId&veg=veg", array(), null, 'GET');
check('filter veg=veg', count($veg['json']['data'] ?? array()) >= 1, $veg['raw']);

/* 4. Provider detail: four_meals plan + four_meals menu + media */
$detail = api_call("$base/api/providers/detail.php?id=17", array(), null, 'GET');
$food = $detail['json']['data']['food'] ?? null;
$fourPlan = null;
foreach (($food['plans'] ?? array()) as $pl) {
    if (in_array('four_meals', $pl['included_meals'] ?? array(), true)) { $fourPlan = $pl; break; }
}
check('detail food bundle', $detail['http'] === 200 && ($food['food_type'] ?? '') === 'home_kitchen' && ($food['food_type_name'] ?? '') === 'Home Kitchen', $detail['raw']);
check('four_meals plan present', $fourPlan !== null, json_encode($food['plans'] ?? null));
check('four_meals menu cell present', !empty($food['menu']['sun']['four_meals']['item_name']), json_encode($food['menu']['sun'] ?? null));
check('food photos present', count($food['media']['food_photo'] ?? array()) >= 1 && count($food['media']['menu_pdf'] ?? array()) >= 1, json_encode($food['media'] ?? null));

/* 5. Subscribe to the four_meals plan */
$sub = array();
if ($fourPlan) {
    $sub = api_call("$base/api/food/subscribe.php", array(
        'plan_id' => $fourPlan['id'],
        'address' => 'Room 204, PG Block C, Koramangala, Bengaluru',
        'latitude' => 12.9716, 'longitude' => 77.5946,
        'start_date' => date('Y-m-d', strtotime('+1 day')),
    ), $token);
    check('subscribe to plan', $sub['http'] === 201 && !empty($sub['json']['data']['id']), $sub['raw']);
}
$subId = $sub['json']['data']['id'] ?? null;

/* 6. Direct order (hotel provider, lunch) */
$order = api_call("$base/api/food/order.php", array(
    'provider_id' => 18,
    'meal' => 'lunch',
    'item_name' => 'Chicken Biryani',
    'quantity' => 2,
    'scheduled_date' => date('Y-m-d', strtotime('+1 day')),
    'scheduled_time' => '13:00:00',
    'address' => 'Room 204, PG Block C, Koramangala, Bengaluru',
    'latitude' => 12.9716, 'longitude' => 77.5946,
), $token);
check('direct food order', $order['http'] === 201 && ($order['json']['data']['amount'] ?? 0) == 440, $order['raw']);
$orderId = $order['json']['data']['id'] ?? null;

/* 7. My food */
$my = api_call("$base/api/food/my.php", array(), $token, 'GET');
$mySubs = $my['json']['data']['subscriptions'] ?? array();
$myOrds = $my['json']['data']['orders'] ?? array();
check('my subscriptions', $subId !== null && in_array((int) $subId, array_map(function ($s) { return (int) $s['id']; }, $mySubs), true), $my['raw']);
check('my orders', $orderId !== null && in_array((int) $orderId, array_map(function ($o) { return (int) $o['id']; }, $myOrds), true), $my['raw']);

/* 8. Anonymous blocked */
$anonSub = api_call("$base/api/food/subscribe.php", array('plan_id' => $fourPlan['id'], 'address' => 'x'));
check('anon subscribe blocked', $anonSub['http'] === 401, $anonSub['raw']);

/* ══════════════════ PROVIDER FLOW ══════════════════ */

/* 9. Login provider */
$pl = api_call("$base/services/api/login.php", array('email' => 'priya.homekitchen@demo.stayrent', 'password' => 'Secret@123'), null, 'POST', $cookieJar);
check('provider login', $pl['http'] === 200 && $pl['json']['success'], $pl['raw']);

/* 10. Settings + constants include new values */
$st = api_call("$base/services/api/food/settings.php", array(), null, 'GET', $cookieJar);
$consts = $st['json']['data']['constants'] ?? array();
check('settings loaded', $st['http'] === 200 && ($st['json']['data']['settings']['food_type'] ?? '') === 'home_kitchen', $st['raw']);
check('constants have 5 types', (($consts['food_types']['home_kitchen'] ?? null) === 'Home Kitchen') && (($consts['food_types']['hotel'] ?? null) === 'Hotel') && count($consts['food_types'] ?? array()) === 5, json_encode($consts['food_types'] ?? null));
check('constants have four_meals', ($consts['meals']['four_meals'] ?? null) === 'Four Meals' && !isset($consts['meals']['evening_snacks']), json_encode($consts['meals'] ?? null));

/* 11. Plans include four_meals plan */
$plans = api_call("$base/services/api/food/plans.php", array(), null, 'GET', $cookieJar);
$hasFour = false;
foreach (($plans['json']['data']['plans'] ?? array()) as $p) {
    if (in_array('four_meals', $p['included_meals'] ?? array(), true)) { $hasFour = true; break; }
}
check('provider plans list with four_meals', $plans['http'] === 200 && $hasFour, $plans['raw']);

/* 12. Settings round-trip (valid new type whitelist) */
$save = api_call("$base/services/api/food/settings.php", array(
    'food_type' => 'home_kitchen', 'meal_preference' => 'both',
    'package_types' => array('weekly', 'monthly'), 'delivery_radius_km' => 12,
), null, 'POST', $cookieJar);
check('settings save (home_kitchen)', $save['http'] === 200 && $save['json']['success'], $save['raw']);

/* 13. Invalid food_type rejected */
$bad = api_call("$base/services/api/food/settings.php", array(
    'food_type' => 'cafe_kitchen', 'meal_preference' => 'both',
    'package_types' => array('weekly'), 'delivery_radius_km' => 5,
), null, 'POST', $cookieJar);
check('invalid food_type rejected', $bad['http'] === 422 && !empty($bad['json']['errors']['food_type']), $bad['raw']);

/* 14. four_meals weekly menu save + delete */
$ms = api_call("$base/services/api/food/menu/save.php", array(
    'day' => 'wed', 'meal' => 'four_meals', 'item_name' => 'E2E Four Meals Special', 'description' => 'E2E',
), null, 'POST', $cookieJar);
check('menu save four_meals', $ms['http'] === 200 && $ms['json']['success'], $ms['raw']);
$menu = api_call("$base/services/api/food/menu.php", array(), null, 'GET', $cookieJar);
check('menu lists four_meals cell', ($menu['json']['data']['menu']['wed']['four_meals']['item_name'] ?? '') === 'E2E Four Meals Special', $menu['raw']);
$md = api_call("$base/services/api/food/menu/delete.php", array('day' => 'wed', 'meal' => 'four_meals'), null, 'POST', $cookieJar);
check('menu delete four_meals', $md['http'] === 200 && $md['json']['success'], $md['raw']);

/* 15. Orders include the new subscription from the customer flow */
$ords = api_call("$base/services/api/food/orders.php", array(), null, 'GET', $cookieJar);
check('provider orders list', $ords['http'] === 200 && is_array($ords['json']['data']['items'] ?? null), $ords['raw']);

/* 16. Plan with retired meal rejected */
$bplan = api_call("$base/services/api/food/plans/save.php", array(
    'plan_name' => 'Retired Meal Test', 'price' => 100, 'duration' => 'weekly',
    'included_meals' => array('evening_snacks'), 'available_days' => array('mon'),
), null, 'POST', $cookieJar);
check('retired evening_snacks rejected', $bplan['http'] === 422 && !empty($bplan['json']['errors']['included_meals']), $bplan['raw']);

/* ══════════════════ CLEANUP ══════════════════ */
$pdo = new PDO('mysql:host=localhost;port=3306;dbname=stayrent;charset=utf8mb4', 'root', '', array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
if ($subId)  $pdo->exec("DELETE FROM food_subscriptions WHERE id = " . (int) $subId);
if ($orderId) $pdo->exec("DELETE FROM food_orders WHERE id = " . (int) $orderId);
$pdo = null;
@unlink($cookieJar);

echo "\n=== Food E2E Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);

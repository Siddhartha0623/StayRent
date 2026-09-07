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

/* ══════════════════ PAYOUT FLOW (P1 regression) ══════════════════ */

/* 17. Wallet baseline for the food provider (before any payout) */
$wal0 = api_call("$base/services/api/wallet/overview.php", array(), null, 'GET', $cookieJar);
$walBase = (float) ($wal0['json']['data']['balance'] ?? 0);
check('food provider wallet baseline readable', $wal0['http'] === 200, $wal0['raw']);

/* 18. Unpaid order cannot be completed / paid out */
$ordP = api_call("$base/api/food/order.php", array(
    'provider_id' => 17,
    'meal' => 'lunch',
    'item_name' => 'Payout Test Combo',
    'quantity' => 1,
    'scheduled_date' => date('Y-m-d', strtotime('+1 day')),
    'address' => 'Room 204, PG Block C, Koramangala, Bengaluru',
    'latitude' => 12.9716, 'longitude' => 77.5946,
), $token);
check('payout order created (unpaid)', $ordP['http'] === 201 && !empty($ordP['json']['data']['id']), $ordP['raw']);
$ordPId = $ordP['json']['data']['id'] ?? null;
$ordPAmt = (float) ($ordP['json']['data']['amount'] ?? 0);

$unpaid = api_call("$base/services/api/food/orders/status.php", array('kind' => 'order', 'id' => $ordPId, 'status' => 'delivered'), null, 'POST', $cookieJar);
check('unpaid order completion rejected (no payout)', $unpaid['http'] === 422, $unpaid['raw']);

$wal1 = api_call("$base/services/api/wallet/overview.php", array(), null, 'GET', $cookieJar);
check('wallet unchanged while unpaid', abs(((float) ($wal1['json']['data']['balance'] ?? 0)) - $walBase) < 0.01, $wal1['raw']);

/* 19. Student pays for the subscription + the payout order */
$txnSub = 'E2EPAYSUB' . mt_rand(100000, 999999);
$paySub = api_call("$base/api/food/pay.php", array('kind' => 'subscription', 'id' => $subId, 'payment_method' => 'upi', 'transaction_id' => $txnSub), $token);
check('student pays subscription', $paySub['http'] === 200 && ($paySub['json']['data']['payment_status'] ?? '') === 'paid', $paySub['raw']);

$txnOrd = 'E2EPAYORD' . mt_rand(100000, 999999);
$payOrd = api_call("$base/api/food/pay.php", array('kind' => 'order', 'id' => $ordPId, 'payment_method' => 'upi', 'transaction_id' => $txnOrd), $token);
check('student pays payout order', $payOrd['http'] === 200 && ($payOrd['json']['data']['payment_status'] ?? '') === 'paid', $payOrd['raw']);

$dup = api_call("$base/api/food/pay.php", array('kind' => 'order', 'id' => $ordPId, 'payment_method' => 'upi'), $token);
check('double payment rejected', $dup['http'] === 422, $dup['raw']);

/* 20. Provider completes both — 10% commission, 90% payout, idempotent */
$compSub = api_call("$base/services/api/food/orders/status.php", array('kind' => 'subscription', 'id' => $subId, 'status' => 'completed'), null, 'POST', $cookieJar);
check('subscription completed (payout)', $compSub['http'] === 200 && $compSub['json']['success'], $compSub['raw']);

$compOrd = api_call("$base/services/api/food/orders/status.php", array('kind' => 'order', 'id' => $ordPId, 'status' => 'delivered'), null, 'POST', $cookieJar);
check('order delivered (payout)', $compOrd['http'] === 200 && $compOrd['json']['success'], $compOrd['raw']);

$wal2 = api_call("$base/services/api/wallet/overview.php", array(), null, 'GET', $cookieJar);
$delta = round(((float) ($wal2['json']['data']['balance'] ?? 0)) - $walBase, 2);
$subAmt = (float) $sub['json']['data']['total_amount'];
$expPayout = round($ordPAmt * 0.9 + $subAmt * 0.9, 2);
check('wallet credited 90% of order + subscription', abs($delta - $expPayout) < 0.01, "delta=$delta expect=$expPayout");

$idem = api_call("$base/services/api/food/orders/status.php", array('kind' => 'order', 'id' => $ordPId, 'status' => 'delivered'), null, 'POST', $cookieJar);
check('repeat completion rejected (idempotent)', $idem['http'] === 422, $idem['raw']);
$wal3 = api_call("$base/services/api/wallet/overview.php", array(), null, 'GET', $cookieJar);
check('no double credit on repeat completion', abs(((float) ($wal3['json']['data']['balance'] ?? 0)) - $wal2['json']['data']['balance']) < 0.01, $wal3['raw']);

/* 21. Commission rows written at exactly 10% */
$pdoC = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
$commStmt = $pdoC->prepare("SELECT source, service_amount, commission_rate, commission_amount FROM commissions WHERE food_order_id = :oid OR food_subscription_id = :sid");
$commStmt->execute(array(':oid' => $ordPId, ':sid' => $subId));
$commRows = array();
foreach ($commStmt->fetchAll(PDO::FETCH_ASSOC) as $r) { $commRows[$r['source']] = $r; }
check('commission rows for order + subscription', isset($commRows['food_order']) && isset($commRows['food_subscription']), json_encode($commRows));
check('order commission exactly 10%', isset($commRows['food_order'])
    && abs((float) $commRows['food_order']['commission_rate'] - 10.0) < 0.001
    && abs((float) $commRows['food_order']['commission_amount'] - round($ordPAmt * 0.1, 2)) < 0.01,
    json_encode($commRows['food_order'] ?? null));
check('subscription commission exactly 10%', isset($commRows['food_subscription'])
    && abs((float) $commRows['food_subscription']['commission_rate'] - 10.0) < 0.001
    && abs((float) $commRows['food_subscription']['commission_amount'] - round($subAmt * 0.1, 2)) < 0.01,
    json_encode($commRows['food_subscription'] ?? null));

/* 22. Unauthorized provider cannot complete this provider's order */
$otherJar = sys_get_temp_dir() . '/svc_food_e2e_other_' . getmypid() . '.jar';
api_call("$base/services/api/login.php", array('email' => 'saffron.hotel@demo.stayrent', 'password' => 'Secret@123'), null, 'POST', $otherJar);
$foreign = api_call("$base/services/api/food/orders/status.php", array('kind' => 'order', 'id' => $ordPId, 'status' => 'delivered'), null, 'POST', $otherJar);
check('other provider cannot complete foreign order', $foreign['http'] === 404 || $foreign['http'] === 403, $foreign['raw']);
@unlink($otherJar);

/* ══════════════════ CLEANUP ══════════════════ */
$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
if ($subId)  $pdo->exec("DELETE FROM food_subscriptions WHERE id = " . (int) $subId);
if ($orderId) $pdo->exec("DELETE FROM food_orders WHERE id = " . (int) $orderId);
if ($ordPId) $pdo->exec("DELETE FROM food_orders WHERE id = " . (int) $ordPId);
$payDel = $pdo->prepare("DELETE FROM payments WHERE transaction_id = :t");
if (isset($txnSub)) $payDel->execute(array(':t' => $txnSub));
if (isset($txnOrd)) $payDel->execute(array(':t' => $txnOrd));
$pdo = null;
@unlink($cookieJar);

echo "\n=== Food E2E Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);

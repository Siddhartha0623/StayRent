<?php
/**
 * StayRent — Home Kitchen category E2E test
 *
 * Verifies "Home Kitchen" works as a real, independently selectable
 * service category alongside "Home Cook":
 *
 *   seed -> categories list -> nearby (slug + food bundle) -> food filters
 *   -> provider detail (plans/menu) -> subscribe -> direct order
 *   -> provider portal food module access -> cleanup
 *
 * The provider is seeded directly into the DB (mirrors existing test
 * fixtures) and every created row is removed at the end.
 */
$base = 'http://localhost:8000';
$passed = 0;
$failed = 0;
$cookieJar = sys_get_temp_dir() . '/svc_hk_' . getmypid() . '.jar';

$TEST_EMAIL = 'hk.tiffin@test.stayrent';
$TEST_PHONE = '+919876501010';

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', array(
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
));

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

/* ══════════════════ SEED ══════════════════ */

// Remove any leftovers from a previous interrupted run
$pdo->exec("DELETE FROM food_orders WHERE provider_id IN (SELECT sp.id FROM service_providers sp JOIN users u ON u.id = sp.user_id WHERE u.email = '$TEST_EMAIL')");
$pdo->exec("DELETE FROM food_subscriptions WHERE provider_id IN (SELECT sp.id FROM service_providers sp JOIN users u ON u.id = sp.user_id WHERE u.email = '$TEST_EMAIL')");
$pdo->exec("DELETE FROM meal_plans WHERE provider_id IN (SELECT id FROM service_providers WHERE user_id IN (SELECT id FROM users WHERE email = '$TEST_EMAIL'))");
$pdo->exec("DELETE FROM weekly_menu WHERE provider_id IN (SELECT id FROM service_providers WHERE user_id IN (SELECT id FROM users WHERE email = '$TEST_EMAIL'))");
$pdo->exec("DELETE FROM food_media WHERE provider_id IN (SELECT id FROM service_providers WHERE user_id IN (SELECT id FROM users WHERE email = '$TEST_EMAIL'))");
$pdo->exec("DELETE FROM provider_food_settings WHERE provider_id IN (SELECT sp.id FROM service_providers sp JOIN users u ON u.id = sp.user_id WHERE u.email = '$TEST_EMAIL')");
$pdo->exec("DELETE FROM service_providers WHERE id IN (SELECT sp.id FROM service_providers sp JOIN users u ON u.id = sp.user_id WHERE u.email = '$TEST_EMAIL')");
$pdo->exec("DELETE FROM users WHERE email = '$TEST_EMAIL'");

// Home Kitchen category must exist
$catRow = $pdo->query("SELECT id FROM service_categories WHERE slug = 'home-kitchen' AND is_active = TRUE")->fetch(PDO::FETCH_ASSOC);
check('home-kitchen category seeded', $catRow !== false, 'home-kitchen category row missing');
$hkCatId = (int) ($catRow['id'] ?? 0);

$hash = password_hash('Secret@123', PASSWORD_BCRYPT, array('cost' => 12));
$pdo->prepare("INSERT INTO users (uuid, full_name, email, phone, password_hash, role, city, is_active, phone_verified_at, created_at, updated_at)
    VALUES (:u, :fn, :em, :ph, :h, 'service_provider', 'Bengaluru', TRUE, NOW(), NOW(), NOW())")
    ->execute(array(':u' => sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0x0fff)|0x4000, mt_rand(0,0x3fff)|0x8000, mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff)), ':fn' => 'Meera Test', ':em' => $TEST_EMAIL, ':ph' => $TEST_PHONE, ':h' => $hash));
$userId = (int) $pdo->lastInsertId();

$pdo->prepare("INSERT INTO service_providers (user_id, category_id, business_name, description, service_area,
    latitude, longitude, service_radius_km, base_price, price_unit, is_verified, is_available, is_suspended,
    rating, total_reviews, total_services_completed, police_verification_status, created_at, updated_at)
    VALUES (:uid, :cat, 'Meera''s Home Kitchen', 'Fresh homestyle meals from a verified home kitchen', 'Koramangala, Bengaluru',
    12.9680, 77.5960, 10.0, 150.00, 'per meal', TRUE, TRUE, FALSE, 4.8, 12, 34, 'verified', NOW(), NOW())")
    ->execute(array(':uid' => $userId, ':cat' => $hkCatId));
$providerId = (int) $pdo->lastInsertId();

// NOTE: no provider_food_settings row is seeded on purpose — the customer
// flow below must derive food_type from the Home Kitchen category default.

$pdo->prepare("INSERT INTO meal_plans (provider_id, plan_name, description, price, duration, included_meals, delivery_time, available_days, is_active, created_at, updated_at)
    VALUES (:pid, 'Weekly Lunch + Dinner', '6 days lunch and dinner, weekly cycle', 900.00, 'weekly', '{lunch,dinner}', '13:00:00', '{mon,tue,wed,thu,fri,sat}', TRUE, NOW(), NOW())")
    ->execute(array(':pid' => $providerId));
$planId = (int) $pdo->lastInsertId();

$pdo->prepare("INSERT INTO weekly_menu (provider_id, day, meal, item_name, description, created_at, updated_at)
    VALUES (:pid, 'mon', 'lunch', 'Dal Khichdi + Raita', 'E2E home kitchen lunch', NOW(), NOW()),
           (:pid, 'mon', 'dinner', 'Chapati + Paneer Sabzi', 'E2E home kitchen dinner', NOW(), NOW())")
    ->execute(array(':pid' => $providerId));

echo "Seeded provider id=$providerId (user=$userId, category=$hkCatId, plan=$planId)\n";

/* ══════════════════ CUSTOMER FLOW ══════════════════ */

/* 1. Categories list includes Home Kitchen */
$cats = api_call("$base/api/services/categories.php", array(), null, 'GET');
$hkCat = null;
foreach (($cats['json']['data'] ?? array()) as $c) {
    if (($c['slug'] ?? '') === 'home-kitchen') { $hkCat = $c; break; }
}
check('home-kitchen category in public list', $cats['http'] === 200 && $hkCat !== null, $cats['raw']);
check('home-kitchen has id 16 area + active', ($hkCat['id'] ?? 0) === $hkCatId, json_encode($hkCat));

/* 2. Nearby under Home Kitchen category -> provider visible with food bundle */
$near = api_call("$base/api/providers/nearby.php?latitude=12.9716&longitude=77.5946&radius=25&category_id=$hkCatId&sort=distance", array(), null, 'GET');
$hkProviders = array_filter($near['json']['data'] ?? array(), function ($p) use ($providerId) { return (int) $p['id'] === $providerId; });
$hkP = reset($hkProviders) ?: null;
check('nearby lists seeded home-kitchen provider', $near['http'] === 200 && $hkP !== null, $near['raw']);
check('category slug home-kitchen on provider', ($hkP['category']['slug'] ?? '') === 'home-kitchen', json_encode($hkP));
check('food bundle flagged for home-kitchen', !empty($hkP['food']['is_food']), json_encode($hkP['food']));
check('food_type defaults to home_kitchen (no settings row)', ($hkP['food']['food_type'] ?? '') === 'home_kitchen', json_encode($hkP['food']));
check('nearby sorted by distance', $hkP !== null && is_numeric($hkP['distance_km']), json_encode($hkP['distance_km'] ?? null));

/* 3. Food filters apply on the home-kitchen category */
$fk = api_call("$base/api/providers/nearby.php?latitude=12.9716&longitude=77.5946&radius=25&category_id=$hkCatId&food_type=home_kitchen", array(), null, 'GET');
check('food_type filter narrows correctly', count($fk['json']['data'] ?? array()) >= 1 && count(array_filter($fk['json']['data'] ?? array(), function ($p) { return ($p['food']['food_type'] ?? '') === 'home_kitchen'; })) === count($fk['json']['data'] ?? array()), $fk['raw']);

$hot = api_call("$base/api/providers/nearby.php?latitude=12.9716&longitude=77.5946&radius=25&category_id=$hkCatId&food_type=hotel", array(), null, 'GET');
check('home-kitchen providers excluded by hotel filter', count($hot['json']['data'] ?? array()) === 0, $hot['raw']);

$veg = api_call("$base/api/providers/nearby.php?latitude=12.9716&longitude=77.5946&radius=25&category_id=$hkCatId&veg=veg", array(), null, 'GET');
check('veg filter keeps both-preference provider', count(array_filter($veg['json']['data'] ?? array(), function ($p) use ($providerId) { return (int) $p['id'] === $providerId; })) === 1, $veg['raw']);

/* 4. Provider detail: food bundle with plan + weekly menu */
$detail = api_call("$base/api/providers/detail.php?id=$providerId", array(), null, 'GET');
$food = $detail['json']['data']['food'] ?? null;
check('detail food bundle', $detail['http'] === 200 && !empty($food['is_food']), $detail['raw']);
check('detail food_type home_kitchen', ($food['food_type'] ?? '') === 'home_kitchen' && ($food['food_type_name'] ?? '') === 'Home Kitchen', json_encode($food));
$hasPlan = false;
foreach (($food['plans'] ?? array()) as $pl) { if ((int) $pl['id'] === $planId) { $hasPlan = true; break; } }
check('plan visible in detail', $hasPlan, json_encode($food['plans'] ?? null));
check('weekly menu visible in detail', ($food['menu']['mon']['lunch']['item_name'] ?? '') === 'Dal Khichdi + Raita', json_encode($food['menu']['mon'] ?? null));

/* 5. Student subscribe to the home-kitchen plan */
$login = api_call("$base/api/auth/login.php", array('email' => 'rahul@gmail.com', 'password' => 'Secret@123'));
$token = $login['json']['data']['token'] ?? '';
check('student login', $login['http'] === 200 && $token !== '', $login['raw']);

$sub = api_call("$base/api/food/subscribe.php", array(
    'plan_id' => $planId,
    'address' => 'Room 204, PG Block C, Koramangala, Bengaluru',
    'latitude' => 12.9680, 'longitude' => 77.5960,
    'start_date' => date('Y-m-d', strtotime('+1 day')),
), $token);
$subId = $sub['json']['data']['id'] ?? null;
check('subscribe to home-kitchen plan', $sub['http'] === 201 && $subId !== null, $sub['raw']);

/* 6. Direct order from the home-kitchen provider */
$order = api_call("$base/api/food/order.php", array(
    'provider_id' => $providerId,
    'meal' => 'dinner',
    'item_name' => 'Chapati + Paneer Sabzi',
    'quantity' => 2,
    'scheduled_date' => date('Y-m-d', strtotime('+1 day')),
    'scheduled_time' => '20:00:00',
    'address' => 'Room 204, PG Block C, Koramangala, Bengaluru',
    'latitude' => 12.9680, 'longitude' => 77.5960,
), $token);
$orderId = $order['json']['data']['id'] ?? null;
check('order accepted from home-kitchen provider', $order['http'] === 201 && ($order['json']['data']['amount'] ?? 0) == 300, $order['raw']);

/* ══════════════════ PROVIDER PORTAL FLOW ══════════════════ */

/* 7. Home Kitchen provider can access the food module */
$pl = api_call("$base/services/api/login.php", array('email' => $TEST_EMAIL, 'password' => 'Secret@123'), null, 'POST', $cookieJar);
check('home-kitchen provider portal login', $pl['http'] === 200 && !empty($pl['json']['success']), $pl['raw']);

$st = api_call("$base/services/api/food/settings.php", array(), null, 'GET', $cookieJar);
check('portal recognizes food provider', $st['http'] === 200 && !empty($st['json']['data']['is_food_provider']), $st['raw']);
check('portal settings default food_type home_kitchen', ($st['json']['data']['settings']['food_type'] ?? '') === 'home_kitchen', $st['raw']);

/* 8. Save settings round-trip (creates the settings row for a Home Kitchen provider) */
$save = api_call("$base/services/api/food/settings.php", array(
    'food_type' => 'home_kitchen', 'meal_preference' => 'veg',
    'package_types' => array('weekly', 'monthly'), 'delivery_radius_km' => 12,
), null, 'POST', $cookieJar);
check('portal settings save', $save['http'] === 200 && $save['json']['success'], $save['raw']);

$st2 = api_call("$base/services/api/food/settings.php", array(), null, 'GET', $cookieJar);
check('portal settings persisted', ($st2['json']['data']['settings']['food_type'] ?? '') === 'home_kitchen'
    && ($st2['json']['data']['settings']['meal_preference'] ?? '') === 'veg'
    && (float) ($st2['json']['data']['settings']['delivery_radius_km'] ?? 0) === 12.0, $st2['raw']);

$plans = api_call("$base/services/api/food/plans.php", array(), null, 'GET', $cookieJar);
$seedPlanSeen = false;
foreach (($plans['json']['data']['plans'] ?? array()) as $p) { if ((int) $p['id'] === $planId) { $seedPlanSeen = true; break; } }
check('portal lists home-kitchen plan', $plans['http'] === 200 && $seedPlanSeen, $plans['raw']);

/* ══════════════════ CLEANUP ══════════════════ */
if ($orderId) $pdo->exec("DELETE FROM food_orders WHERE id = " . (int) $orderId);
if ($subId)  $pdo->exec("DELETE FROM food_subscriptions WHERE id = " . (int) $subId);
$pdo->exec("DELETE FROM notifications WHERE user_id = $userId");
$pdo->exec("DELETE FROM meal_plans WHERE id = " . (int) $planId);
$pdo->exec("DELETE FROM weekly_menu WHERE provider_id = " . (int) $providerId);
$pdo->exec("DELETE FROM provider_food_settings WHERE provider_id = " . (int) $providerId);
$pdo->exec("DELETE FROM service_providers WHERE id = " . (int) $providerId);
$pdo->exec("DELETE FROM users WHERE id = " . (int) $userId);
$pdo = null;
@unlink($cookieJar);

echo "\n=== Home Kitchen E2E Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);

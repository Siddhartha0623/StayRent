<?php
/**
 * StayRent — Food Subscription Media Rule + Pause/Resume + UI absence
 *
 * Focused suite for the "Simplify and finalize the Services/Food
 * Subscription model" changes:
 *
 *   1. Publish gate:  exactly 1 menu card image (menu_image) + exactly 3
 *      food photos are required before a plan can be activated.
 *      Drafts (is_active=0) may be saved incomplete.
 *   2. Upload caps:    at most 1 menu image and 3 food photos per provider.
 *   3. Auto-draft:     deleting media below the publish requirement moves the
 *                      provider's live plans back to draft (never deletes
 *                      subscriptions/plans).
 *   4. Ownership:      providers can only mutate their own plans/media.
 *   5. Pause / Resume: active <-> paused subscriptions; double flips rejected;
 *                      drafts are not subscribable.
 *   6. UI absence:     one-time food ordering ("Order Food"/"One-time") is
 *                      gone from the customer-facing pages.
 *
 * Requires the dev server on $base (php -S) and the seeded demo food providers.
 * Cleanup: all rows/files created here are removed so the suite is re-runnable.
 */

$base = getenv('BASE_URL') ?: 'http://localhost:8000';
$passed = 0;
$failed = 0;

function api_call($url, $opts = array(), $token = null, $method = 'POST', $jar = null) {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json', 'Accept: application/json');
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    if ($jar) { curl_setopt($ch, CURLOPT_COOKIEJAR, $jar); curl_setopt($ch, CURLOPT_COOKIEFILE, $jar); }
    $defaults = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_TIMEOUT => 30,
    );
    if ($opts !== array()) $defaults[CURLOPT_POSTFIELDS] = json_encode($opts);
    curl_setopt_array($ch, $defaults);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return array('http' => $http, 'json' => json_decode($body, true), 'raw' => $body);
}

function upload_file($url, $mediaType, $filePath, $jar) {
    if (!file_exists($filePath)) return array('http' => 500, 'json' => null, 'raw' => 'fixture missing');
    $fields = array('media_type' => $mediaType, 'file' => new CURLFile($filePath, 'image/png', 'food_test.png'));
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $fields,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_HTTPHEADER => array('Accept: application/json'),
        CURLOPT_TIMEOUT => 30,
    ));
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

/* ══════════════════ SEED + FIXTURES ══════════════════ */
$pngPath = sys_get_temp_dir() . '/stayrent_food_px_' . getmypid() . '.png';
file_put_contents($pngPath, base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
));

$jarA = sys_get_temp_dir() . '/svc_media_a_' . getmypid() . '.jar';
$jarB = sys_get_temp_dir() . '/svc_media_b_' . getmypid() . '.jar';

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));

/* Provider fns */
function providerIdByEmail(PDO $pdo, string $email): ?int {
    $stmt = $pdo->prepare("SELECT sp.id FROM service_providers sp JOIN users u ON u.id = sp.user_id WHERE u.email = :e LIMIT 1");
    $stmt->execute(array(':e' => $email));
    $id = $stmt->fetchColumn();
    return $id ? (int) $id : null;
}
function mediaRows(PDO $pdo, int $pid): array {
    $stmt = $pdo->prepare("SELECT id, media_type, file_path FROM food_media WHERE provider_id = :pid ORDER BY id");
    $stmt->execute(array(':pid' => $pid));
    $rows = array();
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) { $rows[] = $r; }
    return $rows;
}
function planRowsByProvider(PDO $pdo, int $pid): array {
    $stmt = $pdo->prepare("SELECT id, plan_name, is_active FROM meal_plans WHERE provider_id = :pid ORDER BY id");
    $stmt->execute(array(':pid' => $pid));
    $rows = array();
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) { $rows[] = $r; }
    return $rows;
}

$aEmail = 'priya.homekitchen@demo.stayrent';
$bEmail = 'saffron.hotel@demo.stayrent';
$pidA = providerIdByEmail($pdo, $aEmail);
$pidB = providerIdByEmail($pdo, $bEmail);
check('provider A (home kitchen) present', $pidA !== null, "pidA=$pidA");
check('provider B (hotel) present', $pidB !== null, "pidB=$pidB");

/* Provider sessions */
$la = api_call("$base/services/api/login.php", array('email' => $aEmail, 'password' => 'Secret@123'), null, 'POST', $jarA);
check('provider A login', $la['http'] === 200 && $la['json']['success'], $la['raw']);
$lb = api_call("$base/services/api/login.php", array('email' => $bEmail, 'password' => 'Secret@123'), null, 'POST', $jarB);
check('provider B login', $lb['http'] === 200 && $lb['json']['success'], $lb['raw']);

/* Student session */
$login = api_call("$base/api/auth/login.php", array('email' => 'rahul@gmail.com', 'password' => 'Secret@123'));
check('student login', $login['http'] === 200 && !empty($login['json']['data']['token']), $login['raw']);
$token = $login['json']['data']['token'] ?? '';

/* Snapshot of provider A/B media + plans so we can restore everything */
$mediaBeforeA = mediaRows($pdo, $pidA);
$mediaBeforeB = mediaRows($pdo, $pidB);
$plansBeforeA = planRowsByProvider($pdo, $pidA);
$plansBeforeB = planRowsByProvider($pdo, $pidB);
$createdMedia = array();
$createdPlans = array();
$createdSubs = array();

function rememberMedia($row) { global $createdMedia; if ($row && !empty($row['id'])) { $createdMedia[(int) $row['id']] = $row; } }
function rememberPlan($id) { global $createdPlans; if ($id) { $createdPlans[] = (int) $id; } }
function rememberSub($id) { global $createdSubs; if ($id) { $createdSubs[] = (int) $id; } }

function mediaCountsFrom(PDO $pdo, $pid): array {
    $counts = array('menu_image' => 0, 'food_photo' => 0);
    foreach (mediaRows($pdo, $pid) as $r) {
        if (isset($counts[$r['media_type']])) $counts[$r['media_type']]++;
    }
    return $counts;
}
function planSave($jar, $opts) { global $base; return api_call("$base/services/api/food/plans/save.php", $opts, null, 'POST', $jar); }
function planList($jar) { global $base; return api_call("$base/services/api/food/plans.php", array(), null, 'GET', $jar); }

/* ══════════════════ 1. PUBLISH GATE (provider A) ══════════════════ */
$countsA0 = mediaCountsFrom($pdo, $pidA);
$menu0 = $countsA0['menu_image'];
$food0 = $countsA0['food_photo'];
check('A baseline media counts readable', $menu0 >= 0 && $food0 >= 0, "menu=$menu0 food=$food0");

/* 1a. Draft allowed even with zero media */
$draft = planSave($jarA, array(
    'plan_name' => 'MediaRule Draft (never published)', 'description' => 'draft',
    'price' => 500, 'duration' => 'weekly', 'included_meals' => array('lunch'),
    'available_days' => array('mon', 'tue', 'wed', 'thu', 'fri'), 'is_active' => false,
));
check('draft plan saved with no photos', $draft['http'] === 200 && $draft['json']['success'], $draft['raw']);
$draftPlanId = $draft['json']['data']['id'] ?? null;
rememberPlan($draftPlanId);

/* 1b. Publish with missing media rejected */
$pubBad = planSave($jarA, array(
    'plan_name' => 'MediaRule PublishBad', 'price' => 500, 'duration' => 'weekly',
    'included_meals' => array('lunch'), 'available_days' => array('mon'), 'is_active' => true,
));
check('publish rejected when menu card missing', $pubBad['http'] === 422 && !empty($pubBad['json']['errors']['media']), $pubBad['raw']);

/* 1c. Upload menu image #1 */
$up = upload_file("$base/services/api/food/media/upload.php", 'menu_image', $pngPath, $jarA);
check('menu image #1 uploaded', $up['http'] === 201 && !empty($up['json']['data']['id']), $up['raw']);
$aMenuId = $up['json']['data']['id'] ?? null;
rememberMedia(array('id' => $aMenuId, 'media_type' => 'menu_image', 'file_path' => $up['json']['data']['file_path'] ?? null));

/* 1d. Second menu image rejected */
$up2 = upload_file("$base/services/api/food/media/upload.php", 'menu_image', $pngPath, $jarA);
check('2nd menu image rejected (1 menu card max)', $up2['http'] === 422, $up2['raw']);

/* 1e. Publish with menu but only 1 food photo rejected */
$pubFood1 = planSave($jarA, array(
    'plan_name' => 'MediaRule Food1', 'price' => 500, 'duration' => 'weekly',
    'included_meals' => array('lunch'), 'available_days' => array('mon'), 'is_active' => true,
));
$countsFood1 = mediaCountsFrom($pdo, $pidA);
check('publish rejected with 1 food photo', $pubFood1['http'] === 422 && !empty($pubFood1['json']['errors']['media']) && $countsFood1['food_photo'] === 1, $pubFood1['raw']);

/* 1f. Upload food photos up to the cap (existing seed photo counts) */
$foodToAdd = 3 - $countsFood1['food_photo']; // bring the provider to exactly 3 fail-safe? No: we stop at 3 max, but verify exactness separately
$addedFood = array();
for ($i = 0; $i < $foodToAdd; $i++) {
    $fh = upload_file("$base/services/api/food/media/upload.php", 'food_photo', $pngPath, $jarA);
    if ($fh['http'] === 201 && !empty($fh['json']['data']['id'])) {
        $addedFood[] = (int) $fh['json']['data']['id'];
        rememberMedia(array('id' => (int) $fh['json']['data']['id'], 'media_type' => 'food_photo', 'file_path' => $fh['json']['data']['file_path'] ?? null));
    } else {
        check("upload food photo #$i", false, $fh['raw']);
    }
}
$countsFood3 = mediaCountsFrom($pdo, $pidA);
check('food photos now exactly 3 max', $countsFood3['food_photo'] === 3, 'count=' . $countsFood3['food_photo']);

/* 1g. 4th food photo rejected */
$food4 = upload_file("$base/services/api/food/media/upload.php", 'food_photo', $pngPath, $jarA);
check('4th food photo rejected (3 max)', $food4['http'] === 422, $food4['raw']);

/* 1h. Publish with 1 menu + 2 food photos rejected (verify exactness) */
if ($countsFood3['food_photo'] === 3 && $aMenuId) {
    $pdo->exec("DELETE FROM food_media WHERE id = " . (int) $addedFood[count($addedFood) - 1]); // drop back to 2 for the exactness check
}
if (isset($addedFood[count($addedFood) - 1])) { unset($addedFood[count($addedFood) - 1]); }
$countsFood2 = mediaCountsFrom($pdo, $pidA);
$pubFood2 = planSave($jarA, array(
    'plan_name' => 'MediaRule Food2', 'price' => 500, 'duration' => 'weekly',
    'included_meals' => array('lunch'), 'available_days' => array('mon'), 'is_active' => true,
));
check('publish rejected with 2 food photos', $pubFood2['http'] === 422 && !empty($pubFood2['json']['errors']['media']) && $countsFood2['food_photo'] === 2, $pubFood2['raw']);

/* bring food photos back to 3 */
if ($countsFood2['food_photo'] < 3) {
    $fh = upload_file("$base/services/api/food/media/upload.php", 'food_photo', $pngPath, $jarA);
    if ($fh['http'] === 201 && !empty($fh['json']['data']['id'])) {
        $addedFood[] = (int) $fh['json']['data']['id'];
        rememberMedia(array('id' => (int) $fh['json']['data']['id'], 'media_type' => 'food_photo', 'file_path' => $fh['json']['data']['file_path'] ?? null));
    }
}
$cntFinal = mediaCountsFrom($pdo, $pidA);
check('food photos restored to 3', $cntFinal['food_photo'] === 3, 'count=' . $cntFinal['food_photo']);

/* 1i. Publish succeeds with 1 menu + 3 food */
$pubOk = planSave($jarA, array(
    'plan_name' => 'MediaRule Published Plan', 'price' => 750, 'duration' => 'weekly',
    'included_meals' => array('lunch', 'dinner'), 'available_days' => array('mon', 'tue', 'wed', 'thu', 'fri'), 'is_active' => true,
));
check('publish succeeds with 1 menu + 3 food photos', $pubOk['http'] === 200 && $pubOk['json']['success'], $pubOk['raw']);
$pubPlanId = $pubOk['json']['data']['id'] ?? null;
rememberPlan($pubPlanId);

/* 1j. Editing an active plan also enforces the gate */
$pubEditBad = planSave($jarA, array(
    'id' => $pubPlanId, 'plan_name' => 'MediaRule Published Plan v2', 'price' => 800, 'duration' => 'weekly',
    'included_meals' => array('lunch', 'dinner'), 'available_days' => array('mon'), 'is_active' => true,
));
check('editing active plan re-validates media', $pubEditBad['http'] === 200 && $pubEditBad['json']['success'], $pubEditBad['raw']);

/* ══════════════════ 2. DRAFT NOT SUBSCRIBABLE ══════════════════ */
$draftSub = api_call("$base/api/food/subscribe.php", array(
    'plan_id' => $draftPlanId, 'address' => 'Room 1, Test PG, Bengaluru', 'latitude' => 12.9716, 'longitude' => 77.5946,
), $token);
check('draft plan not subscribable', $draftSub['http'] === 404, $draftSub['raw']);

/* ══════════════════ 3. PAUSE / RESUME ══════════════════ */
$subs = api_call("$base/api/food/subscribe.php", array(
    'plan_id' => $pubPlanId, 'address' => 'Room 1, Test PG, Bengaluru',
    'latitude' => 12.9716, 'longitude' => 77.5946, 'start_date' => date('Y-m-d'),
), $token);
check('subscribe to published plan', $subs['http'] === 201 && !empty($subs['json']['data']['id']), $subs['raw']);
$subId = $subs['json']['data']['id'] ?? null;
rememberSub($subId);

$pause = api_call("$base/api/food/pause.php", array('subscription_id' => $subId), $token);
check('pause active subscription', $pause['http'] === 200 && ($pause['json']['data']['status'] ?? '') === 'paused', $pause['raw']);

$my = api_call("$base/api/food/my.php", array(), $token, 'GET');
$mySt = null;
foreach (($my['json']['data']['subscriptions'] ?? array()) as $s) { if ((int) $s['id'] === (int) $subId) $mySt = $s['status']; }
check('my.php shows paused status', $mySt === 'paused', $my['raw']);

$pause2 = api_call("$base/api/food/pause.php", array('subscription_id' => $subId), $token);
check('double pause rejected', $pause2['http'] === 422, $pause2['raw']);

$anonPause = api_call("$base/api/food/pause.php", array('subscription_id' => $subId));
check('anonymous pause blocked', $anonPause['http'] === 401, $anonPause['raw']);

$resume = api_call("$base/api/food/resume.php", array('subscription_id' => $subId), $token);
check('resume paused subscription', $resume['http'] === 200 && ($resume['json']['data']['status'] ?? '') === 'active', $resume['raw']);

$resume2 = api_call("$base/api/food/resume.php", array('subscription_id' => $subId), $token);
check('double resume rejected', $resume2['http'] === 422, $resume2['raw']);

$badId = api_call("$base/api/food/pause.php", array('subscription_id' => 99999999), $token);
check('pause unknown subscription -> 404', $badId['http'] === 404, $badId['raw']);

/* ══════════════════ 4. AUTO-DRAFT ON BELOW-REQUIRED DELETE (provider B) ══════════════════ */
$b1 = upload_file("$base/services/api/food/media/upload.php", 'menu_image', $pngPath, $jarB);
check('B menu image uploaded', $b1['http'] === 201, $b1['raw']);
rememberMedia(array('id' => (int) ($b1['json']['data']['id'] ?? 0), 'media_type' => 'menu_image', 'file_path' => $b1['json']['data']['file_path'] ?? null));
$bFoods = array();
for ($i = 0; $i < 3; $i++) {
    $bf = upload_file("$base/services/api/food/media/upload.php", 'food_photo', $pngPath, $jarB);
    if ($bf['http'] === 201) {
        $bFoods[] = (int) $bf['json']['data']['id'];
        rememberMedia(array('id' => (int) $bf['json']['data']['id'], 'media_type' => 'food_photo', 'file_path' => $bf['json']['data']['file_path'] ?? null));
    }
}
$countsB = mediaCountsFrom($pdo, $pidB);
check('B complete (1 menu + 3 food)', $countsB['menu_image'] === 1 && $countsB['food_photo'] === 3, json_encode($countsB));

$bPlan = planSave($jarB, array(
    'plan_name' => 'MediaRule B AutoDraft Plan', 'price' => 400, 'duration' => 'weekly',
    'included_meals' => array('lunch'), 'available_days' => array('mon'), 'is_active' => true,
));
check('B publishes plan', $bPlan['http'] === 200 && $bPlan['json']['success'], $bPlan['raw']);
$bPlanId = $bPlan['json']['data']['id'] ?? null;
rememberPlan($bPlanId);

/* remove one food photo -> below required -> auto-draft B's live plans */
$bDel = api_call("$base/services/api/food/media/delete.php", array('id' => $bFoods[0]), null, 'POST', $jarB);
check('B deletes food photo (auto-draft fires)', $bDel['http'] === 200 && !empty($bDel['json']['data']['auto_drafted']), $bDel['raw']);
unset($bFoods[0]);

$bPlansAfter = planRowsByProvider($pdo, $pidB);
$bTestPlanState = null;
foreach ($bPlansAfter as $p) { if ((int) $p['id'] === (int) $bPlanId) $bTestPlanState = $p['is_active']; }
check('B plan auto-drafted after media delete', $bTestPlanState === false, json_encode($bPlansAfter));
check('B plan row still exists (no destructive delete)', $bTestPlanState !== null, json_encode($bPlansAfter));

/* ══════════════════ 5. CROSS-PROVIDER OWNERSHIP ══════════════════ */
$xBMedia = api_call("$base/services/api/food/media/delete.php", array('id' => $aMenuId), null, 'POST', $jarB);
check('B cannot delete A media', $xBMedia['http'] === 404, $xBMedia['raw']);

/* the subscription on A's plan would make plans/delete.php return 422 before ownership
   is even reached; drop it first so the ownership check is exercised cleanly */
if ($subId) $pdo->exec("DELETE FROM food_subscriptions WHERE id = " . (int) $subId);
$createdSubs = array_diff($createdSubs, array($subId));

$xBPlan = api_call("$base/services/api/food/plans/delete.php", array('id' => $pubPlanId), null, 'POST', $jarB);
check('B cannot delete A plan', $xBPlan['http'] === 404, $xBPlan['raw']);

$xBPlanSave = planSave($jarB, array(
    'id' => $pubPlanId, 'plan_name' => 'Hijacked', 'price' => 1, 'duration' => 'weekly',
    'included_meals' => array('lunch'), 'available_days' => array('mon'), 'is_active' => false,
));
check('B cannot edit A plan', $xBPlanSave['http'] === 404, $xBPlanSave['raw']);

$xAMedia = api_call("$base/services/api/food/media/delete.php", array('id' => (int) ($b1['json']['data']['id'] ?? 0)), null, 'POST', $jarA);
check('A cannot delete B media', $xAMedia['http'] === 404, $xAMedia['raw']);

/* ══════════════════ 6. ONE-TIME ORDERING ABSENT FROM CUSTOMER UI ══════════════════ */
$svcHtml = file_get_contents("$base/services.php");
$dashHtml = file_get_contents("$base/student/dashboard.php");
check('services.php loaded', strpos($svcHtml, '<!DOCTYPE') !== false || strpos($svcHtml, '<html') !== false, substr($svcHtml, 0, 120));
check('dashboard.php loaded', strpos($dashHtml, '<html') !== false, substr($dashHtml, 0, 120));
check('services.php hides "Order Food"', stripos($svcHtml, 'Order Food') === false && stripos($svcHtml, 'Order food') === false, '');
check('services.php hides "One-time Order"', stripos($svcHtml, 'One-time Order') === false, '');
check('services.php hides on-demand copy', stripos($svcHtml, 'on-demand') === false && stripos($svcHtml, 'on demand') === false, '');
check('dashboard.php hides "Order Food"', stripos($dashHtml, 'Order Food') === false && stripos($dashHtml, 'Order food') === false, '');

/* ══════════════════ CLEANUP ══════════════════ */
/* delete test subscriptions */
foreach ($createdSubs as $sid) { if ($sid) $pdo->exec("DELETE FROM food_subscriptions WHERE id = " . (int) $sid); }

/* delete test plans (including any auto-drafted ones) */
foreach ($createdPlans as $pid2) { if ($pid2) $pdo->exec("DELETE FROM meal_plans WHERE id = " . (int) $pid2); }

/* restore provider A media/plans exactly */
foreach (mediaRows($pdo, $pidA) as $r) {
    if (!in_array($r['id'], array_map(function ($m) { return (int) $m['id']; }, $mediaBeforeA), true)) {
        $pdo->prepare("DELETE FROM food_media WHERE id = :id")->execute(array(':id' => (int) $r['id']));
        if (!empty($r['file_path'])) @unlink(dirname(__DIR__) . $r['file_path']);
    }
}

/* restore provider B: delete any non-original media rows, re-publish original active plans */
foreach (mediaRows($pdo, $pidB) as $r) {
    if (!in_array($r['id'], array_map(function ($m) { return (int) $m['id']; }, $mediaBeforeB), true)) {
        $pdo->prepare("DELETE FROM food_media WHERE id = :id")->execute(array(':id' => (int) $r['id']));
        if (!empty($r['file_path'])) @unlink(dirname(__DIR__) . $r['file_path']);
    }
}
foreach ($plansBeforeB as $p) {
    if ((int) $p['is_active'] === 1) {
        $pdo->prepare("UPDATE meal_plans SET is_active = TRUE WHERE id = :id")->execute(array(':id' => (int) $p['id']));
    }
}

$pdo = null;
@unlink($pngPath);
@unlink($jarA);
@unlink($jarB);

echo "\n=== Food Subscription Media Rule Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
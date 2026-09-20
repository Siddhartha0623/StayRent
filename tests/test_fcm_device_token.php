<?php
/**
 * StayRent - Device FCM Token Endpoint Test (P2-08)
 *
 * Exercises api/devices/token.php against a live server:
 *   1. POST registers a device token for an authenticated user
 *   2. Ownership is derived from the JWT user, never the client
 *   3. Same token re-registered by another user reassigns ownership (upsert)
 *   4. A user can hold only one token per (platform, app); newest wins
 *   5. Validation: missing token / bad platform / bad app -> 4xx
 *   6. Auth is mandatory -> 401 without a token
 *   7. DELETE removes the caller's own token only (never another user's)
 *   8. DB cleanup after test
 *
 * Usage:  php tests/test_fcm_device_token.php   (BASE_URL override ok)
 */

$base = getenv('BASE_URL') ?: 'http://127.0.0.1:8000';
$base = rtrim($base, '/');

$passed = 0;
$failed = 0;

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
    else { $failed++; echo "FAIL: $label -- " . ($detail !== '' ? $detail : '') . "\n"; }
}

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
function dbq($sql, $params = array()) { global $pdo; $st = $pdo->prepare($sql); $st->execute($params); return $st; }

function registerUser(array $fields): array {
    global $base;
    $phone = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
    $s = api_call("$base/api/auth/send-otp.php", array('phone' => $phone));
    $otp = $s['json']['data']['dev_otp'] ?? '';
    if ($otp === '') return array('error' => 'no dev_otp: ' . $s['raw']);
    api_call("$base/api/auth/verify-otp.php", array('phone' => $phone, 'otp' => $otp));
    $r = api_call("$base/api/auth/register.php", array_merge($fields, array('phone' => $phone, 'otp' => $otp)));
    if ($r['http'] < 200 || $r['http'] >= 300) return array('error' => $r['raw']);
    return $r['json']['data'];
}

function cleanupTokens(array $userIds, array $tokens): void {
    foreach ($userIds as $uid) dbq("DELETE FROM device_tokens WHERE user_id = ?", array($uid));
    foreach ($tokens as $t) dbq("DELETE FROM device_tokens WHERE token = ?", array($t));
}

$RUN = 'dt_' . substr((string) time(), -9) . mt_rand(10, 99);
echo "StayRent FCM device-token endpoint -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* ─── Setup: two users ─── */
$student = registerUser(array('full_name' => 'DT Student', 'email' => "dts_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'student'));
$owner   = registerUser(array('full_name' => 'DT Owner', 'email' => "dto_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
check('student registered', !isset($student['error']), $student['error'] ?? '');
check('owner registered', !isset($owner['error']), $owner['error'] ?? '');
if (isset($student['error']) || isset($owner['error'])) { echo "Cannot continue.\n"; exit(1); }

$studentId = (int) $student['user']['id'];
$ownerId   = (int) $owner['user']['id'];
$studentToken = $student['token'];
$ownerToken   = $owner['token'];

$tokens = array();  // for cleanup
$tok1 = "fcm-test-{$RUN}-a:APA91bAAAAAAAAAAAAAAAAAAAAAAA111";
$tok2 = "fcm-test-{$RUN}-b:APA91bBBBBBBBBBBBBBBBBBBBBBBBB222";
$tok3 = "fcm-test-{$RUN}-c:APA91bCCCCCCCCCCCCCCCCCCCCCCCCCC333";
$tokens = array($tok1, $tok2, $tok3);

/* ─── 1. Auth required ─── */
$noAuth = api_call("$base/api/devices/token.php", array('token' => $tok1, 'platform' => 'android', 'app' => 'student'));
check('POST without auth -> 401', $noAuth['http'] === 401, 'http=' . $noAuth['http'] . ' raw=' . $noAuth['raw']);

/* ─── 2. Validation ─── */
$badPlat = api_call("$base/api/devices/token.php", array('token' => $tok1, 'platform' => 'windows', 'app' => 'student'), $studentToken);
check('POST bad platform -> 4xx', $badPlat['http'] >= 400 && $badPlat['http'] < 500, 'http=' . $badPlat['http'] . ' raw=' . $badPlat['raw']);

$badApp = api_call("$base/api/devices/token.php", array('token' => $tok1, 'platform' => 'android', 'app' => 'admin'), $studentToken);
check('POST bad app -> 4xx', $badApp['http'] >= 400 && $badApp['http'] < 500, 'http=' . $badApp['http'] . ' raw=' . $badApp['raw']);

$noTok = api_call("$base/api/devices/token.php", array('platform' => 'android', 'app' => 'student'), $studentToken);
check('POST missing token -> 4xx', $noTok['http'] >= 400 && $noTok['http'] < 500, 'http=' . $noTok['http'] . ' raw=' . $noTok['raw']);

/* ─── 3. Registration ─── */
$reg = api_call("$base/api/devices/token.php", array('token' => $tok1, 'platform' => 'android', 'app' => 'student'), $studentToken);
check('POST register -> 2xx', $reg['http'] >= 200 && $reg['http'] < 300, 'http=' . $reg['http'] . ' raw=' . $reg['raw']);
check('POST register success flag', ($reg['json']['success'] ?? false) === true);
check('POST register echoes platform/app', ($reg['json']['data']['platform'] ?? '') === 'android' && ($reg['json']['data']['app'] ?? '') === 'student');

$row = dbq("SELECT user_id, platform, app FROM device_tokens WHERE token = ?", array($tok1))->fetch();
check('DB row owned by student', $row && (int) $row['user_id'] === $studentId, print_r($row, true));
check('DB row platform/app stored', $row && $row['platform'] === 'android' && $row['app'] === 'student');

/* ─── 4. Same token re-registered by owner -> ownership reassigned ─── */
$reassign = api_call("$base/api/devices/token.php", array('token' => $tok1, 'platform' => 'android', 'app' => 'owner'), $ownerToken);
check('POST reassign same token -> 2xx', $reassign['http'] >= 200 && $reassign['http'] < 300, 'http=' . $reassign['http'] . ' raw=' . $reassign['raw']);

$row2 = dbq("SELECT user_id, app FROM device_tokens WHERE token = ?", array($tok1))->fetch();
check('token ownership reassigned to owner', $row2 && (int) $row2['user_id'] === $ownerId, print_r($row2, true));
check('token app updated on reassign', $row2 && $row2['app'] === 'owner');

$count1 = (int) dbq("SELECT COUNT(*) FROM device_tokens WHERE token = ?", array($tok1))->fetchColumn();
check('no duplicate rows for the token', $count1 === 1, 'count=' . $count1);

/* ─── 5. One token per (user, platform, app); newest wins ─── */
$reg2 = api_call("$base/api/devices/token.php", array('token' => $tok2, 'platform' => 'android', 'app' => 'student'), $studentToken);
check('POST second android/student token -> 2xx', $reg2['http'] >= 200 && $reg2['http'] < 300, 'http=' . $reg2['http'] . ' raw=' . $reg2['raw']);

$studentRows = dbq("SELECT token FROM device_tokens WHERE user_id = ? AND platform = 'android' AND app = 'student'", array($studentId))
    ->fetchAll(PDO::FETCH_COLUMN);
check('student now has exactly one android/student token', count($studentRows) === 1, 'count=' . count($studentRows) . ' rows=' . print_r($studentRows, true));
check('student token is the newest', count($studentRows) === 1 && $studentRows[0] === $tok2, print_r($studentRows, true));

/* Retaining other platforms: same user can hold an IOS token too */
$regIos = api_call("$base/api/devices/token.php", array('token' => $tok3, 'platform' => 'ios', 'app' => 'student'), $studentToken);
check('POST ios token -> 2xx', $regIos['http'] >= 200 && $regIos['http'] < 300, 'http=' . $regIos['http'] . ' raw=' . $regIos['raw']);
$iosCount = (int) dbq("SELECT COUNT(*) FROM device_tokens WHERE user_id = ? AND platform = 'ios'", array($studentId))->fetchColumn();
check('ios token coexists with android token', $iosCount === 1, 'count=' . $iosCount);

/* ─── 6. DELETE ─── */
$del = api_call("$base/api/devices/token.php", array('token' => $tok2), $studentToken, 'DELETE');
check('DELETE own token -> 2xx', $del['http'] >= 200 && $del['http'] < 300, 'http=' . $del['http'] . ' raw=' . $del['raw']);
check('DELETE success flag', ($del['json']['success'] ?? false) === true);
$afterDel = (int) dbq("SELECT COUNT(*) FROM device_tokens WHERE token = ?", array($tok2))->fetchColumn();
check('token row removed', $afterDel === 0, 'count=' . $afterDel);

/* ─── 7. DELETE other user's token (tok3 belongs to student) ─── */
$delOther = api_call("$base/api/devices/token.php", array('token' => $tok3), $ownerToken, 'DELETE');
$afterOther = (int) dbq("SELECT COUNT(*) FROM device_tokens WHERE token = ?", array($tok3))->fetchColumn();
check('delete of other user token does not remove row', $afterOther === 1, 'count=' . $afterOther);

$delMissing = api_call("$base/api/devices/token.php", array(), $studentToken, 'DELETE');
check('DELETE missing token -> 4xx', $delMissing['http'] >= 400 && $delMissing['http'] < 500, 'http=' . $delMissing['http']);

/* ─── 8. Cleanup ─── */
cleanupTokens(array($studentId, $ownerId), $tokens);
$leftover = 0;
foreach ($tokens as $t) {
    $leftover += (int) dbq("SELECT COUNT(*) FROM device_tokens WHERE token = ?", array($t))->fetchColumn();
}
check('cleanup removed all test tokens', $leftover === 0, 'leftover=' . $leftover);

echo str_repeat('=', 72) . "\n";
echo "RESULT: $passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
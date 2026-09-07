<?php
/**
 * StayRent — Phase 2 OTP / Auth Security test suite
 *
 * Scenarios:
 *   1.  Valid OTP send → 200, dev_otp present in dev mode
 *   2.  Phone normalization (10-digit → +91 prefix)
 *   3.  Valid OTP verify → success, is_verified=1
 *   4.  Invalid OTP verify → 422
 *   5.  Expired OTP verify → 410
 *   6.  Max attempts exceeded → 429
 *   7.  Resend cooldown enforced → 429
 *   8.  New send invalidates previous OTP (old OTP no longer works)
 *   9.  Verify already-verified OTP → idempotent success
 *  10.  Registration without OTP → validation error
 *  11.  Registration without phone verification → validation error
 *  12.  Full happy path: send → verify → register → 201 + token
 *  13.  Registration with expired verified OTP → error
 *  14.  Duplicate phone registration → 409
 *  15.  Duplicate email registration → 409
 *  16.  Registered phone send-otp → anti-enumeration success
 *  17.  Per-phone daily cap (10/24h) → 429
 *  18.  No OTP request found → 404
 *  19.  Send-otp method not allowed (GET) → 405
 *  20.  Verify-otp method not allowed (GET) → 405
 *  21.  OTP format validation (non-6-digit rejected)
 *  22.  Registration with wrong OTP format → validation error
 *
 * Requires the dev server on http://localhost:8000 and migrations 013 applied.
 * Uses fresh OTP users per scenario. Cleanup removes all created rows.
 */
$base = 'http://localhost:8000';
$passed = 0;
$failed = 0;
$tmp = sys_get_temp_dir();

function api_call($url, $opts = array(), $method = 'POST') {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json', 'Accept: application/json');
    $defaults = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CUSTOMREQUEST  => $method,
    );
    if ($opts !== array()) {
        $defaults[CURLOPT_POSTFIELDS] = json_encode($opts);
    }
    curl_setopt_array($ch, $defaults);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return array('http' => $http, 'json' => json_decode($body, true), 'raw' => $body);
}

function check($label, $ok, $detail = '') {
    global $passed, $failed;
    if ($ok) { $passed++; echo "  OK: $label\n"; }
    else { $failed++; echo "  FAIL: $label — " . ($detail !== '' ? $detail : '') . "\n"; }
}

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
function dbq($sql, $params = array()) {
    global $pdo;
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st;
}

$RUN = substr((string) time(), -5) . mt_rand(10, 99);
$createdUsers = array();
$createdPhones = array();

function trackUser($id) { global $createdUsers; if ($id) $createdUsers[] = (int) $id; }
function trackPhone($phone) { global $createdPhones; if ($phone) $createdPhones[] = $phone; }

echo "StayRent OTP Auth Security — " . date('Y-m-d H:i:s') . " — run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* ══════════════ 1. Send OTP — valid request ══════════════ */
echo "\n=== 1. Send OTP — valid request ===\n";
$phone1 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$send1 = api_call("$base/api/auth/send-otp.php", array('phone' => $phone1));
check('1a send returns 200', $send1['http'] === 200, $send1['raw']);
$devOtp1 = $send1['json']['data']['dev_otp'] ?? '';
check('1b dev_otp present in dev mode', $devOtp1 !== '', $send1['raw']);
check('1c phone normalized in response', ($send1['json']['data']['phone'] ?? '') === '+91' . $phone1, $send1['raw']);
check('1d resend_in returned', ($send1['json']['data']['resend_in'] ?? 0) > 0, $send1['raw']);
trackPhone('+91' . $phone1);

/* ══════════════ 2. Phone normalization ══════════════ */
echo "\n=== 2. Phone normalization ===\n";
$phone2a = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$send2 = api_call("$base/api/auth/send-otp.php", array('phone' => $phone2a));
$normPhone2 = $send2['json']['data']['phone'] ?? '';
check('2a 10-digit normalized to +91 prefix', $normPhone2 === '+91' . $phone2a, "got: $normPhone2");
trackPhone($normPhone2);

$phone2b = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$send2b = api_call("$base/api/auth/send-otp.php", array('phone' => '+91' . $phone2b));
$normPhone2b = $send2b['json']['data']['phone'] ?? '';
check('2b +91 prefix preserved', $normPhone2b === '+91' . $phone2b, "got: $normPhone2b");
trackPhone($normPhone2b);

$phone2bad = '1234567890';
$send2c = api_call("$base/api/auth/send-otp.php", array('phone' => $phone2bad));
check('2c invalid first digit (1) rejected', $send2c['http'] === 422, $send2c['raw']);

/* ══════════════ 3. Valid OTP verify ══════════════ */
echo "\n=== 3. Valid OTP verify ===\n";
$phone3 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$send3 = api_call("$base/api/auth/send-otp.php", array('phone' => $phone3));
$otp3 = $send3['json']['data']['dev_otp'] ?? '';
check('3a send succeeded', $otp3 !== '');
$verify3 = api_call("$base/api/auth/verify-otp.php", array('phone' => $phone3, 'otp' => $otp3));
check('3b verify returns 200', $verify3['http'] === 200, $verify3['raw']);
check('3c verified=true in response', ($verify3['json']['data']['verified'] ?? false) === true, $verify3['raw']);
trackPhone('+91' . $phone3);

// Check DB state
$dbRow3 = dbq("SELECT is_verified FROM phone_verifications WHERE phone = :p ORDER BY id DESC LIMIT 1", array(':p' => '+91' . $phone3))->fetch();
check('3d is_verified=1 in DB', ($dbRow3['is_verified'] ?? 0) == 1);

/* ══════════════ 4. Invalid OTP verify ══════════════ */
echo "\n=== 4. Invalid OTP verify ===\n";
$phone4 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
api_call("$base/api/auth/send-otp.php", array('phone' => $phone4));
$verify4 = api_call("$base/api/auth/verify-otp.php", array('phone' => $phone4, 'otp' => '000000'));
check('4a invalid OTP returns 422', $verify4['http'] === 422, $verify4['raw']);
trackPhone('+91' . $phone4);

/* ══════════════ 5. Expired OTP verify ══════════════ */
echo "\n=== 5. Expired OTP verify ===\n";
$phone5 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$send5 = api_call("$base/api/auth/send-otp.php", array('phone' => $phone5));
$otp5 = $send5['json']['data']['dev_otp'] ?? '';
trackPhone('+91' . $phone5);
// Manually set expires_at to past
dbq("UPDATE phone_verifications SET expires_at = NOW() - INTERVAL '1 hours' WHERE id IN (SELECT id FROM phone_verifications WHERE phone = :p ORDER BY id DESC LIMIT 1)", array(':p' => '+91' . $phone5));
$verify5 = api_call("$base/api/auth/verify-otp.php", array('phone' => $phone5, 'otp' => $otp5));
check('5a expired OTP returns 410', $verify5['http'] === 410, $verify5['raw']);

/* ══════════════ 6. Max attempts exceeded ══════════════ */
echo "\n=== 6. Max attempts exceeded ===\n";
$phone6 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
api_call("$base/api/auth/send-otp.php", array('phone' => $phone6));
trackPhone('+91' . $phone6);
for ($i = 0; $i < 4; $i++) {
    api_call("$base/api/auth/verify-otp.php", array('phone' => $phone6, 'otp' => '111111'));
}
// 5th attempt
$verify6 = api_call("$base/api/auth/verify-otp.php", array('phone' => $phone6, 'otp' => '222222'));
check('6a 5th bad attempt returns 429', $verify6['http'] === 429, $verify6['raw']);

/* ══════════════ 7. Resend cooldown ══════════════ */
echo "\n=== 7. Resend cooldown ===\n";
$phone7 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
api_call("$base/api/auth/send-otp.php", array('phone' => $phone7));
trackPhone('+91' . $phone7);
$resend7 = api_call("$base/api/auth/send-otp.php", array('phone' => $phone7));
check('7a immediate resend returns 429', $resend7['http'] === 429, $resend7['raw']);

/* ══════════════ 8. New send invalidates previous OTP ══════════════ */
echo "\n=== 8. New send invalidates previous OTP ===\n";
$phone8 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$send8a = api_call("$base/api/auth/send-otp.php", array('phone' => $phone8));
$otp8old = $send8a['json']['data']['dev_otp'] ?? '';
trackPhone('+91' . $phone8);
// Wait past cooldown (force timestamp back)
dbq("UPDATE phone_verifications SET created_at = NOW() - INTERVAL '60 seconds' WHERE id IN (SELECT id FROM phone_verifications WHERE phone = :p ORDER BY id DESC LIMIT 1)", array(':p' => '+91' . $phone8));
$send8b = api_call("$base/api/auth/send-otp.php", array('phone' => $phone8));
$otp8new = $send8b['json']['data']['dev_otp'] ?? '';
check('8a new OTP issued', $otp8new !== '' && $otp8new !== $otp8old);
// Old OTP should be gone
$countOld8 = dbq("SELECT COUNT(*) AS cnt FROM phone_verifications WHERE phone = :p AND otp_hash IS NOT NULL", array(':p' => '+91' . $phone8))->fetch()['cnt'];
// After 2 sends, only 1 row should remain (old was deleted)
// Actually: new send deletes all then inserts new. So 1 row total.
$allRows8 = dbq("SELECT COUNT(*) AS cnt FROM phone_verifications WHERE phone = :p", array(':p' => '+91' . $phone8))->fetch()['cnt'];
check('8b only 1 phone_verification row after re-send', $allRows8 == 1, "rows=$allRows8");
// Verify with old OTP fails
$verify8old = api_call("$base/api/auth/verify-otp.php", array('phone' => $phone8, 'otp' => $otp8old));
check('8c old OTP no longer works', $verify8old['http'] === 422, $verify8old['raw']);
// Verify with new OTP succeeds
$verify8new = api_call("$base/api/auth/verify-otp.php", array('phone' => $phone8, 'otp' => $otp8new));
check('8d new OTP works', $verify8new['http'] === 200, $verify8new['raw']);

/* ══════════════ 9. Verify already-verified OTP ══════════════ */
echo "\n=== 9. Verify already-verified OTP ===\n";
$phone9 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$send9 = api_call("$base/api/auth/send-otp.php", array('phone' => $phone9));
$otp9 = $send9['json']['data']['dev_otp'] ?? '';
api_call("$base/api/auth/verify-otp.php", array('phone' => $phone9, 'otp' => $otp9));
// Re-verify same OTP
$verify9 = api_call("$base/api/auth/verify-otp.php", array('phone' => $phone9, 'otp' => $otp9));
check('9a re-verify returns 200 (idempotent)', $verify9['http'] === 200, $verify9['raw']);
trackPhone('+91' . $phone9);

/* ══════════════ 10. Registration without OTP ══════════════ */
echo "\n=== 10. Registration without OTP ===\n";
$phone10 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
trackPhone('+91' . $phone10);
$reg10 = api_call("$base/api/auth/register.php", array(
    'full_name' => 'No OTP User', 'email' => "no_otp_$RUN@test.com",
    'phone' => $phone10, 'password' => 'Secret@123', 'role' => 'student',
));
check('10a register without OTP returns 422', $reg10['http'] === 422, $reg10['raw']);

/* ══════════════ 11. Registration with unverified phone ══════════════ */
echo "\n=== 11. Registration with unverified phone ===\n";
$phone11 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$send11 = api_call("$base/api/auth/send-otp.php", array('phone' => $phone11));
$otp11 = $send11['json']['data']['dev_otp'] ?? '';
trackPhone('+91' . $phone11);
// Send OTP but DON'T verify it
$reg11 = api_call("$base/api/auth/register.php", array(
    'full_name' => 'Unverified User', 'email' => "unverified_$RUN@test.com",
    'phone' => $phone11, 'password' => 'Secret@123', 'role' => 'student', 'otp' => $otp11,
));
check('11a register with unverified phone returns 422', $reg11['http'] === 422, $reg11['raw']);

/* ══════════════ 12. Full happy path: send → verify → register ══════════════ */
echo "\n=== 12. Full happy path: send → verify → register ===\n";
$phone12 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$send12 = api_call("$base/api/auth/send-otp.php", array('phone' => $phone12));
$otp12 = $send12['json']['data']['dev_otp'] ?? '';
check('12a send ok', $otp12 !== '');
$verify12 = api_call("$base/api/auth/verify-otp.php", array('phone' => $phone12, 'otp' => $otp12));
check('12b verify ok', $verify12['http'] === 200);
$reg12 = api_call("$base/api/auth/register.php", array(
    'full_name' => 'Happy Path User', 'email' => "happy_$RUN@test.com",
    'phone' => $phone12, 'password' => 'Secret@123', 'role' => 'student', 'otp' => $otp12,
));
check('12c register returns 201', $reg12['http'] === 201, $reg12['raw']);
check('12d token present', !empty($reg12['json']['data']['token']), $reg12['raw']);
check('12e user data present', !empty($reg12['json']['data']['user']), $reg12['raw']);
$userId12 = (int) ($reg12['json']['data']['user']['id'] ?? 0);
trackUser($userId12);
// Verify OTP row was consumed (deleted)
$consumed12 = dbq("SELECT COUNT(*) AS cnt FROM phone_verifications WHERE phone = :p", array(':p' => '+91' . $phone12))->fetch()['cnt'];
check('12f OTP row consumed after registration', $consumed12 == 0, "remaining=$consumed12");

/* ══════════════ 13. Registration with expired verified OTP ══════════════ */
echo "\n=== 13. Registration with expired verified OTP ===\n";
$phone13 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$send13 = api_call("$base/api/auth/send-otp.php", array('phone' => $phone13));
$otp13 = $send13['json']['data']['dev_otp'] ?? '';
api_call("$base/api/auth/verify-otp.php", array('phone' => $phone13, 'otp' => $otp13));
trackPhone('+91' . $phone13);
// Force expiry
dbq("UPDATE phone_verifications SET expires_at = NOW() - INTERVAL '1 hours' WHERE id IN (SELECT id FROM phone_verifications WHERE phone = :p AND is_verified = TRUE ORDER BY id DESC LIMIT 1)", array(':p' => '+91' . $phone13));
$reg13 = api_call("$base/api/auth/register.php", array(
    'full_name' => 'Expired OTP User', 'email' => "expired_$RUN@test.com",
    'phone' => $phone13, 'password' => 'Secret@123', 'role' => 'student', 'otp' => $otp13,
));
check('13a register with expired verified OTP returns 422', $reg13['http'] === 422, $reg13['raw']);

/* ══════════════ 14. Duplicate phone registration ══════════════ */
echo "\n=== 14. Duplicate phone registration ===\n";
$phone14 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$send14 = api_call("$base/api/auth/send-otp.php", array('phone' => $phone14));
$otp14 = $send14['json']['data']['dev_otp'] ?? '';
api_call("$base/api/auth/verify-otp.php", array('phone' => $phone14, 'otp' => $otp14));
$reg14a = api_call("$base/api/auth/register.php", array(
    'full_name' => 'Dup Phone A', 'email' => "dupA_$RUN@test.com",
    'phone' => $phone14, 'password' => 'Secret@123', 'role' => 'student', 'otp' => $otp14,
));
check('14a first registration succeeds', $reg14a['http'] === 201, $reg14a['raw']);
trackUser((int) ($reg14a['json']['data']['user']['id'] ?? 0));
trackPhone('+91' . $phone14);
// Second registration with same phone — manually insert a verified OTP row
// so register.php reaches the duplicate-phone uniqueness check (the anti-
// enumeration path in send-otp does not store a real OTP in the DB).
dbq("INSERT INTO phone_verifications (phone, otp_hash, attempts, is_verified, expires_at, created_at) VALUES (:p, :h, 0, TRUE, NOW() + INTERVAL '5 minutes', NOW())", array(':p' => '+91' . $phone14, ':h' => password_hash('000000', PASSWORD_BCRYPT, ['cost' => 10])));
$reg14b = api_call("$base/api/auth/register.php", array(
    'full_name' => 'Dup Phone B', 'email' => "dupB_$RUN@test.com",
    'phone' => $phone14, 'password' => 'Secret@123', 'role' => 'student', 'otp' => '000000',
));
check('14b duplicate phone returns 409', $reg14b['http'] === 409, $reg14b['raw']);

/* ══════════════ 15. Duplicate email registration ══════════════ */
echo "\n=== 15. Duplicate email registration ===\n";
$phone15a = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$phone15b = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
$dupEmail = "dupEmail_$RUN@test.com";
$send15a = api_call("$base/api/auth/send-otp.php", array('phone' => $phone15a));
$otp15a = $send15a['json']['data']['dev_otp'] ?? '';
api_call("$base/api/auth/verify-otp.php", array('phone' => $phone15a, 'otp' => $otp15a));
$reg15a = api_call("$base/api/auth/register.php", array(
    'full_name' => 'Dup Email A', 'email' => $dupEmail,
    'phone' => $phone15a, 'password' => 'Secret@123', 'role' => 'student', 'otp' => $otp15a,
));
check('15a first registration succeeds', $reg15a['http'] === 201, $reg15a['raw']);
trackUser((int) ($reg15a['json']['data']['user']['id'] ?? 0));
trackPhone('+91' . $phone15a);
$send15b = api_call("$base/api/auth/send-otp.php", array('phone' => $phone15b));
$otp15b = $send15b['json']['data']['dev_otp'] ?? '';
api_call("$base/api/auth/verify-otp.php", array('phone' => $phone15b, 'otp' => $otp15b));
$reg15b = api_call("$base/api/auth/register.php", array(
    'full_name' => 'Dup Email B', 'email' => $dupEmail,
    'phone' => $phone15b, 'password' => 'Secret@123', 'role' => 'student', 'otp' => $otp15b,
));
check('15b duplicate email returns 409', $reg15b['http'] === 409, $reg15b['raw']);
trackPhone('+91' . $phone15b);

/* ══════════════ 16. Registered phone anti-enumeration ══════════════ */
echo "\n=== 16. Registered phone anti-enumeration ===\n";
// Use phone from scenario 12 (already registered)
$send16 = api_call("$base/api/auth/send-otp.php", array('phone' => $phone12));
check('16a returns 200 for registered phone', $send16['http'] === 200, $send16['raw']);
check('16b message says OTP sent (no "already registered")', str_contains($send16['json']['message'] ?? '', 'OTP'), $send16['raw']);

/* ══════════════ 17. Per-phone daily cap (10/24h) ══════════════ */
echo "\n=== 17. Per-phone daily cap (10/24h) ===\n";
$phone17 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
trackPhone('+91' . $phone17);
// Send 10 OTPs (with cooldown bypass)
for ($i = 0; $i < 10; $i++) {
    if ($i > 0) {
        dbq("UPDATE phone_verifications SET created_at = NOW() - INTERVAL '60 seconds' WHERE id IN (SELECT id FROM phone_verifications WHERE phone = :p ORDER BY id DESC LIMIT 1)", array(':p' => '+91' . $phone17));
    }
    $r = api_call("$base/api/auth/send-otp.php", array('phone' => $phone17));
    if ($r['http'] !== 200) {
        check("17 send attempt " . ($i+1) . " should succeed", false, "HTTP {$r['http']}: {$r['raw']}");
        break;
    }
    if ($i === 9) {
        check("17a 10th send succeeds", true);
    }
}
// 11th should be blocked
dbq("UPDATE phone_verifications SET created_at = NOW() - INTERVAL '60 seconds' WHERE id IN (SELECT id FROM phone_verifications WHERE phone = :p ORDER BY id DESC LIMIT 1)", array(':p' => '+91' . $phone17));
$send17 = api_call("$base/api/auth/send-otp.php", array('phone' => $phone17));
check('17b 11th send returns 429', $send17['http'] === 429, $send17['raw']);

/* ══════════════ 18. No OTP request found ══════════════ */
echo "\n=== 18. No OTP request found ===\n";
$phone18 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
trackPhone('+91' . $phone18);
$verify18 = api_call("$base/api/auth/verify-otp.php", array('phone' => $phone18, 'otp' => '123456'));
check('18a verify without send returns 404', $verify18['http'] === 404, $verify18['raw']);

/* ══════════════ 19. Send-otp method not allowed (GET) ══════════════ */
echo "\n=== 19. Send-otp GET not allowed ===\n";
$get19 = api_call("$base/api/auth/send-otp.php", array(), 'GET');
check('19a GET returns 405', $get19['http'] === 405, $get19['raw']);

/* ══════════════ 20. Verify-otp method not allowed (GET) ══════════════ */
echo "\n=== 20. Verify-otp GET not allowed ===\n";
$get20 = api_call("$base/api/auth/verify-otp.php", array(), 'GET');
check('20a GET returns 405', $get20['http'] === 405, $get20['raw']);

/* ══════════════ 21. OTP format validation ══════════════ */
echo "\n=== 21. OTP format validation ===\n";
$phone21 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
trackPhone('+91' . $phone21);
$badFormats = array('12345', '1234567', 'abcdef', '12-34-56', '');
foreach ($badFormats as $bad) {
    $v21 = api_call("$base/api/auth/verify-otp.php", array('phone' => $phone21, 'otp' => $bad));
    check("21 reject OTP format: '$bad'", $v21['http'] === 422, $v21['raw']);
}

/* ══════════════ 22. Registration with wrong OTP format ══════════════ */
echo "\n=== 22. Registration with wrong OTP format ===\n";
$phone22 = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
trackPhone('+91' . $phone22);
$reg22 = api_call("$base/api/auth/register.php", array(
    'full_name' => 'Bad OTP Format', 'email' => "badotp_$RUN@test.com",
    'phone' => $phone22, 'password' => 'Secret@123', 'role' => 'student', 'otp' => '12345',
));
check('22a 5-digit OTP rejected', $reg22['http'] === 422, $reg22['raw']);

/* ══════════════ Cleanup ══════════════ */
echo "\n=== Cleanup ===\n";
foreach ($createdUsers as $uid) {
    dbq("DELETE FROM jwt_tokens WHERE user_id = :id", array(':id' => $uid));
    dbq("DELETE FROM user_profiles WHERE user_id = :id", array(':id' => $uid));
    dbq("DELETE FROM phone_verifications WHERE phone IN (SELECT phone FROM users WHERE id = :id)", array(':id' => $uid));
    dbq("DELETE FROM users WHERE id = :id", array(':id' => $uid));
}
foreach ($createdPhones as $p) {
    dbq("DELETE FROM phone_verifications WHERE phone = :p", array(':p' => $p));
    dbq("DELETE FROM otp_sends WHERE phone = :p", array(':p' => $p));
}
echo "Cleaned " . count($createdUsers) . " users and " . count($createdPhones) . " phone records.\n";

/* ══════════════ Summary ══════════════ */
echo "\n" . str_repeat('=', 72) . "\n";
$total = $passed + $failed;
echo "Results: $passed/$total passed, $failed failed\n";
if ($failed > 0) {
    echo "\nFAILED SCENARIOS:\n";
    echo "Review the output above for FAIL lines.\n";
}
exit($failed > 0 ? 1 : 0);

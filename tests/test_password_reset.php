<?php
/**
 * StayRent — Phase 4 Password Reset test suite
 *
 * Scenarios:
 *   1.  Forgot password — valid email → 200, generic message
 *   2.  Forgot password — non-existent email → same 200, same message (anti-enumeration)
 *   3.  Forgot password — invalid email format → same 200, same message (no leak)
 *   4.  Forgot password — GET not allowed → 405
 *   5.  Dev mode returns dev_reset_token in response
 *   6.  Full happy path: forgot → extract token → reset → login with new password
 *   7.  Reset with invalid token → 404
 *   8.  Reset with expired token → 410
 *   9.  Reset with already-used token → 410
 *  10.  Reset — token cannot be reused after new one is requested (old invalidated)
 *  11.  Reset — password too short → validation error
 *  12.  Reset — password missing uppercase → validation error
 *  13.  Reset — passwords don't match → validation error
 *  14.  Reset — missing token → validation error
 *  15.  Reset — token wrong format (not 64 hex chars) → validation error
 *  16.  Reset — empty JSON body → error
 *  17.  Reset — GET not allowed → 405
 *  18.  Reset — old sessions revoked after password change
 *  19.  Reset — login with old password fails after reset
 *  20.  Reset — login with new password succeeds after reset
 *  21.  Multiple forgot-password requests for same user → each invalidates previous tokens
 *  22.  Password validation consistency — reset accepts same rules as register/change
 *
 * Requires the dev server on http://localhost:8000.
 * Uses fresh test users per scenario. Cleanup removes all created rows.
 */
$base = 'http://localhost:8000';
$passed = 0;
$failed = 0;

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

function trackUser($id) { global $createdUsers; if ($id) $createdUsers[] = (int) $id; }

echo "StayRent Password Reset — " . date('Y-m-d H:i:s') . " — run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

// Helper: register a fresh user via full OTP flow and return (userId, email, password)
function createTestUser($suffix = '', $password = 'Test@1234') {
    global $RUN, $base;
    $rand = mt_rand(100000, 999999);
    $email = "pr{$suffix}_{$rand}_{$RUN}@test.com";
    $phone = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
    $send = api_call("$base/api/auth/send-otp.php", array('phone' => $phone));
    $otpCode = $send['json']['data']['dev_otp'] ?? '';
    if ($otpCode) {
        api_call("$base/api/auth/verify-otp.php", array('phone' => $phone, 'otp' => $otpCode));
    }
    $reg = api_call("$base/api/auth/register.php", array(
        'full_name' => "Reset Test User{$suffix}",
        'email' => $email,
        'phone' => $phone,
        'password' => $password,
        'role' => 'student',
        'otp' => $otpCode,
    ));
    $userId = $reg['json']['data']['user']['id'] ?? null;
    if ($userId) trackUser($userId);
    return array('id' => $userId, 'email' => $email, 'password' => $password, 'phone' => $phone);
}

// Helper: login and return token
function loginUser($email, $password) {
    global $base;
    $r = api_call("$base/api/auth/login.php", array('email' => $email, 'password' => $password));
    return $r['json']['data']['token'] ?? null;
}

// Helper: forgot-password and return dev token
function requestResetToken($email) {
    global $base;
    $r = api_call("$base/api/auth/forgot-password.php", array('email' => $email));
    return $r['json']['data']['dev_reset_token'] ?? null;
}

// ═══════════════════════════════════════════════════════════════
// 1. Forgot password — valid email
// ═══════════════════════════════════════════════════════════════
echo "\n=== 1. Forgot password — valid email ===\n";
$user1 = createTestUser('1');
check('1a user created', $user1['id'] !== null, print_r($user1, true));
$r1 = api_call("$base/api/auth/forgot-password.php", array('email' => $user1['email']));
check('1b returns 200', $r1['http'] === 200, $r1['raw']);
check('1c generic message', str_contains($r1['json']['message'] ?? '', 'reset link'));
$token1 = $r1['json']['data']['dev_reset_token'] ?? null;
check('1d dev_reset_token present', $token1 !== null && strlen($token1) === 64, 'token=' . ($token1 ?: 'null'));

// ═══════════════════════════════════════════════════════════════
// 2. Forgot password — non-existent email → same response (anti-enumeration)
// ═══════════════════════════════════════════════════════════════
echo "\n=== 2. Forgot password — non-existent email ===\n";
$r2 = api_call("$base/api/auth/forgot-password.php", array('email' => 'noone_' . mt_rand() . '@test.com'));
check('2a returns 200', $r2['http'] === 200, $r2['raw']);
check('2b same generic message', ($r2['json']['message'] ?? '') === ($r1['json']['message'] ?? ''));
// Should not return a token for non-existent user
check('2c no token for unknown email', empty($r2['json']['data']['dev_reset_token']), $r2['raw']);

// ═══════════════════════════════════════════════════════════════
// 3. Forgot password — invalid email format → same response (no leak)
// ═══════════════════════════════════════════════════════════════
echo "\n=== 3. Forgot password — invalid email ===\n";
$r3 = api_call("$base/api/auth/forgot-password.php", array('email' => 'not-an-email'));
check('3a returns 200', $r3['http'] === 200, $r3['raw']);
check('3b same generic message', ($r3['json']['message'] ?? '') === ($r1['json']['message'] ?? ''));

// ═══════════════════════════════════════════════════════════════
// 4. Forgot password — GET not allowed → 405
// ═══════════════════════════════════════════════════════════════
echo "\n=== 4. Forgot password GET not allowed ===\n";
$r4 = api_call("$base/api/auth/forgot-password.php", array(), 'GET');
check('4a GET returns 405', $r4['http'] === 405, $r4['raw']);

// ═══════════════════════════════════════════════════════════════
// 5. Dev mode returns dev_reset_token
// ═══════════════════════════════════════════════════════════════
echo "\n=== 5. Dev mode returns dev_reset_token ===\n";
$user5 = createTestUser('5');
$r5 = api_call("$base/api/auth/forgot-password.php", array('email' => $user5['email']));
$token5 = $r5['json']['data']['dev_reset_token'] ?? null;
check('5a dev_reset_token present in dev mode', $token5 !== null && strlen($token5) === 64);
check('5b dev_reset_url present', !empty($r5['json']['data']['dev_reset_url']), $r5['raw']);

// ═══════════════════════════════════════════════════════════════
// 6. Full happy path: forgot → extract token → reset → login
// ═══════════════════════════════════════════════════════════════
echo "\n=== 6. Full happy path ===\n";
$user6 = createTestUser('6', 'OldPass@123');
check('6a user created', $user6['id'] !== null);
$oldToken6 = loginUser($user6['email'], 'OldPass@123');
check('6b can login with old password', $oldToken6 !== null);
$token6 = requestResetToken($user6['email']);
check('6c got reset token', $token6 !== null);
$r6reset = api_call("$base/api/auth/reset-password.php", array(
    'token' => $token6,
    'password' => 'NewPass@123',
    'password_confirm' => 'NewPass@123',
));
check('6d reset returns 200', $r6reset['http'] === 200, $r6reset['raw']);
check('6e success message', str_contains($r6reset['json']['message'] ?? '', 'successful'), $r6reset['raw']);
$newToken6 = loginUser($user6['email'], 'NewPass@123');
check('6f login with new password works', $newToken6 !== null);
check('6g old token revoked', !empty($r6reset['json']['data']['revoked_sessions']));

// ═══════════════════════════════════════════════════════════════
// 7. Reset with invalid token → 404
// ═══════════════════════════════════════════════════════════════
echo "\n=== 7. Reset with invalid token ===\n";
$fakeToken = str_repeat('a', 64);
$r7 = api_call("$base/api/auth/reset-password.php", array(
    'token' => $fakeToken,
    'password' => 'NewPass@123',
    'password_confirm' => 'NewPass@123',
));
check('7a returns 404', $r7['http'] === 404, $r7['raw']);

// ═══════════════════════════════════════════════════════════════
// 8. Reset with expired token → 410
// ═══════════════════════════════════════════════════════════════
echo "\n=== 8. Reset with expired token ===\n";
$user8 = createTestUser('8', 'Secure@123');
$token8 = requestResetToken($user8['email']);
check('8a got token', $token8 !== null);
// Manually expire the token
$token8Hash = hash('sha256', $token8);
dbq("UPDATE password_resets SET expires_at = NOW() - INTERVAL '1 hours' WHERE token = :tok", array(':tok' => $token8Hash));
$r8 = api_call("$base/api/auth/reset-password.php", array(
    'token' => $token8,
    'password' => 'NewSecure@123',
    'password_confirm' => 'NewSecure@123',
));
check('8b returns 410', $r8['http'] === 410, $r8['raw']);

// ═══════════════════════════════════════════════════════════════
// 9. Reset with already-used token → 410
// ═══════════════════════════════════════════════════════════════
echo "\n=== 9. Reset with already-used token ===\n";
$user9 = createTestUser('9', 'Secure@123');
$token9 = requestResetToken($user9['email']);
check('9a got token', $token9 !== null);
$r9first = api_call("$base/api/auth/reset-password.php", array(
    'token' => $token9,
    'password' => 'NewPass@123',
    'password_confirm' => 'NewPass@123',
));
check('9b first reset succeeds', $r9first['http'] === 200, $r9first['raw']);
$r9second = api_call("$base/api/auth/reset-password.php", array(
    'token' => $token9,
    'password' => 'AnotherPass@123',
    'password_confirm' => 'AnotherPass@123',
));
check('9c second attempt returns 410', $r9second['http'] === 410, $r9second['raw']);

// ═══════════════════════════════════════════════════════════════
// 10. Old token invalidated when new forgot-password request is made
// ═══════════════════════════════════════════════════════════════
echo "\n=== 10. Old token invalidated by new request ===\n";
$user10 = createTestUser('10', 'Secure@123');
$oldToken10 = requestResetToken($user10['email']);
check('10a got old token', $oldToken10 !== null);
$newToken10 = requestResetToken($user10['email']);
check('10b got new token', $newToken10 !== null);
check('10c tokens are different', $oldToken10 !== $newToken10);
$r10old = api_call("$base/api/auth/reset-password.php", array(
    'token' => $oldToken10,
    'password' => 'NewPass@123',
    'password_confirm' => 'NewPass@123',
));
check('10d old token rejected', $r10old['http'] === 404, $r10old['raw']);
$r10new = api_call("$base/api/auth/reset-password.php", array(
    'token' => $newToken10,
    'password' => 'NewPass@123',
    'password_confirm' => 'NewPass@123',
));
check('10e new token accepted', $r10new['http'] === 200, $r10new['raw']);

// ═══════════════════════════════════════════════════════════════
// 11. Password too short → validation error
// ═══════════════════════════════════════════════════════════════
echo "\n=== 11. Password too short ===\n";
$user11 = createTestUser('11', 'Secure@123');
$token11 = requestResetToken($user11['email']);
$r11 = api_call("$base/api/auth/reset-password.php", array(
    'token' => $token11,
    'password' => 'Ab1',
    'password_confirm' => 'Ab1',
));
check('11a returns 422', $r11['http'] === 422, $r11['raw']);
check('11b error about password', !empty($r11['json']['errors']['password']), $r11['raw']);

// ═══════════════════════════════════════════════════════════════
// 12. Password missing uppercase → validation error
// ═══════════════════════════════════════════════════════════════
echo "\n=== 12. Password missing uppercase ===\n";
$user12 = createTestUser('12', 'Secure@123');
$token12 = requestResetToken($user12['email']);
$r12 = api_call("$base/api/auth/reset-password.php", array(
    'token' => $token12,
    'password' => 'lowercase123',
    'password_confirm' => 'lowercase123',
));
check('12a returns 422', $r12['http'] === 422, $r12['raw']);
check('12b error about password', !empty($r12['json']['errors']['password']), $r12['raw']);

// ═══════════════════════════════════════════════════════════════
// 13. Passwords don't match → validation error
// ═══════════════════════════════════════════════════════════════
echo "\n=== 13. Passwords don't match ===\n";
$user13 = createTestUser('13', 'Secure@123');
$token13 = requestResetToken($user13['email']);
$r13 = api_call("$base/api/auth/reset-password.php", array(
    'token' => $token13,
    'password' => 'NewPass@123',
    'password_confirm' => 'Different@123',
));
check('13a returns 422', $r13['http'] === 422, $r13['raw']);
check('13b error about password_confirm', !empty($r13['json']['errors']['password_confirm']), $r13['raw']);

// ═══════════════════════════════════════════════════════════════
// 14. Missing token → validation error
// ═══════════════════════════════════════════════════════════════
echo "\n=== 14. Missing token ===\n";
$r14 = api_call("$base/api/auth/reset-password.php", array(
    'password' => 'NewPass@123',
    'password_confirm' => 'NewPass@123',
));
check('14a returns 422', $r14['http'] === 422, $r14['raw']);
check('14b error about token', !empty($r14['json']['errors']['token']), $r14['raw']);

// ═══════════════════════════════════════════════════════════════
// 15. Token wrong format → validation error
// ═══════════════════════════════════════════════════════════════
echo "\n=== 15. Token wrong format ===\n";
$r15 = api_call("$base/api/auth/reset-password.php", array(
    'token' => 'not-a-valid-token',
    'password' => 'NewPass@123',
    'password_confirm' => 'NewPass@123',
));
check('15a returns 422', $r15['http'] === 422, $r15['raw']);
check('15b error about token', !empty($r15['json']['errors']['token']), $r15['raw']);

// ═══════════════════════════════════════════════════════════════
// 16. Empty JSON body → error
// ═══════════════════════════════════════════════════════════════
echo "\n=== 16. Empty JSON body ===\n";
$r16 = api_call("$base/api/auth/reset-password.php", array(''));
check('16a returns error', in_array($r16['http'], array(400, 422)), $r16['raw']);

// ═══════════════════════════════════════════════════════════════
// 17. Reset GET not allowed → 405
// ═══════════════════════════════════════════════════════════════
echo "\n=== 17. Reset GET not allowed ===\n";
$r17 = api_call("$base/api/auth/reset-password.php", array(), 'GET');
check('17a GET returns 405', $r17['http'] === 405, $r17['raw']);

// ═══════════════════════════════════════════════════════════════
// 18. Old sessions revoked after password change
// ═══════════════════════════════════════════════════════════════
echo "\n=== 18. Old sessions revoked after password change ===\n";
$user18 = createTestUser('18', 'OldPass@123');
$preToken18 = loginUser($user18['email'], 'OldPass@123');
check('18a logged in before reset', $preToken18 !== null);
// Count active sessions before
$sessionsBefore = dbq("SELECT COUNT(*) FROM jwt_tokens WHERE user_id = :uid AND is_revoked = FALSE", array(':uid' => $user18['id']))->fetchColumn();
check('18b has active session', (int)$sessionsBefore >= 1, 'count=' . $sessionsBefore);
$token18 = requestResetToken($user18['email']);
$r18 = api_call("$base/api/auth/reset-password.php", array(
    'token' => $token18,
    'password' => 'NewPass@123',
    'password_confirm' => 'NewPass@123',
));
check('18c reset succeeds', $r18['http'] === 200, $r18['raw']);
check('18d revoked_sessions >= 1', ($r18['json']['data']['revoked_sessions'] ?? 0) >= 1);
$sessionsAfter = dbq("SELECT COUNT(*) FROM jwt_tokens WHERE user_id = :uid AND is_revoked = FALSE", array(':uid' => $user18['id']))->fetchColumn();
check('18e no active sessions after reset', (int)$sessionsAfter === 0, 'count=' . $sessionsAfter);

// ═══════════════════════════════════════════════════════════════
// 19. Login with old password fails after reset
// ═══════════════════════════════════════════════════════════════
echo "\n=== 19. Login with old password fails ===\n";
$r19 = api_call("$base/api/auth/login.php", array('email' => $user18['email'], 'password' => 'OldPass@123'));
check('19a old password rejected', in_array($r19['http'], array(401, 422)), $r19['raw']);

// ═══════════════════════════════════════════════════════════════
// 20. Login with new password succeeds after reset
// ═══════════════════════════════════════════════════════════════
echo "\n=== 20. Login with new password succeeds ===\n";
$r20 = api_call("$base/api/auth/login.php", array('email' => $user18['email'], 'password' => 'NewPass@123'));
check('20a new password accepted', $r20['http'] === 200, $r20['raw']);

// ═══════════════════════════════════════════════════════════════
// 21. Multiple forgot requests → previous tokens invalidated
// ═══════════════════════════════════════════════════════════════
echo "\n=== 21. Multiple forgot requests invalidate old tokens ===\n";
$user21 = createTestUser('21', 'Secure@123');
$tok21a = requestResetToken($user21['email']);
$tok21b = requestResetToken($user21['email']);
$tok21c = requestResetToken($user21['email']);
check('21a three tokens obtained', $tok21a !== null && $tok21b !== null && $tok21c !== null);
check('21b all tokens unique', count(array_unique(array($tok21a, $tok21b, $tok21c))) === 3);
$r21a = api_call("$base/api/auth/reset-password.php", array(
    'token' => $tok21a,
    'password' => 'NewPass@123',
    'password_confirm' => 'NewPass@123',
));
$r21b = api_call("$base/api/auth/reset-password.php", array(
    'token' => $tok21b,
    'password' => 'NewPass@123',
    'password_confirm' => 'NewPass@123',
));
$r21c = api_call("$base/api/auth/reset-password.php", array(
    'token' => $tok21c,
    'password' => 'NewPass@123',
    'password_confirm' => 'NewPass@123',
));
check('21c first token rejected (invalidated)', $r21a['http'] === 404, $r21a['raw']);
check('21d second token rejected (invalidated)', $r21b['http'] === 404, $r21b['raw']);
check('21e third token accepted', $r21c['http'] === 200, $r21c['raw']);

// ═══════════════════════════════════════════════════════════════
// 22. Password validation consistency
// ═══════════════════════════════════════════════════════════════
echo "\n=== 22. Password validation consistency ===\n";
$badPasswords = array(
    '' => 'empty',
    'short' => 'too short',
    'alllowercase1' => 'no uppercase',
    'ALLUPPERCASE1' => 'no lowercase',
    'NoDigitsHere!' => 'no digit',
);
$passedConsistency = 0;
foreach ($badPasswords as $badPw => $reason) {
    $user22 = createTestUser("22_{$passedConsistency}", 'Secure@123');
    if (!$user22['id']) { check("22 create user for $reason", false); continue; }
    $tok22 = requestResetToken($user22['email']);
    if (!$tok22) { check("22 get token for $reason", false); continue; }
    $r22 = api_call("$base/api/auth/reset-password.php", array(
        'token' => $tok22,
        'password' => $badPw,
        'password_confirm' => $badPw,
    ));
    $ok = $r22['http'] === 422;
    check("22 reject '$reason'", $ok, $r22['raw']);
    if ($ok) $passedConsistency++;
}

// ═══════════════════════════════════════════════════════════════
// Cleanup
// ═══════════════════════════════════════════════════════════════
echo "\n=== Cleanup ===\n";
foreach ($createdUsers as $uid) {
    dbq("DELETE FROM password_resets WHERE user_id = :id", array(':id' => $uid));
    dbq("DELETE FROM jwt_tokens WHERE user_id = :id", array(':id' => $uid));
    dbq("DELETE FROM user_profiles WHERE user_id = :id", array(':id' => $uid));
    dbq("DELETE FROM phone_verifications WHERE phone IN (SELECT phone FROM users WHERE id = :id)", array(':id' => $uid));
    dbq("DELETE FROM otp_sends WHERE phone IN (SELECT phone FROM users WHERE id = :id)", array(':id' => $uid));
    dbq("DELETE FROM users WHERE id = :id", array(':id' => $uid));
}
echo "Cleaned " . count($createdUsers) . " test users.\n";

// ═══════════════════════════════════════════════════════════════
// Summary
// ═══════════════════════════════════════════════════════════════
echo "\n" . str_repeat('=', 72) . "\n";
$total = $passed + $failed;
echo "Results: $passed/$total passed, $failed failed\n";
if ($failed > 0) {
    echo "FAILURES DETECTED — review output above.\n";
    exit(1);
}
echo "All password reset tests passed!\n";
exit(0);

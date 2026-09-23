<?php
/**
 * Verify api/auth/me.php pending_requests bug fix.
 *
 * service_requests.provider_id references service_providers.id, NOT users.id.
 * Before the fix, me.php passed users.id directly — which would return 0
 * whenever users.id != service_providers.id (the common case).
 */

$base = getenv('BASE_URL') ?: 'http://127.0.0.1:8000';
$base = rtrim($base, '/');

$passed = 0;
$failed = 0;

function check($label, $ok, $detail = '') {
    global $passed, $failed;
    if ($ok) { $passed++; echo "OK: $label\n"; }
    else     { $failed++; echo "FAIL: $label -- {$detail}\n"; }
}

function api_call($path, $method = 'GET', $body = null, $token = null) {
    global $base;
    $ch = curl_init($base . $path);
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CUSTOMREQUEST  => $method,
    ];
    if ($body !== null) $opts[CURLOPT_POSTFIELDS] = json_encode($body);
    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['http' => $http, 'json' => json_decode($resp, true), 'raw' => $resp];
}

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
function dbq($sql, $p = []) { global $pdo; $st = $pdo->prepare($sql); $st->execute($p); return $st; }

$envText = file_get_contents(__DIR__ . '/../.env');

// ─── Helper: register user via OTP flow ────────────────────────────
function registerUser(array $fields): array {
    global $base;
    $phone = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
    $s = api_call('/api/auth/send-otp.php', 'POST', ['phone' => $phone]);
    $otp = $s['json']['data']['dev_otp'] ?? '';
    if ($otp === '') return ['error' => 'no dev_otp: ' . $s['raw']];
    api_call('/api/auth/verify-otp.php', 'POST', ['phone' => $phone, 'otp' => $otp]);
    $r = api_call('/api/auth/register.php', 'POST', array_merge($fields, ['phone' => $phone, 'otp' => $otp]));
    if ($r['http'] < 200 || $r['http'] >= 300) return ['error' => $r['raw']];
    return $r['json']['data'];
}

echo "StayRent me.php pending_requests fix verification\n";
echo str_repeat('=', 60) . "\n";

$catRow = dbq("SELECT id FROM service_categories LIMIT 1")->fetch();
$categoryId = (int) ($catRow['id'] ?? 0);
check('service_category exists', $categoryId > 0);

// ─── 1. Register a service_provider user ───────────────────────────
$RUN = 'spme_' . substr((string) time(), -9) . mt_rand(10, 99);
$sp = registerUser([
    'full_name' => 'SP Test User',
    'email'     => "sptest_{$RUN}@test.com",
    'password'  => 'Test@1234',
    'role'      => 'service_provider',
    'service_category_id' => $categoryId,
    'government_id_type' => 'aadhaar',
    'government_id_number' => '123412341234',
]);
check('service_provider user registered', !isset($sp['error']), $sp['error'] ?? '');
$userId = (int) ($sp['user']['id'] ?? 0);
$token  = $sp['token'] ?? '';
check('user ID > 0', $userId > 0);
check('token present', $token !== '');

// ─── 2. Find an existing service_category ──────────────────────────
// (already loaded above)

// ─── 3. Find the auto-created service_providers row ────────────────
// Registration auto-creates a service_providers row for service_provider role.
$spRow = dbq("SELECT id FROM service_providers WHERE user_id = :uid", [':uid' => $userId])->fetch();
$providerId = (int) ($spRow['id'] ?? 0);
check('service_providers row auto-created by registration', $providerId > 0);
check('users.id != service_providers.id (test is meaningful)', $userId !== $providerId,
    "users.id={$userId} service_providers.id={$providerId}");

// ─── 4. Create a pending service_request referencing provider_id ────
$srIns = dbq(
    "INSERT INTO service_requests (student_id, provider_id, category_id, scheduled_date, address, title, status, created_at, updated_at)
     VALUES (:sid, :pid, :cid, CURRENT_DATE, '123 Test St', 'Plumbing issue', 'pending', NOW(), NOW())
     RETURNING id",
    [':sid' => $userId, ':pid' => $providerId, ':cid' => $categoryId]
);
$srId = (int) $srIns->fetchColumn();
check('service_request created', $srId > 0);

// ─── 5. Call GET /api/auth/me.php ──────────────────────────────────
$r = api_call('/api/auth/me.php', 'GET', null, $token);
check('me.php returns 200', $r['http'] === 200, $r['raw']);
check('provider_profile present', isset($r['json']['data']['provider_profile']), $r['raw']);

$gotProviderId = (int) ($r['json']['data']['provider_profile']['id'] ?? 0);
check('provider_profile.id matches service_providers.id', $gotProviderId === $providerId,
    "got={$gotProviderId} expected={$providerId}");

$pendingCount = (int) ($r['json']['data']['pending_requests'] ?? -1);
check('pending_requests == 1', $pendingCount === 1, "got={$pendingCount}");

// ─── 6. Verify the OLD bug: query with users.id returns 0 ──────────
$oldBugCount = dbq(
    "SELECT COUNT(*) FROM service_requests WHERE provider_id = :pid AND status = 'pending'",
    [':pid' => $userId]
)->fetchColumn();
check('querying with users.id returns 0 (proving the old bug)', (int) $oldBugCount === 0,
    "got={$oldBugCount}");

$correctCount = dbq(
    "SELECT COUNT(*) FROM service_requests WHERE provider_id = :pid AND status = 'pending'",
    [':pid' => $providerId]
)->fetchColumn();
check('querying with service_providers.id returns 1 (proving the fix)', (int) $correctCount === 1,
    "got={$correctCount}");

// ─── 7. Add a second pending request — count should update ─────────
dbq(
    "INSERT INTO service_requests (student_id, provider_id, category_id, scheduled_date, address, title, status, created_at, updated_at)
     VALUES (:sid, :pid, :cid, CURRENT_DATE, '456 Test Ave', 'AC repair', 'pending', NOW(), NOW())",
    [':sid' => $userId, ':pid' => $providerId, ':cid' => $categoryId]
);
$r2 = api_call('/api/auth/me.php', 'GET', null, $token);
$pending2 = (int) ($r2['json']['data']['pending_requests'] ?? -1);
check('pending_requests == 2 after second request', $pending2 === 2, "got={$pending2}");

// ─── 8. Accept one request — count should drop to 1 ───────────────
dbq("UPDATE service_requests SET status = 'accepted', updated_at = NOW() WHERE id = ?", [$srId]);
$r3 = api_call('/api/auth/me.php', 'GET', null, $token);
$pending3 = (int) ($r3['json']['data']['pending_requests'] ?? -1);
check('pending_requests == 1 after accepting one', $pending3 === 1, "got={$pending3}");

// ─── 9. Missing provider profile returns pending_requests = 0 ──────
// Register as student, then update role via SQL to service_provider
// (bypasses auto-creation of service_providers row).
$sp2 = registerUser([
    'full_name' => 'No Provider',
    'email'     => "noprov_{$RUN}@test.com",
    'password'  => 'Test@1234',
    'role'      => 'student',
]);
$noProvToken = $sp2['token'] ?? '';
$noProvUserId = (int) ($sp2['user']['id'] ?? 0);
check('no-provider user registered', $noProvUserId > 0);

// Now update role to service_provider — no service_providers row exists.
dbq("UPDATE users SET role = 'service_provider' WHERE id = ?", [$noProvUserId]);
// Re-mint token since role changed (JWT encodes role at mint time).
$sp2b = registerUser([
    'full_name' => 'No Provider 2',
    'email'     => "noprov2_{$RUN}@test.com",
    'password'  => 'Test@1234',
    'role'      => 'service_provider',
    'service_category_id' => $categoryId,
    'government_id_type' => 'aadhaar',
    'government_id_number' => '123412341234',
]);
$noProvUserId2 = (int) ($sp2b['user']['id'] ?? 0);
$noProvToken2  = $sp2b['token'] ?? '';
check('sp2 user registered', $noProvUserId2 > 0);

// Delete the auto-created service_providers row to simulate missing profile.
dbq("DELETE FROM service_providers WHERE user_id = ?", [$noProvUserId2]);
$spCheck = dbq("SELECT COUNT(*) FROM service_providers WHERE user_id = ?", [$noProvUserId2])->fetchColumn();
check('no service_providers row for this user', (int) $spCheck === 0);

$r4 = api_call('/api/auth/me.php', 'GET', null, $noProvToken2);
check('me.php returns 200 for user without provider profile', $r4['http'] === 200, $r4['raw']);
check('provider_profile falsy (false/null)', !$r4['json']['data']['provider_profile'], $r4['raw']);
$pending4 = (int) ($r4['json']['data']['pending_requests'] ?? -1);
check('pending_requests == 0 for missing profile', $pending4 === 0, "got={$pending4}");

// ─── CLEANUP ──────────────────────────────────────────────────────
echo "\n--- Cleanup ---\n";
// Delete service_requests referencing our provider
dbq("DELETE FROM service_requests WHERE provider_id = ?", [$providerId]);
// Delete service_providers rows
dbq("DELETE FROM service_providers WHERE user_id IN (?, ?, ?)", [$userId, $noProvUserId, $noProvUserId2]);
// Delete users
dbq("DELETE FROM users WHERE id IN (?, ?, ?)", [$userId, $noProvUserId, $noProvUserId2]);

echo str_repeat('=', 60) . "\n";
echo "RESULT: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

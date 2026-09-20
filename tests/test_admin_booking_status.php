<?php
/**
 * StayRent - Admin booking status change regression test
 *
 * Regression for P2-04: admin/api/actions.php->update_booking_status used a
 * bare `UPDATE bookings SET status = ...` that:
 *   - allowed system-derived states ('active'/'completed') to be forced;
 *   - never synchronized the associated active tenancy or properties.is_available
 *     when cancelling an active booking;
 *   - was not transactional.
 *
 * The fix restricts transitions to 'confirmed' (pending only) and 'cancelled'
 * (pending|confirmed|active), runs in one transaction, syncs tenancy + property
 * availability for active bookings, and notifies the affected users.
 *
 * Usage:  php tests/test_admin_booking_status.php   (BASE_URL override ok)
 */

$base = rtrim(getenv('BASE_URL') ?: 'http://127.0.0.1:8600', '/');

$passed = 0;
$failed = 0;

function check($label, $ok, $detail = '') {
    global $passed, $failed;
    if ($ok) { $passed++; echo "OK: $label\n"; }
    else { $failed++; echo "FAIL: $label -- " . ($detail !== '' ? $detail : '') . "\n"; }
}

function curl_get($url, $cookie) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_COOKIEJAR => $cookie,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['http' => $http, 'raw' => $body];
}

function curl_post_form($url, $fields, $cookie) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_COOKIEJAR => $cookie,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['http' => $http, 'raw' => $body, 'json' => json_decode($body, true)];
}

function api_call($url, $opts = [], $token = null, $method = 'POST') {
    $ch = curl_init($url);
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    $defaults = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CUSTOMREQUEST => $method,
    ];
    if ($opts !== []) $defaults[CURLOPT_POSTFIELDS] = json_encode($opts);
    curl_setopt_array($ch, $defaults);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['http' => $http, 'json' => json_decode($body, true), 'raw' => $body];
}

function registerUser(array $fields): array {
    global $base;
    $phone = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
    $s = api_call("$base/api/auth/send-otp.php", ['phone' => $phone]);
    $otp = $s['json']['data']['dev_otp'] ?? '';
    if ($otp === '') return ['error' => 'no dev_otp: ' . $s['raw']];
    api_call("$base/api/auth/verify-otp.php", ['phone' => $phone, 'otp' => $otp]);
    $r = api_call("$base/api/auth/register.php", array_merge($fields, ['phone' => $phone, 'otp' => $otp]));
    if ($r['http'] < 200 || $r['http'] >= 300) return ['error' => $r['raw']];
    return $r['json']['data'];
}

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
function dbq($sql, $params = []) { global $pdo; $st = $pdo->prepare($sql); $st->execute($params); return $st; }

$RUN = 'admBk_' . substr((string) time(), -9) . mt_rand(10, 99);
echo "StayRent Admin Booking Status -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* ─── Admin session + CSRF ─────────────────────────────────────── */
$cookie = sys_get_temp_dir() . "/sr_admin_{$RUN}.txt";
@unlink($cookie);
$login = curl_post_form("$base/admin/auth/login.php",
    ['email' => 'admin@stayrent.com', 'password' => 'Admin@123'], $cookie);
check('admin login accepted', (bool) preg_match('#Location: /admin/(dashboard|pages|index)#i', $login['raw']) || $login['http'] < 400, $login['raw']);

$page = curl_get("$base/admin/pages/bookings.php", $cookie);
preg_match('/window\.CSRF_TOKEN\s*=\s*["\']([^"\']+)["\']/', $page['raw'], $m);
$csrf = $m[1] ?? '';
check('signed in with CSRF token', $csrf !== '', substr($page['raw'], 0, 120));

function admin_action($bookingId, $status, $csrf, $cookie, $reason = null) {
    global $base;
    $fields = ['action' => 'update_booking_status', 'booking_id' => $bookingId, 'status' => $status, 'csrf_token' => $csrf];
    if ($reason !== null) $fields['reason'] = $reason;
    return curl_post_form("$base/admin/api/actions.php", $fields, $cookie);
}

/* ─── Setup: student + owner + confirmed property ─────────────── */
$student = registerUser(['full_name' => 'AdminBk Tenant', 'email' => "admbks_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'student']);
$owner   = registerUser(['full_name' => 'AdminBk Owner', 'email' => "admbko_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)]);
check('student registered', !isset($student['error']), $student['error'] ?? '');
check('owner registered', !isset($owner['error']), $owner['error'] ?? '');
$studentId = (int) $student['user']['id'];
$ownerId   = (int) $owner['user']['id'];

$propIns = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'AdminBk PG', 'Addr', 'Bengaluru', 8000, 4000, true, 'active', 1) RETURNING id", [$ownerId]);
$propertyId = (int) $propIns->fetchColumn();

$makeBooking = function (string $status) use ($studentId, $propertyId, $ownerId) {
    return (int) dbq("INSERT INTO bookings (student_id, property_id, owner_id, start_date, end_date, num_months, payment_plan, status, rent_per_month, deposit_amount, total_amount, created_at, updated_at)
        VALUES (?, ?, ?, CURRENT_DATE, CURRENT_DATE + INTERVAL '3 months', 3, 'monthly', ?, 8000, 4000, 28000, NOW(), NOW())
        RETURNING id", [$studentId, $propertyId, $ownerId, $status])->fetchColumn();
};

/* ═══════════════════════════════════════════════════════════════════
   PART 1 - invalid states must be rejected (no blind status forcing)
   ═══════════════════════════════════════════════════════════════════ */
echo "\n=== Part 1: invalid target states rejected ===\n";

$bkBadA = $makeBooking('pending');
$r = admin_action($bkBadA, 'active', $csrf, $cookie);
check("status 'active' rejected", !($r['json']['success'] ?? false), $r['raw']);
check("booking #{$bkBadA} still pending", dbq('SELECT status FROM bookings WHERE id = ?', [$bkBadA])->fetchColumn() === 'pending');

$r = admin_action($bkBadA, 'completed', $csrf, $cookie);
check("status 'completed' rejected", !($r['json']['success'] ?? false), $r['raw']);

$r = admin_action($bkBadA, 'confirmed', $csrf, $cookie);
check('confirm pending accepted', !empty($r['json']['success']), $r['raw']);
check("booking #{$bkBadA} now confirmed", dbq('SELECT status FROM bookings WHERE id = ?', [$bkBadA])->fetchColumn() === 'confirmed');
$studentNotif = dbq("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'booking' AND data::jsonb @> ?::jsonb",
    [$studentId, json_encode(['booking_id' => $bkBadA, 'source' => 'admin'])])->fetchColumn();
check('student notified on confirm', (int) $studentNotif >= 1, "got {$studentNotif}");

$r = admin_action($bkBadA, 'confirmed', $csrf, $cookie);
check('confirm non-pending rejected', !($r['json']['success'] ?? false), $r['raw']);

/* ═══════════════════════════════════════════════════════════════════
   PART 2 - cancel pending/confirmed releases nothing, notifies both
   ═══════════════════════════════════════════════════════════════════ */
echo "\n=== Part 2: cancel pending/confirmed ===\n";

$bkCancel = $makeBooking('confirmed');
$r = admin_action($bkCancel, 'cancelled', $csrf, $cookie, 'Admin action test');
check('cancel confirmed accepted', !empty($r['json']['success']), $r['raw']);
$row = dbq('SELECT status, cancellation_reason FROM bookings WHERE id = ?', [$bkCancel])->fetch();
check("booking #{$bkCancel} cancelled", $row['status'] === 'cancelled');
check('cancellation reason stored', $row['cancellation_reason'] === 'Admin action test', $row['cancellation_reason'] ?? 'null');
check('property still available', dbq('SELECT is_available FROM properties WHERE id = ?', [$propertyId])->fetchColumn() == 't');
check('no tenancy created for cancelled booking', (int) dbq('SELECT COUNT(*) FROM tenancies WHERE booking_id = ?', [$bkCancel])->fetchColumn() === 0);
foreach (['student_id' => $studentId, 'owner_id' => $ownerId] as $who => $uid) {
    $n = dbq("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND data::jsonb @> ?::jsonb",
        [$uid, json_encode(['booking_id' => $bkCancel, 'source' => 'admin'])])->fetchColumn();
    check("{$who} notified on cancel", (int) $n >= 1, "got {$n}");
}

$r = admin_action($bkBadA, 'cancelled', $csrf, $cookie);
check('cancel confirmed (bk) accepted', !empty($r['json']['success']), $r['raw']);

/* ═══════════════════════════════════════════════════════════════════
   PART 3 - cancel ACTIVE booking syncs tenancy + property availability
   ═══════════════════════════════════════════════════════════════════ */
echo "\n=== Part 3: cancel active booking syncs tenancy + availability ===\n";

$bkActive = $makeBooking('active');
$tnIns = dbq("INSERT INTO tenancies (booking_id, property_id, student_id, owner_id, payment_plan, start_date, end_date, num_months, rent_per_month, deposit_amount, total_rent, rent_paid, status, created_at, updated_at)
    VALUES (?, ?, ?, ?, 'monthly', CURRENT_DATE, CURRENT_DATE + INTERVAL '3 months', 3, 8000, 4000, 24000, 8000, 'active', NOW(), NOW())
    RETURNING id", [$bkActive, $propertyId, $studentId, $ownerId]);
$tenancyId = (int) $tnIns->fetchColumn();
dbq('UPDATE properties SET is_available = false WHERE id = ?', [$propertyId]);
check('tenancy #' . $tenancyId . ' active + property locked for setup', true);

$r = admin_action($bkActive, 'cancelled', $csrf, $cookie, 'Admin early termination');
check('cancel active booking accepted', !empty($r['json']['success']), $r['raw']);
check('booking #' . $bkActive . ' cancelled',
    dbq('SELECT status FROM bookings WHERE id = ?', [$bkActive])->fetchColumn() === 'cancelled');
$tRow = dbq('SELECT status, cancelled_at FROM tenancies WHERE id = ?', [$tenancyId])->fetch();
check('tenancy cancelled', $tRow['status'] === 'cancelled', $tRow['status'] ?? '');
check('tenancy cancelled_at set', $tRow['cancelled_at'] !== null);
check('property released (is_available=true)',
    dbq('SELECT is_available FROM properties WHERE id = ?', [$propertyId])->fetchColumn() == 't');
$studentActive = dbq("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = 'Booking Cancelled' AND data::jsonb @> ?::jsonb",
    [$studentId, json_encode(['booking_id' => $bkActive])])->fetchColumn();
$ownerActive = dbq("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = 'Tenancy Cancelled' AND data::jsonb @> ?::jsonb",
    [$ownerId, json_encode(['booking_id' => $bkActive])])->fetchColumn();
check('student notified of cancellation', (int) $studentActive >= 1, "got {$studentActive}");
check('owner notified of tenancy cancellation', (int) $ownerActive >= 1, "got {$ownerActive}");

/* ═══════════════════════════════════════════════════════════════════
   PART 4 - completed booking cannot be cancelled; audit log written
   ═══════════════════════════════════════════════════════════════════ */
echo "\n=== Part 4: completed booking + audit log ===\n";

$bkDone = $makeBooking('completed');
dbq("INSERT INTO tenancies (booking_id, property_id, student_id, owner_id, payment_plan, start_date, end_date, num_months, rent_per_month, deposit_amount, total_rent, status, completed_at, created_at, updated_at)
    VALUES (?, ?, ?, ?, 'monthly', CURRENT_DATE, CURRENT_DATE + INTERVAL '3 months', 3, 8000, 4000, 24000, 'completed', NOW(), NOW(), NOW())",
    [$bkDone, $propertyId, $studentId, $ownerId]);
$r = admin_action($bkDone, 'cancelled', $csrf, $cookie);
check('cancel completed booking rejected', !($r['json']['success'] ?? false), $r['raw']);
check('booking #' . $bkDone . ' still completed',
    dbq('SELECT status FROM bookings WHERE id = ?', [$bkDone])->fetchColumn() === 'completed');

$adminId = (int) dbq("SELECT id FROM users WHERE email = 'admin@stayrent.com' AND role = 'admin' LIMIT 1")->fetchColumn();
$logCount = dbq("SELECT COUNT(*) FROM admin_logs WHERE admin_id = ? AND action = 'update_status' AND target_type = 'booking' AND target_id = ?",
    [$adminId, $bkActive])->fetchColumn();
check('admin_logs audit row written', (int) $logCount >= 1, "got {$logCount}");

/* ─── Cleanup ───────────────────────────────────────────────── */
dbq('DELETE FROM notifications WHERE user_id = ?', [$studentId]);
dbq('DELETE FROM notifications WHERE user_id = ?', [$ownerId]);
dbq('DELETE FROM tenancies WHERE booking_id IN (?, ?, ?)', [$bkActive, $bkDone, $bkActive]);
dbq('DELETE FROM bookings WHERE id IN (?, ?, ?, ?)', [$bkBadA, $bkCancel, $bkActive, $bkDone]);
dbq('DELETE FROM properties WHERE id = ?', [$propertyId]);
dbq('DELETE FROM users WHERE id IN (?, ?)', [$studentId, $ownerId]);
@unlink($cookie);

echo str_repeat('=', 72) . "\n";
echo "RESULT: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
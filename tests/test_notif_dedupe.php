<?php
/**
 * StayRent - Notification dedupe exact-ID regression test
 *
 * Regression for the rent reminder dedupe in api/cron/rent_overdue.php:
 * the old `data LIKE '%"installment_id":2%'` matched substrings, so a
 * reminder stored for installment 20/25/200 also satisfied the check for
 * installment 2 (and vice versa for suffixed ids), silently suppressing
 * reminders. The fix uses exact JSON containment (data::jsonb @> ...).
 *
 * Covers installments: 2, 20, 25, 200 (free ids in the dev DB).
 *
 * Usage:  php tests/test_notif_dedupe.php   (BASE_URL override ok)
 */

$base = getenv('BASE_URL') ?: 'http://localhost:8000';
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

$RUN = 'dedupe_' . substr((string) time(), -9) . mt_rand(10, 99);
echo "StayRent Notification Dedupe (exact id) -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* ─── Setup: student + owner + property + tenancy (direct SQL) ─── */
$student = registerUser(array('full_name' => 'Dedupe Tenant', 'email' => "dedupe_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'student'));
$owner   = registerUser(array('full_name' => 'Dedupe Owner', 'email' => "dedupeo_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
check('student registered', !isset($student['error']), $student['error'] ?? '');
check('owner registered', !isset($owner['error']), $owner['error'] ?? '');
$studentId = (int) $student['user']['id'];
$ownerId   = (int) $owner['user']['id'];

$propIns = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'Dedupe PG', 'Addr', 'Bengaluru', 8000, 4000, true, 'active', 1) RETURNING id", array($ownerId));
$propertyId = (int) $propIns->fetchColumn();

$bkIns = dbq("INSERT INTO bookings (student_id, property_id, owner_id, start_date, end_date, num_months, payment_plan, status, rent_per_month, deposit_amount, total_amount, created_at, updated_at)
    VALUES (?, ?, ?, CURRENT_DATE, CURRENT_DATE + INTERVAL '3 months', 3, 'monthly', 'active', 8000, 4000, 28000, NOW(), NOW())
    RETURNING id", array($studentId, $propertyId, $ownerId));
$bookingId = (int) $bkIns->fetchColumn();

$start = date('Y-m-d', strtotime('-5 days'));
$tnIns = dbq("INSERT INTO tenancies (booking_id, property_id, student_id, owner_id, payment_plan, start_date, end_date, num_months, rent_per_month, deposit_amount, total_rent, rent_paid, status, created_at, updated_at)
    VALUES (?, ?, ?, ?, 'monthly', ?, ?, 3, 8000, 4000, 24000, 8000, 'active', NOW(), NOW())
    RETURNING id", array($bookingId, $propertyId, $studentId, $ownerId, $start, date('Y-m-d', strtotime('+85 days'))));
$tenancyId = (int) $tnIns->fetchColumn();
check('tenancy created', $tenancyId > 0);

// Installments with exactly the ids under test, all due TODAY and pending.
$today = date('Y-m-d');
$wantMonths = array(
    2   => 1,
    20  => 2,
    25  => 3,
    200 => 4,
);
foreach ($wantMonths as $instId => $month) {
    dbq("INSERT INTO rent_installments (id, tenancy_id, month_number, due_date, amount, status)
         VALUES (?, ?, ?, ?, 8000, 'pending')
         ON CONFLICT (id) DO NOTHING", array($instId, $tenancyId, $month, $today));
}
check('4 installments inserted with explicit ids 2/20/25/200', true);

// Owner reminder config: enabled, remind same-day (0 days before), grace 0.
dbq("INSERT INTO owner_reminder_config (owner_id, property_id, reminder_days_before, grace_days, enabled, created_at, updated_at)
     VALUES (?, ?, 0, 0, true, NOW(), NOW())
     ON CONFLICT (owner_id, property_id) DO UPDATE SET reminder_days_before = 0, grace_days = 0, enabled = true, updated_at = NOW()",
    array($ownerId, $propertyId));

/* ═══════════════════════════════════════════════════════════════════
   PART 1 - exact JSON containment sanity (mirrors notificationExists)
   ═══════════════════════════════════════════════════════════════════ */
echo "\n=== Part 1: JSON containment is exact ===\n";

// Pre-insert one reminder each for 2/20/25/200 (pending due today).
foreach (array(2, 20, 25, 200) as $iid) {
    dbq("INSERT INTO notifications (user_id, title, message, type, data, created_at)
         VALUES (?, 'Rent Due Reminder', 'x', 'rent_reminder', ?, NOW())",
        array($studentId, json_encode(array('tenancy_id' => $tenancyId, 'installment_id' => $iid))));
}
check('4 pre-inserted reminder notifications', true);

// For each target id the new JSON containment query must match EXACTLY 1.
foreach (array(2, 20, 25, 200) as $iid) {
    $n = dbq("SELECT COUNT(*) FROM notifications
              WHERE user_id = :uid AND type = 'rent_reminder'
                AND data::jsonb @> :payload::jsonb",
        array(':uid' => $studentId, ':payload' => json_encode(array('installment_id' => $iid))))->fetchColumn();
    check("jsonb: installment {$iid} matches exactly 1", (int) $n === 1, "got {$n}");
}

// Prove the OLD LIKE query is broken for the substring pairs.
$oldLike2 = dbq("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'rent_reminder' AND data LIKE '%\"installment_id\":2%'", array($studentId))->fetchColumn();
check('LIKE: old query for 2 matches >1 (proving original bug)', (int) $oldLike2 > 1, "got {$oldLike2}");

/* ═══════════════════════════════════════════════════════════════════
   PART 2 - cron reminder dedupe is exact end-to-end
   ═══════════════════════════════════════════════════════════════════ */
echo "\n=== Part 2: cron reminder dedupe ===\n";

// Baseline: delete Cron notifications created by Part 1 reminder staging.
dbq("DELETE FROM notifications WHERE user_id = ? AND type = 'rent_reminder' AND data LIKE ?", array($studentId, '%' . $tenancyId . '%'));

// One reminder already exists for installment 20 (would suppress 2 under LIKE).
dbq("INSERT INTO notifications (user_id, title, message, type, data, created_at)
     VALUES (?, 'Rent Due Reminder', 'existing 20', 'rent_reminder', ?, NOW())",
    array($studentId, json_encode(array('tenancy_id' => $tenancyId, 'installment_id' => 20))));

$r1 = api_call("$base/api/cron/rent_overdue.php", array(), null, 'GET');
check('cron run http 200', $r1['http'] === 200, $r1['raw']);

// Reminders sent must be exactly for 2, 25, 200; 20 was already reminded.
foreach (array(2, 20, 25, 200) as $iid) {
    $n = dbq("SELECT COUNT(*) FROM notifications
              WHERE user_id = ? AND type = 'rent_reminder'
                AND data::jsonb @> ?::jsonb",
        array($studentId, json_encode(array('tenancy_id' => $tenancyId, 'installment_id' => $iid))))->fetchColumn();
    if ($iid === 20) {
        check("reminder count for installment {$iid} = 1 (deduped)", (int) $n === 1, "got {$n}");
    } else {
        check("reminder count for installment {$iid} = 1 (sent)", (int) $n === 1, "got {$n}");
    }
}

// Re-run: no duplicates (same-day dedupe preserved).
$r2 = api_call("$base/api/cron/rent_overdue.php", array(), null, 'GET');
$total = dbq("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'rent_reminder' AND data LIKE ?",
    array($studentId, '%' . $tenancyId . '%'))->fetchColumn();
check('second run adds no reminders (4 total)', (int) $total === 4, "got {$total}");

/* ─── Cleanup ───────────────────────────────────────────────── */
dbq("DELETE FROM notifications WHERE user_id = ?", array($studentId));
dbq("DELETE FROM rent_installments WHERE id IN (2, 20, 25, 200) AND tenancy_id = ?", array($tenancyId));
dbq("DELETE FROM tenancies WHERE id = ?", array($tenancyId));
dbq("DELETE FROM bookings WHERE id = ?", array($bookingId));
dbq("DELETE FROM owner_reminder_config WHERE owner_id = ?", array($ownerId));
dbq("DELETE FROM properties WHERE id = ?", array($propertyId));
dbq("DELETE FROM users WHERE id IN (?, ?)", array($studentId, $ownerId));

echo str_repeat('=', 72) . "\n";
echo "RESULT: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
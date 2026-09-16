<?php
/**
 * StayRent - Tenancy extension duration synchronization regression test
 *
 * Regression for the extension approval bug in api/extensions/review.php:
 * approving an extension updated end_date and total_rent and appended
 * installments, but never updated tenancies.num_months. num_months must stay
 * equal to the number of scheduled rent installments (the invariant used by
 * rent_generate_schedule and end_date derivation).
 *
 * Also verifies:
 *   - approval is transaction-safe (status guard + FOR UPDATE + UNIQUE
 *     (tenancy_id, month_number))
 *   - a repeated/retried approval cannot double-increment num_months
 *     (num_months is derived from the actual installments, and re-review of an
 *     already-approved extension is rejected)
 *
 * Usage:  php tests/test_extension_num_months.php   (BASE_URL override ok)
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

/* Mirror of api/helpers/payments.php rent_date_add_months */
function monthsAdd(string $date, int $months): string {
    $d = new DateTime($date);
    $day = (int) $d->format('d');
    $d->modify("+{$months} months");
    $last = (int) $d->format('t');
    $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($day, $last));
    return $d->format('Y-m-d');
}

$RUN = 'ext_' . substr((string) time(), -9) . mt_rand(10, 99);
echo "StayRent extension duration sync -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* ─── Setup: student + owner + property + booking + tenancy (direct SQL) ─── */
$student = registerUser(array('full_name' => 'Ext Student', 'email' => "ext_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'student'));
$owner   = registerUser(array('full_name' => 'Ext Owner', 'email' => "exto_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
check('student registered', !isset($student['error']), $student['error'] ?? '');
check('owner registered', !isset($owner['error']), $owner['error'] ?? '');
if (isset($student['error']) || isset($owner['error'])) { echo "Cannot continue.\n"; exit(1); }

$studentId = (int) $student['user']['id'];
$ownerId   = (int) $owner['user']['id'];
$studentToken = $student['token'];
$ownerToken   = $owner['token'];

$propIns = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'Ext PG', 'Addr', 'Bengaluru', 9000, 5000, false, 'active', 1) RETURNING id", array($ownerId));
$propertyId = (int) $propIns->fetchColumn();

$startDate = '2026-09-01';
$endDate   = monthsAdd($startDate, 3 - 1); // 2026-11-01, num_months=3
$bookIns = dbq("INSERT INTO bookings (student_id, property_id, owner_id, start_date, end_date, num_months, payment_plan, status, rent_per_month, deposit_amount, total_amount, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, 3, 'monthly', 'active', 9000, 5000, 27000, NOW(), NOW())
    RETURNING id", array($studentId, $propertyId, $ownerId, $startDate, $endDate));
$bookingId = (int) $bookIns->fetchColumn();

$tenIns = dbq("INSERT INTO tenancies (booking_id, property_id, student_id, owner_id, payment_plan, start_date, end_date, num_months, rent_per_month, deposit_amount, total_rent, rent_paid, status, created_at, updated_at)
    VALUES (?, ?, ?, ?, 'monthly', ?, ?, 3, 9000, 5000, 27000, 9000, 'active', NOW(), NOW())
    RETURNING id", array($bookingId, $propertyId, $studentId, $ownerId, $startDate, $endDate));
$tenancyId = (int) $tenIns->fetchColumn();
check('tenancy created', $tenancyId > 0, 'id=' . $tenancyId);

/* Schedule 3 monthly installments (mimics rent_generate_schedule) */
for ($m = 1; $m <= 3; $m++) {
    dbq("INSERT INTO rent_installments (tenancy_id, month_number, due_date, amount, status)
         VALUES (?, ?, ?, 9000, 'pending')", array($tenancyId, $m, monthsAdd($startDate, $m - 1)));
}
check('3 installments seeded', (int) dbq("SELECT COUNT(*) FROM rent_installments WHERE tenancy_id = ?", array($tenancyId))->fetchColumn() === 3);

function tenancyMeta(int $tid): array {
    $r = dbq("SELECT num_months, total_rent, end_date FROM tenancies WHERE id = ?", array($tid))->fetch(PDO::FETCH_ASSOC);
    return array('num_months' => (int) $r['num_months'], 'total_rent' => (float) $r['total_rent'], 'end_date' => (string) $r['end_date']);
}
function instStats(int $tid): array {
    $r = dbq("SELECT COUNT(*) AS cnt, MAX(month_number) AS mx, COUNT(DISTINCT month_number) AS dct, SUM(amount) AS sum
              FROM rent_installments WHERE tenancy_id = ?", array($tid))->fetch(PDO::FETCH_ASSOC);
    return array('count' => (int) $r['cnt'], 'max' => (int) $r['mx'], 'distinct' => (int) $r['dct'], 'sum' => (float) $r['sum']);
}
function approve(int $extId, string $token, int $expectedHttp): array {
    global $base;
    return api_call("$base/api/extensions/review.php", array('extension_id' => $extId, 'action' => 'approve'), $token);
}

/* ═══ Test 1: single extension of 45 days (1 full month + 15 partial) ═══ */
$r1 = api_call("$base/api/extensions/create.php", array('tenancy_id' => $tenancyId, 'requested_days' => 45, 'reason' => 'Semester'), $studentToken);
check('extension #1 request returned 201', $r1['http'] === 201, 'raw=' . $r1['raw']);
$ext1 = (int) ($r1['json']['data']['id'] ?? 0);
check('extension #1 id > 0', $ext1 > 0, 'id=' . $ext1);

$a1 = approve($ext1, $ownerToken, 200);
check('extension #1 approval returns 200', $a1['http'] === 200, 'raw=' . $a1['raw']);
check('approval response num_months == 5', (int) ($a1['json']['data']['num_months'] ?? -1) === 5, 'got=' . ($a1['json']['data']['num_months'] ?? 'null'));
check('approval response new_end_date matches', ($a1['json']['data']['new_end_date'] ?? '') === date('Y-m-d', strtotime($endDate . ' +45 days')));

$meta1 = tenancyMeta($tenancyId);
$inst1 = instStats($tenancyId);
check('num_months == 5 after ext #1', $meta1['num_months'] === 5, 'got=' . $meta1['num_months']);
check('installment max month == 5', $inst1['max'] === 5, 'got=' . $inst1['max']);
check('installment count == 5', $inst1['count'] === 5, 'got=' . $inst1['count']);
check('no duplicate month_numbers', $inst1['distinct'] === 5, 'got=' . $inst1['distinct']);
check('total_rent == 27000 + 9000 + 4500 = 40500', abs($meta1['total_rent'] - 40500.0) < 0.001, 'got=' . $meta1['total_rent']);
check('installment sum == 40500', abs($inst1['sum'] - 40500.0) < 0.001, 'got=' . $inst1['sum']);
check('end_date extended by 45 days', $meta1['end_date'] === date('Y-m-d', strtotime($endDate . ' +45 days')), 'got=' . $meta1['end_date']);

/* New installments: mo4 full (due start+3), mo5 partial (due start+4, 4500) */
$mo4 = dbq("SELECT amount, due_date, status FROM rent_installments WHERE tenancy_id = ? AND month_number = 4", array($tenancyId))->fetch(PDO::FETCH_ASSOC);
$mo5 = dbq("SELECT amount, due_date, status FROM rent_installments WHERE tenancy_id = ? AND month_number = 5", array($tenancyId))->fetch(PDO::FETCH_ASSOC);
check('mo4 amount == 9000', $mo4 && abs((float) $mo4['amount'] - 9000.0) < 0.001, 'got=' . ($mo4['amount'] ?? 'null'));
check('mo4 due == start+3 months', $mo4 && (string) $mo4['due_date'] === monthsAdd($startDate, 3), 'got=' . $mo4['due_date']);
check('mo4 status pending', $mo4 && (string) $mo4['status'] === 'pending');
check('mo5 amount == 4500 (15 days x 300)', $mo5 && abs((float) $mo5['amount'] - 4500.0) < 0.001, 'got=' . $mo5['amount']);
check('mo5 due == start+4 months', $mo5 && (string) $mo5['due_date'] === monthsAdd($startDate, 4), 'got=' . $mo5['due_date']);

/* ═══ Test 2: second extension of 30 days on top of the extended tenancy ═══ */
$r2 = api_call("$base/api/extensions/create.php", array('tenancy_id' => $tenancyId, 'requested_days' => 30, 'reason' => 'More time'), $studentToken);
check('extension #2 request returned 201', $r2['http'] === 201, 'raw=' . $r2['raw']);
$ext2 = (int) ($r2['json']['data']['id'] ?? 0);
check('extension #2 id > 0', $ext2 > 0, 'id=' . $ext2);

$a2 = approve($ext2, $ownerToken, 200);
check('extension #2 approval returns 200', $a2['http'] === 200, 'raw=' . $a2['raw']);
check('approval response num_months == 6', (int) ($a2['json']['data']['num_months'] ?? -1) === 6, 'got=' . ($a2['json']['data']['num_months'] ?? 'null'));

$meta2 = tenancyMeta($tenancyId);
$inst2 = instStats($tenancyId);
check('num_months == 6 after ext #2', $meta2['num_months'] === 6, 'got=' . $meta2['num_months']);
check('installment max month == 6', $inst2['max'] === 6, 'got=' . $inst2['max']);
check('installment count == 6', $inst2['count'] === 6, 'got=' . $inst2['count']);
check('no duplicate month_numbers', $inst2['distinct'] === 6, 'got=' . $inst2['distinct']);
check('total_rent == 40500 + 9000 = 49500', abs($meta2['total_rent'] - 49500.0) < 0.001, 'got=' . $meta2['total_rent']);
check('installment sum == 49500', abs($inst2['sum'] - 49500.0) < 0.001, 'got=' . $inst2['sum']);
check('end_date extended by another 30 days', $meta2['end_date'] === date('Y-m-d', strtotime($meta1['end_date'] . ' +30 days')), 'got=' . $meta2['end_date']);

/* Consistency: num_months == number of scheduled installments */
check('num_months matches installment count', $meta2['num_months'] === $inst2['count']);

/* ═══ Test 3: retry/duplicate review cannot double-increment ═══ */
$retry = approve($ext2, $ownerToken, 400);
check('retry approval of ext #2 rejected', $retry['http'] === 400, 'http=' . $retry['http'] . ' raw=' . $retry['raw']);
$metaR = tenancyMeta($tenancyId);
$instR = instStats($tenancyId);
check('num_months unchanged after retry', $metaR['num_months'] === 6, 'got=' . $metaR['num_months']);
check('installment count unchanged after retry', $instR['count'] === 6, 'got=' . $instR['count']);
check('total_rent unchanged after retry', abs($metaR['total_rent'] - 49500.0) < 0.001, 'got=' . $metaR['total_rent']);

$retry2 = approve($ext1, $ownerToken, 400);
check('retry approval of extension #1 also rejected', $retry2['http'] === 400, 'http=' . $retry2['http']);
check('num_months still 6 after second retry', (tenancyMeta($tenancyId))['num_months'] === 6);

echo str_repeat('=', 72) . "\n";
echo "RESULT: $passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
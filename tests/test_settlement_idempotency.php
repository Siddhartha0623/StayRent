<?php
/**
 * StayRent — Tenancy Settlement Idempotency / Integrity tests
 *
 * Covers the audited fix for api/settlements/create.php (migration
 * 025_tenancy_settlement_deposit_once.pg.sql):
 *
 *  A. duplicate security_deposit/credit rejected, COUNT stays 1
 *  B. amount != tenancies.deposit_amount rejected, no row created
 *  C. completed tenancy: complete.php creates exactly 1 credit, then
 *     create.php is refused, COUNT stays 1
 *  D. two concurrent identical requests -> exactly 1 row, exactly 1
 *     success, the loser gets a controlled 422 (no raw SQL leak)
 *  E. other settlement types untouched: late_fee and adjustment remain
 *     repeatable, and manual adjustment still works on a completed tenancy
 *  F. owner-wallet invariant: settlement rows never create wallet earnings
 *     (tenancy_settlements are NEVER read by the owner wallet)
 *
 * Usage: php tests/test_settlement_idempotency.php
 * Requires: dev server (localhost:8000) + Postgres up, migration 025 applied.
 *
 * Idempotent: every created row is removed on teardown.
 */

/* ── Child process for the concurrency case (D) ───────────────── */
if (($argv[1] ?? '') === '--deposit-child') {
    $url   = (string) ($argv[2] ?? '');
    $token = (string) ($argv[3] ?? '');
    $body  = (string) ($argv[4] ?? '');
    usleep(random_int(0, 120000)); // jitter so both children genuinely overlap
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
        CURLOPT_TIMEOUT => 30,
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $j = json_decode((string) $raw, true);
    echo json_encode([
        'ok'      => true,
        'http'    => (int) $code,
        'success' => (bool) ($j['success'] ?? false),
        'errors'  => $j['errors'] ?? null,
    ]) . "\n";
    exit(0);
}

$base = 'http://localhost:8000';
$passed = 0;
$failed = 0;

function check($label, $ok, $detail = '') {
    global $passed, $failed;
    if ($ok) { $passed++; echo "OK:   $label\n"; }
    else     { $failed++; echo "FAIL: $label" . ($detail !== '' ? " -- $detail" : '') . "\n"; }
}

function api_call($url, $opts = array(), $token = null, $method = 'POST') {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json', 'Accept: application/json');
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    $cfg = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_TIMEOUT => 30,
    );
    if ($opts !== array()) $cfg[CURLOPT_POSTFIELDS] = json_encode($opts);
    curl_setopt_array($ch, $cfg);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return array('http' => $http, 'json' => json_decode($body, true), 'raw' => $body);
}

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', array(
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
));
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

$RUN = 'setl_' . substr((string) time(), -9) . mt_rand(10, 99);
echo "StayRent Settlement Idempotency -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* Migration 025 must be applied for the DB-level guarantee. */
$hasIndex = (int) $pdo->query("SELECT COUNT(*) FROM pg_indexes WHERE tablename='tenancy_settlements' AND indexname='uk_settlement_deposit_credit_once'")->fetchColumn();
check('migration 025 index present', $hasIndex === 1);

$owner = registerUser(array(
    'full_name' => 'Settlement Owner', 'email' => "setl_owner_{$RUN}@test.com",
    'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999),
));
check('owner registered', !isset($owner['error']), $owner['error'] ?? '');
$ownerId = (int) $owner['user']['id'];
$otoken  = $owner['token'];

/**
 * Fixture: a real active tenancy with a real scheduled deposit.
 * rent_installments are all 'waived' so tenancies/complete.php's
 * "no unpaid or overdue rent" gate passes.
 */
function makeTenancy(int $ownerId, int $studentId, float $deposit, string $status = 'active'): int {
    // PDO renders a PHP false as '' for a boolean column, so pass explicit literals.
    $isAvailable = ($status === 'active') ? 'true' : 'false';
    $p = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
        VALUES (?, ?, 'Settlement Test Address', 'Bengaluru', 8000, ?, ?, 'active', 1) RETURNING id",
        array($ownerId, 'Settlement PG ' . mt_rand(1000, 9999), $deposit, $isAvailable));
    $propertyId = (int) $p->fetchColumn();

    $b = dbq("INSERT INTO bookings (student_id, property_id, owner_id, start_date, end_date, num_months, payment_plan, status, rent_per_month, deposit_amount, total_amount, created_at, updated_at)
        VALUES (?, ?, ?, CURRENT_DATE, CURRENT_DATE + INTERVAL '2 months', 2, 'full_upfront', 'active', 8000, ?, 21000, NOW(), NOW()) RETURNING id",
        array($studentId, $propertyId, $ownerId, $deposit));
    $bookingId = (int) $b->fetchColumn();

    $t = dbq("INSERT INTO tenancies (booking_id, property_id, student_id, owner_id, payment_plan, start_date, end_date, num_months, rent_per_month, deposit_amount, total_rent, rent_paid, status, completed_at, cancelled_at, created_at, updated_at)
        VALUES (?, ?, ?, ?, 'full_upfront', CURRENT_DATE, CURRENT_DATE + INTERVAL '2 months', 2, 8000, ?, 16000, 16000, ?, CASE WHEN ? = 'completed' THEN NOW() ELSE NULL END, CASE WHEN ? = 'cancelled' THEN NOW() ELSE NULL END, NOW(), NOW()) RETURNING id",
        array($bookingId, $propertyId, $studentId, $ownerId, $deposit, $status, $status, $status));
    $tenancyId = (int) $t->fetchColumn();

    foreach ([1, 2] as $m) {
        dbq("INSERT INTO rent_installments (tenancy_id, month_number, due_date, amount, status, created_at, updated_at)
            VALUES (?, ?, CURRENT_DATE + INTERVAL '1 month' * ?, 8000, 'waived', NOW(), NOW())",
            array($tenancyId, $m, $m));
    }
    return $tenancyId;
}

function depCount(int $tenancyId, string $direction = 'credit'): int {
    return (int) dbq("SELECT COUNT(*) FROM tenancy_settlements WHERE tenancy_id = ? AND type = 'security_deposit' AND direction = ?", array($tenancyId, $direction))->fetchColumn();
}

$student = registerUser(array('full_name' => 'Settlement Tenant', 'email' => "setl_stu_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'student'));
$studentId = (int) ($student['user']['id'] ?? 0);
check('student registered', !isset($student['error']), $student['error'] ?? '');

$tenancies = array();

/* ═══ A. Duplicate security_deposit credit is rejected ═══════════ */
echo "\n=== A. duplicate security_deposit/credit rejected ===\n";
$tA = makeTenancy($ownerId, $studentId, 5000.00);
$tenancies[] = $tA;

$a1 = api_call("$base/api/settlements/create.php", array(
    'tenancy_id' => $tA, 'type' => 'security_deposit', 'direction' => 'credit',
    'amount' => 5000, 'note' => 'deposit returned on checkout',
), $otoken);
check('A first deposit credit created (201)', $a1['http'] === 201, $a1['raw']);

$a2 = api_call("$base/api/settlements/create.php", array(
    'tenancy_id' => $tA, 'type' => 'security_deposit', 'direction' => 'credit',
    'amount' => 5000, 'note' => 'duplicate attempt',
), $otoken);
check('A duplicate deposit credit rejected (422)', $a2['http'] === 422, $a2['raw']);
check('A duplicate rejection is a clean API error (no raw SQL)', !preg_match('/SQLSTATE|PDOException|DETAIL:/i', (string) $a2['raw']), $a2['raw']);
check('A COUNT remains exactly 1', depCount($tA) === 1, 'got ' . depCount($tA));

$a3 = api_call("$base/api/settlements/create.php", array(
    'tenancy_id' => $tA, 'type' => 'security_deposit', 'direction' => 'credit', 'amount' => 5000,
), $otoken);
check('A third attempt still rejected', $a3['http'] === 422, $a3['raw']);
check('A COUNT still 1 after third attempt', depCount($tA) === 1, 'got ' . depCount($tA));

/* ═══ B. Amount must equal the tenancy deposit ═══════════════════ */
echo "\n=== B. wrong deposit amount rejected ===\n";
$tB = makeTenancy($ownerId, $studentId, 8000.00);
$tenancies[] = $tB;

$b1 = api_call("$base/api/settlements/create.php", array(
    'tenancy_id' => $tB, 'type' => 'security_deposit', 'direction' => 'credit', 'amount' => 999999,
), $otoken);
check('B inflated amount rejected (422)', $b1['http'] === 422, $b1['raw']);
check('B no row created for inflated amount', depCount($tB) === 0, 'got ' . depCount($tB));

$b2 = api_call("$base/api/settlements/create.php", array(
    'tenancy_id' => $tB, 'type' => 'security_deposit', 'direction' => 'credit', 'amount' => 7999.99,
), $otoken);
check('B off-by-one-paisa amount rejected (422)', $b2['http'] === 422, $b2['raw']);
check('B still no row created', depCount($tB) === 0, 'got ' . depCount($tB));

$b3 = api_call("$base/api/settlements/create.php", array(
    'tenancy_id' => $tB, 'type' => 'security_deposit', 'direction' => 'credit', 'amount' => 8000,
), $otoken);
check('B exact deposit amount accepted (201)', $b3['http'] === 201, $b3['raw']);
check('B exactly one row now exists', depCount($tB) === 1, 'got ' . depCount($tB));

/* ═══ C. Completed tenancy: complete.php already credited it ════ */
echo "\n=== C. completed tenancy deposit is one-shot ===\n";
$tC = makeTenancy($ownerId, $studentId, 4500.00);
$tenancies[] = $tC;

$c0 = api_call("$base/api/tenancies/complete.php", array('id' => $tC, 'deposit_refund_note' => 'all settled'), $otoken);
check('C tenancy completed via legitimate flow', $c0['http'] === 200 && ($c0['json']['data']['status'] ?? '') === 'completed', $c0['raw']);
check('C complete.php recorded exactly 1 deposit credit', depCount($tC) === 1, 'got ' . depCount($tC));
check('C complete.php refund equals the tenancy deposit', (float) ($c0['json']['data']['deposit_refunded'] ?? 0) === 4500.0, $c0['raw']);

$c1 = api_call("$base/api/settlements/create.php", array(
    'tenancy_id' => $tC, 'type' => 'security_deposit', 'direction' => 'credit', 'amount' => 4500,
), $otoken);
check('C second deposit credit on completed tenancy rejected (422)', $c1['http'] === 422, $c1['raw']);
check('C COUNT remains 1 after create.php attempt', depCount($tC) === 1, 'got ' . depCount($tC));

$c2 = api_call("$base/api/tenancies/complete.php", array('id' => $tC), $otoken);
check('C complete.php itself is not re-runnable', $c2['http'] !== 200, $c2['raw']);
check('C COUNT still 1 after second complete.php', depCount($tC) === 1, 'got ' . depCount($tC));

/* ═══ D. Concurrent duplicate requests ═════════════════════════ */
echo "\n=== D. two concurrent identical requests ===\n";
$tD = makeTenancy($ownerId, $studentId, 6000.00);
$tenancies[] = $tD;

$url  = "$base/api/settlements/create.php";
$json = json_encode(array('tenancy_id' => $tD, 'type' => 'security_deposit', 'direction' => 'credit', 'amount' => 6000));
$desc = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('file', sys_get_temp_dir() . '/sr_setl_child.err', 'a'));
$procs = array();
foreach (array(1, 2) as $_i) {
    $ph = proc_open(array(PHP_BINARY, __FILE__, '--deposit-child', $url, $otoken, $json), $desc, $pipes, __DIR__);
    $procs[] = array($ph, $pipes);
}
$results = array();
foreach ($procs as $pr) {
    list($ph, $pipes) = $pr;
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[0]); fclose($pipes[1]);
    proc_close($ph);
    $results[] = json_decode(trim((string) $out), true);
}
$winners = 0; $losers422 = 0; $rawLeak = false; $other = array();
foreach ($results as $r) {
    if (($r['http'] ?? 0) === 201) { $winners++; }
    elseif (($r['http'] ?? 0) === 422) { $losers422++; }
    else { $other[] = $r; }
    if (isset($r['errors']) && preg_match('/SQLSTATE|PDOException|DETAIL:/i', json_encode($r))) { $rawLeak = true; }
}
check('D exactly one concurrent request won (201)', $winners === 1, json_encode($results));
check('D the loser got a controlled 422', $losers422 === 1, json_encode($results));
check('D no unexpected status codes', empty($other), json_encode($other));
check('D no raw SQL error exposed to the client', $rawLeak === false, json_encode($results));
check('D exactly one settlement row exists after the race', depCount($tD) === 1, 'got ' . depCount($tD));

/* ═══ E. Other settlement types stay repeatable ════════════════ */
echo "\n=== E. other settlement types unaffected ===\n";
$tE = makeTenancy($ownerId, $studentId, 2000.00);
$tenancies[] = $tE;

$e1 = api_call("$base/api/settlements/create.php", array('tenancy_id' => $tE, 'type' => 'late_fee', 'direction' => 'debit', 'amount' => 250), $otoken);
$e2 = api_call("$base/api/settlements/create.php", array('tenancy_id' => $tE, 'type' => 'late_fee', 'direction' => 'debit', 'amount' => 250), $otoken);
check('E late_fee debit still repeatable (2 x 201)', $e1['http'] === 201 && $e2['http'] === 201, $e1['raw'] . ' | ' . $e2['raw']);
$lateCount = (int) dbq("SELECT COUNT(*) FROM tenancy_settlements WHERE tenancy_id = ? AND type = 'late_fee'", array($tE))->fetchColumn();
check('E two late_fee rows persisted', $lateCount === 2, 'got ' . $lateCount);

$e3 = api_call("$base/api/settlements/create.php", array('tenancy_id' => $tE, 'type' => 'adjustment', 'direction' => 'debit', 'amount' => 1200, 'note' => 'wall damage'), $otoken);
$e4 = api_call("$base/api/settlements/create.php", array('tenancy_id' => $tE, 'type' => 'adjustment', 'direction' => 'credit', 'amount' => 300, 'note' => 'goodwill'), $otoken);
check('E adjustment debit still allowed (201)', $e3['http'] === 201, $e3['raw']);
check('E adjustment credit still allowed (201)', $e4['http'] === 201, $e4['raw']);

$e5 = api_call("$base/api/settlements/create.php", array('tenancy_id' => $tE, 'type' => 'security_deposit', 'direction' => 'debit', 'amount' => 2000, 'note' => 'deposit withheld: damages'), $otoken);
check('E security_deposit DEBIT (damage deduction) still repeatable', $e5['http'] === 201, $e5['raw']);
$e6 = api_call("$base/api/settlements/create.php", array('tenancy_id' => $tE, 'type' => 'security_deposit', 'direction' => 'debit', 'amount' => 500), $otoken);
check('E second security_deposit debit also allowed', $e6['http'] === 201, $e6['raw']);
$debitCount = (int) dbq("SELECT COUNT(*) FROM tenancy_settlements WHERE tenancy_id = ? AND type = 'security_deposit' AND direction = 'debit'", array($tE))->fetchColumn();
check('E two security_deposit debit rows persisted', $debitCount === 2, 'got ' . $debitCount);

// Manual adjustment must remain possible on an already-completed tenancy.
$e7 = api_call("$base/api/settlements/create.php", array(
    'tenancy_id' => $tC, 'type' => 'adjustment', 'direction' => 'debit', 'amount' => 400, 'note' => 'post-completion charge',
), $otoken);
check('E manual adjustment on a COMPLETED tenancy still allowed', $e7['http'] === 201, $e7['raw']);
check('E completed-tenancy deposit credit count still 1', depCount($tC) === 1, 'got ' . depCount($tC));

// Cancelled tenancies settle the deposit manually (tenancies/cancel.php does not auto-refund).
$tCanc = makeTenancy($ownerId, $studentId, 3000.00, 'cancelled');
$tenancies[] = $tCanc;
$e8 = api_call("$base/api/settlements/create.php", array('tenancy_id' => $tCanc, 'type' => 'security_deposit', 'direction' => 'credit', 'amount' => 3000), $otoken);
check('E manual deposit credit on a CANCELLED tenancy allowed', $e8['http'] === 201, $e8['raw']);
$e9 = api_call("$base/api/settlements/create.php", array('tenancy_id' => $tCanc, 'type' => 'security_deposit', 'direction' => 'credit', 'amount' => 3000), $otoken);
check('E ...but only once', $e9['http'] === 422, $e9['raw']);
check('E cancelled tenancy has exactly 1 deposit credit', depCount($tCanc) === 1, 'got ' . depCount($tCanc));

/* ═══ F. Owner wallet invariant ════════════════════════════════ */
echo "\n=== F. owner wallet never credited by settlements ===\n";
$walletTbls = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_name IN ('owner_wallets','owner_ledger')")->fetchColumn();
if ($walletTbls > 0) {
    $wal = (int) dbq("SELECT COUNT(*) FROM owner_wallets WHERE owner_id = ?", array($ownerId))->fetchColumn();
    $led = (int) dbq("SELECT COUNT(*) FROM owner_ledger WHERE owner_id = ?", array($ownerId))->fetchColumn();
    check('F settlement rows created no owner wallet', $wal === 0, "owner_wallets rows=$wal");
    check('F settlement rows created no owner ledger earnings', $led === 0, "owner_ledger rows=$led");
    $settlementWalletRows = (int) dbq("SELECT COUNT(*) FROM owner_ledger WHERE owner_id = ? AND description ILIKE '%settlement%'", array($ownerId))->fetchColumn();
    check('F no settlement-derived owner earnings', $settlementWalletRows === 0, "got $settlementWalletRows");
} else {
    echo "SKIP: owner_wallets/owner_ledger tables not present in this database\n";
}

/* ═══ Cleanup ═════════════════════════════════════════════════ */
echo "\n=== Cleanup ===\n";
$in = implode(',', array_fill(0, count($tenancies), '?'));
dbq("DELETE FROM tenancy_settlements WHERE tenancy_id IN ($in)", $tenancies);
dbq("DELETE FROM rent_installments WHERE tenancy_id IN ($in)", $tenancies);
dbq("DELETE FROM tenancies WHERE id IN ($in)", $tenancies);
dbq("DELETE FROM bookings WHERE property_id IN (SELECT id FROM properties WHERE owner_id = ?)", array($ownerId));
dbq("DELETE FROM properties WHERE owner_id = ?", array($ownerId));
dbq("DELETE FROM owner_verifications WHERE user_id IN (?, ?)", array($ownerId, $studentId));
dbq("DELETE FROM owner_subscriptions WHERE owner_id = ?", array($ownerId));
dbq("DELETE FROM jwt_tokens WHERE user_id IN (?, ?)", array($ownerId, $studentId));
dbq("DELETE FROM user_profiles WHERE user_id IN (?, ?)", array($ownerId, $studentId));
dbq("DELETE FROM users WHERE id IN (?, ?)", array($ownerId, $studentId));
$left = (int) dbq("SELECT COUNT(*) FROM tenancy_settlements WHERE tenancy_id IN ($in)", $tenancies)->fetchColumn();
check('cleanup: no settlement rows left', $left === 0, "got $left");
check('cleanup: no test tenancies left', (int) dbq("SELECT COUNT(*) FROM tenancies WHERE id IN ($in)", $tenancies)->fetchColumn() === 0);
check('cleanup: no test users left', (int) dbq("SELECT COUNT(*) FROM users WHERE id IN (?, ?)", array($ownerId, $studentId))->fetchColumn() === 0);

echo str_repeat('=', 72) . "\n";
echo "RESULT: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

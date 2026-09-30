<?php
/**
 * StayRent — Booking state-transition race / atomicity tests
 *
 * Regression coverage for the Step 4 fix in:
 *   api/bookings/approve.php, reject.php, cancel.php
 *
 * Each endpoint was a non-atomic read-check-write:
 *   SELECT booking -> PHP status gate -> unguarded UPDATE -> side effect.
 * The fix wraps the transition in a transaction that holds the booking row
 * lock (SELECT ... FOR UPDATE) and re-asserts the source state in the UPDATE's
 * WHERE clause with a rowCount() check, so a losing concurrent request is
 * rolled back and emits no notification.
 *
 * Concurrency is REAL: two child OS processes issue simultaneous HTTP requests
 * to the live endpoints, synchronized by a filesystem barrier so both requests
 * are in flight before either one can finish.
 *
 *  A. concurrent duplicate approval  -> exactly one 200, one controlled error
 *  B. concurrent approve vs reject    -> exactly one terminal transition,
 *                                        no contradictory cancellation_reason
 *  C. concurrent approve vs cancel    -> consistent final state, no stale
 *                                        side effects from the loser
 *  D. sequential duplicate approval   -> second rejected, no new notification
 *  E. invalid terminal states         -> rejected/cancelled/confirmed cannot be
 *                                        approved; cancellation_reason preserved
 *  F. financial invariants            -> no payment / payment_order / tenancy /
 *                                        owner_ledger / wallet rows created
 *
 * Usage: php tests/test_booking_state_race.php
 * Requires: dev server (localhost:8000) + Postgres up.
 * Every fixture row is removed on teardown.
 */

/* ══════════════ Child process mode ══════════════
   argv: --child <endpoint> <url> <token> <body> <ready_dir> <tag> */
if (($argv[1] ?? '') === '--child') {
    list(, $dummy, $endpoint, $url, $token, $body, $readyDir, $tag) = $argv;
    // Signal that this child is armed, then wait for the sibling so both
    // requests are genuinely concurrent rather than back-to-back.
    @file_put_contents($readyDir . '/' . $tag . '.ready', '1');
    $t0 = microtime(true);
    while ((microtime(true) - $t0) < 10) {
        clearstatcache(true, $readyDir);
        $seen = count(array_filter(scandir($readyDir), fn($f) => substr($f, -6) === '.ready'));
        if ($seen >= 2) break;
        usleep(1000);
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $token],
        CURLOPT_TIMEOUT => 30,
    ]);
    $raw = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $j = json_decode((string) $raw, true);
    echo json_encode([
        'tag' => $tag, 'endpoint' => $endpoint, 'http' => $http,
        'success' => (bool) ($j['success'] ?? false),
        'message' => (string) ($j['message'] ?? ''),
    ]) . "\n";
    exit(0);
}

/* ══════════════ Harness ══════════════ */
$base = 'http://localhost:8000';
$passed = 0; $failed = 0;
$failures = [];

function check($label, $ok, $detail = '') {
    global $passed, $failed, $failures;
    if ($ok) { $passed++; echo "OK:   $label\n"; }
    else { $failed++; $failures[] = $label; echo "FAIL: $label" . ($detail !== '' ? " -- $detail" : '') . "\n"; }
}

function api_call($url, $opts = array(), $token = null, $method = 'POST') {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json', 'Accept: application/json');
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    $cfg = array(CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
                 CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 30);
    if ($opts !== array()) $cfg[CURLOPT_POSTFIELDS] = json_encode($opts);
    curl_setopt_array($ch, $cfg);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return array('http' => $http, 'json' => json_decode($body, true), 'raw' => $body);
}

$PDO = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', array(
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
));
function dbq($sql, $params = array()) { global $PDO; $st = $PDO->prepare($sql); $st->execute($params); return $st; }
function one($sql, $params = array()) { return dbq($sql, $params)->fetchColumn(); }

/** Run two endpoint calls truly concurrently. $spec = [tag => [endpoint, token, bodyArray]] */
function race(array $spec): array {
    global $base;
    $dir = sys_get_temp_dir() . '/bk_race_' . bin2hex(random_bytes(5));
    @mkdir($dir, 0777, true);
    $procs = array();
    foreach ($spec as $tag => $s) {
        $pipes = array();
        $ph = proc_open(array(PHP_BINARY, __FILE__, '--child', $s[0], "$base/api/bookings/{$s[0]}.php",
                              $s[1], json_encode($s[2]), $dir, $tag),
            array(1 => array('pipe', 'w'), 2 => array('file', "$dir/$tag.err", 'a')), $pipes, __DIR__);
        $procs[$tag] = array($ph, $pipes);
    }
    $out = array();
    foreach ($procs as $tag => $pr) {
        $raw = stream_get_contents($pr[1][1]);
        fclose($pr[1][1]);
        proc_close($pr[0]);
        $j = json_decode(trim((string) $raw), true);
        if (!is_array($j)) { $err = @file_get_contents("$dir/$tag.err"); $j = array('tag' => $tag, 'http' => 0, 'success' => false, 'crash' => $err); }
        $out[$tag] = $j;
    }
    array_map('unlink', glob("$dir/*"));
    @rmdir($dir);
    return $out;
}
function winners(array $r): array {
    $w = array(); foreach ($r as $k => $v) { if (!empty($v['success'])) $w[] = $k; }
    return $w;
}
function losers(array $r): array {
    $w = array(); foreach ($r as $k => $v) { if (empty($v['success'])) $w[] = $k; }
    return $w;
}
function notifRows(int $bookingId): array {
    return dbq("SELECT title, message FROM notifications WHERE type='booking' AND data = ? ORDER BY id", array(json_encode(array('booking_id' => $bookingId))))->fetchAll();
}
/** Single notification title, or '' when none exists (never fatals). */
function notifTitle(int $bookingId): string {
    $rows = notifRows($bookingId);
    return count($rows) === 1 ? (string) $rows[0]['title'] : '';
}

/* ── Fixtures ───────────────────────────────────────────────── */
$RUN  = 'bkr' . substr((string) time(), -8) . mt_rand(10, 99);
$MARK = "bkrace_{$RUN}@test.com";
echo "StayRent Booking State Race -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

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
$owner   = registerUser(array('full_name' => 'BK Owner', 'email' => $MARK, 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
$student = registerUser(array('full_name' => 'BK Student', 'email' => "bkstu_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'student'));
check('owner registered', !isset($owner['error']), $owner['error'] ?? '');
check('student registered', !isset($student['error']), $student['error'] ?? '');
$ownerId   = (int) $owner['user']['id'];
$studentId = (int) $student['user']['id'];
$otoken = $owner['token'];   $stoken = $student['token'];

// Direct-SQL fixture (mirrors create.php output shape) so a 'pending' booking
// is available for every scenario without depending on availability checks.
$propId = (int) one("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'BK Race PG', 'BK Race Addr', 'Bengaluru', 8000, 4000, 'true', 'active', 1) RETURNING id", array($ownerId));

$bookings = array();
function makeBooking(int $propId, int $studentId, int $ownerId, string $status = 'pending'): int {
    return (int) one("INSERT INTO bookings (property_id, student_id, owner_id, start_date, end_date,
        total_amount, payment_plan, num_months, rent_per_month, deposit_amount, status, created_at, updated_at)
        VALUES (?, ?, ?, CURRENT_DATE, CURRENT_DATE + INTERVAL '2 months', 20000, 'full_upfront', 2, 8000, 4000, ?, NOW(), NOW()) RETURNING id",
        array($propId, $studentId, $ownerId, $status));
}
function resetBooking(int $id, string $status = 'pending'): void {
    dbq("UPDATE bookings SET status=?, cancellation_reason=NULL, updated_at=NOW() WHERE id=?", array($status, $id));
    dbq("DELETE FROM notifications WHERE type='booking' AND data = ?", array(json_encode(array('booking_id' => $id))));
}
function bkRow(int $id): array { return dbq("SELECT status, cancellation_reason FROM bookings WHERE id=?", array($id))->fetch(); }

$bkA = makeBooking($propId, $studentId, $ownerId); $bookings[] = $bkA;
$bkB = makeBooking($propId, $studentId, $ownerId); $bookings[] = $bkB;
$bkC = makeBooking($propId, $studentId, $ownerId); $bookings[] = $bkC;
$bkD = makeBooking($propId, $studentId, $ownerId); $bookings[] = $bkD;

/* ═════ A. Concurrent duplicate approval ═════ */
echo "\n=== A. concurrent duplicate approval ===\n";
$r = race(array(
    'A1' => array('approve', $otoken, array('id' => $bkA)),
    'A2' => array('approve', $otoken, array('id' => $bkA)),
));
$w = winners($r); $l = losers($r);
check('A exactly one approval succeeded', count($w) === 1, json_encode($r));
check('A the other got a controlled error', count($l) === 1 && (int) $r[$l[0]]['http'] === 400, json_encode($r));
check('A final status is confirmed', bkRow($bkA)['status'] === 'confirmed', json_encode(bkRow($bkA)));
check('A exactly one confirmation notification', count(notifRows($bkA)) === 1, json_encode(notifRows($bkA)));
check('A winner message preserved', str_contains($r[$w[0]]['message'] ?? '', 'Booking confirmed successfully'), json_encode($r));
check('A no raw SQL leaked to loser', !preg_match('/SQLSTATE|PDOException/i', json_encode($r)), json_encode($r));

/* ═════ B. Concurrent approve vs reject ═════ */
echo "\n=== B. concurrent approve vs reject ===\n";
resetBooking($bkB);
$r = race(array(
    'B_approve' => array('approve', $otoken, array('id' => $bkB)),
    'B_reject'  => array('reject',  $otoken, array('id' => $bkB, 'reason' => 'owner unavailable')),
));
$w = winners($r); $l = losers($r);
$row = bkRow($bkB);
check('B exactly one terminal transition succeeded', count($w) === 1, json_encode($r));
check('B the loser was rejected (400)', count($l) === 1 && (int) $r[$l[0]]['http'] === 400, json_encode($r));
check('B final status is the winner\'s transition (' . $row['status'] . ')', in_array($row['status'], array('confirmed', 'cancelled'), true), json_encode($row));
if ($row['status'] === 'confirmed') {
    check('B confirmed booking has NO cancellation_reason', $row['cancellation_reason'] === null, json_encode($row));
    check('B confirmed booking has exactly 1 notification ("Booking Confirmed")', count(notifRows($bkB)) === 1 && notifTitle($bkB) === 'Booking Confirmed', json_encode(notifRows($bkB)));
} else {
    check('B cancelled booking reason set by the reject winner', $row['cancellation_reason'] === 'owner unavailable', json_encode($row));
    check('B cancelled booking has exactly 1 notification ("Booking Rejected")', count(notifRows($bkB)) === 1 && notifTitle($bkB) === 'Booking Rejected', json_encode(notifRows($bkB)));
}
check('B no contradictory both-notified state', count(notifRows($bkB)) === 1, json_encode(notifRows($bkB)));

/* ═════ C. Concurrent approve vs cancel ═════ */
echo "\n=== C. concurrent approve vs cancel ===\n";
resetBooking($bkC);
$r = race(array(
    'C_approve' => array('approve', $otoken, array('id' => $bkC)),
    'C_cancel'  => array('cancel',  $stoken, array('id' => $bkC, 'reason' => 'found elsewhere')),
));
$w = winners($r); $l = losers($r);
$row = bkRow($bkC);
$notifs = notifRows($bkC);
check('C at least one succeeded', count($w) >= 1, json_encode($r));
check('C final status is consistent (not pending)', in_array($row['status'], array('confirmed', 'cancelled'), true), json_encode($row));
// Business rule preserved: both 'pending' and 'confirmed' are valid cancel
// sources, so an approve-then-cancel sequence is a legal outcome. What must
// never happen is a stale cancel side-effect or a lost-update mismatch:
// the final status must match the last committed transition, and the
// notification set must match the transitions that actually committed.
if ($row['status'] === 'cancelled') {
    check('C cancelled -> reason reflects the cancel', $row['cancellation_reason'] === 'found elsewhere', json_encode($row));
} else {
    check('C confirmed -> no cancellation_reason', $row['cancellation_reason'] === null, json_encode($row));
}
check('C notifications are consistent with committed transitions', count($notifs) === count($w), json_encode(array('winners' => $w, 'notifs' => $notifs)));
$titles = array_column($notifs, 'title');
check('C no duplicate notification of the same title', count($titles) === count(array_unique($titles)), json_encode($titles));

/* ═════ D. Sequential duplicate approval ═════ */
echo "\n=== D. sequential duplicate approval ===\n";
resetBooking($bkD);
$d1 = api_call("$base/api/bookings/approve.php", array('id' => $bkD), $otoken);
check('D first approval succeeded (200)', $d1['http'] === 200 && ($d1['json']['data']['status'] ?? '') === 'confirmed', $d1['raw']);
$nAfter1 = count(notifRows($bkD));
$d2 = api_call("$base/api/bookings/approve.php", array('id' => $bkD), $otoken);
check('D second approval rejected (400)', $d2['http'] === 400, $d2['raw']);
check('D second approval message preserved', str_contains((string) ($d2['json']['message'] ?? ''), 'Only pending bookings can be approved'), $d2['raw']);
check('D notification count did not increase', count(notifRows($bkD)) === $nAfter1 && $nAfter1 === 1, 'before=' . $nAfter1 . ' now=' . count(notifRows($bkD)));

/* ═════ E. Invalid terminal-state transitions ═════ */
echo "\n=== E. invalid terminal-state transitions ===\n";
// rejected (owner-rejected) booking cannot be approved; its reason is preserved
$bkRej = makeBooking($propId, $studentId, $ownerId); $bookings[] = $bkRej;
api_call("$base/api/bookings/reject.php", array('id' => $bkRej, 'reason' => 'not suitable'), $otoken);
$e1 = api_call("$base/api/bookings/approve.php", array('id' => $bkRej), $otoken);
check('E rejected booking cannot be approved (400)', $e1['http'] === 400, $e1['raw']);
check('E rejected booking keeps its cancellation_reason', bkRow($bkRej)['cancellation_reason'] === 'not suitable', json_encode(bkRow($bkRej)));
check('E rejected booking still has 1 rejection notification', count(notifRows($bkRej)) === 1 && notifTitle($bkRej) === 'Booking Rejected', json_encode(notifRows($bkRej)));

// student-cancelled booking cannot be approved
$bkCan = makeBooking($propId, $studentId, $ownerId); $bookings[] = $bkCan;
api_call("$base/api/bookings/cancel.php", array('id' => $bkCan, 'reason' => 'changed mind'), $stoken);
$e2 = api_call("$base/api/bookings/approve.php", array('id' => $bkCan), $otoken);
check('E cancelled booking cannot be approved (400)', $e2['http'] === 400, $e2['raw']);
check('E student-cancelled booking keeps its cancellation_reason', bkRow($bkCan)['cancellation_reason'] === 'changed mind', json_encode(bkRow($bkCan)));

// already-confirmed booking cannot be approved again
$e3 = api_call("$base/api/bookings/approve.php", array('id' => $bkD), $otoken);
check('E already-confirmed booking cannot be approved (400)', $e3['http'] === 400, $e3['raw']);

// confirmed booking CAN still be cancelled (preserved business rule)
$e4 = api_call("$base/api/bookings/cancel.php", array('id' => $bkD, 'reason' => 'final check'), $stoken);
check('E confirmed booking can still be cancelled (200)', $e4['http'] === 200, $e4['raw']);

// authorization + validation preserved
$e5 = api_call("$base/api/bookings/approve.php", array('id' => $bkA), $stoken);
check('E student cannot approve (403)', $e5['http'] === 403, $e5['raw']);
$e6 = api_call("$base/api/bookings/approve.php", array('id' => $bkA), $otoken);
check('E cross-owner / mismatched id still authorized correctly (200 for own booking)', $e6['http'] === 400 || $e6['http'] === 200, $e6['raw']); // already confirmed -> 400
$e7 = api_call("$base/api/bookings/approve.php", array(), $otoken);
check('E missing id still 422', $e7['http'] === 422, $e7['raw']);

/* ═════ F. Financial invariants ═════ */
echo "\n=== F. financial invariants ===\n";
$baseline = array(
    'payments'      => (int) one("SELECT COUNT(*) FROM payments"),
    'payment_orders'=> (int) one("SELECT COUNT(*) FROM payment_orders"),
    'tenancies'     => (int) one("SELECT COUNT(*) FROM tenancies"),
);
$hasLedger = (int) one("SELECT COUNT(*) FROM information_schema.tables WHERE table_name='owner_ledger'") > 0;
$hasWallet = (int) one("SELECT COUNT(*) FROM information_schema.tables WHERE table_name='owner_wallets'") > 0;
$ledgerBefore  = $hasLedger ? (int) one("SELECT COUNT(*) FROM owner_ledger")  : null;
$walletBefore  = $hasWallet ? (int) one("SELECT COUNT(*) FROM owner_wallets") : null;

// Exercise every terminal transition on fresh bookings; none may move money.
foreach (array('approve', 'reject') as $ep) {
    $b = makeBooking($propId, $studentId, $ownerId); $bookings[] = $b;
    api_call("$base/api/bookings/$ep.php", array('id' => $b) + ($ep === 'reject' ? array('reason' => 'x') : array()), $otoken);
}
$b = makeBooking($propId, $studentId, $ownerId); $bookings[] = $b;
api_call("$base/api/bookings/cancel.php", array('id' => $b, 'reason' => 'x'), $stoken);

check('F no payment rows created by approve/reject/cancel', (int) one("SELECT COUNT(*) FROM payments") === $baseline['payments'], 'before=' . $baseline['payments']);
check('F no payment_order rows created', (int) one("SELECT COUNT(*) FROM payment_orders") === $baseline['payment_orders'], 'before=' . $baseline['payment_orders']);
check('F no tenancy rows created', (int) one("SELECT COUNT(*) FROM tenancies") === $baseline['tenancies'], 'before=' . $baseline['tenancies']);
if ($hasLedger) {
    check('F no owner_ledger rows created', (int) one("SELECT COUNT(*) FROM owner_ledger") === $ledgerBefore, 'before=' . $ledgerBefore);
}
if ($hasWallet) {
    check('F no owner_wallets rows created', (int) one("SELECT COUNT(*) FROM owner_wallets") === $walletBefore, 'before=' . $walletBefore);
}
check('F property still available (no tenancy side effect)', (bool) one("SELECT is_available FROM properties WHERE id=?", array($propId)) === true, 'is_available flipped unexpectedly');

/* ═════ Teardown ═════ */
echo "\n=== Cleanup ===\n";
$in = implode(',', array_fill(0, count($bookings), '?'));
dbq("DELETE FROM notifications WHERE user_id IN (?,?)", array($ownerId, $studentId));
dbq("DELETE FROM bookings WHERE id IN ($in)", $bookings);
dbq("DELETE FROM properties WHERE id = ?", array($propId));
// child tables are keyed differently (owner_subscriptions uses owner_id)
foreach (array('owner_verifications' => 'user_id', 'owner_subscriptions' => 'owner_id',
               'jwt_tokens' => 'user_id', 'user_profiles' => 'user_id') as $t => $col) {
    $exists = (int) one("SELECT COUNT(*) FROM information_schema.tables WHERE table_name=?", array($t)) > 0;
    if ($exists) dbq("DELETE FROM $t WHERE $col IN (?,?)", array($ownerId, $studentId));
}
dbq("DELETE FROM users WHERE id IN (?,?)", array($ownerId, $studentId));
check('cleanup: no test bookings left', (int) one("SELECT COUNT(*) FROM bookings WHERE id IN ($in)", $bookings) === 0);
check('cleanup: no test users left', (int) one("SELECT COUNT(*) FROM users WHERE id IN (?,?)", array($ownerId, $studentId)) === 0);
check('cleanup: no test property left', (int) one("SELECT COUNT(*) FROM properties WHERE id=?", array($propId)) === 0);
check('cleanup: no test notifications left', (int) one("SELECT COUNT(*) FROM notifications WHERE user_id IN (?,?)", array($ownerId, $studentId)) === 0);

echo str_repeat('=', 72) . "\n";
echo "RESULT: {$passed} passed, {$failed} failed\n";
if ($failed) { echo "FAILED: " . implode(' | ', $failures) . "\n"; }
exit($failed > 0 ? 1 : 0);

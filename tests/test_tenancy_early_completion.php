<?php
/**
 * StayRent — Early Tenancy Completion regression test
 *
 * Regression for api/tenancies/complete.php: the old completion logic treated
 * EVERY pending rent installment as unpaid, so monthly tenancies (which
 * pre-generate the whole rent schedule) could never be checked out early even
 * when only future/unearned installments were outstanding.
 *
 * Scenarios covered:
 *   1. NORMAL final completion (full_upfront, all paid) still works and
 *      releases the property + records a deposit-refund settlement.
 *   2. EARLY checkout (monthly): month 1 paid, months 2..N pending with FUTURE
 *      due dates -> completion succeeds, future installments are voided with
 *      the existing 'waived' status, paid installments are untouched, deposit
 *      refund settled, property released.
 *   3. OVERDUE installment blocks completion (422), tenancy stays active,
 *      property stays unavailable, future installments are NOT waived; once
 *      the overdue rent is paid, completion succeeds.
 *   4. Paid installments are never cancelled/waived.
 *   5. No completion when a 'pending' installment is due TODAY or earlier.
 *
 * Usage:  php tests/test_tenancy_early_completion.php   (BASE_URL override ok)
 */

$base = getenv('BASE_URL');
if ($base === false) {
    $base = 'http://localhost:8000';
}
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

function webhook_call($payload, $secret, $signature = null) {
    global $base;
    $raw = json_encode($payload);
    if ($signature === null) $signature = hash_hmac('sha256', $raw, $secret);
    $ch = curl_init($base . '/api/payments/webhook.php');
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $raw,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'x-razorpay-signature: ' . $signature),
    ));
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

$envText = file_get_contents(__DIR__ . '/../.env');
$secret = '';
if (preg_match('/^\s*RAZORPAY_WEBHOOK_SECRET\s*=\s*(\S+)\s*$/m', $envText, $m)) { $secret = trim($m[1]); }
check('webhook secret present', $secret !== '');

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

function setup_tenancy($stoken, $otoken, $ownerId, $plan, $months, $rent, $deposit, &$cleanup) {
    global $base, $secret;
    $pdo = $GLOBALS['pdo'];
    $ins = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
        VALUES (?, 'Comp PG', 'Test Addr', 'Bengaluru', ?, ?, true, 'active', 1) RETURNING id", array($ownerId, $rent, $deposit));
    $propertyId = (int) $ins->fetchColumn();
    $cleanup['properties'][] = $propertyId;

    $start = date('Y-m-d', strtotime('+10 days'));
    $b = api_call("$base/api/bookings/create.php", array(
        'property_id' => $propertyId, 'start_date' => $start, 'num_months' => $months,
        'payment_plan' => $plan, 'notes' => 'early completion test',
    ), $stoken);
    $bookingId = (int) ($b['json']['data']['id'] ?? 0);
    $cleanup['bookings'][] = $bookingId;
    api_call("$base/api/bookings/approve.php", array('id' => $bookingId), $otoken);

    $co = api_call("$base/api/payments/create-order.php", array('kind' => 'tenancy', 'id' => $bookingId), $stoken);
    $poId = (int) ($co['json']['data']['payment_order_id'] ?? 0);
    $gid = (string) ($co['json']['data']['gateway_order_id'] ?? '');
    $amt = (float) ($co['json']['data']['amount'] ?? 0);

    $gpid = 'gpay_' . substr((string) time(), -9) . mt_rand(10, 99);
    $cleanup['gateways'][] = $gpid;
    $w = webhook_call(array(
        'event' => 'payment.captured',
        'payload' => array('payment' => array('entity' => array(
            'id' => $gpid, 'order_id' => $gid, 'status' => 'captured', 'captured' => true,
            'amount' => (int) round($amt * 100), 'currency' => 'INR', 'method' => 'upi',
        ))),
    ), $secret);

    $tl = api_call("$base/api/tenancies/list.php", array(), $stoken, 'GET');
    $tenancyId = 0;
    foreach (($tl['json']['data']['items'] ?? array()) as $it) {
        if ((int) $it['booking_id'] === $bookingId) { $tenancyId = (int) $it['id']; }
    }
    $cleanup['tenancies'][] = $tenancyId;
    return array(
        'tenancy_id' => $tenancyId, 'property_id' => $propertyId, 'booking_id' => $bookingId,
        'paid' => $w, 'amount' => $amt, 'rent' => $rent, 'deposit' => $deposit,
    );
}

$RUN = 'tncyc_' . substr((string) time(), -9) . mt_rand(10, 99);
echo "StayRent Early Tenancy Completion -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

$student = registerUser(array('full_name' => 'Early Tenant', 'email' => "early_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'student'));
$owner   = registerUser(array('full_name' => 'Early Owner', 'email' => "earlyo_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
check('student registered', !isset($student['error']), $student['error'] ?? '');
check('owner registered', !isset($owner['error']), $owner['error'] ?? '');
$studentId = (int) $student['user']['id'];
$ownerId   = (int) $owner['user']['id'];
$stoken = $student['token'];
$otoken = $owner['token'];

$cleanup = array('gateways' => array(), 'tenancies' => array(), 'bookings' => array(), 'properties' => array());

$R = 7000.0;
$D = 3000.0;

/* ═══════════ 1. NORMAL final completion (full_upfront, all paid) ═══════════ */
$u = setup_tenancy($stoken, $otoken, $ownerId, 'full_upfront', 2, $R, $D, $cleanup);
check('upfront tenancy created + capture applied', $u['tenancy_id'] > 0 && ($u['paid']['http'] ?? 0) === 200, json_encode($u['paid']));
$allPaid = dbq("SELECT COUNT(*) FROM rent_installments WHERE tenancy_id = ? AND status <> 'paid'", array($u['tenancy_id']));
check('upfront schedule fully paid', (int) $allPaid->fetchColumn() === 0);

$cp = api_call("$base/api/tenancies/complete.php", array('id' => $u['tenancy_id'], 'deposit_refund_note' => 'normal end'), $otoken);
check('normal final completion succeeds', $cp['http'] === 200 && ($cp['json']['data']['status'] ?? '') === 'completed', $cp['raw']);
check('normal completion refunds deposit', abs((float) ($cp['json']['data']['deposit_refunded'] ?? 0) - $D) < 0.01, $cp['raw']);
check('normal completion waived zero future installments', (int) ($cp['json']['data']['future_installments_waived'] ?? -1) === 0, $cp['raw']);
$dep1 = dbq("SELECT COUNT(*) FROM tenancy_settlements WHERE tenancy_id = ? AND type = 'security_deposit' AND direction = 'credit'", array($u['tenancy_id']));
check('normal completion deposit settlement recorded', (int) $dep1->fetchColumn() === 1);
$pv = dbq("SELECT is_available FROM properties WHERE id = ?", array($u['property_id']));
$pvVal = $pv->fetchColumn();
check('normal completion releases property', in_array($pvVal, array(true, 't', '1', 1), true), 'is_available=' . var_export($pvVal, true));

/* ═══════════ 2. EARLY checkout (monthly, future installments pending) ═══════════ */
$e = setup_tenancy($stoken, $otoken, $ownerId, 'monthly', 3, $R, $D, $cleanup);
check('monthly tenancy created', $e['tenancy_id'] > 0);
$sch = api_call("$base/api/rent/schedule.php?tenancy_id={$e['tenancy_id']}", array(), $stoken, 'GET');
$items = $sch['json']['data']['items'] ?? array();
check('schedule has 3 installments', count($items) === 3, json_encode($items));
check('month 1 paid (first month at checkout)', ($items[0]['status'] ?? '') === 'paid', json_encode($items));
check('month 2 pending (future)', ($items[1]['status'] ?? '') === 'pending');
check('month 3 pending (future)', ($items[2]['status'] ?? '') === 'pending');
$m2id = (int) ($items[1]['id'] ?? 0);
$m3id = (int) ($items[2]['id'] ?? 0);

$pv = dbq("SELECT is_available FROM properties WHERE id = ?", array($e['property_id']));
$pvVal = $pv->fetchColumn();
check('property unavailable while tenancy active', in_array($pvVal, array(false, 'f', '0', 0), true) || $pvVal === null, 'is_available=' . var_export($pvVal, true));

$cp = api_call("$base/api/tenancies/complete.php", array('id' => $e['tenancy_id'], 'deposit_refund_note' => 'early move out'), $otoken);
check('early checkout succeeds', $cp['http'] === 200 && ($cp['json']['data']['status'] ?? '') === 'completed', $cp['raw']);
check('early checkout waives 2 future installments', (int) ($cp['json']['data']['future_installments_waived'] ?? -1) === 2, $cp['raw']);
check('early checkout refunds deposit', abs((float) ($cp['json']['data']['deposit_refunded'] ?? 0) - $D) < 0.01, $cp['raw']);

$stM1 = dbq("SELECT status FROM rent_installments WHERE id = ?", array((int) ($items[0]['id'] ?? 0)));
check('paid installment (month 1) NOT cancelled', $stM1->fetchColumn() === 'paid');
$stM2 = dbq("SELECT status FROM rent_installments WHERE id = ?", array($m2id));
check('future installment month 2 waived', $stM2->fetchColumn() === 'waived');
$stM3 = dbq("SELECT status FROM rent_installments WHERE id = ?", array($m3id));
check('future installment month 3 waived', $stM3->fetchColumn() === 'waived');
$pv = dbq("SELECT is_available FROM properties WHERE id = ?", array($e['property_id']));
$pvVal = $pv->fetchColumn();
check('early checkout releases property', in_array($pvVal, array(true, 't', '1', 1), true), 'is_available=' . var_export($pvVal, true));
$dep2 = dbq("SELECT COUNT(*) FROM tenancy_settlements WHERE tenancy_id = ? AND type = 'security_deposit' AND direction = 'credit'", array($e['tenancy_id']));
check('early checkout deposit settlement recorded', (int) $dep2->fetchColumn() === 1);

/* ═══════════ 3. OVERDUE rent blocks; paying it unblocks ═══════════ */
$o = setup_tenancy($stoken, $otoken, $ownerId, 'monthly', 3, $R, $D, $cleanup);
check('overdue-tenancy created', $o['tenancy_id'] > 0);
$schO = api_call("$base/api/rent/schedule.php?tenancy_id={$o['tenancy_id']}", array(), $stoken, 'GET');
$oItems = $schO['json']['data']['items'] ?? array();
$om1 = (int) ($oItems[0]['id'] ?? 0);
$om2 = (int) ($oItems[1]['id'] ?? 0);
$om3 = (int) ($oItems[2]['id'] ?? 0);

// Simulate the rent cron: month 2 is now overdue (due date in the past).
$yesterday = date('Y-m-d', strtotime('-10 days'));
dbq("UPDATE rent_installments SET due_date = ?, status = 'overdue', updated_at = NOW() WHERE id = ?", array($yesterday, $om2));

$cp = api_call("$base/api/tenancies/complete.php", array('id' => $o['tenancy_id']), $otoken);
check('overdue installment blocks completion (422)', $cp['http'] === 422, $cp['raw']);
$tnS = dbq("SELECT status FROM tenancies WHERE id = ?", array($o['tenancy_id']));
check('tenancy stays active after blocked attempt', $tnS->fetchColumn() === 'active');
$pv = dbq("SELECT is_available FROM properties WHERE id = ?", array($o['property_id']));
$pvVal = $pv->fetchColumn();
check('property stays unavailable after blocked attempt', in_array($pvVal, array(false, 'f', '0', 0), true) || $pvVal === null, 'is_available=' . var_export($pvVal, true));
$stOm3 = dbq("SELECT status FROM rent_installments WHERE id = ?", array($om3));
check('future installments NOT waived while blocked', $stOm3->fetchColumn() === 'pending');

// Tenant pays the overdue month 2.
dbq("UPDATE rent_installments SET status = 'paid', paid_amount = ?, paid_at = NOW(), updated_at = NOW() WHERE id = ?", array($R, $om2));

$cp = api_call("$base/api/tenancies/complete.php", array('id' => $o['tenancy_id'], 'deposit_refund_note' => 'overdue settled'), $otoken);
check('completion succeeds after overdue paid', $cp['http'] === 200 && ($cp['json']['data']['status'] ?? '') === 'completed', $cp['raw']);
$stOm1 = dbq("SELECT status FROM rent_installments WHERE id = ?", array($om1));
$stOm2 = dbq("SELECT status FROM rent_installments WHERE id = ?", array($om2));
$stOm3 = dbq("SELECT status FROM rent_installments WHERE id = ?", array($om3));
check('never-paid-over-then-paid installment stays paid', $stOm2->fetchColumn() === 'paid');
check('leading paid installment stays paid', $stOm1->fetchColumn() === 'paid');
check('remaining future installment waived', $stOm3->fetchColumn() === 'waived');
$pv = dbq("SELECT is_available FROM properties WHERE id = ?", array($o['property_id']));
$pvVal = $pv->fetchColumn();
check('property released after overdue settled', in_array($pvVal, array(true, 't', '1', 1), true), 'is_available=' . var_export($pvVal, true));
$dep3 = dbq("SELECT COUNT(*) FROM tenancy_settlements WHERE tenancy_id = ? AND type = 'security_deposit' AND direction = 'credit'", array($o['tenancy_id']));
check('deposit settlement recorded for recovered overdue tenancy', (int) $dep3->fetchColumn() === 1);

/* ═══════════ 4. DUE-TODAY pending still blocks ═══════════ */
$d = setup_tenancy($stoken, $otoken, $ownerId, 'monthly', 3, $R, $D, $cleanup);
$schD = api_call("$base/api/rent/schedule.php?tenancy_id={$d['tenancy_id']}", array(), $stoken, 'GET');
$dItems = $schD['json']['data']['items'] ?? array();
$dm2 = (int) ($dItems[1]['id'] ?? 0);
dbq("UPDATE rent_installments SET due_date = ?, updated_at = NOW() WHERE id = ?", array(date('Y-m-d'), $dm2));
$cp = api_call("$base/api/tenancies/complete.php", array('id' => $d['tenancy_id']), $otoken);
check('due-today pending installment blocks completion (422)', $cp['http'] === 422, $cp['raw']);

/* ═══════════ CLEANUP ═══════════
   owner_ledger is append-only with RESTRICT foreign keys, so the earnings rows
   produced by these captures must be purged (trigger temporarily disabled)
   before the payment orders / tenancies / users they reference. */
$txIds = $cleanup['gateways'];
$ph    = implode(',', array_fill(0, count($txIds), '?'));
dbq("ALTER TABLE owner_ledger DISABLE TRIGGER trg_owner_ledger_no_update");
try {
    dbq("DELETE FROM owner_ledger WHERE payment_order_id IN (SELECT id FROM payment_orders WHERE gateway_payment_id IN ($ph))", $txIds);
    dbq("DELETE FROM owner_ledger WHERE owner_id IN (?, ?)", array($studentId, $ownerId));
    dbq("DELETE FROM payments WHERE transaction_id IN ($ph)", $txIds);
    dbq("DELETE FROM payment_orders WHERE gateway_payment_id IN ($ph)", $txIds);
    dbq("DELETE FROM payment_refunds WHERE gateway_payment_id IN ($ph)", $txIds);

    if (!empty($cleanup['tenancies'])) {
        $in = implode(',', array_fill(0, count($cleanup['tenancies']), '?'));
        dbq("DELETE FROM rent_installments WHERE tenancy_id IN ($in)", $cleanup['tenancies']);
        dbq("DELETE FROM tenancy_settlements WHERE tenancy_id IN ($in)", $cleanup['tenancies']);
        dbq("DELETE FROM payment_extensions WHERE tenancy_id IN ($in)", $cleanup['tenancies']);
        dbq("DELETE FROM tenancies WHERE id IN ($in)", $cleanup['tenancies']);
    }
    if (!empty($cleanup['bookings'])) {
        $in = implode(',', array_fill(0, count($cleanup['bookings']), '?'));
        dbq("DELETE FROM bookings WHERE id IN ($in)", $cleanup['bookings']);
    }
    if (!empty($cleanup['properties'])) {
        $in = implode(',', array_fill(0, count($cleanup['properties']), '?'));
        dbq("DELETE FROM properties WHERE id IN ($in)", $cleanup['properties']);
    }
    dbq("DELETE FROM notifications WHERE user_id IN (?, ?)", array($studentId, $ownerId));
    dbq("DELETE FROM users WHERE id IN (?, ?)", array($studentId, $ownerId));
} finally {
    dbq("ALTER TABLE owner_ledger ENABLE TRIGGER trg_owner_ledger_no_update");
}
check('cleanup: no owner_ledger rows left', (int) dbq("SELECT COUNT(*) FROM owner_ledger WHERE owner_id IN (?, ?)", array($studentId, $ownerId))->fetchColumn() === 0);
check('cleanup: no users left', (int) dbq("SELECT COUNT(*) FROM users WHERE id IN (?, ?)", array($studentId, $ownerId))->fetchColumn() === 0);

echo str_repeat('=', 72) . "\n";
echo "RESULT: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
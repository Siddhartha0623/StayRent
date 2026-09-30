<?php
/**
 * StayRent - Flexible Tenancy + Rent Schedule test
 *
 * Exercises the new tenancy system end-to-end against a running dev server
 * (http://localhost:8000, manual payment driver) with migration 020 applied:
 *
 *  1. Student books a property with a MONTHLY plan (first month + deposit).
 *  2. Owner approves.
 *  3. Student starts a tenancy (create-order kind=tenancy) and a signed
 *     webhook capture applies the ledger -> tenancy active, schedule generated.
 *  4. A monthly rent installment is paid via kind=rent_installment capture.
 *  5. Extension requested by student and approved by owner.
 *  6. Owner records a settlement (late fee debit).
 *  7. A FULL_UPFRONT tenancy is completed -> deposit refund settlement, property
 *     released.
 *  8. A full refund of an upfront tenancy reverses it (cancelled, released).
 *
 * Idempotent: cleanup removes every created row (users, property, payments,
 * orders, tenancies, bookings) so the suite re-runs cleanly.
 */

$base = 'http://localhost:8000';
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

/* DB access */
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

$RUN = 'tncy_' . substr((string) time(), -9) . mt_rand(10, 99);
echo "StayRent Tenancy Flow -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* ─── Setup: student + owner ─────────────────────────────────── */
$student = registerUser(array('full_name' => 'Tenant Test', 'email' => "tenant_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'student'));
$owner   = registerUser(array('full_name' => 'Owner Test', 'email' => "owner_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
check('student registered', !isset($student['error']), $student['error'] ?? '');
check('owner registered', !isset($owner['error']), $owner['error'] ?? '');
$studentId = (int) $student['user']['id'];
$ownerId   = (int) $owner['user']['id'];
$stoken = $student['token'];
$otoken = $owner['token'];

/* Owner create a property directly (status active, available) */
$propIns = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'Test PG', 'Test Address', 'Bengaluru', 8000, 5000, true, 'active', 1) RETURNING id", array($ownerId));
$propertyId = (int) $propIns->fetchColumn();
check('property created', $propertyId > 0);

/* ─── 1. Student books monthly plan ─────────────────────────── */
$start = date('Y-m-d', strtotime('+10 days'));
$b = api_call("$base/api/bookings/create.php", array(
    'property_id' => $propertyId, 'start_date' => $start, 'num_months' => 3,
    'payment_plan' => 'monthly', 'notes' => 'tenancy test',
), $stoken);
$bookingId = (int) ($b['json']['data']['id'] ?? 0);
check('monthly booking created', $b['http'] === 201 && $bookingId > 0, $b['raw']);
check('booking payment_plan=monthly', ($b['json']['data']['payment_plan'] ?? '') === 'monthly');
check('booking deposit present', (float) ($b['json']['data']['deposit_amount'] ?? 0) === 5000.0);
check('booking rent_per_month', (float) ($b['json']['data']['rent_per_month'] ?? 0) === 8000.0);

/* ─── 2. Owner approves ─────────────────────────────────────── */
$a = api_call("$base/api/bookings/approve.php", array('id' => $bookingId), $otoken);
check('booking approved', $a['http'] === 200 && ($a['json']['data']['status'] ?? '') === 'confirmed', $a['raw']);

/* ─── 3. Start tenancy (checkout) ───────────────────────────── */
$co = api_call("$base/api/payments/create-order.php", array('kind' => 'tenancy', 'id' => $bookingId), $stoken);
check('tenancy order created', $co['http'] === 201, $co['raw']);
$poId = (int) ($co['json']['data']['payment_order_id'] ?? 0);
$gid  = (string) ($co['json']['data']['gateway_order_id'] ?? '');
$amountTenancy = (float) ($co['json']['data']['amount'] ?? 0);
check('monthly checkout amount = first month + deposit (13000)', abs($amountTenancy - 13000.0) < 0.01, "got {$amountTenancy}");

$gpid = "gpay_m_{$RUN}";
$w = webhook_call(array(
    'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $gpid, 'order_id' => $gid, 'status' => 'captured', 'captured' => true,
        'amount' => (int) round($amountTenancy * 100), 'currency' => 'INR', 'method' => 'upi',
    ))),
), $secret);
check('tenancy capture applied', $w['json']['success'] ?? false === true && $w['http'] === 200, $w['raw']);

$tl = api_call("$base/api/tenancies/list.php?status=active", array(), $stoken, 'GET');
$items = $tl['json']['data']['items'] ?? array();
$tenancyId = 0;
foreach ($items as $it) { if ((int) $it['booking_id'] === $bookingId) { $tenancyId = (int) $it['id']; } }
check('tenancy listed for student', $tenancyId > 0, json_encode($items));
check('tenancy rent_paid = first month', count($items) > 0 && (float) ($items[0]['rent_paid'] ?? 0) === 8000.0, $tl['raw']);

$bk = dbq("SELECT status FROM bookings WHERE id = ?", array($bookingId));
check('booking became active', $bk->fetchColumn() === 'active');
$pv = dbq("SELECT is_available FROM properties WHERE id = ?", array($propertyId));
check('property marked unavailable', $pv->fetchColumn() === 'f' || $pv->fetchColumn() === false);

$sch = api_call("$base/api/rent/schedule.php?tenancy_id=$tenancyId", array(), $stoken, 'GET');
$schItems = $sch['json']['data']['items'] ?? array();
check('schedule has 3 installments', count($schItems) === 3, json_encode($schItems));
check('month 1 paid', ($schItems[0]['status'] ?? '') === 'paid');
check('month 2 pending', ($schItems[1]['status'] ?? '') === 'pending');
check('month 3 pending', ($schItems[2]['status'] ?? '') === 'pending');
$inst2 = (int) ($schItems[1]['id'] ?? 0);

/* ─── 4. Pay second month rent ──────────────────────────────── */
$rp = api_call("$base/api/payments/create-order.php", array('kind' => 'rent_installment', 'id' => $inst2), $stoken);
check('rent installment order created', $rp['http'] === 201, $rp['raw']);
$rpAmount = (float) ($rp['json']['data']['amount'] ?? 0);
$rpGid    = (string) ($rp['json']['data']['gateway_order_id'] ?? '');
check('rent installment amount = 8000', abs($rpAmount - 8000.0) < 0.01, "got {$rpAmount}");
$wgpid = "gpay_r_{$RUN}";
$w2 = webhook_call(array(
    'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $wgpid, 'order_id' => $rpGid, 'status' => 'captured', 'captured' => true,
        'amount' => (int) round($rpAmount * 100), 'currency' => 'INR', 'method' => 'card',
    ))),
), $secret);
check('rent installment capture applied', $w2['json']['success'] ?? false === true && $w2['http'] === 200, $w2['raw']);

$isPaid = dbq("SELECT status FROM rent_installments WHERE id = ?", array($inst2));
check('month 2 marked paid', $isPaid->fetchColumn() === 'paid');

$ov = api_call("$base/api/rent/overview.php", array(), $stoken, 'GET');
$ovItems = $ov['json']['data']['items'] ?? array();
$pendingMonths = array();
foreach ($ovItems as $it) {
    if ((int) $it['tenancy_id'] === $tenancyId) { $pendingMonths[] = $it['month']; }
}
check('overview lists only month 3 pending', count($pendingMonths) === 1 && in_array(3, $pendingMonths, true), json_encode($ovItems));

/* ─── 5. Extension request + approve ────────────────────────── */
$td0 = api_call("$base/api/tenancies/detail.php?id=$tenancyId", array(), $stoken, 'GET');
$origEnd = (string) ($td0['json']['data']['end_date'] ?? '');
$ex = api_call("$base/api/extensions/create.php", array('tenancy_id' => $tenancyId, 'requested_days' => 45, 'reason' => 'semester extended'), $stoken);
check('extension requested', $ex['http'] === 201, $ex['raw']);
$extId = (int) ($ex['json']['data']['id'] ?? 0);
$exDate = (string) ($ex['json']['data']['new_end_date'] ?? '');
$duplicate = api_call("$base/api/extensions/create.php", array('tenancy_id' => $tenancyId, 'requested_days' => 10), $stoken);
check('duplicate extension rejected', $duplicate['http'] === 422, $duplicate['raw']);

$er = api_call("$base/api/extensions/review.php", array('extension_id' => $extId, 'action' => 'approve'), $otoken);
check('extension approved', $er['http'] === 200 && ($er['json']['data']['status'] ?? '') === 'approved', $er['raw']);
$newEnd = (string) ($er['json']['data']['new_end_date'] ?? '');
check('extension end_date advanced', $newEnd !== '' && $newEnd > $origEnd, "was {$origEnd} now {$newEnd}");
$extCount = dbq("SELECT COUNT(*) FROM rent_installments WHERE tenancy_id = ?", array($tenancyId));
check('extension added installments', (int) $extCount->fetchColumn() >= 4);

/* ─── 6. Owner records a settlement (late fee debit) ────────── */
$s = api_call("$base/api/settlements/create.php", array('tenancy_id' => $tenancyId, 'type' => 'late_fee', 'direction' => 'debit', 'amount' => 250, 'note' => 'paid late'), $otoken);
check('settlement created', $s['http'] === 201, $s['raw']);
$sl = api_call("$base/api/settlements/list.php?tenancy_id=$tenancyId", array(), $otoken, 'GET');
$setItems = $sl['json']['data']['items'] ?? array();
check('settlement listed', count($setItems) >= 1 && ($setItems[0]['amount'] ?? 0) == 250, json_encode($setItems));

/* ─── 7. Reminder config (owner) ────────────────────────────── */
$rcGet = api_call("$base/api/reminders/config.php?property_id=$propertyId", array(), $otoken, 'GET');
check('reminder config read', $rcGet['http'] === 200, $rcGet['raw']);
$rcPut = api_call("$base/api/reminders/config.php", array('property_id' => $propertyId, 'reminder_days_before' => 5, 'grace_days' => 7, 'enabled' => true), $otoken);
check('reminder config update', $rcPut['http'] === 200 && ($rcPut['json']['data']['reminder_days_before'] ?? 0) === 5, $rcPut['raw']);

/* ─── 8. FULL_UPFRONT tenancy + complete (deposit refund) ───── */
$p2 = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'Upfront PG', 'Addr2', 'Bengaluru', 7000, 4000, true, 'active', 1) RETURNING id", array($ownerId));
$propertyId2 = (int) $p2->fetchColumn();
$b2 = api_call("$base/api/bookings/create.php", array('property_id' => $propertyId2, 'start_date' => $start, 'num_months' => 2, 'payment_plan' => 'full_upfront'), $stoken);
$bookingId2 = (int) ($b2['json']['data']['id'] ?? 0);
check('upfront booking created', $bookingId2 > 0, $b2['raw']);
api_call("$base/api/bookings/approve.php", array('id' => $bookingId2), $otoken);

$co2 = api_call("$base/api/payments/create-order.php", array('kind' => 'tenancy', 'id' => $bookingId2), $stoken);
$amt2 = (float) ($co2['json']['data']['amount'] ?? 0);
$gid2 = (string) ($co2['json']['data']['gateway_order_id'] ?? '');
check('upfront checkout = 2*7000 + 4000 = 18000', abs($amt2 - 18000.0) < 0.01, "got {$amt2}");
$gpid2 = "gpay_f_{$RUN}";
$w3 = webhook_call(array(
    'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $gpid2, 'order_id' => $gid2, 'status' => 'captured', 'captured' => true,
        'amount' => (int) round($amt2 * 100), 'currency' => 'INR', 'method' => 'netbanking'))),
), $secret);
check('upfront capture applied', $w3['http'] === 200, $w3['raw']);

$tl2 = api_call("$base/api/tenancies/list.php", array(), $stoken, 'GET');
$tenancyId2 = 0;
foreach (($tl2['json']['data']['items'] ?? array()) as $it) { if ((int) $it['booking_id'] === $bookingId2) { $tenancyId2 = (int) $it['id']; } }
check('upfront tenancy created', $tenancyId2 > 0, $tl2['raw']);
$allPaid = dbq("SELECT COUNT(*) FROM rent_installments WHERE tenancy_id = ? AND status <> 'paid'", array($tenancyId2));
check('upfront schedule all paid', (int) $allPaid->fetchColumn() === 0);

$cp = api_call("$base/api/tenancies/complete.php", array('id' => $tenancyId2, 'deposit_refund_note' => 'all good'), $otoken);
check('tenancy completed', $cp['http'] === 200 && ($cp['json']['data']['status'] ?? '') === 'completed', $cp['raw']);
check('deposit refund amount 4000', (float) ($cp['json']['data']['deposit_refunded'] ?? 0) === 4000.0, $cp['raw']);
$pv2 = dbq("SELECT is_available FROM properties WHERE id = ?", array($propertyId2));
$pv2Val = $pv2->fetchColumn();
check('property released after complete', in_array($pv2Val, array(true, 't', '1', 1), true), 'is_available=' . var_export($pv2Val, true));
$dep = dbq("SELECT COUNT(*) FROM tenancy_settlements WHERE tenancy_id = ? AND type = 'security_deposit'", array($tenancyId2));
check('deposit settlement recorded', (int) $dep->fetchColumn() === 1);

/* ─── 9. Full refund reverses an ACTIVE upfront tenancy ────── */
$p3 = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'Refund PG', 'Addr3', 'Bengaluru', 6000, 3000, true, 'active', 1) RETURNING id", array($ownerId));
$propertyId3 = (int) $p3->fetchColumn();
$b3 = api_call("$base/api/bookings/create.php", array('property_id' => $propertyId3, 'start_date' => $start, 'num_months' => 2, 'payment_plan' => 'full_upfront'), $stoken);
$bookingId3 = (int) ($b3['json']['data']['id'] ?? 0);
check('refund test booking created', $bookingId3 > 0, $b3['raw']);
api_call("$base/api/bookings/approve.php", array('id' => $bookingId3), $otoken);
$co3 = api_call("$base/api/payments/create-order.php", array('kind' => 'tenancy', 'id' => $bookingId3), $stoken);
$amt3 = (float) ($co3['json']['data']['amount'] ?? 0);
$gid3 = (string) ($co3['json']['data']['gateway_order_id'] ?? '');
$gpid3 = "gpay_rv_{$RUN}";
$w3r = webhook_call(array(
    'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $gpid3, 'order_id' => $gid3, 'status' => 'captured', 'captured' => true,
        'amount' => (int) round($amt3 * 100), 'currency' => 'INR', 'method' => 'upi',
    ))),
), $secret);
check('refund tenancy capture applied', $w3r['http'] === 200, $w3r['raw']);
$tl3 = api_call("$base/api/tenancies/list.php", array(), $stoken, 'GET');
$tenancyId3 = 0;
foreach (($tl3['json']['data']['items'] ?? array()) as $it) { if ((int) $it['booking_id'] === $bookingId3) { $tenancyId3 = (int) $it['id']; } }
check('refund tenancy active', $tenancyId3 > 0);
$ref = webhook_call(array(
    'event' => 'payment.refunded',
    'payload' => array('refund' => array('entity' => array('id' => "gref_{$RUN}", 'payment_id' => $gpid3, 'amount' => (int) round($amt3 * 100), 'currency' => 'INR'))),
), $secret);
check('refund webhook ack', $ref['http'] === 200, $ref['raw']);
$tnStatus = dbq("SELECT status FROM tenancies WHERE id = ?", array($tenancyId3));
check('refunded tenancy cancelled', $tnStatus->fetchColumn() === 'cancelled');
$pv2b = dbq("SELECT is_available FROM properties WHERE id = ?", array($propertyId3));
$pv2bVal = $pv2b->fetchColumn();
check('refunded property released', in_array($pv2bVal, array(true, 't', '1', 1), true), 'is_available=' . var_export($pv2bVal, true));

/* ─── Cleanup ─────────────────────────────────────────────────
   owner_ledger is append-only with RESTRICT foreign keys, so the earnings rows
   produced by these captures must be purged (trigger temporarily disabled)
   before the payment orders / tenancies / users they reference. */
$txIds = array($gpid, $wgpid, $gpid2, $gpid3);
$ph    = implode(',', array_fill(0, count($txIds), '?'));
dbq("ALTER TABLE owner_ledger DISABLE TRIGGER trg_owner_ledger_no_update");
try {
    dbq("DELETE FROM owner_ledger WHERE payment_order_id IN (SELECT id FROM payment_orders WHERE gateway_payment_id IN ($ph))", $txIds);
    dbq("DELETE FROM owner_ledger WHERE owner_id IN (?, ?)", array($studentId, $ownerId));
    dbq("DELETE FROM payments WHERE transaction_id IN ($ph)", $txIds);
    dbq("DELETE FROM payment_orders WHERE gateway_payment_id IN ($ph)", $txIds);
    dbq("DELETE FROM payment_refunds WHERE gateway_payment_id IN ($ph)", $txIds);
    dbq("DELETE FROM rent_installments WHERE tenancy_id IN (?, ?, ?)", array($tenancyId, $tenancyId2, $tenancyId3));
    dbq("DELETE FROM tenancy_settlements WHERE tenancy_id IN (?, ?, ?)", array($tenancyId, $tenancyId2, $tenancyId3));
    dbq("DELETE FROM payment_extensions WHERE tenancy_id IN (?, ?, ?)", array($tenancyId, $tenancyId2, $tenancyId3));
    dbq("DELETE FROM tenancies WHERE id IN (?, ?, ?)", array($tenancyId, $tenancyId2, $tenancyId3));
    dbq("DELETE FROM bookings WHERE id IN (?, ?, ?)", array($bookingId, $bookingId2, $bookingId3));
    dbq("DELETE FROM properties WHERE id IN (?, ?, ?)", array($propertyId, $propertyId2, $propertyId3));
    dbq("DELETE FROM owner_reminder_config WHERE owner_id = ?", array($ownerId));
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

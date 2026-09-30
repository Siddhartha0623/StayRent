<?php
/**
 * StayRent - Manual confirm endpoint (dev driver) smoke test
 *
 * Builds a confirmed MONTHLY booking, creates a tenancy order, then confirms
 * it through POST /api/payments/confirm.php (the dev stand-in for the signed
 * webhook - same payment_process_capture path). Verifies the tenancy is
 * created and the order settles. Cleans up afterwards.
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

$RUN = 'cfm_' . substr((string) time(), -9) . mt_rand(10, 99);
echo "StayRent Manual Confirm -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

$student = registerUser(array('full_name' => 'Cfm Tenant', 'email' => "cfm_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'student'));
$owner   = registerUser(array('full_name' => 'Cfm Owner', 'email' => "cfmowner_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
check('users registered', !isset($student['error']) && !isset($owner['error']), ($student['error'] ?? '') . ($owner['error'] ?? ''));
$studentId = (int) $student['user']['id'];
$ownerId   = (int) $owner['user']['id'];
$stoken = $student['token'];
$otoken = $owner['token'];

$propIns = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'Confirm PG', 'Caddr', 'Bengaluru', 7500, 4500, true, 'active', 1) RETURNING id", array($ownerId));
$propertyId = (int) $propIns->fetchColumn();

$start = date('Y-m-d', strtotime('+9 days'));
$b = api_call("$base/api/bookings/create.php", array('property_id' => $propertyId, 'start_date' => $start, 'num_months' => 3, 'payment_plan' => 'monthly'), $stoken);
$bookingId = (int) ($b['json']['data']['id'] ?? 0);
check('booking created', $bookingId > 0, $b['raw']);
api_call("$base/api/bookings/approve.php", array('id' => $bookingId), $otoken);

$co = api_call("$base/api/payments/create-order.php", array('kind' => 'tenancy', 'id' => $bookingId), $stoken);
$poId = (int) ($co['json']['data']['payment_order_id'] ?? 0);
check('tenancy order created', $co['http'] === 201 && $poId > 0, $co['raw']);
check('monthly checkout = first month + deposit', abs((float) ($co['json']['data']['amount'] ?? 0) - 12000.0) < 0.01, $co['raw']);

$cf = api_call("$base/api/payments/confirm.php", array('payment_order_id' => $poId, 'payment_method' => 'upI'), $stoken);
check('confirm succeeds with UPI', $cf['http'] === 200 && (($cf['json']['data']['status'] ?? '') === 'paid' || ($cf['json']['data']['captured'] ?? false) === true), $cf['raw']);

$tenancyId = (int) dbq("SELECT id FROM tenancies WHERE booking_id = ?", array($bookingId))->fetchColumn();
check('tenancy created from confirm', $tenancyId > 0);
$poStatus = dbq("SELECT status FROM payment_orders WHERE id = ?", array($poId))->fetchColumn();
check('order settled to paid', $poStatus === 'paid');

$cf2 = api_call("$base/api/payments/confirm.php", array('payment_order_id' => $poId, 'payment_method' => 'upi'), $stoken);
check('re-confirm idempotent (200)', $cf2['http'] === 200, $cf2['raw']);

$anon = api_call("$base/api/payments/confirm.php", array('payment_order_id' => $poId, 'payment_method' => 'upi'));
check('anonymous confirm blocked', $anon['http'] === 401, $anon['raw']);

/* Cleanup.
   owner_ledger is append-only and its foreign keys are RESTRICT, so the
   earnings rows this capture created must be purged (with the trigger
   temporarily disabled) before the payment order / tenancy / user rows they
   point at. */
$in = "{$studentId}, {$ownerId}";
dbq("ALTER TABLE owner_ledger DISABLE TRIGGER trg_owner_ledger_no_update");
try {
    dbq("DELETE FROM owner_ledger WHERE owner_id IN ({$in})");
    dbq("DELETE FROM payment_orders WHERE id = ?", array($poId));
    dbq("DELETE FROM rent_installments WHERE tenancy_id = ?", array($tenancyId));
    dbq("DELETE FROM tenancy_settlements WHERE tenancy_id = ?", array($tenancyId));
    dbq("DELETE FROM tenancies WHERE id = ?", array($tenancyId));
    dbq("DELETE FROM bookings WHERE id = ?", array($bookingId));
    dbq("DELETE FROM properties WHERE id = ?", array($propertyId));
    dbq("DELETE FROM notifications WHERE data LIKE '%" . $bookingId . "%' AND user_id IN ({$in})");
    dbq("DELETE FROM users WHERE id IN ({$in})");
} finally {
    dbq("ALTER TABLE owner_ledger ENABLE TRIGGER trg_owner_ledger_no_update");
}
check('cleanup: no owner_ledger rows left', (int) dbq("SELECT COUNT(*) FROM owner_ledger WHERE owner_id IN ({$in})")->fetchColumn() === 0);
check('cleanup: no users left', (int) dbq("SELECT COUNT(*) FROM users WHERE id IN ({$in})")->fetchColumn() === 0);

echo "========================================================================\n";
echo "RESULT: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
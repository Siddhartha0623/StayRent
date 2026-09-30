<?php
/**
 * StayRent - Rent Processing Cron test
 *
 * Sets up a MONTHLY tenancy with installments in the past and verifies:
 *   1. Default run (platform grace=5, late fee 10%): month 1 becomes overdue,
 *      gets a late-fee settlement + student notification; months 2/3 pending.
 *   2. Per-owner override (grace=2): a second run also flips month 2 overdue.
 *   3. Reminder: an installment due in `remind_days` days triggers exactly one
 *      'rent_reminder' notification (dedupe on repeated runs).
 *
 * Cleans up all created rows and restores platform_settings at the end.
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

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
function dbq($sql, $params = array()) { global $pdo; $st = $pdo->prepare($sql); $st->execute($params); return $st; }

function load_setting($key) {
    $v = dbq("SELECT setting_value FROM platform_settings WHERE setting_key = ?", array($key))->fetchColumn();
    return $v === false ? null : (string) $v;
}
function save_setting($key, $val) {
    dbq("UPDATE platform_settings SET setting_value = ? WHERE setting_key = ?", array($val, $key));
}

$envText = file_get_contents(__DIR__ . '/../.env');
$secret = '';
if (preg_match('/^\s*RAZORPAY_WEBHOOK_SECRET\s*=\s*(\S+)\s*$/m', $envText, $m)) { $secret = trim($m[1]); }
check('webhook secret present', $secret !== '');

$RUN = 'cron_' . substr((string) time(), -9) . mt_rand(10, 99);
echo "StayRent Rent Cron -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* ─── Save platform settings so we can restore them ─────────── */
$orig = array();
foreach (array('rent_grace_days', 'rent_late_fee_percent', 'rent_reminder_days_before') as $k) {
    $orig[$k] = load_setting($k);
}
save_setting('rent_grace_days', '5');
save_setting('rent_late_fee_percent', '10');
save_setting('rent_reminder_days_before', '3');

/* ─── Setup: student + owner + property ─────────────────────── */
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

$student = registerUser(array('full_name' => 'Cron Tenant', 'email' => "cron_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'student'));
$owner   = registerUser(array('full_name' => 'Cron Owner', 'email' => "crowner_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
check('student registered', !isset($student['error']), $student['error'] ?? '');
check('owner registered', !isset($owner['error']), $owner['error'] ?? '');
$studentId = (int) $student['user']['id'];
$ownerId   = (int) $owner['user']['id'];
$stoken = $student['token'];
$otoken = $owner['token'];

$propIns = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'Cron PG', 'Cron Address', 'Bengaluru', 8000, 5000, true, 'active', 1) RETURNING id", array($ownerId));
$propertyId = (int) $propIns->fetchColumn();
check('property created', $propertyId > 0);

/* ─── Past-dated MONTHLY tenancy (installments already due) ── */
$pastStart = date('Y-m-d', strtotime('-35 days'));
$b = api_call("$base/api/bookings/create.php", array(
    'property_id' => $propertyId, 'start_date' => $pastStart, 'num_months' => 3,
    'payment_plan' => 'monthly',
), $stoken);
$bookingId = (int) ($b['json']['data']['id'] ?? 0);
check('past-dated booking created', $bookingId > 0, $b['raw']);
api_call("$base/api/bookings/approve.php", array('id' => $bookingId), $otoken);
$co = api_call("$base/api/payments/create-order.php", array('kind' => 'tenancy', 'id' => $bookingId), $stoken);
$gid = (string) ($co['json']['data']['gateway_order_id'] ?? '');
$amount = (float) ($co['json']['data']['amount'] ?? 0);
$gpid = "gpay_c_{$RUN}";
$w = webhook_call(array(
    'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $gpid, 'order_id' => $gid, 'status' => 'captured', 'captured' => true,
        'amount' => (int) round($amount * 100), 'currency' => 'INR', 'method' => 'upi',
    ))),
), $secret);
check('tenancy capture applied', $w['http'] === 200, $w['raw']);

$tenancyId = (int) dbq("SELECT id FROM tenancies WHERE booking_id = ?", array($bookingId))->fetchColumn();
check('tenancy created', $tenancyId > 0);

/* Month 1 was paid at checkout; reset the whole schedule to a controlled
   state for the cron: month1 = missed payment 10 days ago, month2 = unpaid
   3 days ago (pending under default grace, overdue under owner grace 2),
   month3 = unpaid due in 5 days (gets a reminder with remind_days=5). */
dbq("UPDATE rent_installments SET status = 'pending', paid_amount = NULL, payment_order_id = NULL, paid_at = NULL WHERE tenancy_id = ?", array($tenancyId));
dbq("UPDATE tenancies SET rent_paid = 0 WHERE id = ?", array($tenancyId));
dbq("UPDATE rent_installments SET due_date = ? WHERE tenancy_id = ? AND month_number = 1", array(date('Y-m-d', strtotime('-10 days')), $tenancyId));
dbq("UPDATE rent_installments SET due_date = ? WHERE tenancy_id = ? AND month_number = 2", array(date('Y-m-d', strtotime('-3 days')), $tenancyId));
dbq("UPDATE rent_installments SET due_date = ? WHERE tenancy_id = ? AND month_number = 3", array(date('Y-m-d', strtotime('+5 days')), $tenancyId));

$months = dbq("SELECT month_number, status, amount, late_fee, due_date FROM rent_installments WHERE tenancy_id = ? ORDER BY month_number", array($tenancyId))->fetchAll();
check('schedule has 3 installments', count($months) === 3);
check('month 1 due in the past', $months[0]['due_date'] < date('Y-m-d', strtotime('-4 days')));
check('all pending before cron', count(array_filter($months, fn($m) => $m['status'] === 'pending')) === 3);

/* ─── Run 1: defaults (grace 5, fee 10%) ───────────────────── */
$r1 = api_call("$base/api/cron/rent_overdue.php", array(), null, 'GET');
check('cron run 1 http 200', $r1['http'] === 200, $r1['raw']);
$stats1 = $r1['json']['data']['stats'] ?? array();
check('cron marked exactly 1 overdue', ($stats1['marked_overdue'] ?? 0) === 1, $r1['raw']);

$m1 = dbq("SELECT status, late_fee FROM rent_installments WHERE tenancy_id = ? AND month_number = 1", array($tenancyId))->fetch();
check('month 1 overdue', $m1['status'] === 'overdue');
check('month 1 late fee = 10%', abs((float) $m1['late_fee'] - 800.0) < 0.01, "got {$m1['late_fee']}");
$m2 = dbq("SELECT status, late_fee FROM rent_installments WHERE tenancy_id = ? AND month_number = 2", array($tenancyId))->fetch();
check('month 2 still pending', $m2['status'] === 'pending');
$sett = dbq("SELECT COUNT(*) FROM tenancy_settlements WHERE tenancy_id = ? AND type = 'late_fee'", array($tenancyId))->fetchColumn();
check('late-fee settlement recorded', (int) $sett === 1);
$notif = dbq("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND message LIKE '%overdue%'", array($studentId))->fetchColumn();
check('student notified of overdue', (int) $notif === 1);

/* ─── Owner override: grace 2 + reminders enabled ───────────── */
dbq("INSERT INTO owner_reminder_config (owner_id, property_id, reminder_days_before, grace_days, enabled, created_at, updated_at)
    VALUES (?, ?, 5, 2, true, now(), now())", array($ownerId, $propertyId));

/* ─── Run 2: month 2 overdue + month 3 reminder ─────────────── */
$r2 = api_call("$base/api/cron/rent_overdue.php", array(), null, 'GET');
check('cron run 2 http 200', $r2['http'] === 200, $r2['raw']);
$stats2 = $r2['json']['data']['stats'] ?? array();
check('cron marked month 2 overdue', ($stats2['marked_overdue'] ?? 0) === 1, $r2['raw']);

$m2b = dbq("SELECT status, late_fee FROM rent_installments WHERE tenancy_id = ? AND month_number = 2", array($tenancyId))->fetch();
check('month 2 now overdue (owner grace)', $m2b['status'] === 'overdue', "got {$m2b['status']}");
check('month 2 late fee = 10%', abs((float) $m2b['late_fee'] - 800.0) < 0.01, "got {$m2b['late_fee']}");
$m3 = dbq("SELECT status FROM rent_installments WHERE tenancy_id = ? AND month_number = 3", array($tenancyId))->fetch();
check('month 3 still pending', $m3['status'] === 'pending');

$remNotifs = dbq("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'rent_reminder'", array($studentId))->fetchColumn();
check('reminder sent for month 3', (int) $remNotifs === 1, "got {$remNotifs}");

/* ─── Run 3: no-op (reminder dedupe, no double late fees) ───── */
$r3 = api_call("$base/api/cron/rent_overdue.php", array(), null, 'GET');
$stats3 = $r3['json']['data']['stats'] ?? array();
check('cron run 3 marked 0 overdue', ($stats3['marked_overdue'] ?? 0) === 0, $r3['raw']);
$remNotifs2 = dbq("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'rent_reminder'", array($studentId))->fetchColumn();
check('reminder dedup on rerun', (int) $remNotifs2 === 1, "got {$remNotifs2}");
$lateCount = dbq("SELECT COUNT(*) FROM tenancy_settlements WHERE tenancy_id = ? AND type = 'late_fee'", array($tenancyId))->fetchColumn();
check('no duplicate late-fee settlements', (int) $lateCount === 2);

/* ═══════════════════════════════════════════════════════════════════
   ZERO-VALUE CONFIG TESTS
   Verifies that reminder_days_before=0 and grace_days=0 are
   preserved (not replaced by platform defaults via NULLIF/<=0).
   ═══════════════════════════════════════════════════════════════════ */

/* ─── 2nd property + tenancy for zero-value tests ───────────── */
$prop2Ins = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'Zero PG', 'Zero Addr', 'Bengaluru', 6000, 2000, true, 'active', 1) RETURNING id", array($ownerId));
$prop2Id = (int) $prop2Ins->fetchColumn();

$pastStart2 = date('Y-m-d', strtotime('-15 days'));
$b2 = api_call("$base/api/bookings/create.php", array(
    'property_id' => $prop2Id, 'start_date' => $pastStart2, 'num_months' => 3,
    'payment_plan' => 'monthly',
), $stoken);
$booking2Id = (int) ($b2['json']['data']['id'] ?? 0);
api_call("$base/api/bookings/approve.php", array('id' => $booking2Id), $otoken);
$co2 = api_call("$base/api/payments/create-order.php", array('kind' => 'tenancy', 'id' => $booking2Id), $stoken);
$gid2 = (string) ($co2['json']['data']['gateway_order_id'] ?? '');
$amt2 = (float) ($co2['json']['data']['amount'] ?? 0);
$gpid2 = "gpay_z_{$RUN}";
$w2 = webhook_call(array(
    'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $gpid2, 'order_id' => $gid2, 'status' => 'captured', 'captured' => true,
        'amount' => (int) round($amt2 * 100), 'currency' => 'INR', 'method' => 'upi',
    ))),
), $secret);
check('zero-value tenancy captured', $w2['http'] === 200, $w2['raw']);

$tenancy2Id = (int) dbq("SELECT id FROM tenancies WHERE booking_id = ?", array($booking2Id))->fetchColumn();
// Reset schedule: month1=past due 10 days ago, month2=today, month3=future
dbq("UPDATE rent_installments SET status = 'pending', paid_amount = NULL, payment_order_id = NULL, paid_at = NULL WHERE tenancy_id = ?", array($tenancy2Id));
dbq("UPDATE tenancies SET rent_paid = 0 WHERE id = ?", array($tenancy2Id));
dbq("UPDATE rent_installments SET due_date = ? WHERE tenancy_id = ? AND month_number = 1", array(date('Y-m-d', strtotime('-10 days')), $tenancy2Id));
dbq("UPDATE rent_installments SET due_date = ? WHERE tenancy_id = ? AND month_number = 2", array(date('Y-m-d'), $tenancy2Id));
dbq("UPDATE rent_installments SET due_date = ? WHERE tenancy_id = ? AND month_number = 3", array(date('Y-m-d', strtotime('+10 days')), $tenancy2Id));

/* ─── Config: grace=0, reminder=0 (both zero) ─────────────── */
dbq("INSERT INTO owner_reminder_config (owner_id, property_id, reminder_days_before, grace_days, enabled, created_at, updated_at)
    VALUES (?, ?, 0, 0, true, now(), now())", array($ownerId, $prop2Id));

$rcGet = api_call("$base/api/reminders/config.php?property_id={$prop2Id}", array(), $otoken, 'GET');
check('zero config GET returns 200', $rcGet['http'] === 200, $rcGet['raw']);
check('zero config reminder_days_before=0', ($rcGet['json']['data']['reminder_days_before'] ?? -1) === 0, $rcGet['raw']);
check('zero config grace_days=0', ($rcGet['json']['data']['grace_days'] ?? -1) === 0, $rcGet['raw']);

/* ─── Run 4: grace=0 means month1 overdue immediately ───────── */
$r4 = api_call("$base/api/cron/rent_overdue.php", array(), null, 'GET');
$stats4 = $r4['json']['data']['stats'] ?? array();
check('cron run 4 http 200', $r4['http'] === 200, $r4['raw']);
check('zero-grace: month1 marked overdue', ($stats4['marked_overdue'] ?? 0) === 1, $r4['raw']);

$m1z = dbq("SELECT status FROM rent_installments WHERE tenancy_id = ? AND month_number = 1", array($tenancy2Id))->fetch();
check('zero-grace: month1 status=overdue', $m1z['status'] === 'overdue');
$m2z = dbq("SELECT status FROM rent_installments WHERE tenancy_id = ? AND month_number = 2", array($tenancy2Id))->fetch();
check('zero-grace: month2 still pending (due today, not overdue)', $m2z['status'] === 'pending');

/* ─── Reminder: grace=0 means overdue, reminder=0 means remind on due date ── */
$remCountZ = dbq("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'rent_reminder' AND data LIKE ?", array($studentId, '%"tenancy_id":' . $tenancy2Id . '%'))->fetchColumn();
check('zero-reminder: reminder sent on due date (month2)', (int) $remCountZ === 1, "got {$remCountZ}");
$m3z = dbq("SELECT status FROM rent_installments WHERE tenancy_id = ? AND month_number = 3", array($tenancy2Id))->fetch();
check('zero-reminder: month3 still pending (future, no reminder yet)', $m3z['status'] === 'pending');

/* ─── Run 5: dedupe — no double overdue for month1 ──────────── */
$r5 = api_call("$base/api/cron/rent_overdue.php", array(), null, 'GET');
$stats5 = $r5['json']['data']['stats'] ?? array();
check('cron run 5 no new overdue', ($stats5['marked_overdue'] ?? 0) === 0, $r5['raw']);
$m1z2 = dbq("SELECT status FROM rent_installments WHERE tenancy_id = ? AND month_number = 1", array($tenancy2Id))->fetch();
check('month1 still overdue (not double-flipped)', $m1z2['status'] === 'overdue');

/* ─── Config update via PUT preserves zero ──────────────────── */
$rcPut = api_call("$base/api/reminders/config.php", array(
    'property_id' => $prop2Id, 'reminder_days_before' => 0, 'grace_days' => 0, 'enabled' => true,
), $otoken);
check('PUT zero config returns 200', $rcPut['http'] === 200, $rcPut['raw']);
check('PUT preserves reminder=0', ($rcPut['json']['data']['reminder_days_before'] ?? -1) === 0, $rcPut['raw']);
check('PUT preserves grace=0', ($rcPut['json']['data']['grace_days'] ?? -1) === 0, $rcPut['raw']);

/* ─── Platform default of 0 test ─────────────────────────────── */
// Save current platform defaults, set to 0, create a 3rd property with NO
// owner override, verify the cron picks up platform 0.
$origGraceZ = load_setting('rent_grace_days');
$origRemindZ = load_setting('rent_reminder_days_before');
save_setting('rent_grace_days', '0');
save_setting('rent_reminder_days_before', '0');

$prop3Ins = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'PlatformZero PG', 'PZ Addr', 'Bengaluru', 5000, 1000, true, 'active', 1) RETURNING id", array($ownerId));
$prop3Id = (int) $prop3Ins->fetchColumn();

$pastStart3 = date('Y-m-d', strtotime('-12 days'));
$b3 = api_call("$base/api/bookings/create.php", array(
    'property_id' => $prop3Id, 'start_date' => $pastStart3, 'num_months' => 2,
    'payment_plan' => 'monthly',
), $stoken);
$booking3Id = (int) ($b3['json']['data']['id'] ?? 0);
api_call("$base/api/bookings/approve.php", array('id' => $booking3Id), $otoken);
$co3 = api_call("$base/api/payments/create-order.php", array('kind' => 'tenancy', 'id' => $booking3Id), $stoken);
$gid3 = (string) ($co3['json']['data']['gateway_order_id'] ?? '');
$amt3 = (float) ($co3['json']['data']['amount'] ?? 0);
$gpid3 = "gpay_pz_{$RUN}";
$w3 = webhook_call(array(
    'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $gpid3, 'order_id' => $gid3, 'status' => 'captured', 'captured' => true,
        'amount' => (int) round($amt3 * 100), 'currency' => 'INR', 'method' => 'upi',
    ))),
), $secret);
$tenancy3Id = (int) dbq("SELECT id FROM tenancies WHERE booking_id = ?", array($booking3Id))->fetchColumn();

dbq("UPDATE rent_installments SET status = 'pending', paid_amount = NULL, payment_order_id = NULL, paid_at = NULL WHERE tenancy_id = ?", array($tenancy3Id));
dbq("UPDATE tenancies SET rent_paid = 0 WHERE id = ?", array($tenancy3Id));
dbq("UPDATE rent_installments SET due_date = ? WHERE tenancy_id = ? AND month_number = 1", array(date('Y-m-d', strtotime('-2 days')), $tenancy3Id));
dbq("UPDATE rent_installments SET due_date = ? WHERE tenancy_id = ? AND month_number = 2", array(date('Y-m-d', strtotime('+1 day')), $tenancy3Id));

$r6 = api_call("$base/api/cron/rent_overdue.php", array(), null, 'GET');
$stats6 = $r6['json']['data']['stats'] ?? array();
check('platform-zero: cron run 6 http 200', $r6['http'] === 200, $r6['raw']);
check('platform-zero: month1 overdue (grace=0)', ($stats6['marked_overdue'] ?? 0) === 1, $r6['raw']);
$m1pz = dbq("SELECT status FROM rent_installments WHERE tenancy_id = ? AND month_number = 1", array($tenancy3Id))->fetch();
check('platform-zero: month1 overdue', $m1pz['status'] === 'overdue');
$remPZ = dbq("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'rent_reminder' AND data LIKE ?", array($studentId, '%"tenancy_id":' . $tenancy3Id . '%'))->fetchColumn();
check('platform-zero: no reminder sent', (int) $remPZ === 0, "got {$remPZ}");

// Restore platform settings
if ($origGraceZ === null) { dbq("DELETE FROM platform_settings WHERE setting_key = ?", array('rent_grace_days')); }
else { save_setting('rent_grace_days', $origGraceZ); }
if ($origRemindZ === null) { dbq("DELETE FROM platform_settings WHERE setting_key = ?", array('rent_reminder_days_before')); }
else { save_setting('rent_reminder_days_before', $origRemindZ); }

/* ─── Pay an overdue installment end-to-end (rent_installment) ── */
$m1Inst = dbq("SELECT * FROM rent_installments WHERE tenancy_id = ? AND month_number = 1", array($tenancyId))->fetch();
$m1InstId = (int) $m1Inst['id'];
$m2InstId  = (int) dbq("SELECT id FROM rent_installments WHERE tenancy_id = ? AND month_number = 2", array($tenancyId))->fetchColumn();

$po = api_call("$base/api/payments/create-order.php", array('kind' => 'rent_installment', 'id' => $m1InstId), $stoken);
check('rent_installment order created', $po['http'] === 201, $po['raw']);
$riGid    = (string) ($po['json']['data']['gateway_order_id'] ?? '');
$riAmount = (float) ($po['json']['data']['amount'] ?? 0);
check('installment order = rent + late fee', abs($riAmount - 8800.0) < 0.01, "got {$riAmount}");

$riGpid = "gpay_ri_{$RUN}";
$rw = webhook_call(array(
    'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $riGpid, 'order_id' => $riGid, 'status' => 'captured', 'captured' => true,
        'amount' => (int) round($riAmount * 100), 'currency' => 'INR', 'method' => 'upi',
    ))),
), $secret);
check('installment capture applied', $rw['http'] === 200, $rw['raw']);

$m1After = dbq("SELECT status, paid_amount FROM rent_installments WHERE id = ?", array($m1InstId))->fetch();
check('month 1 paid', $m1After['status'] === 'paid');
check('month 1 paid_amount = 8800', abs((float) $m1After['paid_amount'] - 8800.0) < 0.01, "got {$m1After['paid_amount']}");
$tenAfter = dbq("SELECT rent_paid, current_installment_id FROM tenancies WHERE id = ?", array($tenancyId))->fetch();
check('rent_paid advanced to 8800', abs((float) $tenAfter['rent_paid'] - 8800.0) < 0.01, "got {$tenAfter['rent_paid']}");
check('current_installment advanced to month 2', (int) $tenAfter['current_installment_id'] === $m2InstId);
$rentPay = dbq("SELECT COUNT(*) FROM payments WHERE rent_installment_id = ? AND status = 'completed'", array($m1InstId))->fetchColumn();
check('rent payment recorded in payments', (int) $rentPay === 1);
$poPaid = dbq("SELECT COUNT(*) FROM payment_orders WHERE id = (SELECT payment_order_id FROM rent_installments WHERE id = ?)", array($m1InstId))->fetchColumn();
check('payment order marked paid', (int) $poPaid === 1);

$poAgain = api_call("$base/api/payments/create-order.php", array('kind' => 'rent_installment', 'id' => $m1InstId), $stoken);
check('paid installment not payable again', $poAgain['http'] === 422, $poAgain['raw']);

/* ─── Schedule endpoint shape the app screen consumes ────────── */
$sch = api_call("$base/api/rent/schedule.php?tenancy_id={$tenancyId}", array(), $stoken, 'GET');
check('schedule http 200', $sch['http'] === 200, $sch['raw']);
$schData = $sch['json']['data'] ?? array();
$schRows = $schData['items'] ?? array();
check('schedule has 3 items', count($schRows) === 3);
check('schedule summary has paid/due', isset($schData['summary']['paid'], $schData['summary']['due']));
check('schedule row keys include total_due', isset($schRows[0]['total_due']));
check('schedule marks month 1 paid', $schRows[0]['status'] === 'paid');
check('schedule month 1 total_due = 8800', abs((float) $schRows[0]['total_due'] - 8800.0) < 0.01, "got {$schRows[0]['total_due']}");

/* ─── Cleanup ─────────────────────────────────────────────────
   owner_ledger is append-only with RESTRICT foreign keys, so the earnings rows
   produced by these captures must be purged (trigger temporarily disabled)
   before the payment orders / tenancies / users they reference. */
$txIds = array($gpid, $riGpid, $gpid2, $gpid3);
dbq("ALTER TABLE owner_ledger DISABLE TRIGGER trg_owner_ledger_no_update");
try {
    dbq("DELETE FROM owner_ledger WHERE payment_order_id IN (SELECT id FROM payment_orders WHERE gateway_payment_id IN (?, ?, ?, ?))", $txIds);
    dbq("DELETE FROM owner_ledger WHERE owner_id IN (?, ?)", array($studentId, $ownerId));
    dbq("DELETE FROM payments WHERE transaction_id IN (?, ?, ?, ?)", $txIds);
    dbq("DELETE FROM payment_orders WHERE gateway_payment_id IN (?, ?, ?, ?)", $txIds);
    dbq("DELETE FROM rent_installments WHERE tenancy_id IN (?, ?, ?)", array($tenancyId, $tenancy2Id, $tenancy3Id));
    dbq("DELETE FROM tenancy_settlements WHERE tenancy_id IN (?, ?, ?)", array($tenancyId, $tenancy2Id, $tenancy3Id));
    dbq("DELETE FROM payment_extensions WHERE tenancy_id IN (?, ?, ?)", array($tenancyId, $tenancy2Id, $tenancy3Id));
    dbq("DELETE FROM notifications WHERE user_id = ?", array($studentId));
    dbq("DELETE FROM tenancies WHERE id IN (?, ?, ?)", array($tenancyId, $tenancy2Id, $tenancy3Id));
    dbq("DELETE FROM bookings WHERE id IN (?, ?, ?)", array($bookingId, $booking2Id, $booking3Id));
    dbq("DELETE FROM owner_reminder_config WHERE owner_id = ?", array($ownerId));
    dbq("DELETE FROM properties WHERE id IN (?, ?, ?)", array($propertyId, $prop2Id, $prop3Id));
    dbq("DELETE FROM users WHERE id IN (?, ?)", array($studentId, $ownerId));
} finally {
    dbq("ALTER TABLE owner_ledger ENABLE TRIGGER trg_owner_ledger_no_update");
}
foreach ($orig as $k => $v) {
    if ($v === null) { dbq("DELETE FROM platform_settings WHERE setting_key = ?", array($k)); }
    else { save_setting($k, $v); }
}
check('cleanup: no owner_ledger rows left', (int) dbq("SELECT COUNT(*) FROM owner_ledger WHERE owner_id IN (?, ?)", array($studentId, $ownerId))->fetchColumn() === 0);
check('cleanup: no users left', (int) dbq("SELECT COUNT(*) FROM users WHERE id IN (?, ?)", array($studentId, $ownerId))->fetchColumn() === 0);

echo "========================================================================\n";
echo "RESULT: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
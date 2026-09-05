<?php
/**
 * StayRent — Payment Order Lifecycle (Phase 1 P0 security) test
 *
 * Verifies the server-side verified payment model end-to-end:
 *
 *  1. Legacy endpoints still work in manual (dev) mode AND write payment_orders
 *     audit rows (bookings/payment, food/pay, subscriptions/subscribe).
 *  2. create-order + status return the server-side order lifecycle.
 *  3. The signed webhook is the ONLY thing that advances an order:
 *       - payment.captured with matching amount/currency -> order paid + ledger applied
 *       - replay/duplicate delivery -> no-op (no double-credit)
 *       - amount mismatch -> rejected (order failed, entity untouched)
 *       - same gateway payment id on two orders -> second is ignored
 *       - invalid signature -> 401, no state change
 *  4. A 'pending' owner subscription is surfaced by /subscriptions/current.php.
 *
 * Requires the dev server on http://localhost:8000 and migration
 * api/database/migrations/011_payment_orders.sql applied. Uses fresh OTP users
 * per scenario so per-user payment rate limits never trip. Cleanup removes all
 * created rows so the suite is re-runnable.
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
    else { $failed++; echo "FAIL: $label — " . ($detail !== '' ? $detail : '') . "\n"; }
}

/* ─── Direct DB access for setup / assertions / cleanup ─── */
$host = '127.0.0.1'; $dbname = 'stayrent'; $dbuser = 'stayrent_app'; $dbpass = 'stayrent_app_pw';
try {
    $pdo = new PDO("pgsql:host=$host;port=5432;dbname=$dbname", $dbuser, $dbpass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (Throwable $e) {
    echo "FATAL: cannot connect to DB: " . $e->getMessage() . "\n";
    exit(1);
}

function dbq($sql, $params = array()) {
    global $pdo;
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st;
}

/* ─── Webhook secret from .env ─── */
$envText = file_get_contents(__DIR__ . '/../.env');
$secret = '';
if (preg_match('/^\s*RAZORPAY_WEBHOOK_SECRET\s*=\s*(\S+)\s*$/m', $envText, $m)) {
    $secret = trim($m[1]);
}
check('webhook secret present in .env', $secret !== '', $envText);

/* ─── OTP registration (dev_otp path used by the existing suite) ─── */
function registerUser(array $fields): array {
    global $base;
    $phone = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
    $s = api_call("$base/api/auth/send-otp.php", array('phone' => $phone));
    $otp = $s['json']['data']['dev_otp'] ?? '';
    if ($otp === '') return array('error' => 'no dev_otp: ' . $s['raw']);
    $v = api_call("$base/api/auth/verify-otp.php", array('phone' => $phone, 'otp' => $otp));
    $r = api_call("$base/api/auth/register.php", array_merge($fields, array('phone' => $phone, 'otp' => $otp)));
    if ($r['http'] < 200 || $r['http'] >= 300) return array('error' => $r['raw']);
    return $r['json']['data'];
}

$createdIds = array('users' => array(), 'bookings' => array(), 'food_orders' => array(), 'food_subs' => array(), 'subs' => array(), 'payments' => array(), 'orders' => array());
function track($bucket, $id) { global $createdIds; if ($id) $createdIds[$bucket][] = (int) $id; }

$RUN = substr((string) time(), -5) . mt_rand(10, 99);
echo "StayRent Payment Orders — " . date('Y-m-d H:i:s') . " — run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* Clean up stale test gateway_payment_ids from prior runs (unique constraint) */
$testPaymentIds = array("pay_test_{$RUN}", "pay_dup_{$RUN}", "pay_mismatch_{$RUN}");
$staleIds = array('pay_test_1', 'pay_dup', 'pay_mismatch');
try {
    dbq("DELETE FROM payments WHERE transaction_id IN (" . implode(',', array_fill(0, count($staleIds), '?')) . ")", $staleIds);
    dbq("UPDATE payment_orders SET gateway_payment_id = NULL WHERE gateway_payment_id IN (" . implode(',', array_fill(0, count($staleIds), '?')) . ")", $staleIds);
} catch (Throwable $e) { /* ignore */ }

/* ══════════════ A. Manual booking payment + audit row ══════════════ */
echo "\n=== A. Manual (dev) booking payment writes audit row ===\n";
$studentA = registerUser(array('full_name' => 'Pay Student A', 'email' => "pay.a.$RUN@e2e.test", 'password' => 'Secret@123', 'role' => 'student'));
check('register student A', isset($studentA['token']), json_encode($studentA));
$uidA = (int) ($studentA['user']['id'] ?? 0);
$tokA = $studentA['token'] ?? '';
track('users', $uidA);

dbq("INSERT INTO bookings (property_id, student_id, owner_id, start_date, end_date, total_amount, status, notes) VALUES (1, :s, 3, :sd, :ed, 5000.00, 'confirmed', 'payment test A')",
    array(':s' => $uidA, ':sd' => date('Y-m-d'), ':ed' => date('Y-m-d', strtotime('+30 days'))));
$bookingA = (int) $pdo->lastInsertId();
track('bookings', $bookingA);

$pay = api_call("$base/api/bookings/payment.php", array('id' => $bookingA, 'amount' => 5000, 'payment_method' => 'upi', 'transaction_id' => 'TXN_PAY_A'), $tokA);
check('A booking manual payment ok', $pay['http'] === 200 && ($pay['json']['data']['status'] ?? '') === 'active', $pay['raw']);

$b = dbq("SELECT status FROM bookings WHERE id = :id", array(':id' => $bookingA))->fetch();
check('A booking became active', ($b['status'] ?? '') === 'active');
$l = dbq("SELECT * FROM payments WHERE user_id = :u AND transaction_id = 'TXN_PAY_A'", array(':u' => $uidA))->fetch();
check('A payments ledger row recorded (manual)', $l !== false && ($l['payment_gateway'] ?? '') === 'manual' && ($l['status'] ?? '') === 'completed', json_encode($l));
$poA = dbq("SELECT * FROM payment_orders WHERE user_id = :u AND kind = 'booking' AND ref_id = :b", array(':u' => $uidA, ':b' => $bookingA))->fetch();
check('A payment_orders audit row (manual/paid)', $poA !== false && ($poA['gateway'] ?? '') === 'manual' && ($poA['status'] ?? '') === 'paid', json_encode($poA));
track('orders', $poA['id'] ?? 0);

$re = api_call("$base/api/payments/create-order.php", array('kind' => 'booking', 'id' => $bookingA), $tokA);
check('A create-order rejects already-active booking', in_array($re['http'], array(400, 422, 409), true), $re['raw']);

$st = api_call("$base/api/payments/status.php?kind=booking&id=$bookingA", array(), $tokA, 'GET');
check('A status.php returns settled order', ($st['json']['data']['status'] ?? '') === 'paid', $st['raw']);

/* ══════════════ B. create-order → webhook → ledger (end to end) ══════════════ */
echo "\n=== B. create-order + signed webhook applies ledger ===\n";
$studentB = registerUser(array('full_name' => 'Pay Student B', 'email' => "pay.b.$RUN@e2e.test", 'password' => 'Secret@123', 'role' => 'student'));
$uidB = (int) ($studentB['user']['id'] ?? 0);
$tokB = $studentB['token'] ?? '';
track('users', $uidB);

dbq("INSERT INTO bookings (property_id, student_id, owner_id, start_date, end_date, total_amount, status) VALUES (1, :s, 3, :sd, :ed, 2500.00, 'confirmed')",
    array(':s' => $uidB, ':sd' => date('Y-m-d'), ':ed' => date('Y-m-d', strtotime('+30 days'))));
$bookingB = (int) $pdo->lastInsertId();
track('bookings', $bookingB);

$co = api_call("$base/api/payments/create-order.php", array('kind' => 'booking', 'id' => $bookingB), $tokB);
$coData = $co['json']['data'] ?? array();
check('B create-order ok (manual gateway)', $co['http'] === 201 && ($coData['gateway'] ?? '') === 'manual' && !empty($coData['gateway_order_id']), $co['raw']);
check('B order amount/currency from server', abs((float) ($coData['amount'] ?? 0) - 2500) < 0.001 && ($coData['currency'] ?? '') === 'INR', $co['raw']);
$poB = (int) ($coData['payment_order_id'] ?? 0);
$goB = (string) ($coData['gateway_order_id'] ?? '');
track('orders', $poB);

$st1 = api_call("$base/api/payments/status.php?payment_order_id=$poB", array(), $tokB, 'GET');
check('B order starts as created', ($st1['json']['data']['status'] ?? '') === 'created', $st1['raw']);

// Cross-user access check
$stX = api_call("$base/api/payments/status.php?payment_order_id=$poB", array(), $tokA, 'GET');
check('B another user cannot read the order', in_array($stX['http'], array(401, 403, 404), true), $stX['raw']);

// Valid capture webhook
$payIdB = "pay_test_{$RUN}";
$evt = array(
    'entity' => 'event',
    'account_id' => 'acc_test',
    'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $payIdB, 'order_id' => $goB, 'amount' => 250000, 'currency' => 'INR',
        'method' => 'upi', 'status' => 'captured', 'captured' => true,
    ))),
);
$wb = webhook_call($evt, $secret);
check('B webhook acked 200', $wb['http'] === 200, $wb['raw']);

$poB2 = dbq("SELECT * FROM payment_orders WHERE id = :id", array(':id' => $poB))->fetch();
check('B order marked paid by webhook', ($poB2['status'] ?? '') === 'paid' && ($poB2['gateway_payment_id'] ?? '') === $payIdB, json_encode($poB2));
$b2 = dbq("SELECT status FROM bookings WHERE id = :id", array(':id' => $bookingB))->fetch();
check('B booking active after webhook', ($b2['status'] ?? '') === 'active');
$led = dbq("SELECT * FROM payments WHERE payment_order_id = :po AND transaction_id = :txn", array(':po' => $poB, ':txn' => $payIdB))->fetch();
check('B razorpay ledger row (order + booking linked)', $led !== false && ($led['payment_gateway'] ?? '') === 'razorpay' && (int) ($led['booking_id'] ?? 0) === (int) $bookingB, json_encode($led));
track('payments', $led['id'] ?? 0);

// Replay → no-op
$wb2 = webhook_call($evt, $secret);
$cnt = (int) dbq("SELECT COUNT(*) FROM payments WHERE transaction_id = :txn", array(':txn' => $payIdB))->fetchColumn();
check('B replayed webhook is a no-op (no double-credit)', $wb2['http'] === 200 && $cnt === 1, "count=$cnt " . $wb2['raw']);

// Forged signature → 401, untouched
$wb3 = webhook_call($evt, $secret, str_repeat('0', 64));
$poB3 = dbq("SELECT status FROM payment_orders WHERE id = :id", array(':id' => $poB))->fetch();
check('B bad signature rejected 401, state untouched', $wb3['http'] === 401 && ($poB3['status'] ?? '') === 'paid', $wb3['raw']);

/* ══════════════ C. Amount mismatch is rejected ══════════════ */
echo "\n=== C. Amount mismatch rejected ===\n";
$studentC = registerUser(array('full_name' => 'Pay Student C', 'email' => "pay.c.$RUN@e2e.test", 'password' => 'Secret@123', 'role' => 'student'));
$uidC = (int) ($studentC['user']['id'] ?? 0);
$tokC = $studentC['token'] ?? '';
track('users', $uidC);

dbq("INSERT INTO bookings (property_id, student_id, owner_id, start_date, end_date, total_amount, status) VALUES (1, :s, 3, :sd, :ed, 3000.00, 'confirmed')",
    array(':s' => $uidC, ':sd' => date('Y-m-d'), ':ed' => date('Y-m-d', strtotime('+30 days'))));
$bookingC = (int) $pdo->lastInsertId();
track('bookings', $bookingC);

$coC = api_call("$base/api/payments/create-order.php", array('kind' => 'booking', 'id' => $bookingC), $tokC);
$poC = (int) ($coC['json']['data']['payment_order_id'] ?? 0);
$goC = (string) ($coC['json']['data']['gateway_order_id'] ?? '');
track('orders', $poC);

$payIdMismatch = "pay_mismatch_{$RUN}";
$evtC = array(
    'entity' => 'event', 'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $payIdMismatch, 'order_id' => $goC, 'amount' => 299999, 'currency' => 'INR',
        'method' => 'upi', 'status' => 'captured', 'captured' => true,
    ))),
);
$wbC = webhook_call($evtC, $secret);
$poC2 = dbq("SELECT * FROM payment_orders WHERE id = :id", array(':id' => $poC))->fetch();
$bC = dbq("SELECT status FROM bookings WHERE id = :id", array(':id' => $bookingC))->fetch();
$ledC = dbq("SELECT COUNT(*) FROM payments WHERE transaction_id = :txn", array(':txn' => $payIdMismatch))->fetchColumn();
check('C amount mismatch acked but order failed, entity untouched',
    $wbC['http'] === 200 && ($poC2['status'] ?? '') === 'failed' && ($bC['status'] ?? '') === 'confirmed' && (int) $ledC === 0,
    json_encode(array('http' => $wbC['http'], 'po' => $poC2['status'] ?? null, 'b' => $bC['status'] ?? null, 'led' => $ledC)));

/* ══════════════ D. Duplicate gateway payment id ignored ══════════════ */
echo "\n=== D. Same gateway payment id on two orders ===\n";
$studentD = registerUser(array('full_name' => 'Pay Student D', 'email' => "pay.d.$RUN@e2e.test", 'password' => 'Secret@123', 'role' => 'student'));
$uidD = (int) ($studentD['user']['id'] ?? 0);
$tokD = $studentD['token'] ?? '';
track('users', $uidD);

dbq("INSERT INTO bookings (property_id, student_id, owner_id, start_date, end_date, total_amount, status) VALUES (1, :s, 3, :sd, :ed, 4000.00, 'confirmed')", array(':s' => $uidD, ':sd' => date('Y-m-d'), ':ed' => date('Y-m-d', strtotime('+30 days'))));
$bookingD4 = (int) $pdo->lastInsertId();
track('bookings', $bookingD4);
dbq("INSERT INTO bookings (property_id, student_id, owner_id, start_date, end_date, total_amount, status) VALUES (1, :s, 3, :sd, :ed, 5000.00, 'confirmed')", array(':s' => $uidD, ':sd' => date('Y-m-d'), ':ed' => date('Y-m-d', strtotime('+30 days'))));
$bookingD5 = (int) $pdo->lastInsertId();
track('bookings', $bookingD5);

$coD4 = api_call("$base/api/payments/create-order.php", array('kind' => 'booking', 'id' => $bookingD4), $tokD);
$coD5 = api_call("$base/api/payments/create-order.php", array('kind' => 'booking', 'id' => $bookingD5), $tokD);
$poD4 = (int) ($coD4['json']['data']['payment_order_id'] ?? 0);
$poD5 = (int) ($coD5['json']['data']['payment_order_id'] ?? 0);
$goD4 = (string) ($coD4['json']['data']['gateway_order_id'] ?? '');
$goD5 = (string) ($coD5['json']['data']['gateway_order_id'] ?? '');
track('orders', $poD4); track('orders', $poD5);

$payIdDup = "pay_dup_{$RUN}";
$evtD4 = array('entity' => 'event', 'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array('id' => $payIdDup, 'order_id' => $goD4, 'amount' => 400000, 'currency' => 'INR', 'method' => 'upi', 'status' => 'captured', 'captured' => true))));
$evtD5 = array('entity' => 'event', 'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array('id' => $payIdDup, 'order_id' => $goD5, 'amount' => 500000, 'currency' => 'INR', 'method' => 'upi', 'status' => 'captured', 'captured' => true))));
webhook_call($evtD4, $secret);
webhook_call($evtD5, $secret);

$poD4s = dbq("SELECT status FROM payment_orders WHERE id = :id", array(':id' => $poD4))->fetch();
$poD5s = dbq("SELECT status FROM payment_orders WHERE id = :id", array(':id' => $poD5))->fetch();
$bD4 = dbq("SELECT status FROM bookings WHERE id = :id", array(':id' => $bookingD4))->fetch();
$bD5 = dbq("SELECT status FROM bookings WHERE id = :id", array(':id' => $bookingD5))->fetch();
$dupCount = (int) dbq("SELECT COUNT(*) FROM payments WHERE transaction_id = :txn", array(':txn' => $payIdDup))->fetchColumn();
check('D second order with same payment id ignored',
    ($poD4s['status'] ?? '') === 'paid' && ($poD5s['status'] ?? '') === 'created'
    && ($bD4['status'] ?? '') === 'active' && ($bD5['status'] ?? '') === 'confirmed'
    && $dupCount === 1,
    json_encode(array('po4' => $poD4s['status'] ?? null, 'po5' => $poD5s['status'] ?? null, 'b4' => $bD4['status'] ?? null, 'b5' => $bD5['status'] ?? null, 'led' => $dupCount)));

/* ══════════════ E. Food pay audit rows (manual) ══════════════ */
echo "\n=== E. Food pay audit rows ===\n";
$studentE = registerUser(array('full_name' => 'Pay Student E', 'email' => "pay.e.$RUN@e2e.test", 'password' => 'Secret@123', 'role' => 'student'));
$uidE = (int) ($studentE['user']['id'] ?? 0);
$tokE = $studentE['token'] ?? '';
track('users', $uidE);

dbq("INSERT INTO food_orders (student_id, provider_id, meal, item_name, quantity, scheduled_date, scheduled_time, amount, status, address, payment_status) VALUES (:s, 17, 'lunch', 'Test Thali', 1, :sd, '13:00:00', 150.00, 'pending', 'Hostel Block A', 'unpaid')",
    array(':s' => $uidE, ':sd' => date('Y-m-d', strtotime('+1 day'))));
$foodOrder = (int) $pdo->lastInsertId();
track('food_orders', $foodOrder);

$fp = api_call("$base/api/food/pay.php", array('kind' => 'order', 'id' => $foodOrder, 'payment_method' => 'upi', 'transaction_id' => 'TXN_FOOD_E'), $tokE);
check('E food order manual pay ok', $fp['http'] === 200 && ($fp['json']['data']['payment_status'] ?? '') === 'paid', $fp['raw']);
$poE = dbq("SELECT * FROM payment_orders WHERE user_id = :u AND kind = 'food_order' AND ref_id = :r", array(':u' => $uidE, ':r' => $foodOrder))->fetch();
check('E food_order audit row (manual/paid)', $poE !== false && ($poE['status'] ?? '') === 'paid' && ($poE['gateway'] ?? '') === 'manual', json_encode($poE));
track('orders', $poE['id'] ?? 0);

dbq("INSERT INTO food_subscriptions (student_id, provider_id, plan_id, status, start_date, end_date, total_amount, address, payment_status) VALUES (:s, 17, 6, 'active', :sd, :ed, 600.00, 'Hostel Block A', 'unpaid')",
    array(':s' => $uidE, ':sd' => date('Y-m-d'), ':ed' => date('Y-m-d', strtotime('+30 days'))));
$foodSub = (int) $pdo->lastInsertId();
track('food_subs', $foodSub);

$fs = api_call("$base/api/food/pay.php", array('kind' => 'subscription', 'id' => $foodSub, 'payment_method' => 'upi', 'transaction_id' => 'TXN_FOOD_SUB_E'), $tokE);
check('E food subscription manual pay ok', $fs['http'] === 200 && ($fs['json']['data']['payment_status'] ?? '') === 'paid', $fs['raw']);
$poE2 = dbq("SELECT * FROM payment_orders WHERE user_id = :u AND kind = 'food_subscription' AND ref_id = :r", array(':u' => $uidE, ':r' => $foodSub))->fetch();
check('E food_subscription audit row (manual/paid)', $poE2 !== false && ($poE2['status'] ?? '') === 'paid', json_encode($poE2));
track('orders', $poE2['id'] ?? 0);

/* ══════════════ F. Owner subscribe (manual) + pending surfacing ══════════════ */
echo "\n=== F. Owner subscription: manual activate + pending surfacing ===\n";
$ownerF = registerUser(array('full_name' => 'Pay Owner F', 'email' => "pay.f.$RUN@e2e.test", 'password' => 'Secret@123', 'role' => 'owner', 'aadhaar_number' => '1234' . mt_rand(10000000, 99999999), 'pan_number' => 'ABCDE1234F'));
check('register owner F', isset($ownerF['token']), json_encode($ownerF));
$uidF = (int) ($ownerF['user']['id'] ?? 0);
$tokF = $ownerF['token'] ?? '';
track('users', $uidF);

// Register auto-created a FREE active subscription; remove it so Basic can be bought.
dbq("DELETE FROM owner_subscriptions WHERE owner_id = :u", array(':u' => $uidF));

$sub = api_call("$base/api/subscriptions/subscribe.php", array('plan_id' => 2, 'payment_method' => 'upi', 'payment_reference' => 'TXN_SUB_F'), $tokF);
check('F manual subscribe to Basic ok', $sub['http'] === 201 && !empty($sub['json']['data']['id']), $sub['raw']);
$subId = (int) ($sub['json']['data']['id'] ?? 0);
track('subs', $subId);

$os = dbq("SELECT * FROM owner_subscriptions WHERE id = :id", array(':id' => $subId))->fetch();
check('F subscription active immediately (manual)', ($os['status'] ?? '') === 'active', json_encode($os));
$poF = dbq("SELECT * FROM payment_orders WHERE user_id = :u AND kind = 'subscription' AND ref_id = :r", array(':u' => $uidF, ':r' => $subId))->fetch();
check('F subscription audit row (manual/paid)', $poF !== false && ($poF['status'] ?? '') === 'paid' && ($poF['gateway'] ?? '') === 'manual', json_encode($poF));
track('orders', $poF['id'] ?? 0);

$cur = api_call("$base/api/subscriptions/current.php", array(), $tokF, 'GET');
check('F current.php shows active sub', ($cur['json']['data']['has_subscription'] ?? false) === true && ($cur['json']['data']['subscription']['status'] ?? '') === 'active', $cur['raw']);

// Pending surfacing: simulate the razorpay state (pending sub, no payment applied).
dbq("DELETE FROM owner_subscriptions WHERE owner_id = :u", array(':u' => $uidF));
dbq("INSERT INTO owner_subscriptions (owner_id, plan_id, start_date, end_date, status, payment_amount) VALUES (:u, 3, :sd, :ed, 'pending', 999.00)",
    array(':u' => $uidF, ':sd' => date('Y-m-d'), ':ed' => date('Y-m-d', strtotime('+30 days'))));
$pendSub = (int) $pdo->lastInsertId();
track('subs', $pendSub);

$cur2 = api_call("$base/api/subscriptions/current.php", array(), $tokF, 'GET');
check('F current.php surfaces pending sub', ($cur2['json']['data']['has_subscription'] ?? false) === true && ($cur2['json']['data']['subscription']['status'] ?? '') === 'pending' && ($cur2['json']['data']['subscription']['id'] ?? 0) === (int) $pendSub, $cur2['raw']);

// Dashboard surfaces pending too.
$dash = api_call("$base/api/owner/dashboard.php", array(), $tokF, 'GET');
check('F dashboard surfaces pending sub', ($dash['json']['data']['subscription']['status'] ?? '') === 'pending', $dash['raw']);

/* ══════════════ G. create-order validation / auth ══════════════ */
echo "\n=== G. create-order guards ===\n";
$badKind = api_call("$base/api/payments/create-order.php", array('kind' => 'nope', 'id' => 1), $tokA);
check('G invalid kind rejected 422', $badKind['http'] === 422, $badKind['raw']);
$noAuth = api_call("$base/api/payments/create-order.php", array('kind' => 'booking', 'id' => 1));
check('G unauthenticated create-order rejected', in_array($noAuth['http'], array(401, 403), true), $noAuth['raw']);

// Ownership: studentA tries to pay studentB's confirmed booking.
dbq("INSERT INTO bookings (property_id, student_id, owner_id, start_date, end_date, total_amount, status) VALUES (1, :s, 3, :sd, :ed, 1200.00, 'confirmed')", array(':s' => $uidB, ':sd' => date('Y-m-d'), ':ed' => date('Y-m-d', strtotime('+30 days'))));
$bookingOwn = (int) $pdo->lastInsertId();
track('bookings', $bookingOwn);
$ownChk = api_call("$base/api/payments/create-order.php", array('kind' => 'booking', 'id' => $bookingOwn), $tokA);
check('G student cannot create order for another student booking', in_array($ownChk['http'], array(401, 403, 404), true), $ownChk['raw']);

/* ══════════════ CLEANUP ══════════════ */
echo "\n=== Cleanup ===\n";
try {
    $ids = $createdIds;
    if ($ids['orders']) dbq("DELETE FROM payment_orders WHERE id IN (" . implode(',', array_fill(0, count($ids['orders']), '?')) . ")", $ids['orders']);
    if ($ids['payments']) dbq("DELETE FROM payments WHERE id IN (" . implode(',', array_fill(0, count($ids['payments']), '?')) . ")", $ids['payments']);
    if ($ids['food_orders']) dbq("DELETE FROM food_orders WHERE id IN (" . implode(',', array_fill(0, count($ids['food_orders']), '?')) . ")", $ids['food_orders']);
    if ($ids['food_subs']) dbq("DELETE FROM food_subscriptions WHERE id IN (" . implode(',', array_fill(0, count($ids['food_subs']), '?')) . ")", $ids['food_subs']);
    if ($ids['bookings']) dbq("DELETE FROM bookings WHERE id IN (" . implode(',', array_fill(0, count($ids['bookings']), '?')) . ")", $ids['bookings']);
    if ($ids['subs']) dbq("DELETE FROM owner_subscriptions WHERE id IN (" . implode(',', array_fill(0, count($ids['subs']), '?')) . ")", $ids['subs']);
    if ($ids['users']) {
        $in = implode(',', array_fill(0, count($ids['users']), '?'));
        dbq("DELETE FROM jwt_tokens WHERE user_id IN ($in)", $ids['users']);
        dbq("DELETE FROM user_profiles WHERE user_id IN ($in)", $ids['users']);
        dbq("DELETE FROM owner_verifications WHERE user_id IN ($in)", $ids['users']);
        dbq("DELETE FROM service_providers WHERE user_id IN ($in)", $ids['users']);
        dbq("DELETE FROM notifications WHERE user_id IN ($in)", $ids['users']);
        dbq("DELETE FROM payment_orders WHERE user_id IN ($in)", $ids['users']);
        dbq("DELETE FROM payments WHERE user_id IN ($in)", $ids['users']);
        dbq("DELETE FROM owner_subscriptions WHERE owner_id IN ($in)", $ids['users']);
        dbq("DELETE FROM users WHERE id IN ($in)", $ids['users']);
    }
    echo "cleanup done\n";
} catch (Throwable $e) {
    echo "CLEANUP WARNING: " . $e->getMessage() . "\n";
}

echo "\n" . str_repeat('=', 72) . "\n";
echo "Payment orders test: $passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);

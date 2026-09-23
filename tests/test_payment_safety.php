<?php
/**
 * StayRent — Phase 1.5 Wallet Credit / Refund / Payment State Safety test
 *
 * Scenarios:
 *   A. Service-request completion (portal) => one payout only, server-computed
 *      5% commission, immutable wallet_transactions audit row.
 *   B. Service-request completion (mobile API) => identical payout math, audit
 *      row, and a replayed complete can never credit twice.
 *   C. Food payout + FULL refund reversal end-to-end:
 *        create-order -> payment.captured webhook -> provider completes
 *        (90% payout, 10% commission) -> payment.refunded webhook reverses
 *        the wallet + commission + order state. Replayed refund = no-op.
 *   D. Partial refund is recorded as an audit row but never reverses the wallet.
 *   E. Withdrawal hold + admin reject reconciliation (balance restored with a
 *      'release' audit row); double-approve/reject is idempotent; non-admins
 *      are rejected.
 *   F. Amount tampering on the food capture webhook => rejected, no payout.
 *
 * Requires the dev server on http://localhost:8000 and migrations 011 + 012
 * applied. Uses fresh OTP users per scenario. Cleanup removes all created rows
 * so the suite is re-runnable.
 */
$base = 'http://localhost:8000';
$passed = 0;
$failed = 0;
$tmp = sys_get_temp_dir();

function api_call($url, $opts = array(), $token = null, $method = 'POST', $jar = null) {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json', 'Accept: application/json');
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    if ($jar) { curl_setopt($ch, CURLOPT_COOKIEJAR, $jar); curl_setopt($ch, CURLOPT_COOKIEFILE, $jar); }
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

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
function dbq($sql, $params = array()) {
    global $pdo;
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st;
}

$envText = file_get_contents(__DIR__ . '/../.env');
$secret = '';
if (preg_match('/^\s*RAZORPAY_WEBHOOK_SECRET\s*=\s*(\S+)\s*$/m', $envText, $m)) { $secret = trim($m[1]); }
check('webhook secret present in .env', $secret !== '');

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

$created = array(
    'users' => array(), 'providers' => array(), 'requests' => array(),
    'food_orders' => array(), 'food_subs' => array(), 'bookings' => array(),
    'subs' => array(), 'payments' => array(), 'orders' => array(),
    'refunds' => array(), 'withdrawals' => array(),
);
function track($bucket, $id) { global $created; if ($id) $created[$bucket][] = (int) $id; }

$RUN = substr((string) time(), -5) . mt_rand(10, 99);
$jars = array();
// Clean stale jar files from crashed previous runs to avoid portal session conflicts
foreach (glob("$tmp/sfy_*.jar") as $old) { @unlink($old); }
// Clean stale PHP session files older than 1 hour (portal sessions)
foreach (glob("$tmp/sess_*") as $sf) {
    if (filemtime($sf) < time() - 3600) { @unlink($sf); }
}
echo "StayRent Payment Safety — " . date('Y-m-d H:i:s') . " — run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* ══════════════ A. Service payout (portal) — one payout + audit ══════════════ */
echo "\n=== A. Service completion (portal): one payout + audit row ===\n";
$provA = registerUser(array('full_name' => 'Safety Electrician', 'email' => "sfy.prov.$RUN@e2e.test", 'password' => 'Secret@123', 'role' => 'service_provider', 'service_category_id' => '1', 'government_id_type' => 'aadhaar', 'government_id_number' => '123412341234'));
check('A register provider', isset($provA['token']), json_encode($provA));
$provAId = (int) ($provA['user']['id'] ?? 0);
$provATok = $provA['token'] ?? '';
track('users', $provAId);
if ($provATok) {
    $prof = api_call("$base/api/providers/profile.php", array(
        'business_name' => 'Safety Electric Co', 'description' => 'E2E', 'experience_years' => 2,
        'base_price' => 300, 'service_area' => 'Koramangala', 'latitude' => 12.9352,
        'longitude' => 77.6245, 'service_radius_km' => 15,
    ), $provATok, 'PUT');
    check('A provider profile created', $prof['http'] === 200, $prof['raw']);
}

$studentA = registerUser(array('full_name' => 'Safety Student', 'email' => "sfy.stu.$RUN@e2e.test", 'password' => 'Secret@123', 'role' => 'student'));
check('A register student', isset($studentA['token']), json_encode($studentA));
$stuAId = (int) ($studentA['user']['id'] ?? 0);
$stuATok = $studentA['token'] ?? '';
track('users', $stuAId);

$srA = api_call("$base/api/service-requests/create.php", array(
    'category_id' => 1, 'title' => 'Safety fan repair', 'description' => 'E2E',
    'address' => '22 E2E Road, Koramangala', 'latitude' => 12.9352, 'longitude' => 77.6245,
    'scheduled_date' => date('Y-m-d', strtotime('+2 days')),
), $stuATok);
$reqA = (int) ($srA['json']['data']['id'] ?? 0);
track('requests', $reqA);
check('A service request created', $srA['http'] === 201 && $reqA > 0, $srA['raw']);

$jarA = "$tmp/sfy_a.jar"; $jars[] = $jarA;
$pLogA = api_call("$base/services/api/login.php", array('email' => "sfy.prov.$RUN@e2e.test", 'password' => 'Secret@123'), null, 'POST', $jarA);
check('A provider portal login', $pLogA['http'] === 200, $pLogA['raw']);
$accA = api_call("$base/services/api/jobs/accept.php", array('request_id' => $reqA), null, 'POST', $jarA);
check('A provider accepts job', $accA['http'] === 200, $accA['raw']);

$spA = dbq("SELECT id FROM service_providers WHERE user_id = :u", array(':u' => $provAId))->fetch();
$spAid = (int) ($spA['id'] ?? 0);
track('providers', $spAid);

$wal0A = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = :p", array(':p' => $spAid))->fetchColumn() ?: 0;

$st1 = api_call("$base/services/api/jobs/status.php", array('request_id' => $reqA, 'status' => 'in_progress'), null, 'POST', $jarA);
check('A job -> in_progress', $st1['http'] === 200, $st1['raw']);
$st2 = api_call("$base/services/api/jobs/status.php", array('request_id' => $reqA, 'status' => 'completed'), null, 'POST', $jarA);
check('A job completed', $st2['http'] === 200, $st2['raw']);

$reqRowA = dbq("SELECT * FROM service_requests WHERE id = :id", array(':id' => $reqA))->fetch();
$expAmt = (float) $reqRowA['service_amount'];
$expComm = round($expAmt * 5 / 100, 2);
$expPayout = round($expAmt - $expComm, 2);
check('A server recomputed payout (5%)', abs($expPayout - 285) < 0.01, "expPayout=$expPayout");

$walA = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = :p", array(':p' => $spAid))->fetchColumn();
check('A wallet credited exactly once (payout)', abs($walA - $wal0A - $expPayout) < 0.01, "before=$wal0A after=$walA expect +$expPayout");

$commA = dbq("SELECT * FROM commissions WHERE service_request_id = :id", array(':id' => $reqA))->fetch();
check('A commission row deducted at 5%', $commA !== false && ($commA['status'] ?? '') === 'deducted'
    && abs((float) $commA['commission_rate'] - 5) < 0.001 && abs((float) $commA['commission_amount'] - $expComm) < 0.01,
    json_encode($commA));

$wtA = dbq("SELECT * FROM wallet_transactions WHERE source = 'service' AND source_id = :id", array(':id' => $reqA))->fetchAll();
check('A wallet_transactions credit row (audit)', count($wtA) === 1 && ($wtA[0]['kind'] ?? '') === 'credit'
    && abs((float) $wtA[0]['amount'] - $expPayout) < 0.01 && abs((float) $wtA[0]['balance_after'] - $walA) < 0.01,
    json_encode($wtA));

$st3 = api_call("$base/services/api/jobs/status.php", array('request_id' => $reqA, 'status' => 'completed'), null, 'POST', $jarA);
check('A repeat completion rejected (idempotent)', in_array($st3['http'], array(409, 422), true), $st3['raw']);
$wtA2 = (int) dbq("SELECT COUNT(*) FROM wallet_transactions WHERE source = 'service' AND source_id = :id", array(':id' => $reqA))->fetchColumn();
$walA2 = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = :p", array(':p' => $spAid))->fetchColumn();
check('A no double credit on replay', $wtA2 === 1 && abs($walA2 - $walA) < 0.01, "wt=$wtA2 bal=$walA2");

/* ══════════════ B. Service payout (mobile API) — same math ══════════════ */
echo "\n=== B. Service completion (mobile API): one payout + audit row ===\n";
$provB = registerUser(array('full_name' => 'Safety Electrician B', 'email' => "sfy.provb.$RUN@e2e.test", 'password' => 'Secret@123', 'role' => 'service_provider', 'service_category_id' => '1', 'government_id_type' => 'aadhaar', 'government_id_number' => '123412341234'));
check('B register provider', isset($provB['token']), json_encode($provB));
$provBId = (int) ($provB['user']['id'] ?? 0);
$provBTok = $provB['token'] ?? '';
track('users', $provBId);
if ($provBTok) {
    $prof = api_call("$base/api/providers/profile.php", array(
        'business_name' => 'Safety Electric B', 'description' => 'E2E', 'experience_years' => 1,
        'base_price' => 300, 'service_area' => 'Koramangala', 'latitude' => 12.9352,
        'longitude' => 77.6245, 'service_radius_km' => 15,
    ), $provBTok, 'PUT');
    check('B provider profile created', $prof['http'] === 200, $prof['raw']);
}
$spB = dbq("SELECT id FROM service_providers WHERE user_id = :u", array(':u' => $provBId))->fetch();
$spBid = (int) ($spB['id'] ?? 0);
track('providers', $spBid);

$studentB = registerUser(array('full_name' => 'Safety Student B', 'email' => "sfy.stub.$RUN@e2e.test", 'password' => 'Secret@123', 'role' => 'student'));
$stuBId = (int) ($studentB['user']['id'] ?? 0);
$stuBTok = $studentB['token'] ?? '';
track('users', $stuBId);

$srB = api_call("$base/api/service-requests/create.php", array(
    'category_id' => 1, 'title' => 'Safety switch B', 'description' => 'E2E',
    'address' => '22 E2E Road, Koramangala', 'latitude' => 12.9352, 'longitude' => 77.6245,
    'scheduled_date' => date('Y-m-d', strtotime('+2 days')),
), $stuBTok);
$reqB = (int) ($srB['json']['data']['id'] ?? 0);
track('requests', $reqB);
check('B service request created', $srB['http'] === 201 && $reqB > 0, $srB['raw']);

// Accept via mobile API with a quoted amount (server recomputes commission).
$accB = api_call("$base/api/service-requests/accept.php", array('id' => $reqB, 'service_amount' => 300), $provBTok);
check('B provider accepts job (mobile)', $accB['http'] === 200, $accB['raw']);

$compB = api_call("$base/api/service-requests/complete.php", array('id' => $reqB, 'completion_notes' => 'done'), $provBTok);
check('B mobile complete ok', $compB['http'] === 200, $compB['raw']);

$walB = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = :p", array(':p' => $spBid))->fetchColumn();
check('B wallet credited exactly once (285)', abs($walB - 285) < 0.01, "balance=$walB");
$wtB = dbq("SELECT * FROM wallet_transactions WHERE source = 'service' AND source_id = :id", array(':id' => $reqB))->fetch();
check('B wallet_transactions credit row', $wtB !== false && ($wtB['kind'] ?? '') === 'credit' && abs((float) $wtB['amount'] - 285) < 0.01, json_encode($wtB));
$compB2 = api_call("$base/api/service-requests/complete.php", array('id' => $reqB, 'completion_notes' => 'again'), $provBTok);
check('B repeat complete rejected', in_array($compB2['http'], array(400, 409, 422), true) && !empty($compB2['json']['success']) === false, $compB2['raw']);
$wtB2 = (int) dbq("SELECT COUNT(*) FROM wallet_transactions WHERE source = 'service' AND source_id = :id", array(':id' => $reqB))->fetchColumn();
check('B no double credit', $wtB2 === 1, "wt=$wtB2");

/* ══════════════ C. Food payout + full refund reversal ══════════════ */
echo "\n=== C. Food payout + full refund reversal ===\n";
$studentC = registerUser(array('full_name' => 'Safety Foodie', 'email' => "sfy.food.$RUN@e2e.test", 'password' => 'Secret@123', 'role' => 'student'));
check('C register student', isset($studentC['token']), json_encode($studentC));
$stuCId = (int) ($studentC['user']['id'] ?? 0);
$stuCTok = $studentC['token'] ?? '';
track('users', $stuCId);

$ordC = api_call("$base/api/food/order.php", array(
    'provider_id' => 17, 'meal' => 'lunch', 'item_name' => 'Safety Thali', 'quantity' => 1,
    'scheduled_date' => date('Y-m-d', strtotime('+1 day')), 'scheduled_time' => '13:00:00',
    'address' => 'Hostel Block A', 'latitude' => 12.9352, 'longitude' => 77.6245,
), $stuCTok);
$foodOrdC = (int) ($ordC['json']['data']['id'] ?? 0);
$foodAmt = (float) ($ordC['json']['data']['amount'] ?? 0);
track('food_orders', $foodOrdC);
check('C food order created', $ordC['http'] === 201 && $foodOrdC > 0 && $foodAmt > 0, $ordC['raw']);

$coC = api_call("$base/api/payments/create-order.php", array('kind' => 'food_order', 'id' => $foodOrdC), $stuCTok);
$poC = (int) ($coC['json']['data']['payment_order_id'] ?? 0);
$goC = (string) ($coC['json']['data']['gateway_order_id'] ?? '');
track('orders', $poC);
check('C create-order for food order', $coC['http'] === 201 && $poC > 0, $coC['raw']);

$payId = 'pay_safety_' . $RUN;
$evtCap = array('entity' => 'event', 'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $payId, 'order_id' => $goC, 'amount' => (int) round($foodAmt * 100),
        'currency' => 'INR', 'method' => 'upi', 'status' => 'captured', 'captured' => true,
    ))));
$wbC = webhook_call($evtCap, $secret);
check('C capture webhook acked', $wbC['http'] === 200, $wbC['raw']);
$poRowC = dbq("SELECT * FROM payment_orders WHERE id = :id", array(':id' => $poC))->fetch();
$foodRowC = dbq("SELECT payment_status FROM food_orders WHERE id = :id", array(':id' => $foodOrdC))->fetch();
check('C food order marked paid by webhook', ($poRowC['status'] ?? '') === 'paid' && ($foodRowC['payment_status'] ?? '') === 'paid', json_encode($poRowC));

// Provider completes the order → payout credited.
$jarC = "$tmp/sfy_c.jar"; $jars[] = $jarC;
$pLogC = api_call("$base/services/api/login.php", array('email' => 'priya.homekitchen@demo.stayrent', 'password' => 'Secret@123'), null, 'POST', $jarC);
check('C food provider portal login', $pLogC['http'] === 200, $pLogC['raw']);
$walBaseC = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn();
$compC = api_call("$base/services/api/food/orders/status.php", array('kind' => 'order', 'id' => $foodOrdC, 'status' => 'delivered'), null, 'POST', $jarC);
check('C food order delivered (payout)', $compC['http'] === 200, $compC['raw']);
$expCommC = round($foodAmt * 0.1, 2);
$expPayoutC = round($foodAmt - $expCommC, 2);
$walMidC = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn();
check('C wallet credited 90%', abs($walMidC - $walBaseC - $expPayoutC) < 0.01, "base=$walBaseC mid=$walMidC expect +$expPayoutC");
$commC = dbq("SELECT * FROM commissions WHERE food_order_id = :id", array(':id' => $foodOrdC))->fetch();
check('C commission deducted at 10%', $commC !== false && ($commC['status'] ?? '') === 'deducted'
    && abs((float) $commC['commission_amount'] - $expCommC) < 0.01, json_encode($commC));
$wtC = dbq("SELECT * FROM wallet_transactions WHERE source = 'food_order' AND source_id = :id", array(':id' => $foodOrdC))->fetchAll();
check('C food payout audit row', count($wtC) === 1 && ($wtC[0]['kind'] ?? '') === 'credit', json_encode($wtC));

// Full refund webhook → reverse wallet + commission + order state.
$refId = 'rfnd_safety_' . $RUN;
$evtRef = array('entity' => 'event', 'event' => 'payment.refunded',
    'payload' => array(
        'payment' => array('entity' => array('id' => $payId, 'order_id' => $goC)),
        'refund' => array('entity' => array(
            'id' => $refId, 'payment_id' => $payId, 'amount' => (int) round($foodAmt * 100), 'currency' => 'INR',
        )),
    ));
$wbRef = webhook_call($evtRef, $secret);
check('C refund webhook acked', $wbRef['http'] === 200, $wbRef['raw']);

$poAfter = dbq("SELECT * FROM payment_orders WHERE id = :id", array(':id' => $poC))->fetch();
check('C order marked refunded', ($poAfter['status'] ?? '') === 'refunded' && ($poAfter['refunded_at'] ?? '') !== null, json_encode($poAfter));
$payLed = dbq("SELECT * FROM payments WHERE transaction_id = :t", array(':t' => $payId))->fetch();
check('C ledger payment refunded', $payLed !== false && ($payLed['status'] ?? '') === 'refunded', json_encode($payLed));
$walAfter = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn();
check('C wallet debited back to baseline', abs($walAfter - $walBaseC) < 0.01, "base=$walBaseC after=$walAfter");
$commAfter = dbq("SELECT status FROM commissions WHERE food_order_id = :id", array(':id' => $foodOrdC))->fetch();
check('C commission refunded', ($commAfter['status'] ?? '') === 'refunded', json_encode($commAfter));
$wtDebit = dbq("SELECT * FROM wallet_transactions WHERE source = 'refund' AND source_id = :id", array(':id' => $poC))->fetch();
check('C refund debit audit row (gateway refund id tied)',
    $wtDebit !== false && ($wtDebit['kind'] ?? '') === 'debit'
    && ($wtDebit['gateway_refund_id'] ?? '') === $refId
    && abs((float) $wtDebit['amount'] - $expPayoutC) < 0.01,
    json_encode($wtDebit));
$rfRow = dbq("SELECT * FROM payment_refunds WHERE gateway_refund_id = :g", array(':g' => $refId))->fetch();
check('C payment_refunds row recorded', $rfRow !== false, json_encode($rfRow));
track('refunds', $rfRow['id'] ?? 0);

// Replay the same refund → no-op.
$wbRef2 = webhook_call($evtRef, $secret);
$rfCount = (int) dbq("SELECT COUNT(*) FROM payment_refunds WHERE gateway_refund_id = :g", array(':g' => $refId))->fetchColumn();
$wtDebitCount = (int) dbq("SELECT COUNT(*) FROM wallet_transactions WHERE gateway_refund_id = :g", array(':g' => $refId))->fetchColumn();
$walAfter2 = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn();
check('C replayed refund is a no-op', $wbRef2['http'] === 200 && $rfCount === 1 && $wtDebitCount === 1 && abs($walAfter2 - $walBaseC) < 0.01,
    "refunds=$rfCount debits=$wtDebitCount bal=$walAfter2");

/* ══════════════ D. Partial refund recorded, wallet untouched ══════════════ */
echo "\n=== D. Partial refund: audit only, no reversal ===\n";
$ordD = api_call("$base/api/food/order.php", array(
    'provider_id' => 17, 'meal' => 'lunch', 'item_name' => 'Safety Thali D', 'quantity' => 1,
    'scheduled_date' => date('Y-m-d', strtotime('+1 day')), 'scheduled_time' => '13:00:00',
    'address' => 'Hostel Block A', 'latitude' => 12.9352, 'longitude' => 77.6245,
), $stuCTok);
$foodOrdD = (int) ($ordD['json']['data']['id'] ?? 0);
$foodAmtD = (float) ($ordD['json']['data']['amount'] ?? 0);
track('food_orders', $foodOrdD);
$coD = api_call("$base/api/payments/create-order.php", array('kind' => 'food_order', 'id' => $foodOrdD), $stuCTok);
$poD = (int) ($coD['json']['data']['payment_order_id'] ?? 0);
$goD = (string) ($coD['json']['data']['gateway_order_id'] ?? '');
track('orders', $poD);
$payIdD = 'pay_safety_d_' . $RUN;
webhook_call(array('entity' => 'event', 'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $payIdD, 'order_id' => $goD, 'amount' => (int) round($foodAmtD * 100),
        'currency' => 'INR', 'method' => 'upi', 'status' => 'captured', 'captured' => true,
    )))), $secret);
$walBaseD = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn();

$refIdD = 'rfnd_partial_' . $RUN;
$partial = (int) round($foodAmtD * 50); // 50% refund
webhook_call(array('entity' => 'event', 'event' => 'payment.refunded',
    'payload' => array(
        'payment' => array('entity' => array('id' => $payIdD, 'order_id' => $goD)),
        'refund' => array('entity' => array('id' => $refIdD, 'payment_id' => $payIdD, 'amount' => $partial, 'currency' => 'INR')),
    )), $secret);

$poDAfter = dbq("SELECT status FROM payment_orders WHERE id = :id", array(':id' => $poD))->fetch();
$walDAfter = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn();
$rfD = dbq("SELECT * FROM payment_refunds WHERE gateway_refund_id = :g", array(':g' => $refIdD))->fetch();
check('D partial refund recorded as audit row', $rfD !== false && ($rfD['metadata'] ?? '') !== '' && abs((float) $rfD['amount'] - ($partial / 100)) < 0.01, json_encode($rfD));
check('D order still paid (no state flip)', ($poDAfter['status'] ?? '') === 'paid', json_encode($poDAfter));
check('D wallet untouched by partial refund', abs($walDAfter - $walBaseD) < 0.01, "base=$walBaseD after=$walDAfter");
track('refunds', $rfD['id'] ?? 0);

/* ══════════════ E. Withdrawal hold + admin reject reconciliation ══════════════ */
echo "\n=== E. Withdrawal hold + admin reject reconciliation ===\n";
// Give provider B (spBid) a real balance by crediting the wallet directly.
dbq("INSERT INTO provider_wallets (provider_id, balance, total_earned, total_withdrawn) VALUES (:p, 500.00, 500.00, 0) ON CONFLICT (provider_id) DO UPDATE SET balance = 500.00", array(':p' => $spBid));

$jarE = "$tmp/sfy_e.jar"; $jars[] = $jarE;
$pLogE = api_call("$base/services/api/login.php", array('email' => "sfy.provb.$RUN@e2e.test", 'password' => 'Secret@123'), null, 'POST', $jarE);
check('E provider portal login', $pLogE['http'] === 200, $pLogE['raw']);

$wd = api_call("$base/services/api/wallet/withdraw.php", array(
    'amount' => 200, 'bank_name' => 'HDFC', 'account_holder' => 'Safety B',
    'account_number' => '50100112233', 'ifsc_code' => 'HDFC0001234',
), null, 'POST', $jarE);
check('E withdrawal request ok', $wd['http'] === 200 && abs(($wd['json']['data']['new_balance'] ?? 0) - 300) < 0.01, $wd['raw']);
$wdRow = dbq("SELECT * FROM provider_withdrawals WHERE provider_id = :p AND status = 'pending' ORDER BY id DESC LIMIT 1", array(':p' => $spBid))->fetch();
$wdId = (int) ($wdRow['id'] ?? 0);
track('withdrawals', $wdId);
check('E withdrawal row pending + balance held', $wdId > 0 && abs((float) $wdRow['amount'] - 200) < 0.01, json_encode($wdRow));
$holdRow = dbq("SELECT * FROM wallet_transactions WHERE source = 'withdrawal' AND source_id = :id", array(':id' => $wdId))->fetch();
check('E hold audit row written', $holdRow !== false && ($holdRow['kind'] ?? '') === 'hold' && abs((float) $holdRow['balance_after'] - 300) < 0.01, json_encode($holdRow));
$walHeld = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = :p", array(':p' => $spBid))->fetchColumn();
check('E balance held after withdrawal', abs($walHeld - 300) < 0.01, "bal=$walHeld");

// Overdraw attempt.
$over = api_call("$base/services/api/wallet/withdraw.php", array(
    'amount' => 99999, 'bank_name' => 'HDFC', 'account_holder' => 'Safety B',
    'account_number' => '50100112233', 'ifsc_code' => 'HDFC0001234',
), null, 'POST', $jarE);
check('E overdraw rejected', in_array($over['http'], array(400, 422), true), $over['raw']);

// Admin rejects → balance restored + release row.
$admLogin = api_call("$base/api/auth/login.php", array('email' => 'admin@stayrent.com', 'password' => 'Admin@123'));
check('E admin login', $admLogin['http'] === 200 && !empty($admLogin['json']['data']['token']), $admLogin['raw']);
$admTok = $admLogin['json']['data']['token'] ?? '';

$rej = api_call("$base/api/admin/withdrawals.php", array('id' => $wdId, 'action' => 'reject', 'remark' => 'Invalid bank details'), $admTok);
check('E admin reject ok', $rej['http'] === 200 && ($rej['json']['data']['status'] ?? '') === 'rejected', $rej['raw']);
$wdAfter = dbq("SELECT * FROM provider_withdrawals WHERE id = :id", array(':id' => $wdId))->fetch();
check('E withdrawal marked rejected', ($wdAfter['status'] ?? '') === 'rejected' && ($wdAfter['admin_remark'] ?? '') === 'Invalid bank details', json_encode($wdAfter));
$walRestored = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = :p", array(':p' => $spBid))->fetchColumn();
check('E balance restored on rejection', abs($walRestored - 500) < 0.01, "bal=$walRestored");
$relRow = dbq("SELECT * FROM wallet_transactions WHERE source = 'withdrawal' AND source_id = :id AND kind = 'release'", array(':id' => $wdId))->fetch();
check('E release audit row written', $relRow !== false && abs((float) $relRow['balance_after'] - 500) < 0.01, json_encode($relRow));

// Idempotency: acting on the same request again fails; non-admin forbidden.
$rej2 = api_call("$base/api/admin/withdrawals.php", array('id' => $wdId, 'action' => 'reject', 'remark' => 'again'), $admTok);
check('E reject again rejected (idempotent)', $rej2['http'] === 409, $rej2['raw']);
$appr = api_call("$base/api/admin/withdrawals.php", array('id' => $wdId, 'action' => 'approve'), $admTok);
check('E approve after reject rejected', $appr['http'] === 409, $appr['raw']);
$nonAdm = api_call("$base/api/admin/withdrawals.php", array('id' => $wdId, 'action' => 'approve'), $stuCTok);
check('E non-admin cannot act on withdrawals', in_array($nonAdm['http'], array(401, 403), true), $nonAdm['raw']);

// Fresh withdrawal approved path.
$wd2 = api_call("$base/services/api/wallet/withdraw.php", array(
    'amount' => 100, 'bank_name' => 'HDFC', 'account_holder' => 'Safety B',
    'account_number' => '50100112233', 'ifsc_code' => 'HDFC0001234',
), null, 'POST', $jarE);
$wd2Row = dbq("SELECT * FROM provider_withdrawals WHERE provider_id = :p AND status = 'pending' ORDER BY id DESC LIMIT 1", array(':p' => $spBid))->fetch();
$wd2Id = (int) ($wd2Row['id'] ?? 0);
track('withdrawals', $wd2Id);
$appr2 = api_call("$base/api/admin/withdrawals.php", array('id' => $wd2Id, 'action' => 'approve'), $admTok);
check('E admin approve ok', $appr2['http'] === 200 && ($appr2['json']['data']['status'] ?? '') === 'processing', $appr2['raw']);
$wd2After = dbq("SELECT status FROM provider_withdrawals WHERE id = :id", array(':id' => $wd2Id))->fetch();
$walAfterAppr = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = :p", array(':p' => $spBid))->fetchColumn();
check('E approved withdrawal keeps balance withdrawn', ($wd2After['status'] ?? '') === 'processing' && abs($walAfterAppr - 400) < 0.01, "status={$wd2After['status']} bal=$walAfterAppr");

/* ══════════════ F. Food capture amount tampering → no payout ══════════════ */
echo "\n=== F. Amount tampering on food capture ===\n";
$ordF = api_call("$base/api/food/order.php", array(
    'provider_id' => 17, 'meal' => 'lunch', 'item_name' => 'Safety Thali F', 'quantity' => 1,
    'scheduled_date' => date('Y-m-d', strtotime('+1 day')), 'scheduled_time' => '13:00:00',
    'address' => 'Hostel Block A', 'latitude' => 12.9352, 'longitude' => 77.6245,
), $stuCTok);
$foodOrdF = (int) ($ordF['json']['data']['id'] ?? 0);
track('food_orders', $foodOrdF);
$coF = api_call("$base/api/payments/create-order.php", array('kind' => 'food_order', 'id' => $foodOrdF), $stuCTok);
$poF = (int) ($coF['json']['data']['payment_order_id'] ?? 0);
$goF = (string) ($coF['json']['data']['gateway_order_id'] ?? '');
track('orders', $poF);

webhook_call(array('entity' => 'event', 'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => 'pay_tamper_' . $RUN, 'order_id' => $goF, 'amount' => 1, // wrong amount
        'currency' => 'INR', 'method' => 'upi', 'status' => 'captured', 'captured' => true,
    )))), $secret);

$poFAfter = dbq("SELECT status FROM payment_orders WHERE id = :id", array(':id' => $poF))->fetch();
$foodFAfter = dbq("SELECT payment_status FROM food_orders WHERE id = :id", array(':id' => $foodOrdF))->fetch();
$ledF = (int) dbq("SELECT COUNT(*) FROM payments WHERE transaction_id = :t", array(':t' => 'pay_tamper_' . $RUN))->fetchColumn();
check('F tampered capture rejected (no paid, no payout)',
    ($poFAfter['status'] ?? '') === 'failed' && ($foodFAfter['payment_status'] ?? '') === 'unpaid' && $ledF === 0,
    json_encode(array('po' => $poFAfter['status'] ?? null, 'food' => $foodFAfter['payment_status'] ?? null, 'led' => $ledF)));

/* ══════════════ CLEANUP ══════════════ */
echo "\n=== Cleanup ===\n";
try {
    $c = $created;
    $in = function ($bucket, $cols = null) use ($c) {
        if (empty($c[$bucket])) return '';
        return implode(',', array_fill(0, count($c[$bucket]), '?'));
    };
    if ($c['refunds']) dbq("DELETE FROM payment_refunds WHERE id IN (" . $in('refunds') . ")", $c['refunds']);
    if ($c['food_orders']) dbq("DELETE FROM wallet_transactions WHERE source = 'food_order' AND source_id IN (" . $in('food_orders') . ")", $c['food_orders']);
    if ($c['orders']) dbq("DELETE FROM wallet_transactions WHERE source = 'refund' AND source_id IN (" . $in('orders') . ")", $c['orders']);
    if ($c['payments']) dbq("DELETE FROM payments WHERE id IN (" . $in('payments') . ")", $c['payments']);
    if ($c['orders']) dbq("DELETE FROM payment_orders WHERE id IN (" . $in('orders') . ")", $c['orders']);
    if ($c['withdrawals']) dbq("DELETE FROM provider_withdrawals WHERE id IN (" . $in('withdrawals') . ")", $c['withdrawals']);
    if ($c['food_orders']) dbq("DELETE FROM food_orders WHERE id IN (" . $in('food_orders') . ")", $c['food_orders']);
    if ($c['food_subs']) dbq("DELETE FROM food_subscriptions WHERE id IN (" . $in('food_subs') . ")", $c['food_subs']);
    if ($c['requests']) dbq("DELETE FROM service_requests WHERE id IN (" . $in('requests') . ")", $c['requests']);
    if ($c['bookings']) dbq("DELETE FROM bookings WHERE id IN (" . $in('bookings') . ")", $c['bookings']);
    if ($c['subs']) dbq("DELETE FROM owner_subscriptions WHERE id IN (" . $in('subs') . ")", $c['subs']);
    if ($c['providers']) dbq("DELETE FROM service_providers WHERE id IN (" . $in('providers') . ")", $c['providers']);
    if ($c['users']) {
        $u = $in('users');
        dbq("DELETE FROM jwt_tokens WHERE user_id IN ($u)", $c['users']);
        dbq("DELETE FROM user_profiles WHERE user_id IN ($u)", $c['users']);
        dbq("DELETE FROM owner_verifications WHERE user_id IN ($u)", $c['users']);
        dbq("DELETE FROM notifications WHERE user_id IN ($u)", $c['users']);
        dbq("DELETE FROM payment_orders WHERE user_id IN ($u)", $c['users']);
        dbq("DELETE FROM payments WHERE user_id IN ($u)", $c['users']);
        dbq("DELETE FROM users WHERE id IN ($u)", $c['users']);
    }
    foreach ($jars as $j) { @unlink($j); }
    echo "cleanup done\n";
} catch (Throwable $e) {
    echo "CLEANUP WARNING: " . $e->getMessage() . "\n";
}

echo "\n" . str_repeat('=', 72) . "\n";
echo "Payment safety test: $passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);

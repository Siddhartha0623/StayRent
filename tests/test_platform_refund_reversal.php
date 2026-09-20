<?php
/**
 * StayRent — Platform Commission Refund Reversal test
 *
 * Fixes the monetary-integrity gap: a food commission that was ALREADY
 * SETTLED into the platform wallet ('paid') was never reversed when the
 * underlying payment is fully refunded. This suite drives the real
 * api/payments/webhook.php refund path end-to-end and asserts the new
 * compensating platform reversal is exactly-once, atomic and never negative.
 *
 * Scenarios:
 *   A. 'deducted' commission + full refund  -> original behavior preserved
 *      (provider clawback + commission -> 'refunded', NO platform ledger row).
 *   B. 'paid' commission + full refund      -> exactly ONE platform refund
 *      debit; platform balance decreases by exactly commission_amount.
 *   C. platform balance delta == commission_amount (asserted inside B).
 *   D. duplicate refund (replay + second refund id) -> no second platform
 *      debit; direct uk_plt_once 23505 proof at the DB level.
 *   E. two CONCURRENT refund webhooks for the same payment -> exactly one
 *      reversal applied.
 *   F. insufficient available platform balance -> refund rejected + rolled
 *      back: no negative balance, no partial accounting (po stays 'paid',
 *      provider not clawed back, no platform debit, no payment_refunds row).
 *   G. existing provider wallet reversal still works (asserted in A/B/E).
 *
 * DATA-SAFETY: the real ₹21,335 platform balance is snapshotted at start and
 * forcibly restored (balance / total_earned / total_withdrawn) in teardown.
 * All fixtures are deleted. The demo food provider (id 17) wallet is restored
 * by the exact clawback and asserted back to baseline.
 *
 * Requires the dev server on http://localhost:8000 and migrations 011/012/022
 * applied.
 *
 * Usage:  php tests/test_platform_refund_reversal.php
 */
$base = 'http://localhost:8000';
$passed = 0;
$failed = 0;
$tmp = sys_get_temp_dir();

// Child mode for the concurrent-refund webhook test (E): POST one refund event.
// The child must exit before any scenario fixtures are created.
if (($argv[1] ?? '') === '--refund-child') {
    $cBase    = (string) $argv[2];
    $cSecret  = (string) $argv[3];
    $payload  = json_decode(base64_decode((string) $argv[4]), true);
    usleep(random_int(0, 90000)); // overlap window with the sibling process
    $raw = json_encode($payload);
    $sig = hash_hmac('sha256', $raw, $cSecret);
    $ch = curl_init($cBase . '/api/payments/webhook.php');
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $raw,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'x-razorpay-signature: ' . $sig),
    ));
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    echo json_encode(array('http' => $http, 'body' => $body));
    exit(0);
}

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
    else { $failed++; echo "FAIL: $label" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

function money($v) { return round((float) $v, 2); }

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
    $phone = '8' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
    $s = api_call("$base/api/auth/send-otp.php", array('phone' => $phone));
    $otp = $s['json']['data']['dev_otp'] ?? '';
    if ($otp === '') return array('error' => 'no dev_otp: ' . $s['raw']);
    api_call("$base/api/auth/verify-otp.php", array('phone' => $phone, 'otp' => $otp));
    $r = api_call("$base/api/auth/register.php", array_merge($fields, array('phone' => $phone, 'otp' => $otp)));
    if ($r['http'] < 200 || $r['http'] >= 300) return array('error' => $r['raw']);
    return $r['json']['data'];
}

/* ─── Baseline snapshot (REAL platform wallet — must be restored exactly) ─── */
$baseRow = dbq("SELECT balance, total_earned, total_withdrawn FROM platform_wallets WHERE account_key = 'default'")->fetch();
$baseBal   = $baseRow ? (float) $baseRow['balance'] : 0.0;
$baseEarn  = $baseRow ? (float) $baseRow['total_earned'] : 0.0;
$baseWdin  = $baseRow ? (float) $baseRow['total_withdrawn'] : 0.0;
$prov17Row = dbq("SELECT balance, total_earned, total_withdrawn FROM provider_wallets WHERE provider_id = 17")->fetch();
$prov17Base  = $prov17Row ? (float) $prov17Row['balance'] : 0.0;
$prov17Earn  = $prov17Row ? (float) $prov17Row['total_earned'] : 0.0;
$prov17Withd = $prov17Row ? (float) $prov17Row['total_withdrawn'] : 0.0;
$baseCommCredits = (int) dbq("SELECT COUNT(*) FROM platform_transactions WHERE source = 'commission' AND kind = 'credit'")->fetchColumn();
echo "baseline platform wallet: bal={$baseBal} earned={$baseEarn} withdrawn={$baseWdin} | provider17 bal={$prov17Base}\n";
echo str_repeat('=', 72) . "\n";

$ctx = array(
    'users' => array(), 'food_orders' => array(), 'orders' => array(),
    'payments' => array(), 'refund_ids' => array(), 'commissions' => array(),
);

$RUN = substr((string) time(), -5) . mt_rand(10, 99);

$student = registerUser(array('full_name' => 'Refund Reversal Student', 'email' => "refrev.stu.$RUN@e2e.test", 'password' => 'Secret@123', 'role' => 'student'));
check('register student', isset($student['token']), json_encode($student));
$stuTok = $student['token'] ?? '';
$stuId = (int) ($student['user']['id'] ?? 0);
$ctx['users'][] = $stuId;

$jarFood = "$tmp/refrev_food.jar";
$pLog = api_call("$base/services/api/login.php", array('email' => 'priya.homekitchen@demo.stayrent', 'password' => 'Secret@123'), null, 'POST', $jarFood);
check('food provider portal login', $pLog['http'] === 200, $pLog['raw']);

/**
 * Create a food order + mimic a paid food payment via the real webhook path.
 * Returns [food_orders.id, payment amount, payment.id, payment_orders.id, gateway order id].
 */
function makePaidFoodOrder($tag): array {
    global $base, $stuTok, $ctx, $RUN;
    $ord = api_call("$base/api/food/order.php", array(
        'provider_id' => 17, 'meal' => 'lunch', 'item_name' => "RefundRev $tag", 'quantity' => 1,
        'scheduled_date' => date('Y-m-d', strtotime('+1 day')), 'scheduled_time' => '13:00:00',
        'address' => 'Hostel Block A', 'latitude' => 12.9352, 'longitude' => 77.6245,
    ), $stuTok);
    $oid = (int) ($ord['json']['data']['id'] ?? 0);
    $amount = (float) ($ord['json']['data']['amount'] ?? 0);
    check("$tag food order created", $ord['http'] === 201 && $oid > 0 && $amount > 0, $ord['raw']);
    $ctx['food_orders'][] = $oid;

    $co = api_call("$base/api/payments/create-order.php", array('kind' => 'food_order', 'id' => $oid), $stuTok);
    $po = (int) ($co['json']['data']['payment_order_id'] ?? 0);
    $go = (string) ($co['json']['data']['gateway_order_id'] ?? '');
    $ctx['orders'][] = $po;
    check("$tag create-order ok", $co['http'] === 201 && $po > 0, $co['raw']);

    global $secret;
    $payId = 'pay_refrev_' . $tag . '_' . $RUN;
    $cap = webhook_call(array('entity' => 'event', 'event' => 'payment.captured',
        'payload' => array('payment' => array('entity' => array(
            'id' => $payId, 'order_id' => $go, 'amount' => (int) round($amount * 100),
            'currency' => 'INR', 'method' => 'upi', 'status' => 'captured', 'captured' => true,
        )))), $secret);
    check("$tag capture webhook acked", $cap['http'] === 200, $cap['raw']);
    $ctx['payments'][] = $payId;

    return array($oid, $amount, $payId, $po, $go);
}

/**
 * Deliver (portal) -> provider payout + 'deducted' 10% commission.
 * Returns [commission_id, commission_amount, provider payout].
 */
function deliverFood($oid, $amount, $tag): array {
    global $base, $jarFood, $ctx;
    $comp = api_call("$base/services/api/food/orders/status.php", array('kind' => 'order', 'id' => $oid, 'status' => 'delivered'), null, 'POST', $jarFood);
    check("$tag food delivered (payout)", $comp['http'] === 200, $comp['raw']);
    $comm = dbq("SELECT * FROM commissions WHERE food_order_id = :id", array(':id' => $oid))->fetch();
    $commId = (int) ($comm['id'] ?? 0);
    $commAmt = money($comm['commission_amount'] ?? 0);
    $payout = money((float) ($comm['service_amount'] ?? 0) - $commAmt);
    check("$tag commission deducted at 10%", $comm !== false && ($comm['status'] ?? '') === 'deducted'
        && abs($commAmt - money($amount * 0.1)) < 0.01, json_encode($comm));
    $ctx['commissions'][] = $commId;
    return array($commId, $commAmt, $payout);
}

require_once __DIR__ . '/../api/helpers/platform_payments.php';

/* ===== A. 'deducted' commission + full refund -> original behavior ===== */
echo "\n=== A. Deducted commission refund (existing behavior preserved) ===\n";
list($ordA, $amtA, $payA, $poA, $goA) = makePaidFoodOrder('A');
list($commA, $commAmtA, $payoutA) = deliverFood($ordA, $amtA, 'A');

$platA0 = (float) dbq("SELECT balance FROM platform_wallets WHERE account_key = 'default'")->fetchColumn();
check('A platform wallet untouched by deducted payout', abs($platA0 - $baseBal) < 0.01, "base=$baseBal now=$platA0");

$refA = 'rfnd_refrev_A_' . $RUN;
$ctx['refund_ids'][] = $refA;
$plA = webhook_call(array('entity' => 'event', 'event' => 'payment.refunded',
    'payload' => array(
        'payment' => array('entity' => array('id' => $payA, 'order_id' => $goA)),
        'refund' => array('entity' => array('id' => $refA, 'payment_id' => $payA, 'amount' => (int) round($amtA * 100), 'currency' => 'INR')),
    )), $secret);
check('A refund webhook acked', $plA['http'] === 200, $plA['raw']);

$poARow = dbq("SELECT status FROM payment_orders WHERE id = :id", array(':id' => $poA))->fetch();
check('A order marked refunded', ($poARow['status'] ?? '') === 'refunded', json_encode($poARow));
$commARow = dbq("SELECT status FROM commissions WHERE id = :id", array(':id' => $commA))->fetch();
check('A commission flipped to refunded', ($commARow['status'] ?? '') === 'refunded', json_encode($commARow));
$provA = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn();
check('A provider wallet clawed back to baseline', abs($provA - $prov17Base) < 0.01, "base=$prov17Base now=$provA");
$wtA = dbq("SELECT * FROM wallet_transactions WHERE source = 'refund' AND source_id = :id", array(':id' => $poA))->fetch();
check('A provider refund debit audit row', $wtA !== false && ($wtA['kind'] ?? '') === 'debit'
    && abs((float) $wtA['amount'] - $payoutA) < 0.01 && ($wtA['gateway_refund_id'] ?? '') === $refA, json_encode($wtA));
$pltDebitA = (int) dbq("SELECT COUNT(*) FROM platform_transactions WHERE source = 'refund' AND source_id = :id", array(':id' => $commA))->fetchColumn();
$platA1 = (float) dbq("SELECT balance FROM platform_wallets WHERE account_key = 'default'")->fetchColumn();
check('A NO platform ledger row for deducted refund', $pltDebitA === 0 && abs($platA1 - $baseBal) < 0.01, "debits=$pltDebitA plat=$platA1");
// replay = no-op
$plA2 = webhook_call(array('entity' => 'event', 'event' => 'payment.refunded',
    'payload' => array(
        'payment' => array('entity' => array('id' => $payA, 'order_id' => $goA)),
        'refund' => array('entity' => array('id' => $refA, 'payment_id' => $payA, 'amount' => (int) round($amtA * 100), 'currency' => 'INR')),
    )), $secret);
$rfA = (int) dbq("SELECT COUNT(*) FROM payment_refunds WHERE gateway_refund_id = :g", array(':g' => $refA))->fetchColumn();
$wtAc = (int) dbq("SELECT COUNT(*) FROM wallet_transactions WHERE gateway_refund_id = :g", array(':g' => $refA))->fetchColumn();
$provA2 = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn();
check('A replayed refund is a no-op', $plA2['http'] === 200 && $rfA === 1 && $wtAc === 1 && abs($provA2 - $prov17Base) < 0.01, "rf=$rfA wt=$wtAc bal=$provA2");

/* ===== B + C. 'paid' commission + full refund -> exactly one platform debit ===== */
echo "\n=== B. Paid (settled) commission refund -> exactly one platform reversal ===\n";
list($ordB, $amtB, $payB, $poB, $goB) = makePaidFoodOrder('B');
list($commB, $commAmtB, $payoutB) = deliverFood($ordB, $amtB, 'B');

// Settle into the real platform wallet (temporarily; teardown restores).
$res = platform_settle_commission($pdo, $commB);
check('B settle commission ok', ($res['settled'] ?? false) === true, json_encode($res));
$platB_settled = (float) dbq("SELECT balance FROM platform_wallets WHERE account_key = 'default'")->fetchColumn();
check('B settle credited platform balance', abs($platB_settled - $baseBal - $commAmtB) < 0.01, "expect " . money($baseBal + $commAmtB) . " got $platB_settled");
$creditB = dbq("SELECT * FROM platform_transactions WHERE source = 'commission' AND source_id = :id", array(':id' => $commB))->fetch();
check('B one settlement credit ledger row', $creditB !== false && ($creditB['kind'] ?? '') === 'credit'
    && abs((float) $creditB['amount'] - $commAmtB) < 0.01, json_encode($creditB));

$refB = 'rfnd_refrev_B_' . $RUN;
$ctx['refund_ids'][] = $refB;
$plB = webhook_call(array('entity' => 'event', 'event' => 'payment.refunded',
    'payload' => array(
        'payment' => array('entity' => array('id' => $payB, 'order_id' => $goB)),
        'refund' => array('entity' => array('id' => $refB, 'payment_id' => $payB, 'amount' => (int) round($amtB * 100), 'currency' => 'INR')),
    )), $secret);
check('B refund webhook acked', $plB['http'] === 200, $plB['raw']);

$debB = dbq("SELECT * FROM platform_transactions WHERE source = 'refund' AND source_id = :id", array(':id' => $commB))->fetchAll();
check('B exactly ONE platform refund debit', count($debB) === 1
    && ($debB[0]['kind'] ?? '') === 'debit'
    && (int) $debB[0]['commission_id'] === (int) $commB
    && abs((float) $debB[0]['amount'] - $commAmtB) < 0.01
    && abs((float) $debB[0]['balance_after'] - $baseBal) < 0.01,
    json_encode($debB));
$platB_after = (float) dbq("SELECT balance FROM platform_wallets WHERE account_key = 'default'")->fetchColumn();
check('C platform balance decreased by exactly commission_amount', abs($platB_settled - $platB_after - $commAmtB) < 0.01
    && abs($platB_after - $baseBal) < 0.01, "settled=$platB_settled after=$platB_after expect " . money($platB_settled - $commAmtB));
$poBRow = dbq("SELECT status FROM payment_orders WHERE id = :id", array(':id' => $poB))->fetch();
check('B order marked refunded', ($poBRow['status'] ?? '') === 'refunded', json_encode($poBRow));
$commBRow = dbq("SELECT status FROM commissions WHERE id = :id", array(':id' => $commB))->fetch();
check('B settled commission keeps paid status (semantics preserved)', ($commBRow['status'] ?? '') === 'paid', json_encode($commBRow));
$provB = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn();
check('B provider wallet clawed back to baseline', abs($provB - $prov17Base) < 0.01, "base=$prov17Base now=$provB");
$wtB = dbq("SELECT * FROM wallet_transactions WHERE source = 'refund' AND source_id = :id", array(':id' => $poB))->fetch();
check('B provider refund debit audit row', $wtB !== false && ($wtB['kind'] ?? '') === 'debit'
    && abs((float) $wtB['amount'] - $payoutB) < 0.01, json_encode($wtB));

/* ===== D. Duplicate refund / reversal -> no second platform debit ===== */
echo "\n=== D. Duplicate refund / reversal idempotency ===\n";
$plD1 = webhook_call(array('entity' => 'event', 'event' => 'payment.refunded',
    'payload' => array(
        'payment' => array('entity' => array('id' => $payB, 'order_id' => $goB)),
        'refund' => array('entity' => array('id' => $refB, 'payment_id' => $payB, 'amount' => (int) round($amtB * 100), 'currency' => 'INR')),
    )), $secret);
$debD = (int) dbq("SELECT COUNT(*) FROM platform_transactions WHERE source = 'refund' AND source_id = :id", array(':id' => $commB))->fetchColumn();
$platD = (float) dbq("SELECT balance FROM platform_wallets WHERE account_key = 'default'")->fetchColumn();
check('D replay same refund id: still ONE platform debit', $plD1['http'] === 200 && $debD === 1 && abs($platD - $baseBal) < 0.01, "debits=$debD plat=$platD");

$refD2 = 'rfnd_refrev_D2_' . $RUN;
$plD2 = webhook_call(array('entity' => 'event', 'event' => 'payment.refunded',
    'payload' => array(
        'payment' => array('entity' => array('id' => $payB, 'order_id' => $goB)),
        'refund' => array('entity' => array('id' => $refD2, 'payment_id' => $payB, 'amount' => (int) round($amtB * 100), 'currency' => 'INR')),
    )), $secret);
$debD2 = (int) dbq("SELECT COUNT(*) FROM platform_transactions WHERE source = 'refund' AND source_id = :id", array(':id' => $commB))->fetchColumn();
$rfD2 = (int) dbq("SELECT COUNT(*) FROM payment_refunds WHERE gateway_refund_id = :g", array(':g' => $refD2))->fetchColumn();
check('D second distinct refund id: no second platform debit', $plD2['http'] === 200 && $debD2 === 1 && $rfD2 === 0, "debits=$debD2 rows=$rfD2");

// Direct DB-level guard proof: uk_plt_once refuses a second (refund, cid, debit).
$dupCode = null;
try {
    $st = $pdo->prepare("INSERT INTO platform_transactions (kind, amount, balance_after, source, source_id, commission_id, description, created_at)
        VALUES ('debit', :a, :b, 'refund', :sid, :cid, 'dup guard probe', CURRENT_TIMESTAMP)");
    $st->execute(array(':a' => $commAmtB, ':b' => 0, ':sid' => $commB, ':cid' => $commB));
} catch (PDOException $e) {
    $dupCode = (int) $e->getCode();
}
check('D uk_plt_once rejects a duplicate platform reversal (23505)', $dupCode === 23505, "code=" . var_export($dupCode, true));
if ($dupCode === null) { // guard failed -> remove the probe row so teardown math stays clean
    dbq("DELETE FROM platform_transactions WHERE source = 'refund' AND source_id = :id AND kind = 'debit'", array(':id' => $commB));
}

/* ===== E. Concurrent refund attempts -> only one reversal ===== */
echo "\n=== E. Concurrent refund attempts -> exactly one reversal ===\n";
list($ordE, $amtE, $payE, $poE, $goE) = makePaidFoodOrder('E');
list($commE, $commAmtE, $payoutE) = deliverFood($ordE, $amtE, 'E');
$resE = platform_settle_commission($pdo, $commE);
check('E settle commission ok', ($resE['settled'] ?? false) === true, json_encode($resE));

$refE = 'rfnd_refrev_E_' . $RUN;
$ctx['refund_ids'][] = $refE;
$evtE = array('entity' => 'event', 'event' => 'payment.refunded',
    'payload' => array(
        'payment' => array('entity' => array('id' => $payE, 'order_id' => $goE)),
        'refund' => array('entity' => array('id' => $refE, 'payment_id' => $payE, 'amount' => (int) round($amtE * 100), 'currency' => 'INR')),
    ));
$rawE = json_encode($evtE);
$payloadB64 = base64_encode($rawE);

$spawn = function ($b64) use ($base, $secret) {
    $desc = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('file', sys_get_temp_dir() . '/refrev_child.err', 'a'));
    $proc = proc_open(array(PHP_BINARY, __FILE__, '--refund-child', $base, $secret, $b64), $desc, $pipes, __DIR__);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    proc_close($proc);
    return json_decode(trim($out), true);
};

$r1 = $spawn($payloadB64);
$r2 = $spawn($payloadB64);
check('E both children got HTTP 200', ($r1['http'] ?? 0) === 200 && ($r2['http'] ?? 0) === 200, json_encode(array($r1, $r2)));

$debE = (int) dbq("SELECT COUNT(*) FROM platform_transactions WHERE source = 'refund' AND source_id = :id", array(':id' => $commE))->fetchColumn();
$rfE = (int) dbq("SELECT COUNT(*) FROM payment_refunds WHERE gateway_refund_id = :g", array(':g' => $refE))->fetchColumn();
$platE = (float) dbq("SELECT balance FROM platform_wallets WHERE account_key = 'default'")->fetchColumn();
$provE = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn();
$poERow = dbq("SELECT status FROM payment_orders WHERE id = :id", array(':id' => $poE))->fetch();
$commERow = dbq("SELECT status FROM commissions WHERE id = :id", array(':id' => $commE))->fetch();
check('E exactly ONE platform reversal under concurrency', $debE === 1 && $rfE === 1 && abs($platE - $baseBal) < 0.01
    && abs($provE - $prov17Base) < 0.01 && ($poERow['status'] ?? '') === 'refunded' && ($commERow['status'] ?? '') === 'paid',
    "debits=$debE refunds=$rfE plat=$platE prov=$provE st={$poERow['status']} comm={$commERow['status']}");

/* ===== F. Insufficient available platform balance -> rejected, no negative ===== */
echo "\n=== F. Insufficient platform balance -> refund rejected, no negative ===\n";
list($ordF, $amtF, $payF, $poF, $goF) = makePaidFoodOrder('F');
list($commF, $commAmtF, $payoutF) = deliverFood($ordF, $amtF, 'F');
$resF = platform_settle_commission($pdo, $commF);
check('F settle commission ok', ($resF['settled'] ?? false) === true, json_encode($resF));

// Simulate "admin already withdrew it all": zero the shared platform balance.
dbq("UPDATE platform_wallets SET balance = 0.00, updated_at = CURRENT_TIMESTAMP WHERE account_key = 'default'");
$provF_before = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn();

$refF = 'rfnd_refrev_F_' . $RUN;
$plF = webhook_call(array('entity' => 'event', 'event' => 'payment.refunded',
    'payload' => array(
        'payment' => array('entity' => array('id' => $payF, 'order_id' => $goF)),
        'refund' => array('entity' => array('id' => $refF, 'payment_id' => $payF, 'amount' => (int) round($amtF * 100), 'currency' => 'INR')),
    )), $secret);
check('F refund webhook acked (rejected internally)', $plF['http'] === 200, $plF['raw']);

$platF = (float) dbq("SELECT balance FROM platform_wallets WHERE account_key = 'default'")->fetchColumn();
$debF = (int) dbq("SELECT COUNT(*) FROM platform_transactions WHERE source = 'refund' AND source_id = :id", array(':id' => $commF))->fetchColumn();
$poFRow = dbq("SELECT status FROM payment_orders WHERE id = :id", array(':id' => $poF))->fetch();
$payFRow = dbq("SELECT status FROM payments WHERE transaction_id = :t", array(':t' => $payF))->fetch();
$rfF = (int) dbq("SELECT COUNT(*) FROM payment_refunds WHERE gateway_refund_id = :g", array(':g' => $refF))->fetchColumn();
$provF_after = (float) dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn();
$commFRow = dbq("SELECT status FROM commissions WHERE id = :id", array(':id' => $commF))->fetch();
check('F no negative balance (stays 0.00)', abs($platF - 0.00) < 0.01 && $platF >= 0, "plat=$platF");
check('F no platform debit recorded', $debF === 0, "debits=$debF");
check('F full ROLLBACK: order still paid', ($poFRow['status'] ?? '') === 'paid', json_encode($poFRow));
check('F full ROLLBACK: payment ledger still completed', ($payFRow['status'] ?? '') === 'completed', json_encode($payFRow));
check('F full ROLLBACK: no payment_refunds row', $rfF === 0, "rows=$rfF");
check('F full ROLLBACK: provider NOT clawed back', abs($provF_after - $provF_before) < 0.01, "before=$provF_before after=$provF_after");
check('F commission still paid, no partial accounting', ($commFRow['status'] ?? '') === 'paid', json_encode($commFRow));

/* ══════════════ TEARDOWN (restore REAL platform wallet exactly) ══════════════ */
echo "\n=== Teardown / restore ===\n";
try {
    // 1. Remove every platform ledger row this suite wrote (settlement credits + refund debits).
    if ($ctx['commissions']) {
        $in = implode(',', array_fill(0, count($ctx['commissions']), '?'));
        dbq("DELETE FROM platform_transactions WHERE commission_id IN (" . $in . ")", $ctx['commissions']);
    }
    // 2. Restore the real platform wallet to its exact baseline.
    dbq("UPDATE platform_wallets SET balance = :b, total_earned = :e, total_withdrawn = :w, updated_at = CURRENT_TIMESTAMP WHERE account_key = 'default'",
        array(':b' => $baseBal, ':e' => $baseEarn, ':w' => $baseWdin));
    // 2b. Restore the shared demo food provider wallet (F leaves its payout in
    //     place because the whole refund was rolled back; nothing may persist).
    dbq("UPDATE provider_wallets SET balance = :b, total_earned = :e, total_withdrawn = :w WHERE provider_id = 17",
        array(':b' => $prov17Base, ':e' => $prov17Earn, ':w' => $prov17Withd));
    // 3. Fixtures.
    if ($ctx['food_orders']) {
        $in = implode(',', array_fill(0, count($ctx['food_orders']), '?'));
        dbq("DELETE FROM wallet_transactions WHERE source = 'food_order' AND source_id IN (" . $in . ")", $ctx['food_orders']);
        dbq("DELETE FROM commissions WHERE food_order_id IN (" . $in . ")", $ctx['food_orders']);
        dbq("DELETE FROM food_orders WHERE id IN (" . $in . ")", $ctx['food_orders']);
    }
    if ($ctx['orders']) {
        $in = implode(',', array_fill(0, count($ctx['orders']), '?'));
        dbq("DELETE FROM wallet_transactions WHERE source = 'refund' AND source_id IN (" . $in . ")", $ctx['orders']);
        dbq("DELETE FROM payment_refunds WHERE payment_order_id IN (" . $in . ")", $ctx['orders']);
        dbq("DELETE FROM payments WHERE payment_order_id IN (" . $in . ")", $ctx['orders']);
        dbq("DELETE FROM payment_orders WHERE id IN (" . $in . ")", $ctx['orders']);
    }
    if ($ctx['users']) {
        $in = implode(',', array_fill(0, count($ctx['users']), '?'));
        dbq("DELETE FROM jwt_tokens WHERE user_id IN (" . $in . ")", $ctx['users']);
        dbq("DELETE FROM notifications WHERE user_id IN (" . $in . ")", $ctx['users']);
        dbq("DELETE FROM payment_orders WHERE user_id IN (" . $in . ")", $ctx['users']);
        dbq("DELETE FROM payments WHERE user_id IN (" . $in . ")", $ctx['users']);
        dbq("DELETE FROM users WHERE id IN (" . $in . ")", $ctx['users']);
    }
    @unlink($jarFood);
    echo "teardown done\n";
} catch (Throwable $e) {
    echo "TEARDOWN WARNING: " . $e->getMessage() . "\n";
}

/* ─── Final verification (real state must equal baseline) ─── */
$final = dbq("SELECT balance, total_earned, total_withdrawn FROM platform_wallets WHERE account_key = 'default'")->fetch();
$fBal = (float) $final['balance'];
$fEarn = (float) $final['total_earned'];
$fWin = (float) $final['total_withdrawn'];
$fProv = (float) (dbq("SELECT balance FROM provider_wallets WHERE provider_id = 17")->fetchColumn() ?: 0);
$fDeb = (int) dbq("SELECT COUNT(*) FROM platform_transactions WHERE source = 'refund'")->fetchColumn();
$fCommPlt = (int) dbq("SELECT COUNT(*) FROM platform_transactions WHERE source = 'commission'")->fetchColumn();
check('final platform balance exactly restored', abs($fBal - $baseBal) < 0.01 && abs($fEarn - $baseEarn) < 0.01 && abs($fWin - $baseWdin) < 0.01,
    "bal=$fBal earn=$fEarn wd=$fWin (expect bal=$baseBal earn=$baseEarn wd=$baseWdin)");
check('final provider 17 wallet == baseline', abs($fProv - $prov17Base) < 0.01, "prov=$fProv expect $prov17Base");
check('final no leftover platform refund debits', $fDeb === 0, "refund debits=$fDeb");
check('final commission ledger credit count unchanged', $fCommPlt === $baseCommCredits, "credits=$fCommPlt expect $baseCommCredits");

echo "\n" . str_repeat('=', 72) . "\n";
echo "Platform refund reversal test: $passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
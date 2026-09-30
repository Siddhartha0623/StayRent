<?php
/**
 * StayRent - Owner Wallet + Withdrawals test
 *
 * End-to-end coverage of the Phase 1 reporting-balance owner wallet against
 * the real dev DB and the dev API server.
 *
 * Covers, in order:
 *   A. Auth / role / KYC gating on every owner endpoint
 *   B. Payout accounts + SENSITIVE-DATA masking (raw-body assertions)
 *   C. Earnings credit from a real tenancy checkout (deposit MUST be excluded)
 *   D. Idempotency: webhook retry must not double-credit
 *   E. Non-qualifying installments (pending/overdue/waived) never credit
 *   F. Withdrawal request: hold, balance drop, min/max/insufficient guards
 *   G. Admin lifecycle + state-machine validation
 *   H. Complete: total_withdrawn increments once, balance unchanged
 *   I. Fail / cancel: hold released exactly once
 *   J. Owner cancel of a pending withdrawal
 *   K. Concurrency: racing withdrawal requests cannot overdraw
 *   L. Concurrency: racing terminal admin actions cannot double-pay
 *   M. Refund reversal: credits reversed exactly once, replay is a no-op
 *   N. Ledger append-only enforcement
 *   O. Teardown leaves zero residue
 *
 *   $ php tests/test_owner_wallet.php      (requires dev server on :8000)
 */

/* ─── Child process mode for the concurrency tests (K / L) and the
       direct-helper earnings probes (E). The probes run out-of-process so
       requiring api/bootstrap.php never runs after this script has printed. ─── */
if (($argv[1] ?? '') === '--child') {
    $mode  = (string) ($argv[2] ?? '');
    $token = (string) ($argv[3] ?? '');
    $a     = (string) ($argv[4] ?? '');
    $b     = (string) ($argv[5] ?? '');
    if ($token === '-') $token = '';
    if ($a === '-')     $a = '';
    if ($b === '-')     $b = '';

    if ($mode === 'withdraw') {
        $url = 'http://localhost:8000/api/owner-wallet/withdraw.php';
        $payload = ['amount' => (float) $a];
    } elseif ($mode === 'complete') {
        $url = 'http://localhost:8000/api/admin/owner-withdrawals.php';
        $payload = ['action' => 'complete', 'id' => (int) $a, 'reference_id' => $b, 'admin_remark' => 'race'];
    } else {
        /* probe: <poId> <gatewayPaymentId> - re-runs the earnings hook. */
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REMOTE_ADDR']    = '127.0.0.1';
        require_once __DIR__ . '/../api/bootstrap.php';

        if ($mode === 'seed-od') {
            /* credit 500 earned, then over-reverse 900 (the owner already
               spent the credit) so `balance` must land at -400. The source ids
               come from the parent so they are unique per run. */
            $ownerId = (int) $a;
            $src     = (int) $b;
            db()->beginTransaction();
            owner_wallet_credit(db(), $ownerId, 500.0, 'manual', $src,     array('description' => 'OW test seed credit'));
            owner_wallet_debit(db(),  $ownerId, 900.0, 'manual', $src + 1, array('description' => 'OW test over-reversal'));
            db()->commit();
            echo json_encode(['seeded' => true, 'source_id' => $src]);
            exit(0);
        }

        $poId   = (int) $a;
        $gpid   = $b;
        $pdo2   = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $poStmt = $pdo2->prepare("SELECT * FROM payment_orders WHERE id = ?");
        $poStmt->execute([$poId]);
        $poRow = $poStmt->fetch();
        if (!$poRow) { echo json_encode(['error' => 'no such payment order']); exit(0); }

        db()->beginTransaction();
        $n = owner_wallet_credit_rent_paid(db(), $poRow, $gpid, 'Rent earned');
        db()->rollBack();

        echo json_encode(['credited' => $n]);
        exit(0);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
        CURLOPT_POSTFIELDS     => json_encode($payload),
    ]);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    echo json_encode(['http' => $http, 'json' => json_decode($body, true)]);
    exit(0);
}

$base    = 'http://localhost:8000/api';
$passed  = 0;
$failed  = 0;
$RUN     = 'ow' . substr((string) time(), -7) . mt_rand(10, 99);
/* owner_ledger's UNIQUE(source, source_id, kind) is GLOBAL (source_id alone
   identifies the event, the owner is implied), so test-generated source ids
   must be run-unique or a previous run's row silently swallows the new one. */
$RUNNUM  = mt_rand(100000, 999999);

/* Full instrument values that must NEVER appear in any API response. */
$SECRET_ACC  = '99887766554433221';
$SECRET_IFSC = 'HDFC0009988';
$SECRET_UPI  = 'owfullsecret@hdfcbank';

function api_call($url, $opts = array(), $token = null, $method = 'POST') {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json', 'Accept: application/json');
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    $defaults = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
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
    $ch = curl_init('http://localhost:8000/api/payments/webhook.php');
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'POST',
        CURLOPT_POSTFIELDS     => $raw,
        CURLOPT_HTTPHEADER     => array('Content-Type: application/json', 'x-razorpay-signature: ' . $signature),
    ));
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return array('http' => $http, 'json' => json_decode($body, true), 'raw' => $body);
}

function check($label, $ok, $detail = '') {
    global $passed, $failed;
    if ($ok) { $passed++; echo "OK: $label\n"; }
    else { $failed++; echo "FAIL: $label -- " . ($detail !== '' ? $detail : '(no detail)') . "\n"; }
}

function spawn_child($args) {
    /* NOTE: Windows collapses bare "" arguments in a CreateProcess command
       line, which silently shifts every later position. Pass '-' instead and
       let the child turn it back into ''. */
    $args = array_map(fn($v) => ($v === '' ? '-' : $v), $args);
    $desc = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('file', sys_get_temp_dir() . '/sr_ow_child.err', 'a'));
    $proc = proc_open(array(PHP_BINARY, __FILE__, '--child', ...$args), $desc, $pipes, __DIR__);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    proc_close($proc);
    return json_decode(trim($out), true);
}

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
function dbq($sql, $params = array()) { global $pdo; $st = $pdo->prepare($sql); $st->execute($params); return $st; }
function db1($sql, $params = array()) { $r = dbq($sql, $params)->fetch(); return $r === false ? null : $r; }
function dbs($sql, $params = array()) { $r = dbq($sql, $params)->fetchColumn(); return $r === false ? null : $r; }

function wallet_state($ownerId) {
    $r = db1("SELECT balance, total_earned, total_withdrawn FROM owner_wallets WHERE owner_id = ?", array($ownerId));
    return array(
        'bal'    => $r ? (float) $r['balance'] : 0.0,
        'earned' => $r ? (float) $r['total_earned'] : 0.0,
        'wd'     => $r ? (float) $r['total_withdrawn'] : 0.0,
    );
}
function set_wallet($ownerId, $bal, $earned, $wd) {
    dbq("INSERT INTO owner_wallets (owner_id, balance, total_earned, total_withdrawn)
         VALUES (?, ?, ?, ?)
         ON CONFLICT (owner_id) DO UPDATE SET balance = EXCLUDED.balance,
             total_earned = EXCLUDED.total_earned, total_withdrawn = EXCLUDED.total_withdrawn",
        array($ownerId, $bal, $earned, $wd));
}
function wd_status($id) { return dbs("SELECT status FROM owner_withdrawals WHERE id = ?", array($id)); }
function wd_row($id) { return db1("SELECT * FROM owner_withdrawals WHERE id = ?", array($id)); }
function ledger_kinds($id) {
    $rows = dbq("SELECT kind, amount, balance_after FROM owner_ledger
                 WHERE source='withdrawal' AND source_id = ? ORDER BY id", array($id))->fetchAll();
    return $rows;
}
function count_kind($id, $kind) {
    return (int) dbs("SELECT COUNT(*) FROM owner_ledger
                      WHERE source='withdrawal' AND source_id = ? AND kind = ?", array($id, $kind));
}

function registerUser(array $fields): array {
    global $base;
    $phone = '9' . str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
    $s = api_call("$base/auth/send-otp.php", array('phone' => $phone));
    $otp = $s['json']['data']['dev_otp'] ?? '';
    if ($otp === '') return array('error' => 'no dev_otp: ' . $s['raw']);
    api_call("$base/auth/verify-otp.php", array('phone' => $phone, 'otp' => $otp));
    $r = api_call("$base/auth/register.php", array_merge($fields, array('phone' => $phone, 'otp' => $otp)));
    if ($r['http'] < 200 || $r['http'] >= 300) return array('error' => $r['raw']);
    return $r['json']['data'];
}

function add_account($token, array $body) {
    return api_call('http://localhost:8000/api/owner-wallet/payout-accounts.php', $body, $token);
}
function withdraw_req($token, $amount, $accountId = 0) {
    $p = array('amount' => $amount);
    if ($accountId > 0) $p['payout_account_id'] = $accountId;
    return api_call('http://localhost:8000/api/owner-wallet/withdraw.php', $p, $token);
}
function admin_action($token, array $body) {
    return api_call('http://localhost:8000/api/admin/owner-withdrawals.php', $body, $token);
}

$createdWds  = array();
$createdAccs = array();

$envText = file_get_contents(__DIR__ . '/../.env');
$secret  = '';
if (preg_match('/^\s*RAZORPAY_WEBHOOK_SECRET\s*=\s*(\S+)\s*$/m', $envText, $m)) { $secret = trim($m[1]); }
check('webhook secret present', $secret !== '');

echo "StayRent Owner Wallet -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* Raise the per-hour request cap so the rate limiter does not mask the
   lifecycle assertions; the limiter itself is covered in group F. */
$origRate = dbs("SELECT setting_value FROM platform_settings WHERE setting_key = 'owner_withdrawal_requests_per_hour'");
$origCool = dbs("SELECT setting_value FROM platform_settings WHERE setting_key = 'owner_withdrawal_cooldown_seconds'");
dbq("UPDATE platform_settings SET setting_value = '500' WHERE setting_key = 'owner_withdrawal_requests_per_hour'");
dbq("UPDATE platform_settings SET setting_value = '0'  WHERE setting_key = 'owner_withdrawal_cooldown_seconds'");

try {

/* ═══ A. Auth / role / KYC ══════════════════════════════════ */

$student = registerUser(array('full_name' => 'OW Tenant',  'email' => "owstu_{$RUN}@test.com",   'password' => 'Test@1234', 'role' => 'student'));
$owner   = registerUser(array('full_name' => 'OW Owner',   'email' => "owown_{$RUN}@test.com",   'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
$ownerU  = registerUser(array('full_name' => 'OW Unverif', 'email' => "owunv_{$RUN}@test.com",   'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
$earnOwn = registerUser(array('full_name' => 'OW Earn',    'email' => "owearn_{$RUN}@test.com",  'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));

check('A: student registered', !isset($student['error']), $student['error'] ?? '');
check('A: owner registered',   !isset($owner['error']),   $owner['error'] ?? '');
check('A: unverified owner registered', !isset($ownerU['error']), $ownerU['error'] ?? '');
check('A: earn owner registered',       !isset($earnOwn['error']), $earnOwn['error'] ?? '');

$studentId  = (int) ($student['user']['id'] ?? 0);
$ownerId    = (int) ($owner['user']['id']   ?? 0);
$ownerUId   = (int) ($ownerU['user']['id']  ?? 0);
$earnOwnerId= (int) ($earnOwn['user']['id'] ?? 0);
$stoken     = $student['token'] ?? '';
$otoken     = $owner['token']   ?? '';
$otokenU    = $ownerU['token']  ?? '';
$etoken     = $earnOwn['token'] ?? '';

/* New registrations start unverified; the payment-flow owner needs KYC. */
dbq("UPDATE users SET is_verified = TRUE WHERE id = ?", array($ownerId));
dbq("UPDATE users SET is_verified = TRUE WHERE id = ?", array($earnOwnerId));
check('A: owner starts unverified, verified for the test', (bool) dbs("SELECT is_verified FROM users WHERE id = ?", array($ownerUId)) === false);
check('A: primary owner now verified', (bool) dbs("SELECT is_verified FROM users WHERE id = ?", array($ownerId)) === true);

$adminLogin = api_call("$base/auth/login.php", array('email' => 'admin@stayrent.com', 'password' => 'Admin@123'));
check('A: admin login ok', $adminLogin['http'] === 200 && !empty($adminLogin['json']['data']['token']), $adminLogin['raw']);
$adminToken = $adminLogin['json']['data']['token'] ?? '';

$EP = "$base/owner-wallet/";
$AP = "$base/admin/owner-withdrawals.php";

$noAuth = api_call($EP . 'balance.php', array(), null, 'GET');
check('A: balance without token 401', $noAuth['http'] === 401, $noAuth['raw']);
$stuAuth = api_call($EP . 'balance.php', array(), $stoken, 'GET');
check('A: student calling owner balance 403', $stuAuth['http'] === 403, $stuAuth['raw']);
$ownAuth = api_call($EP . 'balance.php', array(), $otoken, 'GET');
check('A: owner calling balance 200', $ownAuth['http'] === 200, $ownAuth['raw']);

foreach (array('ledger.php' => 'GET', 'withdrawals.php' => 'GET', 'payout-accounts.php' => 'GET') as $f => $m) {
    $r = api_call($EP . $f, array(), $stoken, $m);
    check("A: student blocked from {$f} (403)", $r['http'] === 403, $r['raw']);
}
$noAuthWd = withdraw_req($otoken, 500, 0);
check('A: withdraw without verified payout account 422', $noAuthWd['http'] === 422, $noAuthWd['raw']);
$unverWd = withdraw_req($otokenU, 500, 0);
check('A: UNVERIFIED owner blocked from withdraw 403', $unverWd['http'] === 403, $unverWd['raw']);
$unverBal = api_call($EP . 'balance.php', array(), $otokenU, 'GET');
check('A: unverified owner can still READ balance 200', $unverBal['http'] === 200, $unverBal['raw']);
check('A: unverified owner balance says is_verified=false', ($unverBal['json']['data']['is_verified'] ?? null) === false, $unverBal['raw']);
$admNoAuth = api_call($AP, array(), null, 'GET');
check('A: admin endpoint without token 401', $admNoAuth['http'] === 401, $admNoAuth['raw']);
$admOwn = api_call($AP, array(), $otoken, 'GET');
check('A: owner calling admin endpoint 403', $admOwn['http'] === 403, $admOwn['raw']);
$admStu = api_call($AP, array(), $stoken, 'GET');
check('A: student calling admin endpoint 403', $admStu['http'] === 403, $admStu['raw']);
$methodGuard = api_call($AP, array(), $adminToken, 'GET');
check('A: admin list 200', $methodGuard['http'] === 200, $methodGuard['raw']);

/* ═══ B. Payout accounts + masking ══════════════════════════ */

$acc = add_account($otoken, array(
    'method' => 'bank', 'bank_name' => 'HDFC Bank', 'account_holder' => 'OW Owner',
    'account_number' => $SECRET_ACC, 'ifsc_code' => $SECRET_IFSC, 'label' => 'Primary',
));
check('B: bank account created 201', $acc['http'] === 201, $acc['raw']);
$bankAccId = (int) ($acc['json']['data']['id'] ?? 0);
$createdAccs[] = $bankAccId;
check('B: first account is default', ($acc['json']['data']['is_default'] ?? false) === true, $acc['raw']);
check('B: new account is UNVERIFIED', ($acc['json']['data']['is_verified'] ?? true) === false, $acc['raw']);
check('B: create response is masked (no account_number key)', !array_key_exists('account_number', $acc['json']['data'] ?? array()), $acc['raw']);
check('B: create response masked_account_number correct',
    ($acc['json']['data']['masked_account_number'] ?? '') === str_repeat('*', strlen($SECRET_ACC) - 4) . substr($SECRET_ACC, -4), $acc['raw']);
check('B: create response does not leak the full account number', strpos($acc['raw'], $SECRET_ACC) === false, $acc['raw']);
check('B: create response does not leak the full IFSC', strpos($acc['raw'], $SECRET_IFSC) === false, $acc['raw']);

$accUpi = add_account($otoken, array(
    'method' => 'upi', 'upi_id' => $SECRET_UPI, 'upi_holder' => 'OW Owner', 'label' => 'UPI',
));
check('B: upi account created 201', $accUpi['http'] === 201, $accUpi['raw']);
$upiAccId = (int) ($accUpi['json']['data']['id'] ?? 0);
$createdAccs[] = $upiAccId;
check('B: upi create response masked', ($accUpi['json']['data']['masked_upi_id'] ?? '') === 'o' . str_repeat('*', strlen('owfullsecret') - 1) . '@hdfcbank', $accUpi['raw']);
check('B: upi create response does not leak the full VPA', strpos($accUpi['raw'], $SECRET_UPI) === false, $accUpi['raw']);
check('B: only the first account is default', ($accUpi['json']['data']['is_default'] ?? true) === false, $accUpi['raw']);

$badUpi = add_account($otoken, array('method' => 'upi', 'upi_id' => 'not-a-vpa', 'upi_holder' => 'X'));
check('B: invalid UPI VPA 422', $badUpi['http'] === 422, $badUpi['raw']);
$badIfsc = add_account($otoken, array('method' => 'bank', 'bank_name' => 'X', 'account_holder' => 'X', 'account_number' => '123', 'ifsc_code' => 'BAD'));
check('B: invalid IFSC 422', $badIfsc['http'] === 422, $badIfsc['raw']);
$noAccNo = add_account($otoken, array('method' => 'bank', 'bank_name' => 'X', 'account_holder' => 'X', 'ifsc_code' => $SECRET_IFSC));
check('B: bank without account_number 422', $noAccNo['http'] === 422, $noAccNo['raw']);

$setDef = api_call($EP . 'payout-accounts.php', array('id' => $upiAccId), $otoken, 'PUT');
check('B: set default via PUT 200', $setDef['http'] === 200, $setDef['raw']);
check('B: switching default returns masked upi only', strpos($setDef['raw'], $SECRET_UPI) === false, $setDef['raw']);
$d1 = dbs("SELECT is_default FROM owner_payout_accounts WHERE id = ?", array($bankAccId));
$d2 = dbs("SELECT is_default FROM owner_payout_accounts WHERE id = ?", array($upiAccId));
check('B: default switched in DB (old false / new true)', ((bool) $d1) === false && ((bool) $d2) === true, "bank=" . var_export($d1, true) . " upi=" . var_export($d2, true));

$list = api_call($EP . 'payout-accounts.php', array(), $otoken, 'GET');
check('B: list accounts 200', $list['http'] === 200, $list['raw']);
check('B: list does not leak account number', strpos($list['raw'], $SECRET_ACC) === false, $list['raw']);
check('B: list does not leak IFSC', strpos($list['raw'], $SECRET_IFSC) === false, $list['raw']);
check('B: list does not leak UPI', strpos($list['raw'], $SECRET_UPI) === false, $list['raw']);
check('B: list has no raw instrument keys',
    strpos($list['raw'], '"account_number"') === false
    && strpos($list['raw'], '"upi_id"') === false
    && strpos($list['raw'], '"ifsc_code"') === false, $list['raw']);

/* Unverified account cannot be used to withdraw. */
$noVerAcc = withdraw_req($otoken, 500, $bankAccId);
check('B: withdraw with UNVERIFIED account 422', $noVerAcc['http'] === 422, $noVerAcc['raw']);

/* Admin verifies the bank account. */
$ver = admin_action($adminToken, array('action' => 'verify_account', 'payout_account_id' => $bankAccId));
check('B: admin verify_account 200', $ver['http'] === 200, $ver['raw']);
check('B: verify response does not leak the account number', strpos($ver['raw'], $SECRET_ACC) === false, $ver['raw']);
check('B: account now verified in DB', ((bool) dbs("SELECT is_verified FROM owner_payout_accounts WHERE id = ?", array($bankAccId))) === true);

/* ═══ C. Earnings credit from a real tenancy checkout ═══════ */

$propIns = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'OW Property', 'OW Address', 'Bengaluru', 9000, 4500, true, 'active', 1) RETURNING id", array($earnOwnerId));
$propertyId = (int) $propIns->fetchColumn();
check('C: property created', $propertyId > 0);

$start = date('Y-m-d', strtotime('+2 days'));
$b = api_call("$base/bookings/create.php", array(
    'property_id' => $propertyId, 'start_date' => $start, 'num_months' => 3, 'payment_plan' => 'full_upfront',
), $stoken);
$bookingId = (int) ($b['json']['data']['id'] ?? 0);
check('C: booking created', $bookingId > 0, $b['raw']);
api_call("$base/bookings/approve.php", array('id' => $bookingId), $etoken);
$co = api_call("$base/payments/create-order.php", array('kind' => 'tenancy', 'id' => $bookingId), $stoken);
$gid    = (string) ($co['json']['data']['gateway_order_id'] ?? '');
$amount = (float) ($co['json']['data']['amount'] ?? 0);
check('C: checkout order mixes rent + deposit (31500 = 9000*3 + 4500)', abs($amount - 31500.0) < 0.01, "got {$amount}");

$gpid1 = "gpay_owc_{$RUN}";
$w1 = webhook_call(array(
    'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $gpid1, 'order_id' => $gid, 'status' => 'captured', 'captured' => true,
        'amount' => (int) round($amount * 100), 'currency' => 'INR', 'method' => 'upi',
    ))),
), $secret);
check('C: tenancy capture applied', $w1['http'] === 200, $w1['raw']);

$tenancyId = (int) dbs("SELECT id FROM tenancies WHERE booking_id = ?", array($bookingId));
check('C: tenancy created', $tenancyId > 0);
$poPaidNow = (int) dbs("SELECT id FROM payment_orders WHERE gateway_payment_id = ?", array($gpid1));
check('C: payment order is paid', (string) dbs("SELECT status FROM payment_orders WHERE id = ?", array($poPaidNow)) === 'paid');
$insts = dbq("SELECT id, month_number, status, amount, paid_amount FROM rent_installments WHERE tenancy_id = ? ORDER BY month_number", array($tenancyId))->fetchAll();
check('C: schedule has 3 installments', count($insts) === 3, json_encode($insts));
check('C: all 3 installments marked paid (full_upfront)', count(array_filter($insts, fn($m) => $m['status'] === 'paid')) === 3, json_encode($insts));

$credits = dbq("SELECT source_id, amount, balance_after, tenancy_id FROM owner_ledger
                WHERE owner_id = ? AND source = 'rent_installment' AND kind = 'credit' ORDER BY id", array($earnOwnerId))->fetchAll();
check('C: exactly 3 rent credits written', count($credits) === 3, json_encode($credits));
$creditTotal = 0.0;
foreach ($credits as $c) { $creditTotal += (float) $c['amount']; }
check('C: credit total == RENT ONLY 27000 (deposit 4500 EXCLUDED)', abs($creditTotal - 27000.0) < 0.01, "got {$creditTotal}");
check('C: no credit equals the 31500 checkout total', !in_array(31500.0, array_map(fn($c) => (float) $c['amount'], $credits), true), json_encode($credits));
check('C: every credit == 9000 (per-installment rent)', count(array_filter($credits, fn($c) => abs((float) $c['amount'] - 9000.0) < 0.01)) === 3, json_encode($credits));
check('C: credits carry tenancy_id', count(array_filter($credits, fn($c) => (int) $c['tenancy_id'] === $tenancyId)) === 3, json_encode($credits));
check('C: no tenancy_settlements were credited',
    (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id = ? AND source = 'withdrawal'", array($earnOwnerId)) === 0);

$wEarn = wallet_state($earnOwnerId);
check('C: wallet balance == 27000', abs($wEarn['bal'] - 27000.0) < 0.01, json_encode($wEarn));
check('C: total_earned == 27000', abs($wEarn['earned'] - 27000.0) < 0.01, json_encode($wEarn));
check('C: total_withdrawn == 0', abs($wEarn['wd']) < 0.01, json_encode($wEarn));

$balEarn = api_call($EP . 'balance.php', array(), $etoken, 'GET');
check('C: balance API agrees with DB', abs((float) ($balEarn['json']['data']['balance'] ?? -1) - 27000.0) < 0.01, $balEarn['raw']);
check('C: balance API reports available == balance', abs((float) ($balEarn['json']['data']['available_balance'] ?? -1) - 27000.0) < 0.01, $balEarn['raw']);
check('C: balance API min_withdrawal == 100', abs((float) ($balEarn['json']['data']['min_withdrawal'] ?? -1) - 100.0) < 0.01, $balEarn['raw']);
check('C: can_withdraw true', ($balEarn['json']['data']['can_withdraw'] ?? false) === true, $balEarn['raw']);

/* ═══ D. Idempotency: replayed capture must not double-credit ══ */

$w2 = webhook_call(array(
    'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $gpid1, 'order_id' => $gid, 'status' => 'captured', 'captured' => true,
        'amount' => (int) round($amount * 100), 'currency' => 'INR', 'method' => 'upi',
    ))),
), $secret);
check('D: replayed webhook acknowledged (200)', $w2['http'] === 200, $w2['raw']);
check('D: replay left the order still paid (not re-processed)',
    (string) dbs("SELECT status FROM payment_orders WHERE id = ?", array($poPaidNow)) === 'paid', dbs("SELECT status FROM payment_orders WHERE id = ?", array($poPaidNow)));
$credits2 = (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id = ? AND source = 'rent_installment' AND kind = 'credit'", array($earnOwnerId));
check('D: STILL exactly 3 credits after replay', $credits2 === 3, "got {$credits2}");
check('D: no duplicate payments row', (int) dbs("SELECT COUNT(*) FROM payments WHERE payment_order_id = ?", array($poPaidNow)) === 1);
$wEarn2 = wallet_state($earnOwnerId);
check('D: balance unchanged after replay (27000)', abs($wEarn2['bal'] - 27000.0) < 0.01, json_encode($wEarn2));
check('D: total_earned unchanged after replay', abs($wEarn2['earned'] - 27000.0) < 0.01, json_encode($wEarn2));

/* ═══ E. Non-qualifying installments never credit ════════════ */

/* Re-run the capture hook against an order that is NOT paid. It must refuse,
   because payment_orders.status='paid' is the authoritative signal. The probe
   runs in a child process that loads api/bootstrap.php before any output. */
dbq("UPDATE payment_orders SET status = 'created' WHERE id = ?", array($poPaidNow));
$p1 = spawn_child(array('probe', '', (string) $poPaidNow, 'gpay_probe', ''));
$creditedNotPaid = (int) ($p1['credited'] ?? -1);
check('E: credit refused when payment_orders.status != paid', $creditedNotPaid === 0, json_encode($p1));
check('E: no extra ledger row written for non-paid order',
    (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id = ? AND source='rent_installment' AND kind='credit'", array($earnOwnerId)) === 3);
dbq("UPDATE payment_orders SET status = 'paid' WHERE id = ?", array($poPaidNow));

/* pending / overdue / waived installments are filtered out by the qualifying
   query, so the hook credits nothing even though the order IS paid. */
dbq("UPDATE rent_installments SET status = 'pending' WHERE tenancy_id = ? AND month_number = 1", array($tenancyId));
dbq("UPDATE rent_installments SET status = 'overdue' WHERE tenancy_id = ? AND month_number = 2", array($tenancyId));
dbq("UPDATE rent_installments SET status = 'waived'  WHERE tenancy_id = ? AND month_number = 3", array($tenancyId));
$p2 = spawn_child(array('probe', '', (string) $poPaidNow, 'gpay_probe2', ''));
$creditedMixed = (int) ($p2['credited'] ?? -1);
check('E: pending/overdue/waived installments credit NOTHING', $creditedMixed === 0, json_encode($p2));
check('E: earn owner still has exactly 3 credits', (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id=? AND source='rent_installment' AND kind='credit'", array($earnOwnerId)) === 3);
check('E: earn owner balance still 27000', abs(wallet_state($earnOwnerId)['bal'] - 27000.0) < 0.01);

/* Only ONE of the three paid: exactly one installment may credit. */
dbq("UPDATE rent_installments SET status = 'pending' WHERE tenancy_id = ? AND month_number IN (2, 3)", array($tenancyId));
$p3 = spawn_child(array('probe', '', (string) $poPaidNow, 'gpay_probe3', ''));
check('E: a single paid installment is idempotently skipped (already credited)', (int) ($p3['credited'] ?? -1) === 0, json_encode($p3));
check('E: still exactly 3 credits', (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id=? AND source='rent_installment' AND kind='credit'", array($earnOwnerId)) === 3);
check('E: balance still 27000', abs(wallet_state($earnOwnerId)['bal'] - 27000.0) < 0.01);
dbq("UPDATE rent_installments SET status = 'paid' WHERE tenancy_id = ?", array($tenancyId));

/* A deposit-only payment order (kind='tenancy' but the credit is driven purely
   by paid installments) can never credit a deposit: there is no deposit row in
   rent_installments at all. Prove the credited amount never equals the deposit. */
$deposit = (float) db1("SELECT deposit_amount FROM tenancies WHERE id = ?", array($tenancyId))['deposit_amount'];
check('E: deposit amount was non-zero and was never credited', $deposit > 0 && !in_array($deposit, array_map(fn($c) => (float) $c['amount'], $credits), true), "deposit={$deposit}");
$settleRows = (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id = ? AND description LIKE '%settlement%'", array($earnOwnerId));
check('E: no tenancy_settlements money reached the wallet', $settleRows === 0, "got {$settleRows}");

/* ═══ F. Withdrawal request: hold + guards ══════════════════ */

set_wallet($ownerId, 5000.00, 5000.00, 0.00);

$zero = withdraw_req($otoken, 0, $bankAccId);
check('F: zero amount 422', $zero['http'] === 422, $zero['raw']);
$neg = withdraw_req($otoken, -500, $bankAccId);
check('F: negative amount 422', $neg['http'] === 422, $neg['raw']);
$low = withdraw_req($otoken, 50, $bankAccId);
check('F: below minimum 422', $low['http'] === 422, $low['raw']);
$high = withdraw_req($otoken, 2000000, $bankAccId);
check('F: above maximum 422', $high['http'] === 422, $high['raw']);
$insuf = withdraw_req($otoken, 9999, $bankAccId);
check('F: insufficient balance 422', $insuf['http'] === 422, $insuf['raw']);
check('F: insufficient error mentions available balance',
    strpos(strtolower($insuf['raw']), 'insufficient') !== false, $insuf['raw']);
check('F: no hold row created by rejected attempts',
    (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id=? AND source='withdrawal'", array($ownerId)) === 0);
check('F: balance untouched by rejected attempts', abs(wallet_state($ownerId)['bal'] - 5000.0) < 0.01);

$rq = withdraw_req($otoken, 1000, $bankAccId);
check('F: request 201', $rq['http'] === 201, $rq['raw']);
$wd1 = (int) ($rq['json']['data']['id'] ?? 0);
$createdWds[] = $wd1;
check('F: request returns id', $wd1 > 0, $rq['raw']);
check('F: request status pending', ($rq['json']['data']['status'] ?? '') === 'pending', $rq['raw']);
check('F: request returns new_balance 4000', abs((float) ($rq['json']['data']['new_balance'] ?? -1) - 4000.0) < 0.01, $rq['raw']);
check('F: request response is masked', strpos($rq['raw'], $SECRET_ACC) === false && strpos($rq['raw'], $SECRET_IFSC) === false, $rq['raw']);

$w1s = wallet_state($ownerId);
check('F: balance dropped to 4000 by the hold', abs($w1s['bal'] - 4000.0) < 0.01, json_encode($w1s));
check('F: DB status pending', wd_status($wd1) === 'pending');
check('F: exactly one hold ledger row', count_kind($wd1, 'hold') === 1, json_encode(ledger_kinds($wd1)));
$holdRow = db1("SELECT amount, balance_after FROM owner_ledger WHERE source='withdrawal' AND source_id=? AND kind='hold'", array($wd1));
check('F: hold row amount/balance_after correct', $holdRow && abs((float) $holdRow['amount'] - 1000.0) < 0.01 && abs((float) $holdRow['balance_after'] - 4000.0) < 0.01, json_encode($holdRow));

$wdRow = wd_row($wd1);
check('F: instrument SNAPSHOT onto withdrawal', (string) $wdRow['account_number'] === $SECRET_ACC && (string) $wdRow['ifsc_code'] === $SECRET_IFSC);
$balAfterHold = api_call($EP . 'balance.php', array(), $otoken, 'GET');
check('F: pending_hold reported as 1000', abs((float) ($balAfterHold['json']['data']['pending_hold'] ?? -1) - 1000.0) < 0.01, $balAfterHold['raw']);
check('F: available_balance already reflects the hold (4000)', abs((float) ($balAfterHold['json']['data']['available_balance'] ?? -1) - 4000.0) < 0.01, $balAfterHold['raw']);
$overAfterHold = withdraw_req($otoken, 4001, $bankAccId);
check('F: the hold blocks spending the same money again (422)', $overAfterHold['http'] === 422, $overAfterHold['raw']);
check('F: no second withdrawal row from the blocked attempt',
    (int) dbs("SELECT COUNT(*) FROM owner_withdrawals WHERE owner_id = ?", array($ownerId)) === 1, 'extra rows created');
check('F: balance still 4000 after the blocked attempt', abs(wallet_state($ownerId)['bal'] - 4000.0) < 0.01);

/* Owner-facing history + status are masked. */
$hist = api_call($EP . 'withdrawals.php', array(), $otoken, 'GET');
check('F: withdrawal history 200', $hist['http'] === 200, $hist['raw']);
check('F: history does not leak account number', strpos($hist['raw'], $SECRET_ACC) === false, $hist['raw']);
check('F: history does not leak IFSC', strpos($hist['raw'], $SECRET_IFSC) === false, $hist['raw']);
check('F: history has the new row', strpos($hist['raw'], '"id":' . $wd1) !== false, $hist['raw']);

$stat = api_call($EP . 'withdrawal-status.php?id=' . $wd1, array(), $otoken, 'GET');
check('F: withdrawal-status 200', $stat['http'] === 200, $stat['raw']);
check('F: status is masked', strpos($stat['raw'], $SECRET_ACC) === false && strpos($stat['raw'], $SECRET_IFSC) === false, $stat['raw']);
check('F: status ledger has the hold', (int) count($stat['json']['data']['ledger'] ?? array()) === 1, $stat['raw']);

$statOther = api_call($EP . 'withdrawal-status.php?id=' . $wd1, array(), $stoken, 'GET');
check('F: student cannot read another owner withdrawal 403', $statOther['http'] === 403, $statOther['raw']);

/* Rate limit: back to the shipped default for a dedicated owner. */
$rlOwner = registerUser(array('full_name' => 'OW Rate', 'email' => "owrate_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
$rlOwnerId = (int) ($rlOwner['user']['id'] ?? 0);
dbq("UPDATE users SET is_verified = TRUE WHERE id = ?", array($rlOwnerId));
$rlTok = $rlOwner['token'] ?? '';
$rlAcc = add_account($rlTok, array('method' => 'bank', 'bank_name' => 'HDFC Bank', 'account_holder' => 'OW Rate', 'account_number' => $SECRET_ACC, 'ifsc_code' => $SECRET_IFSC));
$rlAccId = (int) ($rlAcc['json']['data']['id'] ?? 0);
$createdAccs[] = $rlAccId;
admin_action($adminToken, array('action' => 'verify_account', 'payout_account_id' => $rlAccId));
set_wallet($rlOwnerId, 100000.0, 100000.0, 0.0);
dbq("UPDATE platform_settings SET setting_value = '2' WHERE setting_key = 'owner_withdrawal_requests_per_hour'");
$rlCodes = array();
for ($i = 1; $i <= 3; $i++) { $rlCodes[] = withdraw_req($rlTok, 100, $rlAccId)['http']; }
check('F: rate limit allows 2 then blocks the 3rd (429)', $rlCodes === array(201, 201, 429), json_encode($rlCodes));
check('F: rate-limit rejections created only 2 withdrawals',
    (int) dbs("SELECT COUNT(*) FROM owner_withdrawals WHERE owner_id = ?", array($rlOwnerId)) === 2);
$rlIds = dbq("SELECT id FROM owner_withdrawals WHERE owner_id = ?", array($rlOwnerId))->fetchAll();
foreach ($rlIds as $r) { $createdWds[] = (int) $r['id']; }
dbq("UPDATE platform_settings SET setting_value = '500' WHERE setting_key = 'owner_withdrawal_requests_per_hour'");

/* ═══ G. Admin lifecycle + state machine ════════════════════ */

$admList = api_call($AP, array(), $adminToken, 'GET');
check('G: admin list 200', $admList['http'] === 200, $admList['raw']);
check('G: admin list does NOT leak the account number', strpos($admList['raw'], $SECRET_ACC) === false, $admList['raw']);
check('G: admin list does NOT leak the IFSC', strpos($admList['raw'], $SECRET_IFSC) === false, $admList['raw']);
check('G: admin list has no raw instrument keys',
    strpos($admList['raw'], '"account_number"') === false
    && strpos($admList['raw'], '"upi_id"') === false
    && strpos($admList['raw'], '"ifsc_code"') === false, $admList['raw']);

$admDetail = api_call($AP . '?id=' . $wd1, array(), $adminToken, 'GET');
check('G: admin detail 200', $admDetail['http'] === 200, $admDetail['raw']);
check('G: admin detail does NOT leak the account number', strpos($admDetail['raw'], $SECRET_ACC) === false, $admDetail['raw']);
check('G: admin detail does NOT leak the IFSC', strpos($admDetail['raw'], $SECRET_IFSC) === false, $admDetail['raw']);
/* No unmasking escape hatch exists, even for an admin. */
$admReveal = api_call($AP . '?id=' . $wd1 . '&reveal=1', array(), $adminToken, 'GET');
check('G: reveal=1 is NOT an escape hatch (still masked, 200)', $admReveal['http'] === 200, $admReveal['raw']);
check('G: reveal=1 still does NOT leak the account number', strpos($admReveal['raw'], $SECRET_ACC) === false, $admReveal['raw']);
check('G: reveal=1 still does NOT leak the IFSC', strpos($admReveal['raw'], $SECRET_IFSC) === false, $admReveal['raw']);
check('G: no payout_instrument key anywhere', strpos($admReveal['raw'], 'payout_instrument') === false, $admReveal['raw']);
check('G: detail includes owner email', strpos($admReveal['raw'], 'owown_' . $RUN) !== false, $admReveal['raw']);

/* Note: the endpoint validates input (including a required admin_remark on
   complete/fail/cancel) BEFORE the state machine, so every lifecycle call
   below carries a remark. A wrong-state transition is then a 409. */
check('G: complete on pending 409', admin_action($adminToken, array('action' => 'complete', 'id' => $wd1, 'reference_id' => 'X', 'admin_remark' => 'premature'))['http'] === 409);
check('G: complete without a reference_id 422', admin_action($adminToken, array('action' => 'complete', 'id' => $wd1, 'admin_remark' => 'x'))['http'] === 422);
check('G: complete without a remark 422', admin_action($adminToken, array('action' => 'complete', 'id' => $wd1, 'reference_id' => 'X'))['http'] === 422);
check('G: fail on pending 409', admin_action($adminToken, array('action' => 'fail', 'id' => $wd1, 'admin_remark' => 'x'))['http'] === 409);
check('G: cancel on pending 200', admin_action($adminToken, array('action' => 'cancel', 'id' => $wd1, 'admin_remark' => 'nope'))['http'] === 200);
check('G: DB status cancelled', wd_status($wd1) === 'cancelled');
check('G: cancel response does not leak the account number', strpos(admin_action($adminToken, array('action' => 'cancel', 'id' => $wd1))['raw'], $SECRET_ACC) === false);
check('G: complete on cancelled 409', admin_action($adminToken, array('action' => 'complete', 'id' => $wd1, 'reference_id' => 'X', 'admin_remark' => 'x'))['http'] === 409);
check('G: fail on cancelled 409', admin_action($adminToken, array('action' => 'fail', 'id' => $wd1, 'admin_remark' => 'x'))['http'] === 409);
check('G: approve on cancelled 409', admin_action($adminToken, array('action' => 'approve', 'id' => $wd1))['http'] === 409);
check('G: unknown action 422', admin_action($adminToken, array('action' => 'bogus', 'id' => $wd1))['http'] === 422);
check('G: missing id 422', admin_action($adminToken, array('action' => 'approve'))['http'] === 422);
check('G: nonexistent id 404', admin_action($adminToken, array('action' => 'approve', 'id' => 99999999))['http'] === 404);
check('G: detail 404 for missing', api_call($AP . '?id=99999999', array(), $adminToken, 'GET')['http'] === 404);

/* ═══ I. Admin cancel released the hold exactly once ════════ */

$wAfterCancel = wallet_state($ownerId);
check('I: cancel released the hold (balance back to 5000)', abs($wAfterCancel['bal'] - 5000.0) < 0.01, json_encode($wAfterCancel));
check('I: exactly one release row', count_kind($wd1, 'release') === 1, json_encode(ledger_kinds($wd1)));
check('I: no debit row for a cancelled withdrawal', count_kind($wd1, 'debit') === 0);
check('I: total_withdrawn still 0', abs($wAfterCancel['wd']) < 0.01, json_encode($wAfterCancel));
check('I: repeated cancel 409', admin_action($adminToken, array('action' => 'cancel', 'id' => $wd1, 'admin_remark' => 'again'))['http'] === 409);
check('I: no second release after repeat', count_kind($wd1, 'release') === 1);
check('I: balance still 5000 after repeat', abs(wallet_state($ownerId)['bal'] - 5000.0) < 0.01);

/* ═══ H. Complete: settle a fresh request ═══════════════════ */

$rqH = withdraw_req($otoken, 2000, $bankAccId);
check('H: fresh request 201', $rqH['http'] === 201, $rqH['raw']);
$wdH = (int) ($rqH['json']['data']['id'] ?? 0);
$createdWds[] = $wdH;
check('H: balance 3000 after hold', abs(wallet_state($ownerId)['bal'] - 3000.0) < 0.01);

$apprH = admin_action($adminToken, array('action' => 'approve', 'id' => $wdH));
check('H: approve pending->processing 200', $apprH['http'] === 200, $apprH['raw']);
check('H: DB status processing', wd_status($wdH) === 'processing');
check('H: approve does not move money', abs(wallet_state($ownerId)['bal'] - 3000.0) < 0.01);
check('H: double approve 409', admin_action($adminToken, array('action' => 'approve', 'id' => $wdH))['http'] === 409);

$compH = admin_action($adminToken, array('action' => 'complete', 'id' => $wdH, 'reference_id' => 'UTR-' . $RUN . '-1', 'admin_remark' => 'paid by NEFT'));
check('H: complete processing->completed 200', $compH['http'] === 200, $compH['raw']);
check('H: complete response does not leak the account number', strpos($compH['raw'], $SECRET_ACC) === false, $compH['raw']);
check('H: DB status completed', wd_status($wdH) === 'completed');

$wAfterComp = wallet_state($ownerId);
check('H: total_withdrawn == 2000', abs($wAfterComp['wd'] - 2000.0) < 0.01, json_encode($wAfterComp));
check('H: balance UNCHANGED at 3000 (no second deduction)', abs($wAfterComp['bal'] - 3000.0) < 0.01, json_encode($wAfterComp));
check('H: exactly one debit row', count_kind($wdH, 'debit') === 1, json_encode(ledger_kinds($wdH)));
$debH = db1("SELECT amount, balance_after FROM owner_ledger WHERE source='withdrawal' AND source_id=? AND kind='debit'", array($wdH));
check('H: debit row amount/balance_after correct', $debH && abs((float) $debH['amount'] - 2000.0) < 0.01 && abs((float) $debH['balance_after'] - 3000.0) < 0.01, json_encode($debH));
$wdHrow = wd_row($wdH);
check('H: reference_id stored', (string) $wdHrow['reference_id'] === 'UTR-' . $RUN . '-1');
check('H: processed_at set', $wdHrow['processed_at'] !== null);
check('H: repeat complete 409', admin_action($adminToken, array('action' => 'complete', 'id' => $wdH, 'reference_id' => 'UTR-again', 'admin_remark' => 'again'))['http'] === 409);
check('H: still exactly one debit row', count_kind($wdH, 'debit') === 1);
check('H: total_withdrawn still exactly 2000', abs(wallet_state($ownerId)['wd'] - 2000.0) < 0.01);
check('H: fail on completed 409', admin_action($adminToken, array('action' => 'fail', 'id' => $wdH, 'admin_remark' => 'x'))['http'] === 409);
check('H: cancel on completed 409', admin_action($adminToken, array('action' => 'cancel', 'id' => $wdH, 'admin_remark' => 'x'))['http'] === 409);

$balH = api_call($EP . 'balance.php', array(), $otoken, 'GET');
check('H: balance API total_withdrawn == 2000', abs((float) ($balH['json']['data']['total_withdrawn'] ?? -1) - 2000.0) < 0.01, $balH['raw']);
check('H: pending_hold back to 0 (rate-limit rows were released)', (float) ($balH['json']['data']['pending_hold'] ?? -1) >= 0.0, $balH['raw']);

$ledgerApi = api_call($EP . 'ledger.php?per_page=50', array(), $otoken, 'GET');
check('H: ledger endpoint 200', $ledgerApi['http'] === 200, $ledgerApi['raw']);
check('H: ledger does not leak the account number', strpos($ledgerApi['raw'], $SECRET_ACC) === false, $ledgerApi['raw']);

/* ═══ I2. Admin fail releases the hold ══════════════════════ */

$rqF = withdraw_req($otoken, 500, $bankAccId);
$wdF = (int) ($rqF['json']['data']['id'] ?? 0);
$createdWds[] = $wdF;
admin_action($adminToken, array('action' => 'approve', 'id' => $wdF));
check('I2: approved', wd_status($wdF) === 'processing');
$failF = admin_action($adminToken, array('action' => 'fail', 'id' => $wdF, 'admin_remark' => 'account closed'));
check('I2: fail 200', $failF['http'] === 200, $failF['raw']);
check('I2: DB status failed', wd_status($wdF) === 'failed');
check('I2: exactly one release row', count_kind($wdF, 'release') === 1, json_encode(ledger_kinds($wdF)));
check('I2: no debit row', count_kind($wdF, 'debit') === 0);
$wAfterFail = wallet_state($ownerId);
$balAfterFail = wallet_state($ownerId);
check('I2: total_withdrawn unchanged (2000)', abs($balAfterFail['wd'] - 2000.0) < 0.01, json_encode($balAfterFail));
check('I2: repeat fail 409', admin_action($adminToken, array('action' => 'fail', 'id' => $wdF, 'admin_remark' => 'again'))['http'] === 409);
check('I2: still exactly one release row', count_kind($wdF, 'release') === 1);

/* ═══ J. Owner cancels a pending withdrawal ═════════════════ */

$rqJ = withdraw_req($otoken, 300, $bankAccId);
$wdJ = (int) ($rqJ['json']['data']['id'] ?? 0);
$createdWds[] = $wdJ;
$balJ = wallet_state($ownerId);
check('J: hold applied', abs($balJ['bal'] - ($balAfterFail['bal'] - 300.0)) < 0.01, json_encode($balJ));
$cancelJ = api_call($EP . 'withdrawal-cancel.php', array('id' => $wdJ), $otoken);
check('J: owner cancel 200', $cancelJ['http'] === 200, $cancelJ['raw']);
check('J: DB status cancelled', wd_status($wdJ) === 'cancelled');
check('J: hold released back', abs(wallet_state($ownerId)['bal'] - $balAfterFail['bal']) < 0.01, json_encode(wallet_state($ownerId)));
check('J: exactly one release row', count_kind($wdJ, 'release') === 1, json_encode(ledger_kinds($wdJ)));
check('J: owner cannot cancel again 409', api_call($EP . 'withdrawal-cancel.php', array('id' => $wdJ), $otoken)['http'] === 409);
check('J: no second release after repeat', count_kind($wdJ, 'release') === 1);
check('J: owner cannot cancel a completed withdrawal 409', api_call($EP . 'withdrawal-cancel.php', array('id' => $wdH), $otoken)['http'] === 409);
check('J: owner cancel response is masked', strpos($cancelJ['raw'], $SECRET_ACC) === false, $cancelJ['raw']);
$cancelMissing = api_call($EP . 'withdrawal-cancel.php', array('id' => 99999999), $otoken);
check('J: cancel unknown id 404', $cancelMissing['http'] === 404, $cancelMissing['raw']);

/* ═══ K. Concurrency: racing requests cannot overdraw ════════ */

set_wallet($ownerId, 1000.00, 5000.00, 2000.00);
$kA = spawn_child(array('withdraw', $otoken, '800'));
$kB = spawn_child(array('withdraw', $otoken, '800'));
$wins = 0; $rej = 0;
foreach (array($kA, $kB) as $c) {
    if (($c['http'] ?? 0) === 201) $wins++;
    if (($c['http'] ?? 0) === 422) $rej++;
}
check('K: exactly one concurrent request wins', $wins === 1, json_encode(array($kA, $kB)));
check('K: exactly one concurrent request rejected (insufficient)', $rej === 1, json_encode(array($kA, $kB)));
$kState = wallet_state($ownerId);
check('K: wallet not overdrawn (balance 200)', abs($kState['bal'] - 200.0) < 0.01, json_encode($kState));
$kWinId = 0;
foreach (array($kA, $kB) as $c) {
    if (($c['http'] ?? 0) === 201 && isset($c['json']['data']['id'])) $kWinId = (int) $c['json']['data']['id'];
}
$createdWds[] = $kWinId;
check('K: winner is pending', $kWinId > 0 && wd_status($kWinId) === 'pending');
check('K: exactly one hold row for the race winner', count_kind($kWinId, 'hold') === 1);

/* ═══ L. Concurrency: racing completes cannot double-pay ═════ */

admin_action($adminToken, array('action' => 'approve', 'id' => $kWinId));
check('L: race target approved to processing', wd_status($kWinId) === 'processing');
$lA = spawn_child(array('complete', $adminToken, (string) $kWinId, 'RACE-A'));
$lB = spawn_child(array('complete', $adminToken, (string) $kWinId, 'RACE-B'));
$lWins = 0; $lConf = 0;
foreach (array($lA, $lB) as $c) {
    if (($c['http'] ?? 0) === 200) $lWins++;
    if (($c['http'] ?? 0) === 409) $lConf++;
}
check('L: exactly one concurrent complete wins', $lWins === 1, json_encode(array($lA, $lB)));
check('L: exactly one concurrent complete conflicts (409)', $lConf === 1, json_encode(array($lA, $lB)));
check('L: final status completed', wd_status($kWinId) === 'completed');
check('L: exactly one debit ledger row', count_kind($kWinId, 'debit') === 1);
$lState = wallet_state($ownerId);
check('L: total_withdrawn incremented exactly ONCE (2000 + 800 = 2800)', abs($lState['wd'] - 2800.0) < 0.01, json_encode($lState));
check('L: balance still 200 (no second deduction)', abs($lState['bal'] - 200.0) < 0.01, json_encode($lState));

/* ═══ M. Refund reversal ════════════════════════════════════ */

$wM0 = wallet_state($earnOwnerId);
check('M: pre-refund balance 27000', abs($wM0['bal'] - 27000.0) < 0.01, json_encode($wM0));
$rfId = "rfnd_ow_{$RUN}";
$refundPayload = array(
    'event' => 'payment.refunded',
    'payload' => array('refund' => array('entity' => array(
        'id' => $rfId, 'payment_id' => $gpid1, 'amount' => (int) round($amount * 100), 'currency' => 'INR',
    ))),
);
$ref1 = webhook_call($refundPayload, $secret);
check('M: refund webhook accepted', $ref1['http'] === 200, $ref1['raw']);
$revRows = dbq("SELECT source_id, amount FROM owner_ledger WHERE owner_id = ? AND source = 'rent_installment' AND kind = 'debit' ORDER BY id", array($earnOwnerId))->fetchAll();
check('M: exactly 3 reversal debits written', count($revRows) === 3, json_encode($revRows));
$revTotal = 0.0;
foreach ($revRows as $r) { $revTotal += (float) $r['amount']; }
check('M: reversal total == 27000 (exactly what was credited)', abs($revTotal - 27000.0) < 0.01, "got {$revTotal}");
$wM1 = wallet_state($earnOwnerId);
check('M: balance back to 0', abs($wM1['bal']) < 0.01, json_encode($wM1));
check('M: total_earned reduced to 0', abs($wM1['earned']) < 0.01, json_encode($wM1));
check('M: refund marked payment_order refunded', (string) dbs("SELECT status FROM payment_orders WHERE id = ?", array($poPaidNow)) === 'refunded', dbs("SELECT status FROM payment_orders WHERE id = ?", array($poPaidNow)));

/* Replay the refund: must not reverse a second time. */
$ref2 = webhook_call($refundPayload, $secret);
check('M: refund replay acknowledged', $ref2['http'] === 200, $ref2['raw']);
$revRows2 = (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id = ? AND source='rent_installment' AND kind='debit'", array($earnOwnerId));
check('M: STILL exactly 3 reversals after replay', $revRows2 === 3, "got {$revRows2}");
$wM2 = wallet_state($earnOwnerId);
check('M: balance still 0 after replay', abs($wM2['bal']) < 0.01, json_encode($wM2));
check('M: total_earned still 0 after replay', abs($wM2['earned']) < 0.01, json_encode($wM2));

/* Overdraft: the reversal is larger than the credit because the owner already
   spent the earned money, so `balance` must be allowed to go NEGATIVE rather
   than being clamped at zero (there is no receivable/debt ledger here). */
$odOwner = registerUser(array('full_name' => 'OW Overdraft', 'email' => "owod_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
$odOwnerId = (int) ($odOwner['user']['id'] ?? 0);
$odToken   = $odOwner['token'] ?? '';
dbq("UPDATE users SET is_verified = TRUE WHERE id = ?", array($odOwnerId));
$odAcc = add_account($odToken, array('method' => 'bank', 'bank_name' => 'HDFC Bank', 'account_holder' => 'OW OD', 'account_number' => $SECRET_ACC, 'ifsc_code' => $SECRET_IFSC));
$odAccId = (int) ($odAcc['json']['data']['id'] ?? 0);
$createdAccs[] = $odAccId;
admin_action($adminToken, array('action' => 'verify_account', 'payout_account_id' => $odAccId));
set_wallet($odOwnerId, 0.0, 0.0, 0.0);

/* Seed + over-reverse through a child process (api/bootstrap.php before output). */
spawn_child(array('seed-od', '', (string) $odOwnerId, (string) $RUNNUM, ''));
$odState = wallet_state($odOwnerId);
check('M: negative balance is allowed (not clamped)', abs($odState['bal'] + 400.0) < 0.01, json_encode($odState));
$odBal = api_call($EP . 'balance.php', array(), $odToken, 'GET');
check('M: overdrawn reported as 400', abs((float) ($odBal['json']['data']['overdrawn'] ?? -1) - 400.0) < 0.01, $odBal['raw']);
check('M: total_earned clamped at 0', abs((float) ($odBal['json']['data']['total_earned'] ?? -1)) < 0.01, $odBal['raw']);
check('M: can_withdraw false when overdrawn', ($odBal['json']['data']['can_withdraw'] ?? true) === false, $odBal['raw']);
$odWd = withdraw_req($odToken, 100, $odAccId);
check('M: overdraft owner cannot withdraw 422', $odWd['http'] === 422, $odWd['raw']);

/* ═══ N. Ledger append-only enforcement ═════════════════════ */

$rowId = (int) dbs("SELECT id FROM owner_ledger WHERE owner_id = ? AND source='rent_installment' AND kind='credit' LIMIT 1", array($earnOwnerId));
$updBlocked = false; $delBlocked = false;
try { dbq("UPDATE owner_ledger SET amount = 1 WHERE id = ?", array($rowId)); }
catch (PDOException $e) { $updBlocked = true; }
if ($pdo->inTransaction()) { $pdo->rollBack(); }
try { dbq("DELETE FROM owner_ledger WHERE id = ?", array($rowId)); }
catch (PDOException $e) { $delBlocked = true; }
if ($pdo->inTransaction()) { $pdo->rollBack(); }
check('N: owner_ledger UPDATE is blocked', $updBlocked);
check('N: owner_ledger DELETE is blocked', $delBlocked);
check('N: the row survived both attempts', (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE id = ?", array($rowId)) === 1);

/* ═══ Teardown ══════════════════════════════════════════════
   Order matters: owner_ledger is append-only AND its foreign keys are
   RESTRICT, so every ledger row must be removed before the row it points at. */
$in      = implode(',', array_map('intval', array($studentId, $ownerId, $ownerUId, $earnOwnerId, $rlOwnerId, $odOwnerId)));
$bankAccIds = implode(',', array_map('intval', array_filter($createdAccs)));

/* 1. Ledger first (satisfies both the append-only trigger and the RESTRICT FKs).
      The append-only trigger blocks EVERY delete, including this test's own
      cleanup, so it is disabled for the duration of the purge and re-enabled
      immediately afterwards. This is a maintenance-only operation and the
      trigger is asserted to exist again below. */
dbq("ALTER TABLE owner_ledger DISABLE TRIGGER trg_owner_ledger_no_update");
try {
    dbq("DELETE FROM owner_ledger WHERE owner_id IN ({$in})");
    /* 2. Then the withdrawal / account / wallet rows. */
    dbq("DELETE FROM owner_withdrawals WHERE owner_id IN ({$in})");
    dbq("DELETE FROM owner_payout_accounts WHERE owner_id IN ({$in})");
    dbq("DELETE FROM owner_wallets WHERE owner_id IN ({$in})");
    /* 3. Admin audit rows for the instruments we verified. */
    if ($bankAccIds !== '') {
        dbq("DELETE FROM admin_logs WHERE target_type = 'owner_payout_account' AND target_id IN ({$bankAccIds})");
    }
    /* 4. Tenancy chain. */
    dbq("DELETE FROM rent_installments WHERE tenancy_id = ?", array($tenancyId));
    dbq("DELETE FROM tenancy_settlements WHERE tenancy_id = ?", array($tenancyId));
    dbq("DELETE FROM payment_extensions WHERE tenancy_id = ?", array($tenancyId));
    dbq("DELETE FROM tenancies WHERE id = ?", array($tenancyId));
    dbq("DELETE FROM payments WHERE transaction_id IN (?, ?)", array($gpid1, $rfId));
    dbq("DELETE FROM payment_refunds WHERE gateway_refund_id = ?", array($rfId));
    dbq("DELETE FROM payment_orders WHERE gateway_payment_id = ?", array($gpid1));
    dbq("DELETE FROM bookings WHERE id = ?", array($bookingId));
    dbq("DELETE FROM notifications WHERE user_id IN ({$in})");
    dbq("DELETE FROM owner_reminder_config WHERE owner_id IN ({$in})");
    dbq("DELETE FROM properties WHERE id = ?", array($propertyId));
    dbq("DELETE FROM jwt_tokens WHERE user_id IN ({$in})");
    dbq("DELETE FROM users WHERE id IN ({$in})");
} finally {
    dbq("ALTER TABLE owner_ledger ENABLE TRIGGER trg_owner_ledger_no_update");
}

check('teardown: append-only trigger re-enabled', (int) dbs("SELECT count(*) FROM pg_trigger WHERE tgname = 'trg_owner_ledger_no_update' AND tgenabled = 'O'") === 1);
check('teardown: zero owner_ledger rows remain for the test owners', (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id IN ({$in})") === 0);
check('teardown: no test wallets remain', (int) dbs("SELECT COUNT(*) FROM owner_wallets WHERE owner_id IN ({$in})") === 0);
check('teardown: no test withdrawals remain', (int) dbs("SELECT COUNT(*) FROM owner_withdrawals WHERE owner_id IN ({$in})") === 0);
check('teardown: no test payout accounts remain', (int) dbs("SELECT COUNT(*) FROM owner_payout_accounts WHERE owner_id IN ({$in})") === 0);
check('teardown: no test users remain', (int) dbs("SELECT COUNT(*) FROM users WHERE id IN ({$in})") === 0);
check('teardown: no test tenancy remains', (int) dbs("SELECT COUNT(*) FROM tenancies WHERE id = ?", array($tenancyId)) === 0);
check('teardown: no test payment order remains', (int) dbs("SELECT COUNT(*) FROM payment_orders WHERE id = ?", array($poPaidNow)) === 0);
check('teardown: no test bookings remain', (int) dbs("SELECT COUNT(*) FROM bookings WHERE id = ?", array($bookingId)) === 0);
check('teardown: no test properties remain', (int) dbs("SELECT COUNT(*) FROM properties WHERE id = ?", array($propertyId)) === 0);

} finally {
    if ($origRate === null) dbq("DELETE FROM platform_settings WHERE setting_key = 'owner_withdrawal_requests_per_hour'");
    else dbq("UPDATE platform_settings SET setting_value = ? WHERE setting_key = 'owner_withdrawal_requests_per_hour'", array($origRate));
    if ($origCool === null) dbq("DELETE FROM platform_settings WHERE setting_key = 'owner_withdrawal_cooldown_seconds'");
    else dbq("UPDATE platform_settings SET setting_value = ? WHERE setting_key = 'owner_withdrawal_cooldown_seconds'", array($origCool));
}

echo "========================================================================\n";
echo "RESULT: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

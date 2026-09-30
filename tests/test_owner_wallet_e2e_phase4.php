<?php
/**
 * StayRent - PHASE 4: Owner Wallet/Withdrawal FULL E2E VERIFICATION
 *
 * One real owner is driven through the COMPLETE lifecycle against the real
 * dev API server (localhost:8000) and the real PostgreSQL dev DB:
 *
 *   A.  Real earnings - a tenant books a real property, checkout charge mixes
 *       rent + deposit, webhook capture, tenancy, 3 paid installments. Only
 *       rent is credited (deposit excluded) -> wallet earned 27000.
 *   B.  Wallet dashboard read (balance / ledger / history) - the exact JSON
 *       contract the Owner App's models parse.
 *   C.  Payout accounts: add bank + UPI, masking everywhere, default switch,
 *       admin verification.
 *   D.  Withdraw -> pending, hold applied (balance drops, pending_hold), the
 *       held money cannot be re-spent, owner history / status detail.
 *   E.  Double-submit / replay / racing withdrawals cannot double-spend and
 *       cannot exceed the balance.
 *   F.  Admin portal + API: find the withdrawal, masked detail with wallet
 *       snapshot + ledger trail, approve -> processing, complete with a
 *       reference id, admin audit log, replay is rejected.
 *   G.  Owner refresh: status completed, reference id, ledger/math consistent
 *       (balance == earned - withdrawn, chain tail == balance).
 *   H.  Negative flow: withdraw -> admin FAIL -> hold released, balance
 *       restored, ledger release row, status failed.
 *   I.  Cancel flow: withdraw -> owner cancel -> hold released, balance
 *       restored, status cancelled, repeat cancel 409.
 *   J.  Security: unverified owner, insufficient balance, invalid amounts,
 *       non-owner JWT, cross-owner reads/cancels, sensitive values never
 *       exposed in ANY response body collected this run.
 *   K.  Reconciliation audit over the WHOLE database: no orphan owner rows,
 *       per-wallet ledger chain == cached balance, total_withdrawn == sum of
 *       completed withdrawals.
 *   L.  Teardown + zero-residue verification, then the global audit re-runs
 *       clean.
 *
 * The Owner App's own UI protection (double-submit button guard etc.) is
 * covered by mobile/owner_app/test/owner_wallet_test.dart; this suite
 * verifies the SERVER contract underneath that UI.
 *
 *   $ php tests/test_owner_wallet_e2e_phase4.php   (requires dev server :8000)
 */

/* ─── Child process mode: a single withdraw request, out-of-process so the
       two race legs are genuinely two processes (the single-threaded PHP
       built-in server still serialises them, which is exactly the invariant
       we assert: the second spend of the same money must fail). ─── */
if (($argv[1] ?? '') === '--child') {
    $mode  = (string) ($argv[2] ?? '');
    $token = (string) ($argv[3] ?? '');
    $a     = (string) ($argv[4] ?? '');
    if ($token === '-') $token = '';

    if ($mode === 'withdraw') {
        $url = 'http://localhost:8000/api/owner-wallet/withdraw.php';
        $payload = ['amount' => (float) $a];
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
            CURLOPT_POSTFIELDS     => json_encode($payload),
        ));
        $body = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        echo json_encode(['http' => $http, 'json' => json_decode($body, true), 'raw' => $body]);
        exit(0);
    }
    echo json_encode(['error' => "unknown child mode: {$mode}"]);
    exit(0);
}

$base    = 'http://localhost:8000/api';
$EP      = $base . '/owner-wallet/';
$AP      = $base . '/admin/owner-withdrawals.php';
$portalApi  = 'http://localhost:8000/admin/api/owner_withdrawals.php';
$portalPage = 'http://localhost:8000/admin/pages/owner_withdrawals.php';
$passed  = 0;
$failed  = 0;
$RUN     = 'p4' . substr((string) time(), -7) . mt_rand(10, 99);

/* Full instrument values that must NEVER appear in ANY response body. */
$SECRET_ACC  = '998877665544332211';
$SECRET_IFSC = 'HDFC0009988';
$SECRET_UPI  = 'p4secret@hdfcbank';
$SECRET2_ACC = '112233445566778899';

/* Every response body collected during the run (potential secret carrier). */
$allRaw = array();

function capture($raw) { global $allRaw; $allRaw[] = $raw; return $raw; }

function api_call($url, $opts = array(), $token = null, $method = 'POST') {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json', 'Accept: application/json');
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    $defaults = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CUSTOMREQUEST  => $method,
    );
    if ($opts !== array()) $defaults[CURLOPT_POSTFIELDS] = json_encode($opts);
    curl_setopt_array($ch, $defaults);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return array('http' => $http, 'json' => json_decode($body, true), 'raw' => $body);
}

function webhook_call($payload, $secret) {
    $raw = json_encode($payload);
    $signature = hash_hmac('sha256', $raw, $secret);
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

/** Spawn two withdraw children without blocking on either, then collect both. */
function spawn_race($token, $amtA, $amtB) {
    $desc = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('file', sys_get_temp_dir() . '/sr_p4_child.err', 'a'));
    $pa = proc_open(array(PHP_BINARY, __FILE__, '--child', 'withdraw', $token, (string) $amtA), $desc, $paPipes, __DIR__);
    $pb = proc_open(array(PHP_BINARY, __FILE__, '--child', 'withdraw', $token, (string) $amtB), $desc, $pbPipes, __DIR__);
    $oa = $pa ? stream_get_contents($paPipes[1]) : '';
    $ob = $pb ? stream_get_contents($pbPipes[1]) : '';
    foreach ($paPipes as $p) { if (is_resource($p)) fclose($p); }
    foreach ($pbPipes as $p) { if (is_resource($p)) fclose($p); }
    if ($pa) proc_close($pa);
    if ($pb) proc_close($pb);
    return array(json_decode(trim($oa), true), json_decode(trim($ob), true));
}

/* ─── DB access ─────────────────────────────────────────────────── */
$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', array(
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
));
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
    return dbq("SELECT kind, amount, balance_after FROM owner_ledger
                WHERE source='withdrawal' AND source_id = ? ORDER BY id", array($id))->fetchAll();
}
function count_kind($id, $kind) {
    return (int) dbs("SELECT COUNT(*) FROM owner_ledger
                      WHERE source='withdrawal' AND source_id = ? AND kind = ?", array($id, $kind));
}
function log_count($action, $targetId) {
    return (int) dbs("SELECT COUNT(*) FROM admin_logs
                      WHERE action = ? AND target_type = 'owner_withdrawal' AND target_id = ?",
        array($action, $targetId));
}
function log_details($action, $targetId) {
    $r = db1("SELECT details FROM admin_logs
              WHERE action = ? AND target_type = 'owner_withdrawal' AND target_id = ?
              ORDER BY id DESC LIMIT 1", array($action, $targetId));
    return $r ? json_decode($r['details'], true) : null;
}

/* ─── API helpers ──────────────────────────────────────────────── */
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
function owner_cancel($token, $id) {
    return api_call('http://localhost:8000/api/owner-wallet/withdrawal-cancel.php', array('id' => $id), $token);
}
function admin_action($token, array $body) {
    return api_call($GLOBALS['AP'], $body, $token);
}
function admin_list($token, array $qs = array()) {
    $url = $GLOBALS['AP'];
    if ($qs !== array()) $url .= '?' . http_build_query($qs);
    return api_call($url, array(), $token, 'GET');
}
function find_withdrawal(array $rows, $id) {
    foreach ($rows as $r) { if ((int) $r['id'] === (int) $id) return $r; }
    return null;
}

/* ─── Admin portal transport (session + cookie jar) ────────────── */
function portal_login(string $jar): void {
    $ch = curl_init('http://localhost:8000/admin/auth/login.php');
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(array('email' => 'admin@stayrent.com', 'password' => 'Admin@123')),
    ));
    curl_exec($ch); $http = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    /* Logging in redirects (302 -> dashboard); that IS success. */
    if ($http !== 200 && $http !== 302) { echo "WARN: portal login http={$http}\n"; }
    else { echo "OK: fixture: portal admin login\n"; }
}
function portal_get(string $jar, string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_FOLLOWLOCATION => false,
    ));
    $body = curl_exec($ch); $http = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return array('http' => $http, 'raw' => $body, 'json' => json_decode($body, true));
}
function portal_post(string $jar, string $url, array $post): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($post),
    ));
    $body = curl_exec($ch); $http = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return array('http' => $http, 'raw' => $body, 'json' => json_decode($body, true));
}

$createdWds  = array();
$createdAccs = array();
$ownerIds    = array();
$jar         = sys_get_temp_dir() . '/sr_p4_' . $RUN . '.cookies';

$envText = file_get_contents(__DIR__ . '/../.env');
$secret  = '';
if (preg_match('/^\s*RAZORPAY_WEBHOOK_SECRET\s*=\s*(\S+)\s*$/m', $envText, $m)) { $secret = trim($m[1]); }
check('A0: webhook secret present', $secret !== '');

/* Raise the request cap so it cannot mask lifecycle assertions. */
$origRate = dbs("SELECT setting_value FROM platform_settings WHERE setting_key = 'owner_withdrawal_requests_per_hour'");
$origCool = dbs("SELECT setting_value FROM platform_settings WHERE setting_key = 'owner_withdrawal_cooldown_seconds'");
dbq("UPDATE platform_settings SET setting_value = '500' WHERE setting_key = 'owner_withdrawal_requests_per_hour'");
dbq("UPDATE platform_settings SET setting_value = '0'  WHERE setting_key = 'owner_withdrawal_cooldown_seconds'");

echo "StayRent PHASE 4 - Owner Wallet/Withdrawal FULL E2E -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* Cleanup runs in the outer finally no matter what. */
function purge_ledger_and_owner_rows(): void {
    global $pdo, $ownerIds;
    if ($ownerIds === array()) return;
    $in = implode(',', array_map('intval', $ownerIds));
    dbq("ALTER TABLE owner_ledger DISABLE TRIGGER trg_owner_ledger_no_update");
    try {
        dbq("DELETE FROM owner_ledger WHERE owner_id IN ({$in})");
        dbq("DELETE FROM owner_withdrawals WHERE owner_id IN ({$in})");
        dbq("DELETE FROM owner_payout_accounts WHERE owner_id IN ({$in})");
        dbq("DELETE FROM owner_wallets WHERE owner_id IN ({$in})");
        dbq("DELETE FROM notifications WHERE user_id IN ({$in})");
        dbq("DELETE FROM owner_reminder_config WHERE owner_id IN ({$in})");
        dbq("DELETE FROM jwt_tokens WHERE user_id IN ({$in})");
        dbq("DELETE FROM users WHERE id IN ({$in})");
    } finally {
        dbq("ALTER TABLE owner_ledger ENABLE TRIGGER trg_owner_ledger_no_update");
    }
    @unlink($GLOBALS['jar']);
    $ownerIds = array();
}

try {

/* ═══ A. Auth + real earnings from a real tenancy checkout ═════ */
$student = registerUser(array('full_name' => 'P4 Tenant', 'email' => "p4stu_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'student'));
$owner   = registerUser(array('full_name' => 'P4 Owner',  'email' => "p4own_{$RUN}@test.com",  'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
$ownerB  = registerUser(array('full_name' => 'P4 Owner2', 'email' => "p4ownb_{$RUN}@test.com", 'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));
$ownerU  = registerUser(array('full_name' => 'P4 Unver',  'email' => "p4unv_{$RUN}@test.com",  'password' => 'Test@1234', 'role' => 'owner', 'aadhaar_number' => (string) mt_rand(100000000000, 999999999999)));

$ownerIds = array(
    (int) ($student['user']['id'] ?? 0),
    (int) ($owner['user']['id']   ?? 0),
    (int) ($ownerB['user']['id']  ?? 0),
    (int) ($ownerU['user']['id']  ?? 0),
);
$stoken  = $student['token'] ?? '';
$otoken  = $owner['token']   ?? '';
$otokenB = $ownerB['token']  ?? '';
$otokenU = $ownerU['token']  ?? '';

check('A1: student registered',  !isset($student['error']), $student['error'] ?? '');
check('A1: owner registered',    !isset($owner['error']),   $owner['error'] ?? '');
check('A1: second owner registered', !isset($ownerB['error']), $ownerB['error'] ?? '');
check('A1: unverified owner registered', !isset($ownerU['error']), $ownerU['error'] ?? '');

/* New registrations are unverified; the paying owner needs KYC. */
check('A1: owner starts unverified', (bool) dbs("SELECT is_verified FROM users WHERE id = ?", array($ownerIds[1])) === false);
dbq("UPDATE users SET is_verified = TRUE WHERE id IN (?, ?)", array($ownerIds[1], $ownerIds[2]));
check('A1: paying + second owner now verified', (bool) dbs("SELECT is_verified FROM users WHERE id = ?", array($ownerIds[1])) === true);

$adminLogin = api_call("$base/auth/login.php", array('email' => 'admin@stayrent.com', 'password' => 'Admin@123'));
capture($adminLogin['raw']);
check('A1: admin login ok', $adminLogin['http'] === 200 && !empty($adminLogin['json']['data']['token']), $adminLogin['raw']);
$adminToken = $adminLogin['json']['data']['token'] ?? '';

/* ── Real property booking -> checkout -> captured webhook -> tenancy ── */
$prop = dbq("INSERT INTO properties (owner_id, title, address, city, rent_amount, deposit_amount, is_available, status, total_rooms)
    VALUES (?, 'P4 Property', 'P4 Address', 'Bengaluru', 9000, 4500, true, 'active', 1) RETURNING id", array($ownerIds[1]));
$propertyId = (int) $prop->fetchColumn();
check('A2: property created', $propertyId > 0);

$start = date('Y-m-d', strtotime('+2 days'));
$b = api_call("$base/bookings/create.php", array(
    'property_id' => $propertyId, 'start_date' => $start, 'num_months' => 3, 'payment_plan' => 'full_upfront',
), $stoken);
$bookingId = (int) ($b['json']['data']['id'] ?? 0);
check('A2: booking created', $bookingId > 0, $b['raw']);
api_call("$base/bookings/approve.php", array('id' => $bookingId), $otoken);
$co = api_call("$base/payments/create-order.php", array('kind' => 'tenancy', 'id' => $bookingId), $stoken);
$gid    = (string) ($co['json']['data']['gateway_order_id'] ?? '');
$amount = (float) ($co['json']['data']['amount'] ?? 0);
check('A2: checkout order mixes rent + deposit (31500 = 9000*3 + 4500)', abs($amount - 31500.0) < 0.01, "got {$amount}");

$gpid = "gpay_p4_{$RUN}";
$w1 = webhook_call(array(
    'event' => 'payment.captured',
    'payload' => array('payment' => array('entity' => array(
        'id' => $gpid, 'order_id' => $gid, 'status' => 'captured', 'captured' => true,
        'amount' => (int) round($amount * 100), 'currency' => 'INR', 'method' => 'upi',
    ))),
), $secret);
check('A2: tenancy capture applied', $w1['http'] === 200, $w1['raw']);

$tenancyId = (int) dbs("SELECT id FROM tenancies WHERE booking_id = ?", array($bookingId));
$poId = (int) dbs("SELECT id FROM payment_orders WHERE gateway_payment_id = ?", array($gpid));
check('A2: tenancy created', $tenancyId > 0);
check('A2: payment order is paid', (string) dbs("SELECT status FROM payment_orders WHERE id = ?", array($poId)) === 'paid');

$credits = dbq("SELECT source_id, amount, balance_after, tenancy_id FROM owner_ledger
                WHERE owner_id = ? AND source = 'rent_installment' AND kind = 'credit' ORDER BY id", array($ownerIds[1]))->fetchAll();
check('A2: exactly 3 rent credits written', count($credits) === 3, json_encode($credits));
$creditTotal = 0.0;
foreach ($credits as $c) { $creditTotal += (float) $c['amount']; }
check('A2: credit total == RENT ONLY 27000 (deposit 4500 EXCLUDED)', abs($creditTotal - 27000.0) < 0.01, "got {$creditTotal}");
$wEarn = wallet_state($ownerIds[1]);
check('A2: wallet balance == 27000', abs($wEarn['bal'] - 27000.0) < 0.01, json_encode($wEarn));
check('A2: total_earned == 27000', abs($wEarn['earned'] - 27000.0) < 0.01, json_encode($wEarn));
check('A2: total_withdrawn == 0', abs($wEarn['wd']) < 0.01, json_encode($wEarn));

/* ═══ B. Wallet dashboard (steps 1-3): the Owner App read contract ═══ */
$bal = api_call($EP . 'balance.php', array(), $otoken, 'GET');
capture($bal['raw']);
check('B1: balance API 200', $bal['http'] === 200, $bal['raw']);
$data = $bal['json']['data'] ?? array();
check('B1: available balance == balance == 27000', abs((float) ($data['available_balance'] ?? -1) - 27000.0) < 0.01 && abs((float) ($data['balance'] ?? -1) - 27000.0) < 0.01, $bal['raw']);
check('B1: earned reported as 27000', abs((float) ($data['total_earned'] ?? -1) - 27000.0) < 0.01, $bal['raw']);
check('B1: on-hold (pending_hold) 0', abs((float) ($data['pending_hold'] ?? -1)) < 0.01, $bal['raw']);
check('B1: withdrawn 0', abs((float) ($data['total_withdrawn'] ?? -1)) < 0.01, $bal['raw']);
check('B1: owner is verified', ($data['is_verified'] ?? false) === true, $bal['raw']);
check('B1: can_withdraw true', ($data['can_withdraw'] ?? false) === true, $bal['raw']);
check('B1: min_withdrawal 100', abs((float) ($data['min_withdrawal'] ?? -1) - 100.0) < 0.01, $bal['raw']);

$led = api_call($EP . 'ledger.php?page=1&per_page=50', array(), $otoken, 'GET');
capture($led['raw']);
check('B2: ledger API 200 + paginated items', ($led['json']['data']['items'] ?? null) !== null, $led['raw']);
$ledRows = $led['json']['data']['items'] ?? array();
check('B2: ledger shows 3 rent credits', count(array_filter($ledRows, fn($r) => ($r['kind'] ?? '') === 'credit' && ($r['source'] ?? '') === 'rent_installment')) === 3, $led['raw']);
$parsedKeys = array_keys($ledRows[0] ?? array());
foreach (array('id', 'kind', 'amount', 'balance_after', 'source', 'source_id', 'tenancy_id', 'rent_installment_id', 'payment_order_id', 'withdrawal_id', 'gateway_payment_id', 'description', 'metadata', 'created_at') as $k) {
    check("B2: ledger row exposes app-model key '{$k}'", in_array($k, $parsedKeys, true), $led['raw']);
}

$hist = api_call($EP . 'withdrawals.php?page=1&per_page=50', array(), $otoken, 'GET');
capture($hist['raw']);
check('B2: withdrawal history 200 + empty (items list)', ($hist['json']['data']['items'] ?? null) !== null && count($hist['json']['data']['items'] ?? array()) === 0, $hist['raw']);

/* ═══ C. Payout accounts (steps 4-6) ══════════════════════════ */
$acc = add_account($otoken, array(
    'method' => 'bank', 'bank_name' => 'HDFC Bank', 'account_holder' => 'P4 Owner',
    'account_number' => $SECRET_ACC, 'ifsc_code' => $SECRET_IFSC, 'label' => 'Primary',
));
capture($acc['raw']);
check('C1: bank account created 201', $acc['http'] === 201, $acc['raw']);
$bankAccId = (int) ($acc['json']['data']['id'] ?? 0);
$createdAccs[] = $bankAccId;
check('C1: first account is default', ($acc['json']['data']['is_default'] ?? false) === true, $acc['raw']);
check('C1: new account is UNVERIFIED', ($acc['json']['data']['is_verified'] ?? true) === false, $acc['raw']);
$expMaskAcc = str_repeat('*', strlen($SECRET_ACC) - 4) . substr($SECRET_ACC, -4);
$expMaskIfsc = substr($SECRET_IFSC, 0, 4) . str_repeat('*', strlen($SECRET_IFSC) - 4);
check('C1: create response mask masked_account_number correct', ($acc['json']['data']['masked_account_number'] ?? '') === $expMaskAcc, $acc['raw']);
check('C1: create response mask masked_ifsc correct', ($acc['json']['data']['masked_ifsc'] ?? '') === $expMaskIfsc, $acc['raw']);
check('C1: create response has NO raw account_number key', !array_key_exists('account_number', $acc['json']['data'] ?? array()), $acc['raw']);
check('C1: create response does not leak full account number', strpos($acc['raw'], $SECRET_ACC) === false, $acc['raw']);
check('C1: create response does not leak full IFSC', strpos($acc['raw'], $SECRET_IFSC) === false, $acc['raw']);

$accUpi = add_account($otoken, array(
    'method' => 'upi', 'upi_id' => $SECRET_UPI, 'upi_holder' => 'P4 Owner', 'label' => 'UPI',
));
capture($accUpi['raw']);
check('C1: upi account created 201', $accUpi['http'] === 201, $accUpi['raw']);
$upiAccId = (int) ($accUpi['json']['data']['id'] ?? 0);
$createdAccs[] = $upiAccId;
$expMaskUpi = 'p' . str_repeat('*', strlen('p4secret') - 1) . '@hdfcbank';
check('C1: upi create response mask masked_upi_id correct', ($accUpi['json']['data']['masked_upi_id'] ?? '') === $expMaskUpi, $accUpi['raw']);
check('C1: upi create response does not leak full VPA', strpos($accUpi['raw'], $SECRET_UPI) === false, $accUpi['raw']);
check('C1: second account is NOT default', ($accUpi['json']['data']['is_default'] ?? true) === false, $accUpi['raw']);

/* Default switch bank -> upi -> back to bank. */
$setDef = api_call($EP . 'payout-accounts.php', array('id' => $upiAccId), $otoken, 'PUT');
capture($setDef['raw']);
check('C2: set default (upi) via PUT 200', $setDef['http'] === 200, $setDef['raw']);
$setDef2 = api_call($EP . 'payout-accounts.php', array('id' => $bankAccId), $otoken, 'PUT');
capture($setDef2['raw']);
check('C2: set default (bank) via PUT 200', $setDef2['http'] === 200, $setDef2['raw']);
$d1 = dbs("SELECT is_default FROM owner_payout_accounts WHERE id = ?", array($bankAccId));
$d2 = dbs("SELECT is_default FROM owner_payout_accounts WHERE id = ?", array($upiAccId));
check('C2: default switched in DB (bank true / upi false)', ((bool) $d1) === true && ((bool) $d2) === false, "bank=" . var_export($d1, true) . " upi=" . var_export($d2, true));

$listAcc = api_call($EP . 'payout-accounts.php', array(), $otoken, 'GET');
capture($listAcc['raw']);
check('C3: list accounts 200 + accounts array', ($listAcc['json']['data']['accounts'] ?? null) !== null, $listAcc['raw']);
check('C3: list has 2 accounts', count($listAcc['json']['data']['accounts'] ?? array()) === 2, $listAcc['raw']);
check('C3: list masking (no raw keys / no values)', strpos($listAcc['raw'], $SECRET_ACC) === false && strpos($listAcc['raw'], $SECRET_IFSC) === false && strpos($listAcc['raw'], $SECRET_UPI) === false
    && strpos($listAcc['raw'], '"account_number"') === false && strpos($listAcc['raw'], '"upi_id"') === false && strpos($listAcc['raw'], '"ifsc_code"') === false, $listAcc['raw']);

/* Unverified account cannot pay out -> admin verifies the bank account. */
$noVerAcc = withdraw_req($otoken, 500, $bankAccId);
capture($noVerAcc['raw']);
check('C4: withdraw with UNVERIFIED account 422', $noVerAcc['http'] === 422, $noVerAcc['raw']);
$ver = admin_action($adminToken, array('action' => 'verify_account', 'payout_account_id' => $bankAccId));
capture($ver['raw']);
check('C4: admin verify_account 200', $ver['http'] === 200, $ver['raw']);
check('C4: account now verified in DB', ((bool) dbs("SELECT is_verified FROM owner_payout_accounts WHERE id = ?", array($bankAccId))) === true);
check('C4: create + list + verify responses kept the secrets', strpos($acc['raw'], $SECRET_ACC) === false && strpos($listAcc['raw'], $SECRET_ACC) === false && strpos($ver['raw'], $SECRET_ACC) === false);

/* ═══ D. Withdraw -> pending -> hold (steps 7-10) ════════════ */
$rq = withdraw_req($otoken, 8000, $bankAccId);
capture($rq['raw']);
check('D1: withdraw request 201', $rq['http'] === 201, $rq['raw']);
$W1 = (int) ($rq['json']['data']['id'] ?? 0);
$createdWds[] = $W1;
check('D1: request status pending', ($rq['json']['data']['status'] ?? '') === 'pending', $rq['raw']);
check('D1: request returns new_balance 19000', abs((float) ($rq['json']['data']['new_balance'] ?? -1) - 19000.0) < 0.01, $rq['raw']);
check('D1: withdraw response is masked', strpos($rq['raw'], $SECRET_ACC) === false && strpos($rq['raw'], $SECRET_IFSC) === false, $rq['raw']);

$w1s = wallet_state($ownerIds[1]);
check('D2: wallet balance dropped to 19000 by the hold', abs($w1s['bal'] - 19000.0) < 0.01, json_encode($w1s));
check('D2: exactly one hold ledger row', count_kind($W1, 'hold') === 1, json_encode(ledger_kinds($W1)));
$holdRow = db1("SELECT amount, balance_after FROM owner_ledger WHERE source='withdrawal' AND source_id=? AND kind='hold'", array($W1));
check('D2: hold row amount/balance_after correct', $holdRow && abs((float) $holdRow['amount'] - 8000.0) < 0.01 && abs((float) $holdRow['balance_after'] - 19000.0) < 0.01, json_encode($holdRow));
$wdRow = wd_row($W1);
check('D2: instrument SNAPSHOT stored on withdrawal', (string) $wdRow['account_number'] === $SECRET_ACC && (string) $wdRow['ifsc_code'] === $SECRET_IFSC);

$balAfter = api_call($EP . 'balance.php', array(), $otoken, 'GET');
capture($balAfter['raw']);
check('D3: pending_hold reported as 8000', abs((float) ($balAfter['json']['data']['pending_hold'] ?? -1) - 8000.0) < 0.01, $balAfter['raw']);
check('D3: available_balance already reflects the hold (19000)', abs((float) ($balAfter['json']['data']['available_balance'] ?? -1) - 19000.0) < 0.01, $balAfter['raw']);
check('D3: can_withdraw still true', ($balAfter['json']['data']['can_withdraw'] ?? false) === true, $balAfter['raw']);

/* The held money cannot be re-spent. */
$over = withdraw_req($otoken, 19001, $bankAccId);
capture($over['raw']);
check('D4: held money cannot be re-spent (422)', $over['http'] === 422, $over['raw']);
check('D4: insufficient error mentions available balance', strpos(strtolower($over['raw']), 'availab') !== false || strpos(strtolower($over['raw']), 'insufficient') !== false, $over['raw']);
check('D4: no second withdrawal row from the blocked attempt', (int) dbs("SELECT COUNT(*) FROM owner_withdrawals WHERE owner_id = ?", array($ownerIds[1])) === 1);

/* Owner App history + status detail (steps 7 & 9). */
$histW = api_call($EP . 'withdrawals.php?page=1&per_page=50', array(), $otoken, 'GET');
capture($histW['raw']);
$histItems = $histW['json']['data']['items'] ?? array();
check('D5: history lists the pending withdrawal', count($histItems) === 1 && (string) ($histItems[0]['status'] ?? '') === 'pending', $histW['raw']);
check('D5: history is masked', strpos($histW['raw'], $SECRET_ACC) === false && strpos($histW['raw'], '"account_number"') === false, $histW['raw']);

$stW = api_call($EP . 'withdrawal-status.php?id=' . $W1, array(), $otoken, 'GET');
capture($stW['raw']);
check('D5: status detail 200 + withdrawal.ledger.balance shape', ($stW['json']['data']['withdrawal']['id'] ?? 0) === $W1 && ($stW['json']['data']['ledger'] ?? null) !== null && ($stW['json']['data']['balance'] ?? null) !== null, $stW['raw']);
check('D5: status detail has the hold ledger row', (int) count($stW['json']['data']['ledger'] ?? array()) === 1 && ($stW['json']['data']['ledger'][0]['kind'] ?? '') === 'hold', $stW['raw']);
check('D5: status detail masked', strpos($stW['raw'], $SECRET_ACC) === false && strpos($stW['raw'], '"upi_id"') === false, $stW['raw']);

/* ═══ E. Double-submit / replay / race cannot double-spend (steps 8,39,40) ═══ */
/* Two SIMULTANEOUS requests for the full remaining balance (19000): the bank
   transaction is the double-tap of the app's submit button. Exactly one may
   win, the other must be rejected, and the balance can never go below zero. */
$race = spawn_race($otoken, 19000, 19000);
$codes = array();
$winId = 0;
foreach ($race as $c) {
    $http = (int) ($c['http'] ?? -1);
    $codes[] = $http;
    if ($http === 201 && isset($c['json']['data']['id'])) $winId = (int) $c['json']['data']['id'];
}
capture($race[0]['raw'] ?? '');
capture($race[1]['raw'] ?? '');
sort($codes);
check('E1: exactly one concurrent request wins (201)', $codes === array(201, 422), json_encode($codes));
check('E1: the rejected leg cannot overdraw (no negative balance)', abs(wallet_state($ownerIds[1])['bal']) < 0.01, json_encode(wallet_state($ownerIds[1])));
check('E1: exactly one new withdrawal row from the race', (int) dbs("SELECT COUNT(*) FROM owner_withdrawals WHERE owner_id = ?", array($ownerIds[1])) === 2, 'expected W1 + one race winner');
$W2 = $winId;
$createdWds[] = $W2;
check('E1: race winner is pending with one hold', $W2 > 0 && wd_status($W2) === 'pending' && count_kind($W2, 'hold') === 1, "winner={$W2}");

/* A serialised replay AFTER the balance is spent must be rejected. */
$replay = withdraw_req($otoken, 19000, $bankAccId);
capture($replay['raw']);
check('E2: serial replay of the full balance is rejected (422)', $replay['http'] === 422, $replay['raw']);
check('E2: replay created no third row', (int) dbs("SELECT COUNT(*) FROM owner_withdrawals WHERE owner_id = ?", array($ownerIds[1])) === 2);

/* ═══ I-a (owner cancel of the race winner): hold released, balance restored ═══ */
$cx = owner_cancel($otoken, $W2);
capture($cx['raw']);
check('I1: owner cancels the race-winning pending withdrawal 200', $cx['http'] === 200, $cx['raw']);
check('I1: status cancelled', wd_status($W2) === 'cancelled');
check('I1: exactly one release row', count_kind($W2, 'release') === 1, json_encode(ledger_kinds($W2)));
check('I1: balance restored to 19000', abs(wallet_state($ownerIds[1])['bal'] - 19000.0) < 0.01, json_encode(wallet_state($ownerIds[1])));
{
    $cx2 = owner_cancel($otoken, $W2);
    capture($cx2['raw']);
    check('I1: repeat owner cancel is rejected (409)', $cx2['http'] === 409, $cx2['raw']);
    check('I1: still exactly one release row', count_kind($W2, 'release') === 1);
}

/* ═══ F. Admin: find, masked detail, approve, complete (steps 11-17) ═══ */
$admList = admin_list($adminToken, array());
capture($admList['raw']);
check('F1: admin list 200', $admList['http'] === 200, $admList['raw']);
$admRows = $admList['json']['data']['withdrawals'] ?? array();
$found = find_withdrawal($admRows, $W1);
check('F1: admin can find the owner withdrawal', $found !== null, 'W1 not in admin list');
check('F1: admin list masks account/IFSC', strpos($admList['raw'], $SECRET_ACC) === false && strpos($admList['raw'], $SECRET_IFSC) === false && strpos($admList['raw'], '"account_number"') === false, $admList['raw']);

$admDetail = admin_list($adminToken, array('id' => $W1));
capture($admDetail['raw']);
$detail = $admDetail['json']['data'] ?? array();
check('F2: admin detail 200 + shape', ($detail['withdrawal']['id'] ?? 0) === $W1 && ($detail['owner'] ?? null) !== null && ($detail['payout_account'] ?? null) !== null && ($detail['owner_wallet'] ?? null) !== null && ($detail['ledger'] ?? null) !== null, $admDetail['raw']);
check('F2: admin detail payout account VERIFIED + masked', ($detail['payout_account']['is_verified'] ?? false) === true && ($detail['payout_account']['masked_account_number'] ?? '') === $expMaskAcc, $admDetail['raw']);
$wSnap = $detail['owner_wallet'] ?? array();
check('F2: admin detail wallet snapshot shows the hold (balance 19000 / earned 27000 / withdrawn 0)', abs((float) ($wSnap['balance'] ?? -1) - 19000.0) < 0.01 && abs((float) ($wSnap['total_earned'] ?? -1) - 27000.0) < 0.01 && abs((float) ($wSnap['total_withdrawn'] ?? -1)) < 0.01, json_encode($wSnap));
$ledTrail = $detail['ledger'] ?? array();
check('F2: admin detail ledger trail has the hold', (int) count($ledTrail) === 1 && ($ledTrail[0]['kind'] ?? '') === 'hold' && abs((float) ($ledTrail[0]['amount'] ?? -1) - 8000.0) < 0.01, json_encode($ledTrail));
check('F2: admin detail masks raw instrument', strpos($admDetail['raw'], $SECRET_ACC) === false && strpos($admDetail['raw'], $SECRET_IFSC) === false && strpos($admDetail['raw'], '"account_number"') === false, $admDetail['raw']);

/* Portal page + portal API surface the real run row (step 11). */
@unlink($jar);
portal_login($jar);
$page = portal_get($jar, $portalPage);
capture($page['raw']);
check('F3: admin portal page renders', $page['http'] === 200, (string) $page['http']);
check('F3: page carries the owner-withdrawals UI', strpos($page['raw'], 'Owner Withdrawal Requests') !== false, 'heading missing');
check('F3: page never carries the raw account number', strpos($page['raw'], $SECRET_ACC) === false, 'LEAK in page');
$sessList = portal_get($jar, $portalApi . '?owner_id=' . $ownerIds[1] . '&per_page=100&status=pending');
capture($sessList['raw']);
$sessRows = $sessList['json']['data']['withdrawals'] ?? array();
check('F3: portal API lists the pending withdrawal', find_withdrawal($sessRows, $W1) !== null, $sessList['raw']);
check('F3: portal API masks the instrument', strpos($sessList['raw'], $SECRET_ACC) === false && strpos($sessList['raw'], '"account_number"') === false, $sessList['raw']);

/* approve -> processing (no money moves yet). */
$apr = admin_action($adminToken, array('action' => 'approve', 'id' => $W1));
capture($apr['raw']);
check('F4: admin approve 200', $apr['http'] === 200, $apr['raw']);
check('F4: status now processing', wd_status($W1) === 'processing');
check('F4: approve did NOT move money (balance still 19000, one hold)', abs(wallet_state($ownerIds[1])['bal'] - 19000.0) < 0.01 && count_kind($W1, 'hold') === 1, json_encode(wallet_state($ownerIds[1])));

/* complete with reference id + remark. */
$refId = "NEFT-E2E-{$RUN}";
$cmpl = admin_action($adminToken, array('action' => 'complete', 'id' => $W1, 'reference_id' => $refId, 'admin_remark' => 'Payout sent via NEFT'));
capture($cmpl['raw']);
check('F5: admin complete 200', $cmpl['http'] === 200, $cmpl['raw']);
check('F5: status completed', wd_status($W1) === 'completed');
check('F5: exactly one debit ledger row', count_kind($W1, 'debit') === 1, json_encode(ledger_kinds($W1)));
check('F5: total_withdrawn incremented to 8000 ONLY', abs(wallet_state($ownerIds[1])['wd'] - 8000.0) < 0.01, json_encode(wallet_state($ownerIds[1])));
check('F5: balance UNCHANGED at 19000 (money left at hold time)', abs(wallet_state($ownerIds[1])['bal'] - 19000.0) < 0.01, json_encode(wallet_state($ownerIds[1])));

/* Replay complete must be rejected and must not double-pay. */
$cmpl2 = admin_action($adminToken, array('action' => 'complete', 'id' => $W1, 'reference_id' => $refId . '-REPLAY', 'admin_remark' => 'replay'));
capture($cmpl2['raw']);
check('F5: replayed complete 409', $cmpl2['http'] === 409, $cmpl2['raw']);
check('F5: still exactly one debit row / one completed', count_kind($W1, 'debit') === 1 && (int) dbs("SELECT COUNT(*) FROM owner_withdrawals WHERE id=? AND status='completed'", array($W1)) === 1);

/* Admin audit log (step 17). The helper prefixes the action with
   'owner_withdrawal_' (e.g. owner_withdrawal_complete). */
check('F6: audit: approve/process logged', log_count('owner_withdrawal_approve', $W1) + log_count('owner_withdrawal_process', $W1) >= 1, 'no audit row');
check('F6: audit: complete logged', log_count('owner_withdrawal_complete', $W1) >= 1, 'no audit row');
$completeDetail = log_details('owner_withdrawal_complete', $W1);
check('F6: audit: complete records the reference id', ($completeDetail['reference_id'] ?? '') === $refId, json_encode($completeDetail));
check('F6: audit: complete records balance_after', isset($completeDetail['balance_after']), json_encode($completeDetail));
check('F6: audit: complete records from->to (processing->completed)', ((string) ($completeDetail['from'] ?? '')) === 'processing' && ((string) ($completeDetail['to'] ?? '')) === 'completed', json_encode($completeDetail));

/* ═══ G. Owner refresh after admin completed (steps 18-21) ═════ */
$balRef = api_call($EP . 'balance.php', array(), $otoken, 'GET');
capture($balRef['raw']);
$dR = $balRef['json']['data'] ?? array();
check('G1: balance 19000 (== earned 27000 - withdrawn 8000)', abs((float) ($dR['balance'] ?? -1) - 19000.0) < 0.01, $balRef['raw']);
check('G1: available balance 19000', abs((float) ($dR['available_balance'] ?? -1) - 19000.0) < 0.01, $balRef['raw']);
check('G1: total_withdrawn 8000', abs((float) ($dR['total_withdrawn'] ?? -1) - 8000.0) < 0.01, $balRef['raw']);
check('G1: on-hold (pending_hold) 0 after completion', abs((float) ($dR['pending_hold'] ?? -1)) < 0.01, $balRef['raw']);

$ledRef = api_call($EP . 'ledger.php?page=1&per_page=100', array(), $otoken, 'GET');
capture($ledRef['raw']);
$ledAll = $ledRef['json']['data']['items'] ?? array();
check('G2: ledger contains credits, holds, releases, debit marker', (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id=?", array($ownerIds[1])) === (int) count($ledAll), 'ledger API count mismatch');
$kinds = array();
foreach ($ledAll as $r) { $kinds[$r['kind']] = ($kinds[$r['kind']] ?? 0) + 1; }
check('G2: ledger kinds == 3 credit + 2 hold + 1 release + 1 debit (at refresh)', ($kinds['credit'] ?? 0) === 3 && ($kinds['hold'] ?? 0) === 2 && ($kinds['release'] ?? 0) === 1 && ($kinds['debit'] ?? 0) === 1, json_encode($kinds));

$detRef = api_call($EP . 'withdrawal-status.php?id=' . $W1, array(), $otoken, 'GET');
capture($detRef['raw']);
$wDet = $detRef['json']['data']['withdrawal'] ?? array();
check('G3: withdrawal now completed', ($wDet['status'] ?? '') === 'completed', $detRef['raw']);
check('G3: reference id returned on detail', ($wDet['reference_id'] ?? '') === $refId, $detRef['raw']);
check('G3: admin remark returned on detail', ($wDet['admin_remark'] ?? '') === 'Payout sent via NEFT', $detRef['raw']);
check('G3: detail ledger = [hold, debit] for completed W1', array_column($detRef['json']['data']['ledger'] ?? array(), 'kind') === array('hold', 'debit'), $detRef['raw']);
check('G3: detail masked', strpos($detRef['raw'], $SECRET_ACC) === false && strpos($detRef['raw'], $SECRET_IFSC) === false, $detRef['raw']);

/* ═══ H. Negative flow: withdraw -> admin FAIL (steps 22-26) ═══ */
$rq3 = withdraw_req($otoken, 5000, $bankAccId);
capture($rq3['raw']);
check('H1: negative-flow withdraw 201', $rq3['http'] === 201, $rq3['raw']);
$W3 = (int) ($rq3['json']['data']['id'] ?? 0);
$createdWds[] = $W3;
check('H1: balance dropped to 14000 by hold', abs(wallet_state($ownerIds[1])['bal'] - 14000.0) < 0.01, json_encode(wallet_state($ownerIds[1])));

/* `fail` is only valid from `processing`, so the withdrawal is approved
   (money still on hold) before it is failed. */
$apr3 = admin_action($adminToken, array('action' => 'approve', 'id' => $W3));
capture($apr3['raw']);
check('H2: approve (to processing) 200 before fail', $apr3['http'] === 200, $apr3['raw']);
check('H2: money still on hold while processing (balance 14000)', abs(wallet_state($ownerIds[1])['bal'] - 14000.0) < 0.01, json_encode(wallet_state($ownerIds[1])));

$fail = admin_action($adminToken, array('action' => 'fail', 'id' => $W3, 'admin_remark' => 'Beneficiary account mismatch'));
capture($fail['raw']);
check('H3: admin fail 200', $fail['http'] === 200, $fail['raw']);
check('H3: status failed', wd_status($W3) === 'failed');
check('H3: exactly one release row after fail', count_kind($W3, 'release') === 1, json_encode(ledger_kinds($W3)));
check('H3: held amount released -> balance restored to 19000', abs(wallet_state($ownerIds[1])['bal'] - 19000.0) < 0.01, json_encode(wallet_state($ownerIds[1])));
check('H3: total_withdrawn UNCHANGED (8000)', abs(wallet_state($ownerIds[1])['wd'] - 8000.0) < 0.01, json_encode(wallet_state($ownerIds[1])));
$detFail = api_call($EP . 'withdrawal-status.php?id=' . $W3, array(), $otoken, 'GET');
capture($detFail['raw']);
check('H4: owner detail shows Failed + [hold, release] ledger', ($detFail['json']['data']['withdrawal']['status'] ?? '') === 'failed' && array_column($detFail['json']['data']['ledger'] ?? array(), 'kind') === array('hold', 'release'), $detFail['raw']);
$balAfterFail = api_call($EP . 'balance.php', array(), $otoken, 'GET');
capture($balAfterFail['raw']);
check('H4: available balance restored and withdrawable again', abs((float) ($balAfterFail['json']['data']['available_balance'] ?? -1) - 19000.0) < 0.01 && ($balAfterFail['json']['data']['can_withdraw'] ?? false) === true, $balAfterFail['raw']);

/* ═══ I (dedicated). Cancel flow: withdraw -> owner cancel (steps 28-32) ═══ */
$rq4 = withdraw_req($otoken, 3000, $bankAccId);
capture($rq4['raw']);
check('I2: cancel-flow withdraw 201', $rq4['http'] === 201, $rq4['raw']);
$W4 = (int) ($rq4['json']['data']['id'] ?? 0);
$createdWds[] = $W4;
check('I2: balance dropped to 16000 by hold', abs(wallet_state($ownerIds[1])['bal'] - 16000.0) < 0.01, json_encode(wallet_state($ownerIds[1])));
$cnc = owner_cancel($otoken, $W4);
capture($cnc['raw']);
check('I3: owner cancel 200 + balance restored to 19000', $cnc['http'] === 200 && abs((float) ($cnc['json']['data']['new_balance'] ?? -1) - 19000.0) < 0.01, $cnc['raw']);
check('I3: status cancelled', wd_status($W4) === 'cancelled');
check('I3: exactly one release ledger row', count_kind($W4, 'release') === 1, json_encode(ledger_kinds($W4)));
$detC = api_call($EP . 'withdrawal-status.php?id=' . $W4, array(), $otoken, 'GET');
capture($detC['raw']);
check('I4: owner detail shows Cancelled + release row', ($detC['json']['data']['withdrawal']['status'] ?? '') === 'cancelled' && array_column($detC['json']['data']['ledger'] ?? array(), 'kind') === array('hold', 'release'), $detC['raw']);
$cnc2 = owner_cancel($otoken, $W4);
capture($cnc2['raw']);
check('I4: repeat owner cancel is 409', $cnc2['http'] === 409, $cnc2['raw']);

/* ═══ J. Security (steps 33-40) ══════════════════════════════ */
/* J1: unverified owner cannot withdraw even with balance. */
set_wallet($ownerIds[3], 1000, 1000, 0);
$balU = api_call($EP . 'balance.php', array(), $otokenU, 'GET');
capture($balU['raw']);
check('J1: unverified owner can READ balance', ($balU['json']['data']['is_verified'] ?? null) === false, $balU['raw']);
$wdU = withdraw_req($otokenU, 500, 0);
capture($wdU['raw']);
check('J1: unverified owner withdraw 403', $wdU['http'] === 403, $wdU['raw']);
check('J1: no hold row created for unverified rejection', (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id = ? AND source='withdrawal'", array($ownerIds[3])) === 0);

/* J2 + J3: invalid amounts + insufficient -> 422, none move money. */
$wdBefore = (int) dbs("SELECT COUNT(*) FROM owner_withdrawals WHERE owner_id=?", array($ownerIds[1]));
foreach (array(0 => 'zero', -1 => 'negative', 50 => 'below-min', 1000001 => 'above-max') as $amt => $label) {
    $r = withdraw_req($otoken, $amt, $bankAccId);
    capture($r['raw']);
    check("J2: invalid amount ({$label}) 422", $r['http'] === 422, $r['raw']);
}
foreach (array('abc' => 'non-numeric') as $amt => $label) {
    $r = withdraw_req($otoken, $amt, $bankAccId);
    capture($r['raw']);
    check("J2: invalid amount ({$label}) 422", $r['http'] === 422, $r['raw']);
}
$insuf = withdraw_req($otoken, 99999, $bankAccId);
capture($insuf['raw']);
check('J3: insufficient balance 422', $insuf['http'] === 422, $insuf['raw']);
check('J3: rejected attempts created no withdrawal rows', (int) dbs("SELECT COUNT(*) FROM owner_withdrawals WHERE owner_id=?", array($ownerIds[1])) === $wdBefore);
check('J3: balance untouched by rejects (19000)', abs(wallet_state($ownerIds[1])['bal'] - 19000.0) < 0.01);

/* J4: non-owner (student) JWT is blocked on every owner endpoint. */
foreach (array(
    'balance.php' => 'GET', 'ledger.php' => 'GET', 'withdrawals.php' => 'GET',
    'payout-accounts.php' => 'GET', 'withdrawal-status.php?id=' . $W1 => 'GET',
) as $end => $m) {
    $r = api_call($EP . $end, array(), $stoken, $m);
    capture($r['raw']);
    $code = strpos($end, 'status.php') !== false ? 403 : 403;
    check("J4: student blocked on {$end} (403)", $r['http'] === $code, $r['raw']);
}
$stuWd = withdraw_req($stoken, 100, 0);
capture($stuWd['raw']);
check('J4: student withdraw 403', $stuWd['http'] === 403, $stuWd['raw']);
$stuCan = owner_cancel($stoken, $W1);
capture($stuCan['raw']);
check('J4: student cancel of owner withdrawal 403/404', in_array($stuCan['http'], array(403, 404), true), $stuCan['raw']);

/* J5: another owner cannot read / cancel / spend the first owner's money. */
$accB = add_account($otokenB, array(
    'method' => 'bank', 'bank_name' => 'ICICI Bank', 'account_holder' => 'P4 Owner2',
    'account_number' => $SECRET2_ACC, 'ifsc_code' => $SECRET_IFSC,
));
capture($accB['raw']);
check('J5: second owner can add their own account', $accB['http'] === 201, $accB['raw']);
$createdAccs[] = (int) ($accB['json']['data']['id'] ?? 0);
$listB = api_call($EP . 'payout-accounts.php', array(), $otokenB, 'GET');
capture($listB['raw']);
$accsB = $listB['json']['data']['accounts'] ?? array();
check('J5: second owner list is scoped (sees ONLY own account)', count($accsB) === 1 && (int) ($accsB[0]['id'] ?? 0) === (int) ($accB['json']['data']['id'] ?? 0), $listB['raw']);
$readA = api_call($EP . 'withdrawal-status.php?id=' . $W1, array(), $otokenB, 'GET');
capture($readA['raw']);
check('J5: other owner cannot read first owner withdrawal (404)', $readA['http'] === 404, $readA['raw']);
$canA = owner_cancel($otokenB, $W1);
capture($canA['raw']);
check('J5: other owner cannot cancel first owner withdrawal (404)', $canA['http'] === 404, $canA['raw']);
$useA = withdraw_req($otokenB, 100, $bankAccId);
capture($useA['raw']);
check('J5: other owner cannot withdraw to first owner account (422/404)', in_array($useA['http'], array(422, 404), true), $useA['raw']);

/* J6 + 38: every response collected this run is clean of sensitive values. */
$leak1 = false;
$leak2 = false;
foreach ($allRaw as $raw) {
    if (strpos($raw, $SECRET_ACC) !== false || strpos($raw, $SECRET_IFSC) !== false || strpos($raw, $SECRET_UPI) !== false) { $leak1 = true; }
    if (strpos($raw, '"account_number"') !== false || strpos($raw, '"upi_id"') !== false || strpos($raw, '"ifsc_code"') !== false) { $leak2 = true; }
}
check('J6: NO response body in the whole run leaked a raw account/UPI/IFSC', !$leak1, count($allRaw) . ' response bodies scanned');
check('J6: NO response body exposed the raw instrument JSON keys', !$leak2);

/* J7 = E (replay/race) and J8 = K. covered in E + K below. */

/* ═══ Ownership reconciliation for ownerA (steps 19-20 math) ═══ */
$wFin = wallet_state($ownerIds[1]);
check('K0: ownerA final balance == earned - withdrawn (19000 == 27000 - 8000)', abs($wFin['bal'] - ($wFin['earned'] - $wFin['wd'])) < 0.01 && abs($wFin['bal'] - 19000.0) < 0.01, json_encode($wFin));
$tail = (float) dbs("SELECT balance_after FROM owner_ledger WHERE owner_id=? ORDER BY id DESC LIMIT 1", array($ownerIds[1]));
check('K0: ledger chain tail == wallet balance (19000)', abs($tail - 19000.0) < 0.01, "tail={$tail}");
$openHolds = (float) dbs("SELECT COALESCE(SUM(amount),0) FROM owner_withdrawals WHERE owner_id=? AND status IN ('pending','processing')", array($ownerIds[1]));
check('K0: pending_hold is 0 (all requests terminal)', abs($openHolds) < 0.01, "open={$openHolds}");

/* ═══ K. GLOBAL reconciliation + orphan audit (database, whole platform) ═══ */
function ledger_implied_balance(PDO $pdo, int $ownerId): array {
    $st = $pdo->prepare("SELECT kind, source, amount, balance_after FROM owner_ledger WHERE owner_id = ? ORDER BY id");
    $st->execute(array($ownerId));
    $rows = $st->fetchAll();
    $bal = 0.0; $bad = false;
    foreach ($rows as $r) {
        $kind  = (string) $r['kind'];
        $src   = (string) $r['source'];
        $amt   = round((float) $r['amount'], 2);
        $after = round((float) $r['balance_after'], 2);
        if ($kind === 'credit' || $kind === 'release') { $delta = $amt; }
        elseif ($kind === 'hold') { $delta = -$amt; }
        elseif ($kind === 'debit') { $delta = ($src === 'withdrawal') ? 0.0 : -$amt; }
        else { $bad = true; continue; }
        $bal = round($bal + $delta, 2);
        if (abs($bal - $after) > 0.01) { $bad = true; }
    }
    return array('implied' => $bal, 'bad' => $bad, 'rows' => count($rows));
}

$orphanWallets = (int) dbs("SELECT COUNT(*) FROM owner_wallets w LEFT JOIN users u ON u.id = w.owner_id WHERE u.id IS NULL");
$orphanWd      = (int) dbs("SELECT COUNT(*) FROM owner_withdrawals w LEFT JOIN users u ON u.id = w.owner_id WHERE u.id IS NULL");
$orphanAcc     = (int) dbs("SELECT COUNT(*) FROM owner_payout_accounts a LEFT JOIN users u ON u.id = a.owner_id WHERE u.id IS NULL");
$orphanLed     = (int) dbs("SELECT COUNT(*) FROM owner_ledger l LEFT JOIN users u ON u.id = l.owner_id WHERE u.id IS NULL");
$orphanWdAcc   = (int) dbs("SELECT COUNT(*) FROM owner_withdrawals w LEFT JOIN owner_payout_accounts a ON a.id = w.payout_account_id WHERE w.payout_account_id IS NOT NULL AND a.id IS NULL");
check('K1: no orphan owner_wallets', $orphanWallets === 0, "orphans={$orphanWallets}");
check('K1: no orphan owner_withdrawals', $orphanWd === 0, "orphans={$orphanWd}");
check('K1: no orphan owner_payout_accounts', $orphanAcc === 0, "orphans={$orphanAcc}");
check('K1: no orphan owner_ledger rows', $orphanLed === 0, "orphans={$orphanLed}");
check('K1: no withdrawal points at a missing payout account', $orphanWdAcc === 0, "mismatch={$orphanWdAcc}");

/* Per-wallet ledger chain == cached balance (only wallets WITH ledger rows). */
$walletIds = dbq("SELECT DISTINCT owner_id FROM owner_ledger")->fetchAll();
$chainBad = 0; $chainTotal = 0;
foreach ($walletIds as $w) {
    $oid = (int) $w['owner_id'];
    $res = ledger_implied_balance($pdo, $oid);
    $chainTotal++;
    if ($res['bad'] || abs($res['implied'] - (float) dbs("SELECT balance FROM owner_wallets WHERE owner_id=?", array($oid))) > 0.01) $chainBad++;
}
check('K2: every wallet with a ledger reconciles (chain == cached balance)', $chainBad === 0, "violations={$chainBad}/{$chainTotal}");

/* total_withdrawn == sum of completed withdrawals (per owner). */
$wdMismatch = (int) dbs("
    SELECT COUNT(*) FROM owner_wallets w
    LEFT JOIN (SELECT owner_id, COALESCE(SUM(amount),0) AS paid FROM owner_withdrawals WHERE status='completed' GROUP BY owner_id) x ON x.owner_id = w.owner_id
    WHERE abs(w.total_withdrawn - COALESCE(x.paid,0)) > 0.01
");
check('K3: every wallet total_withdrawn == sum of its completed withdrawals', $wdMismatch === 0, "mismatches={$wdMismatch}");

/* ═══ Teardown ══════════════════════════════════════════════ */
$in        = implode(',', array_map('intval', $ownerIds));
$bankAccIn = implode(',', array_map('intval', array_filter($createdAccs)));
$wdInList  = implode(',', array_map('intval', array_filter($createdWds)));
dbq("ALTER TABLE owner_ledger DISABLE TRIGGER trg_owner_ledger_no_update");
try {
    /* Admin audit rows FIRST, while the target ids still resolve. */
    if ($wdInList !== '')  dbq("DELETE FROM admin_logs WHERE target_type = 'owner_withdrawal' AND target_id IN ({$wdInList})");
    if ($bankAccIn !== '') dbq("DELETE FROM admin_logs WHERE target_type = 'owner_payout_account' AND target_id IN ({$bankAccIn})");
    dbq("DELETE FROM owner_ledger WHERE owner_id IN ({$in})");
    dbq("DELETE FROM owner_withdrawals WHERE owner_id IN ({$in})");
    dbq("DELETE FROM owner_payout_accounts WHERE owner_id IN ({$in})");
    dbq("DELETE FROM owner_wallets WHERE owner_id IN ({$in})");
    dbq("DELETE FROM rent_installments WHERE tenancy_id = ?", array($tenancyId));
    dbq("DELETE FROM tenancy_settlements WHERE tenancy_id = ?", array($tenancyId));
    dbq("DELETE FROM payment_extensions WHERE tenancy_id = ?", array($tenancyId));
    dbq("DELETE FROM tenancies WHERE id = ?", array($tenancyId));
    dbq("DELETE FROM payments WHERE transaction_id = ?", array($gpid));
    dbq("DELETE FROM payment_orders WHERE gateway_payment_id = ?", array($gpid));
    dbq("DELETE FROM bookings WHERE id = ?", array($bookingId));
    dbq("DELETE FROM notifications WHERE user_id IN ({$in})");
    dbq("DELETE FROM owner_reminder_config WHERE owner_id IN ({$in})");
    dbq("DELETE FROM properties WHERE id = ?", array($propertyId));
    dbq("DELETE FROM jwt_tokens WHERE user_id IN ({$in})");
    dbq("DELETE FROM users WHERE id IN ({$in})");
} finally {
    dbq("ALTER TABLE owner_ledger ENABLE TRIGGER trg_owner_ledger_no_update");
}
@unlink($jar);

/* ═══ L. Zero residue + the global audit re-runs clean ══════ */
check('L1: append-only trigger re-enabled', (int) dbs("SELECT count(*) FROM pg_trigger WHERE tgname = 'trg_owner_ledger_no_update' AND tgenabled = 'O'") === 1);
check('L1: no test users remain', (int) dbs("SELECT COUNT(*) FROM users WHERE id IN ({$in})") === 0);
check('L1: no test emails remain', (int) dbs("SELECT COUNT(*) FROM users WHERE email LIKE 'p4%@test.com'") === 0);
check('L1: owner_ledger rows for test owners are gone', (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id IN ({$in})") === 0);
check('L1: owner_withdrawals for test owners are gone', (int) dbs("SELECT COUNT(*) FROM owner_withdrawals WHERE owner_id IN ({$in})") === 0);
check('L1: owner_payout_accounts for test owners are gone', (int) dbs("SELECT COUNT(*) FROM owner_payout_accounts WHERE owner_id IN ({$in})") === 0);
check('L1: owner_wallets for test owners are gone', (int) dbs("SELECT COUNT(*) FROM owner_wallets WHERE owner_id IN ({$in})") === 0);
check('L1: tenancy/payment chain gone', (int) dbs("SELECT COUNT(*) FROM tenancies WHERE id=?", array($tenancyId)) === 0
    && (int) dbs("SELECT COUNT(*) FROM payment_orders WHERE gateway_payment_id=?", array($gpid)) === 0
    && (int) dbs("SELECT COUNT(*) FROM bookings WHERE id=?", array($bookingId)) === 0
    && (int) dbs("SELECT COUNT(*) FROM properties WHERE id=?", array($propertyId)) === 0);

$orphanWallets2 = (int) dbs("SELECT COUNT(*) FROM owner_wallets w LEFT JOIN users u ON u.id = w.owner_id WHERE u.id IS NULL");
$orphanWd2      = (int) dbs("SELECT COUNT(*) FROM owner_withdrawals w LEFT JOIN users u ON u.id = w.owner_id WHERE u.id IS NULL");
$orphanLed2     = (int) dbs("SELECT COUNT(*) FROM owner_ledger l LEFT JOIN users u ON u.id = l.owner_id WHERE u.id IS NULL");
check('L2: global orphan audit still clean after teardown', ($orphanWallets2 + $orphanWd2 + $orphanLed2) === 0, "w={$orphanWallets2} wd={$orphanWd2} led={$orphanLed2}");

echo "CENSUS: owner_wallets=" . dbs("SELECT COUNT(*) FROM owner_wallets")
    . " owner_withdrawals=" . dbs("SELECT COUNT(*) FROM owner_withdrawals")
    . " owner_payout_accounts=" . dbs("SELECT COUNT(*) FROM owner_payout_accounts")
    . " owner_ledger=" . dbs("SELECT COUNT(*) FROM owner_ledger") . "\n";

} finally {
    /* Restore the rate-limit settings we lifted. */
    if ($origRate === null) dbq("DELETE FROM platform_settings WHERE setting_key = 'owner_withdrawal_requests_per_hour'");
    else dbq("UPDATE platform_settings SET setting_value = ? WHERE setting_key = 'owner_withdrawal_requests_per_hour'", array($origRate));
    if ($origCool === null) dbq("DELETE FROM platform_settings WHERE setting_key = 'owner_withdrawal_cooldown_seconds'");
    else dbq("UPDATE platform_settings SET setting_value = ? WHERE setting_key = 'owner_withdrawal_cooldown_seconds'", array($origCool));
    /* Safety net for a fatal mid-run: purge any rows this run created. */
    if ($ownerIds !== array()) {
        $in = implode(',', array_map('intval', $ownerIds));
        dbq("ALTER TABLE owner_ledger DISABLE TRIGGER trg_owner_ledger_no_update");
        try {
            dbq("DELETE FROM owner_ledger WHERE owner_id IN ({$in})");
            dbq("DELETE FROM owner_withdrawals WHERE owner_id IN ({$in})");
            dbq("DELETE FROM owner_payout_accounts WHERE owner_id IN ({$in})");
            dbq("DELETE FROM owner_wallets WHERE owner_id IN ({$in})");
            dbq("DELETE FROM jwt_tokens WHERE user_id IN ({$in})");
            dbq("DELETE FROM users WHERE id IN ({$in})");
        } catch (Throwable $e) { /* best-effort */ }
        dbq("ALTER TABLE owner_ledger ENABLE TRIGGER trg_owner_ledger_no_update");
    }
}

echo "========================================================================\n";
echo "RESULT: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
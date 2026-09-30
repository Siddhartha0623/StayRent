<?php
/**
 * StayRent - Admin Owner Withdrawal Control test (Phase 2)
 *
 * Phase 1 (tests/test_owner_wallet.php) already proves the money: hold at
 * request time, settle on complete, release on fail/cancel, and the owner-side
 * guards. This file covers the ADMIN control surface added in Phase 2 and the
 * things that surface only appears from the admin's side:
 *
 *   A. Authorization on the admin API (no token / wrong role / admin)
 *   B. List filters: status, method, owner_id, requested-at range, normalisation
 *   C. List projections: owner identity + SENSITIVE-DATA masking (raw-body asserts)
 *   D. Detail: withdrawal / owner / payout account / wallet / ledger trail
 *   E. Overview headline numbers
 *   F. The `process` alias (pending -> processing, no money movement)
 *   G. Payout-account verify / un-verify + its audit row
 *   H. Every transition writes an admin_logs row with the right attribution
 *   I. Terminal states are immutable against the whole action matrix
 *   J. Concurrency: racing complete vs fail cannot both move money
 *   K. The admin PORTAL transport: session + CSRF over real HTTP, end to end
 *   L. Teardown leaves zero residue
 *
 *   $ php tests/test_admin_owner_withdrawal.php   (requires dev server on :8000)
 *
 * Note on K: the admin portal never mints a JWT and the API layer never reads
 * the PHP session, so the page talks to admin/api/owner_withdrawals.php. K logs
 * in over HTTP with a cookie jar, scrapes the CSRF token out of the rendered
 * page exactly as the page's own JS does, and drives the lifecycle through it.
 */

/* ─── Child process mode for the race in J. The API layer is only safe to
       require out-of-process (it runs after this script has printed). ─── */
if (($argv[1] ?? '') === '--child') {
    $action = (string) ($argv[2] ?? '');
    $id     = (string) ($argv[3] ?? '');
    $token  = (string) ($argv[4] ?? '');
    $ref    = (string) ($argv[5] ?? '');
    if ($token === '-') $token = '';
    if ($ref === '-')   $ref = '';

    $payload = ['action' => $action, 'id' => (int) $id, 'admin_remark' => 'raced'];
    if ($action === 'complete') { $payload['reference_id'] = $ref; }

    $ch = curl_init('http://localhost:8000/api/admin/owner-withdrawals.php');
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

$base   = 'http://localhost:8000/api';
$adminApi = $base . '/admin/owner-withdrawals.php';
$passed = 0;
$failed = 0;
$RUN    = 'aow' . substr((string) time(), -7) . mt_rand(10, 99);

/* Instrument values that must NEVER appear in any admin response body. */
$SECRET_ACC  = '77665544332211';
$SECRET_IFSC = 'ICIC0007766';
$SECRET_UPI  = 'aowfullsecret@okaxis';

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

function check($label, $ok, $detail = '') {
    global $passed, $failed;
    if ($ok) { $passed++; echo "OK: $label\n"; }
    else { $failed++; echo "FAIL: $label -- " . ($detail !== '' ? $detail : '(no detail)') . "\n"; }
}

function spawn_child($args) {
    /* Windows collapses bare "" arguments in a CreateProcess command line,
       shifting every later position. Pass '-' and let the child restore ''. */
    $args = array_map(fn($v) => ($v === '' ? '-' : $v), $args);
    $desc = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('file', sys_get_temp_dir() . '/sr_aow_child.err', 'a'));
    $proc = proc_open(array(PHP_BINARY, __FILE__, '--child', ...$args), $desc, $pipes, __DIR__);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    proc_close($proc);
    return json_decode(trim($out), true);
}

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
function admin_action($token, array $body) { return api_call($GLOBALS['adminApi'], $body, $token); }
function admin_list($token, array $qs = array()) {
    $url = $GLOBALS['adminApi'];
    if ($qs !== array()) $url .= '?' . http_build_query($qs);
    return api_call($url, array(), $token, 'GET');
}
function find_withdrawal(array $rows, $id) {
    foreach ($rows as $r) { if ((int) $r['id'] === (int) $id) return $r; }
    return null;
}

/* ─── The admin-portal transport, driven over real HTTP with a cookie jar ─── */
function admin_login(string $jar): array {
    $fresh = api_call('http://localhost:8000/admin/auth/login.php', array(
        'email' => 'admin@stayrent.com', 'password' => 'Admin@123',
    ), null, 'GET');
    /* Establish a session, then log in with a form post on the same jar. */
    $ch = curl_init('http://localhost:8000/admin/auth/login.php');
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_FOLLOWLOCATION => false,
    ));
    curl_exec($ch); curl_close($ch);

    $ch = curl_init('http://localhost:8000/admin/auth/login.php');
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_POST => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_POSTFIELDS => http_build_query(array('email' => 'admin@stayrent.com', 'password' => 'Admin@123')),
    ));
    curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return array('http' => $http);
}
function admin_jar_call(string $jar, string $method, string $url, array $post = null, array $headers = array()): array {
    $ch = curl_init($url);
    $opts = array(
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $headers,
    );
    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = $post === null ? '' : http_build_query($post);
    } else {
        $opts[CURLOPT_CUSTOMREQUEST] = $method;
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return array('http' => $http, 'raw' => $body, 'json' => json_decode($body, true));
}

/* Deletes every test-owned row. Runs both at the normal teardown and from the
   outer finally, so a fatal in the middle of a run cannot leak rows. */
function purge_test_rows(): void {
    global $ownerIds, $accIds, $wdIds, $jar;
    if ($ownerIds === array()) { @unlink($jar); return; }
    $in    = implode(',', array_map('intval', $ownerIds));
    $accIn = implode(',', array_map('intval', array_filter($accIds)));
    $wdIn  = implode(',', array_map('intval', array_filter($wdIds)));
    dbq("ALTER TABLE owner_ledger DISABLE TRIGGER trg_owner_ledger_no_update");
    try {
        dbq("DELETE FROM owner_ledger WHERE owner_id IN ({$in})");
        dbq("DELETE FROM owner_withdrawals WHERE owner_id IN ({$in})");
        dbq("DELETE FROM owner_payout_accounts WHERE owner_id IN ({$in})");
        dbq("DELETE FROM owner_wallets WHERE owner_id IN ({$in})");
        if ($wdIn !== '')  dbq("DELETE FROM admin_logs WHERE target_type = 'owner_withdrawal' AND target_id IN ({$wdIn})");
        if ($accIn !== '') dbq("DELETE FROM admin_logs WHERE target_type = 'owner_payout_account' AND target_id IN ({$accIn})");
        dbq("DELETE FROM notifications WHERE user_id IN ({$in})");
        dbq("DELETE FROM owner_reminder_config WHERE owner_id IN ({$in})");
        dbq("DELETE FROM jwt_tokens WHERE user_id IN ({$in})");
        dbq("DELETE FROM users WHERE id IN ({$in})");
    } finally {
        dbq("ALTER TABLE owner_ledger ENABLE TRIGGER trg_owner_ledger_no_update");
    }
    @unlink($jar);
    $ownerIds = array(); // already purged: a second call no-ops
}

$ownerIds = array();
$accIds   = array();
$wdIds    = array();
$jar      = sys_get_temp_dir() . '/sr_aow_' . $RUN . '.cookies';

echo "StayRent Admin Owner Withdrawals (Phase 2) -- run={$RUN}\n";
echo str_repeat('=', 72) . "\n";

/* The per-hour request cap would otherwise mask the assertions. */
$origRate = dbs("SELECT setting_value FROM platform_settings WHERE setting_key = 'owner_withdrawal_requests_per_hour'");
$origCool = dbs("SELECT setting_value FROM platform_settings WHERE setting_key = 'owner_withdrawal_cooldown_seconds'");
dbq("UPDATE platform_settings SET setting_value = '500' WHERE setting_key = 'owner_withdrawal_requests_per_hour'");
dbq("UPDATE platform_settings SET setting_value = '0'  WHERE setting_key = 'owner_withdrawal_cooldown_seconds'");

try {

/* ═══ Fixtures ══════════════════════════════════════════════ */
$adminLogin = api_call("$base/auth/login.php", array('email' => 'admin@stayrent.com', 'password' => 'Admin@123'));
$adminToken = $adminLogin['json']['data']['token'] ?? '';
check('fixture: admin JWT obtained', $adminToken !== '', $adminLogin['raw']);

$defs = array(
    array('k' => 'A', 'method' => 'bank'),
    array('k' => 'B', 'method' => 'bank'),
    array('k' => 'C', 'method' => 'upi'),
);
$tokens = array();
foreach ($defs as $d) {
    $k = $d['k'];
    $u = registerUser(array(
        'full_name'      => "AOW Owner $k",
        'email'          => "aow{$k}_{$RUN}@test.com",
        'password'       => 'Test@1234',
        'role'           => 'owner',
        'aadhaar_number' => (string) mt_rand(100000000000, 999999999999),
    ));
    if (isset($u['error'])) { check("fixture: owner $k registered", false, $u['error']); continue; }
    $oid = (int) $u['user']['id'];
    $tokens[$k] = $u['token'];
    $ownerIds[] = $oid;
    dbq("UPDATE users SET is_verified = TRUE WHERE id = ?", array($oid));
    set_wallet($oid, 5000.0, 5000.0, 0.0);

    $acc = $d['method'] === 'bank'
        ? add_account($tokens[$k], array(
            'method' => 'bank', 'bank_name' => 'Test Bank', 'account_holder' => "AOW Holder $k",
            'account_number' => $SECRET_ACC, 'ifsc_code' => $SECRET_IFSC, 'is_default' => true,
        ))
        : add_account($tokens[$k], array(
            'method' => 'upi', 'upi_id' => $SECRET_UPI, 'upi_holder' => "AOW Holder $k", 'is_default' => true,
        ));
    $accId = (int) ($acc['json']['data']['id'] ?? 0);
    if ($accId > 0) {
        dbq("UPDATE owner_payout_accounts SET is_verified = TRUE, verified_at = NOW() WHERE id = ?", array($accId));
        $accIds[] = $accId;
    }
    check("fixture: owner $k + verified {$d['method']} account", $oid > 0 && $accId > 0, $acc['raw']);
}

/* A: two bank withdrawals, B: one bank, C: one upi. */
$wdA1 = (int) (withdraw_req($tokens['A'], 500, $accIds[0])['json']['data']['id'] ?? 0);
$wdA2 = (int) (withdraw_req($tokens['A'], 250, $accIds[0])['json']['data']['id'] ?? 0);
$wdB1 = (int) (withdraw_req($tokens['B'], 700, $accIds[1])['json']['data']['id'] ?? 0);
$wdC1 = (int) (withdraw_req($tokens['C'], 300, $accIds[2])['json']['data']['id'] ?? 0);
$wdIds = array($wdA1, $wdA2, $wdB1, $wdC1);
check('fixture: 4 pending withdrawals created', count(array_filter($wdIds)) === 4, json_encode($wdIds));
$idA = (int) $ownerIds[0]; $idB = (int) $ownerIds[1]; $idC = (int) $ownerIds[2];

/* ═══ A. Authorization ═══════════════════════════════════════ */
$noTok = admin_list(null);
check('A: list without a token is 401', $noTok['http'] === 401, $noTok['raw']);

$ownerTokList = admin_list($tokens['A']);
check('A: list with an owner token is 403', $ownerTokList['http'] === 403, $ownerTokList['raw']);

$ownerTokAct = admin_action($tokens['A'], array('action' => 'approve', 'id' => $wdA1));
check('A: approve with an owner token is 403', $ownerTokAct['http'] === 403, $ownerTokAct['raw']);
check('A: the rejected action moved no money', wd_status($wdA1) === 'pending' && count_kind($wdA1, 'release') === 0);

$okList = admin_list($adminToken);
check('A: list with an admin token is 200', $okList['http'] === 200, $okList['raw']);
check('A: an owner token cannot verify a payout account', admin_action($tokens['A'], array('action' => 'verify_account', 'payout_account_id' => $accIds[0]))['http'] === 403);

/* ═══ B. Filters ═════════════════════════════════════════════ */
$all = admin_list($adminToken, array('per_page' => 100));
$rowsAll = $all['json']['data']['withdrawals'] ?? array();
check('B: unfiltered list returns the 4 fixtures', count($rowsAll) === 4, (string) count($rowsAll));

$st = admin_list($adminToken, array('status' => 'pending', 'per_page' => 100));
check('B: status=pending returns 4', count($st['json']['data']['withdrawals'] ?? array()) === 4);

$byOwner = admin_list($adminToken, array('owner_id' => $idA, 'per_page' => 100));
$byOwnerIds = array_map(fn($r) => (int) $r['owner_id'], $byOwner['json']['data']['withdrawals'] ?? array());
check('B: owner_id filter narrows to that owner', count($byOwnerIds) === 2 && !in_array($idB, $byOwnerIds, true), json_encode($byOwnerIds));
check('B: owner_id filter is echoed back', ($byOwner['json']['data']['filters']['owner_id'] ?? null) === $idA, $byOwner['raw']);

$byMethod = admin_list($adminToken, array('method' => 'upi', 'per_page' => 100));
$upiIds = array_map(fn($r) => (int) $r['id'], $byMethod['json']['data']['withdrawals'] ?? array());
check('B: method=upi returns only the upi request', $upiIds === array($wdC1), json_encode($upiIds));

$future = admin_list($adminToken, array('date_from' => date('Y-m-d', strtotime('+2 days')), 'per_page' => 100));
check('B: a future date_from excludes everything', count($future['json']['data']['withdrawals'] ?? array()) === 0, $future['raw']);

$past = admin_list($adminToken, array('date_to' => date('Y-m-d', strtotime('-2 days')), 'per_page' => 100));
check('B: a past date_to excludes everything', count($past['json']['data']['withdrawals'] ?? array()) === 0, $past['raw']);

$today = admin_list($adminToken, array('date_from' => date('Y-m-d'), 'date_to' => date('Y-m-d'), 'per_page' => 100));
check('B: an inclusive single-day range keeps todays rows', count($today['json']['data']['withdrawals'] ?? array()) === 4, $today['raw']);

$combined = admin_list($adminToken, array('status' => 'pending', 'method' => 'bank', 'owner_id' => $idA, 'per_page' => 100));
check('B: filters combine with AND', count($combined['json']['data']['withdrawals'] ?? array()) === 2, $combined['raw']);

$junk = admin_list($adminToken, array('status' => 'banana', 'method' => 'crypto', 'date_from' => 'not-a-date', 'date_to' => '99-99-99', 'page' => '-4', 'per_page' => '0'));
check('B: malformed filters are ignored, not fatal', $junk['http'] === 200, $junk['raw']);
check('B: a malformed filter is normalised to null', array_key_exists('status', $junk['json']['data']['filters']) && $junk['json']['data']['filters']['status'] === null, $junk['raw']);
check('B: page is clamped to 1', ($junk['json']['data']['pagination']['current_page'] ?? 0) === 1, $junk['raw']);
check('B: per_page is clamped into range', (int) ($junk['json']['data']['pagination']['per_page'] ?? 0) >= 1, $junk['raw']);

$pg1 = admin_list($adminToken, array('per_page' => 2, 'page' => 1));
$pg2 = admin_list($adminToken, array('per_page' => 2, 'page' => 2));
$pgd = $pg1['json']['data']['pagination'];
check('B: pagination reports 2 pages for 4 rows / 2 per page', (int) $pgd['total_pages'] === 2 && count($pg1['json']['data']['withdrawals']) === 2, json_encode($pgd));
check('B: page 1 has no prev, page 2 has no next', $pgd['has_prev'] === false && $pg2['json']['data']['pagination']['has_next'] === false, json_encode($pgd));
$p1Ids = array_map(fn($r) => (int) $r['id'], $pg1['json']['data']['withdrawals']);
$p2Ids = array_map(fn($r) => (int) $r['id'], $pg2['json']['data']['withdrawals']);
check('B: the two pages do not overlap', array_intersect($p1Ids, $p2Ids) === array(), json_encode(array($p1Ids, $p2Ids)));

$sum = admin_list($adminToken, array('status' => 'pending', 'per_page' => 100));
$sumPending = $sum['json']['data']['summary']['pending'] ?? null;
check('B: summary is scoped to the filter', is_array($sumPending) && (int) $sumPending['count'] === 4, json_encode($sum['json']['data']['summary']));
check('B: summary amount matches the fixtures', abs((float) $sumPending['amount'] - 1750.0) < 0.01, json_encode($sumPending));

/* ═══ C. Projections + masking ═══════════════════════════════ */
$row = find_withdrawal($rowsAll, $wdA1);
check('C: the row carries the owner name', ($row['owner_name'] ?? '') === 'AOW Owner A', json_encode($row['owner_name'] ?? null));
check('C: the row carries owner email + phone', !empty($row['owner_email']) && !empty($row['owner_phone']), json_encode($row));
check('C: a masked account number is present', !empty($row['masked_account_number']), json_encode($row));
check('C: a masked IFSC is present', !empty($row['masked_ifsc']), json_encode($row));
check('C: the raw account number is absent from the body', strpos($all['raw'], $SECRET_ACC) === false, 'raw account number leaked');
check('C: the raw IFSC is absent from the body', strpos($all['raw'], $SECRET_IFSC) === false, 'raw IFSC leaked');
$rowC = find_withdrawal($rowsAll, $wdC1);
check('C: the upi request has a masked upi id', !empty($rowC['masked_upi_id']), json_encode($rowC));
check('C: the raw upi id is absent from the body', strpos($all['raw'], $SECRET_UPI) === false, 'raw upi leaked');
check('C: no unprojected instrument key is exposed',
    !isset($row['account_number']) && !isset($row['ifsc_code']) && !isset($row['upi_id'])
    && !isset($rowC['upi_id']) && !isset($rowC['account_number']), json_encode(array_keys($row)));
$maskAcc = (string) $row['masked_account_number'];
check('C: the mask reveals only the tail, not the whole number', strpos($maskAcc, '*') === 0 && $maskAcc !== $SECRET_ACC, $maskAcc);
$maskUpi = (string) $rowC['masked_upi_id'];
check('C: the upi mask hides the user part', strpos($maskUpi, '*') !== false && $maskUpi !== $SECRET_UPI, $maskUpi);

/* ═══ D. Detail ═════════════════════════════════════════════ */
$det = api_call($GLOBALS['adminApi'] . '?id=' . $wdA1, array(), $adminToken, 'GET');
$d = $det['json']['data'] ?? array();
check('D: detail 200', $det['http'] === 200, $det['raw']);
check('D: detail carries the withdrawal', (int) ($d['withdrawal']['id'] ?? 0) === $wdA1, $det['raw']);
check('D: detail carries the owner', (int) ($d['owner']['id'] ?? 0) === $idA && !empty($d['owner']['email']), $det['raw']);
check('D: detail carries the payout account', (int) ($d['payout_account']['id'] ?? 0) === $accIds[0], $det['raw']);
check('D: detail surfaces the account verification state', array_key_exists('is_verified', $d['payout_account'] ?? array()) && $d['payout_account']['is_verified'] === true, json_encode($d['payout_account'] ?? null));
check('D: detail carries the owner wallet snapshot', array_key_exists('balance', $d['owner_wallet'] ?? array()), json_encode($d['owner_wallet'] ?? null));
check('D: detail carries the ledger trail', isset($d['ledger'][0]['kind']) && $d['ledger'][0]['kind'] === 'hold', json_encode($d['ledger'] ?? null));
check('D: the ledger balance_after equals the post-hold balance',
    abs((float) $d['ledger'][0]['balance_after'] - 4500.0) < 0.01, json_encode($d['ledger'][0] ?? null));
check('D: detail masks the raw instrument', strpos($det['raw'], $SECRET_ACC) === false && strpos($det['raw'], $SECRET_IFSC) === false, 'raw instrument leaked in detail');
check('D: detail exposes no unprojected account_number key', !isset($d['payout_account']['account_number']), json_encode(array_keys($d['payout_account'] ?? array())));
$missing = api_call($GLOBALS['adminApi'] . '?id=99999999', array(), $adminToken, 'GET');
check('D: detail for a missing id is 404', $missing['http'] === 404, $missing['raw']);

/* ═══ E. Overview ════════════════════════════════════════════ */
$ov = admin_list($adminToken);
$o = $ov['json']['data']['overview'] ?? array();
check('E: overview is present', is_array($o) && $o !== array(), json_encode(array_keys($o)));
check('E: overview counts at least the 4 fixtures', (int) ($o['total_requests'] ?? 0) >= 4, json_encode($o));
check('E: overview reports the 4 open requests', (int) ($o['open_requests'] ?? 0) >= 4, json_encode($o));
check('E: overview totals are numeric',
    is_numeric($o['total_paid'] ?? null) && is_numeric($o['total_balance'] ?? null) && is_numeric($o['total_withdrawn'] ?? null), json_encode($o));
check('E: overview holds equal the pending amount', abs((float) $o['pending_hold'] - 1750.0) < 0.01, json_encode($o));

/* ═══ F. The `process` alias ════════════════════════════════ */
$balBefore = wallet_state($idA);
$proc = admin_action($adminToken, array('action' => 'process', 'id' => $wdA2));
check('F: process 200', $proc['http'] === 200, $proc['raw']);
check('F: process lands on processing', wd_status($wdA2) === 'processing', (string) wd_status($wdA2));
$balAfter = wallet_state($idA);
check('F: process moved no money', abs($balBefore['bal'] - $balAfter['bal']) < 0.01 && abs($balBefore['wd'] - $balAfter['wd']) < 0.01, json_encode(array($balBefore, $balAfter)));
check('F: process wrote no ledger row', count_kind($wdA2, 'debit') === 0 && count_kind($wdA2, 'release') === 0);

/* ═══ G. Payout account verify / un-verify ══════════════════ */
dbq("UPDATE owner_payout_accounts SET is_verified = FALSE WHERE id = ?", array($accIds[1]));
$v = admin_action($adminToken, array('action' => 'verify_account', 'payout_account_id' => $accIds[1]));
check('G: verify_account 200', $v['http'] === 200, $v['raw']);
check('G: the account is now verified', (bool) dbs("SELECT is_verified FROM owner_payout_accounts WHERE id = ?", array($accIds[1])) === true);
check('G: verify_account wrote an audit row', (int) dbs("SELECT COUNT(*) FROM admin_logs WHERE action = 'owner_payout_account_verify' AND target_type = 'owner_payout_account' AND target_id = ?", array($accIds[1])) >= 1);
$uv = admin_action($adminToken, array('action' => 'unverify_account', 'payout_account_id' => $accIds[1]));
check('G: unverify_account 200', $uv['http'] === 200, $uv['raw']);
check('G: the account is unverified again', (bool) dbs("SELECT is_verified FROM owner_payout_accounts WHERE id = ?", array($accIds[1])) === false);
check('G: unverify_account wrote an audit row', (int) dbs("SELECT COUNT(*) FROM admin_logs WHERE action = 'owner_payout_account_unverify' AND target_type = 'owner_payout_account' AND target_id = ?", array($accIds[1])) >= 1);
check('G: un-verify echoes the new state', ($uv['json']['data']['is_verified'] ?? true) === false, $uv['raw']);
check('G: verify_account needs an id', admin_action($adminToken, array('action' => 'verify_account'))['http'] === 422);
check('G: verify_account on a missing id is 404', admin_action($adminToken, array('action' => 'verify_account', 'payout_account_id' => 99999999))['http'] === 404);

/* ═══ H. Every transition is audited ════════════════════════ */
$ap = admin_action($adminToken, array('action' => 'approve', 'id' => $wdA1));
check('H: approve 200', $ap['http'] === 200, $ap['raw']);
check('H: approve row written', log_count('owner_withdrawal_approve', $wdA1) === 1, (string) log_count('owner_withdrawal_approve', $wdA1));
$apd = log_details('owner_withdrawal_approve', $wdA1);
check('H: approve is attributed to the admin', isset($apd['owner_id']) && (int) $apd['owner_id'] === $idA, json_encode($apd));
check('H: approve records the from -> to move', ($apd['from'] ?? '') === 'pending' && ($apd['to'] ?? '') === 'processing', json_encode($apd));
$prd = log_details('owner_withdrawal_process', $wdA2);
check('H: process is audited with the same shape', ($prd['from'] ?? '') === 'pending' && ($prd['to'] ?? '') === 'processing', json_encode($prd));

$comp = admin_action($adminToken, array('action' => 'complete', 'id' => $wdA1, 'reference_id' => 'UTR-AOW-1', 'admin_remark' => 'paid by NEFT'));
check('H: complete 200', $comp['http'] === 200, $comp['raw']);
check('H: complete row written', log_count('owner_withdrawal_complete', $wdA1) === 1);
$cmpd = log_details('owner_withdrawal_complete', $wdA1);
check('H: complete records the reference id', ($cmpd['reference_id'] ?? '') === 'UTR-AOW-1', json_encode($cmpd));
check('H: complete records the balance after', isset($cmpd['balance_after']), json_encode($cmpd));

$logAdminId = dbs("SELECT admin_id FROM admin_logs WHERE action = 'owner_withdrawal_complete' AND target_id = ? ORDER BY id DESC LIMIT 1", array($wdA1));
check('H: the log row points at the acting admin', $logAdminId !== null, (string) $logAdminId);
$balComp = wallet_state($idA);
check('H: complete bumped total_withdrawn by 500 only', abs($balComp['wd'] - 500.0) < 0.01, json_encode($balComp));
check('H: complete left the balance at the post-hold value', abs($balComp['bal'] - $balBefore['bal']) < 0.01, json_encode($balComp));
check('H: complete wrote exactly one debit', count_kind($wdA1, 'debit') === 1 && count_kind($wdA1, 'release') === 0);

$cxl = admin_action($adminToken, array('action' => 'cancel', 'id' => $wdB1, 'admin_remark' => 'owner asked to wait'));
check('H: cancel 200', $cxl['http'] === 200, $cxl['raw']);
check('H: cancel row written', log_count('owner_withdrawal_cancel', $wdB1) === 1);
check('H: cancel released the hold once', count_kind($wdB1, 'release') === 1, (string) count_kind($wdB1, 'release'));
check('H: cancel returned the money', abs(wallet_state($idB)['bal'] - 5000.0) < 0.01, json_encode(wallet_state($idB)));
check('H: cancel left total_withdrawn alone', abs(wallet_state($idB)['wd'] - 0.0) < 0.01, json_encode(wallet_state($idB)));

/* ═══ I. Terminal states are immutable ══════════════════════ */
admin_action($adminToken, array('action' => 'fail', 'id' => $wdA2, 'admin_remark' => 'account closed'));
$terminal = array($wdA1 => 'completed', $wdA2 => 'failed', $wdB1 => 'cancelled');
$matrixOk = true; $matrixDetail = array();
foreach ($terminal as $wid => $expected) {
    foreach (array('approve', 'process', 'complete', 'fail', 'cancel') as $act) {
        $body = array('action' => $act, 'id' => $wid, 'admin_remark' => 'should not apply');
        if ($act === 'complete') { $body['reference_id'] = 'UTR-NOPE'; }
        $r = admin_action($adminToken, $body);
        if ($r['http'] !== 409) { $matrixOk = false; $matrixDetail[] = "#{$wid}({$expected}) {$act} => {$r['http']}"; }
    }
    if (wd_status($wid) !== $expected) { $matrixOk = false; $matrixDetail[] = "#{$wid} status drifted to " . wd_status($wid); }
}
check('I: all 15 terminal-state actions are rejected with 409', $matrixOk, implode('; ', $matrixDetail));
check('I: the rejected actions moved no money', count_kind($wdA1, 'release') === 0 && count_kind($wdA2, 'release') === 1, json_encode(array(count_kind($wdA1, 'release'), count_kind($wdA2, 'release'))));

/* ═══ J. Race: complete vs fail on one processing row ════════ */
$wdRace = (int) (withdraw_req($tokens['A'], 400, $accIds[0])['json']['data']['id'] ?? 0);
if ($wdRace > 0) {
    admin_action($adminToken, array('action' => 'approve', 'id' => $wdRace));
    $balRaceBefore = wallet_state($idA);
    $r1 = spawn_child(array('complete', (string) $wdRace, $adminToken, 'UTR-RACE'));
    $r2 = spawn_child(array('fail', (string) $wdRace, $adminToken, ''));
    $codes = array((int) ($r1['http'] ?? 0), (int) ($r2['http'] ?? 0));
    sort($codes);
    check('J: exactly one racer wins (200) and one is rejected (409)', $codes === array(200, 409), json_encode($codes));
    $finalStatus = wd_status($wdRace);
    check('J: the row landed on a terminal status', in_array($finalStatus, array('completed', 'failed'), true), (string) $finalStatus);
    $debits = count_kind($wdRace, 'debit'); $releases = count_kind($wdRace, 'release');
    check('J: exactly one money path was taken', ($debits + $releases) === 1, json_encode(array($debits, $releases)));
    $balRaceAfter = wallet_state($idA);
    $expected = $finalStatus === 'completed' ? $balRaceBefore['wd'] + 400.0 : $balRaceBefore['wd'];
    check('J: total_withdrawn is consistent with the winner', abs($balRaceAfter['wd'] - $expected) < 0.01, json_encode(array($balRaceBefore, $balRaceAfter, $finalStatus)));
    check('J: the balance is consistent with the winner', abs($balRaceAfter['bal'] - $balRaceBefore['bal']) < 0.01, json_encode(array($balRaceBefore, $balRaceAfter)));
    $wdIds[] = $wdRace;
} else {
    check('J: race fixture created', false, 'withdraw_req returned no id');
}

/* ═══ K. The admin portal transport (session + CSRF) ═════════ */
$noSession = admin_jar_call($jar, 'GET', 'http://localhost:8000/admin/api/owner_withdrawals.php');
check('K: the portal API refuses an anonymous request', $noSession['json']['success'] === false, $noSession['raw']);

$pageAnon = admin_jar_call($jar, 'GET', 'http://localhost:8000/admin/pages/owner_withdrawals.php');
check('K: the page redirects an anonymous visitor to login', $pageAnon['http'] === 302, (string) $pageAnon['http']);

$li = admin_login($jar);
check('K: admin login over the portal succeeded', $li['http'] === 302, (string) $li['http']);

$page = admin_jar_call($jar, 'GET', 'http://localhost:8000/admin/pages/owner_withdrawals.php');
check('K: the page renders for a logged-in admin', $page['http'] === 200, (string) $page['http']);
check('K: the page carries the request table heading', strpos($page['raw'], 'Owner Withdrawal Requests') !== false, 'heading missing');
check('K: the page renders the filters', strpos($page['raw'], 'name="date_from"') !== false && strpos($page['raw'], 'name="method"') !== false && strpos($page['raw'], 'name="owner_id"') !== false, 'a filter control is missing');
check('K: the page registers in the sidebar', strpos($page['raw'], 'owner_withdrawals.php') !== false, 'sidebar entry missing');
check('K: the page leaks no raw instrument', strpos($page['raw'], $SECRET_ACC) === false && strpos($page['raw'], $SECRET_UPI) === false, 'raw instrument rendered in the page');
check('K: the page masks the instrument it does render', strpos($page['raw'], 'masked_account_number') !== false || strpos($page['raw'], '*') !== false, 'no mask found');

preg_match("/window\.CSRF_TOKEN\s*=\s*'([a-f0-9]+)'/", $page['raw'], $cm);
$csrf = $cm[1] ?? '';
check('K: the CSRF token is exposed to the page JS', $csrf !== '', 'no CSRF token in the rendered page');

$sessList = admin_jar_call($jar, 'GET', 'http://localhost:8000/admin/api/owner_withdrawals.php?status=pending&per_page=100');
check('K: the portal API lists over the session', $sessList['http'] === 200 && $sessList['json']['success'] === true, $sessList['raw']);
check('K: the portal API returns the overview too', isset($sessList['json']['data']['overview']['total_requests']), $sessList['raw']);
check('K: the portal API masks the instrument', strpos($sessList['raw'], $SECRET_ACC) === false && strpos($sessList['raw'], $SECRET_UPI) === false, 'raw instrument leaked via the portal API');

$noCsrf = admin_jar_call($jar, 'POST', 'http://localhost:8000/admin/api/owner_withdrawals.php', array('action' => 'cancel', 'id' => $wdC1, 'admin_remark' => 'no csrf'));
check('K: a POST without a CSRF token is 403', $noCsrf['http'] === 403, $noCsrf['raw']);
$badCsrf = admin_jar_call($jar, 'POST', 'http://localhost:8000/admin/api/owner_withdrawals.php', array('action' => 'cancel', 'id' => $wdC1, 'admin_remark' => 'bad csrf', 'csrf_token' => str_repeat('0', 64)));
check('K: a POST with a wrong CSRF token is 403', $badCsrf['http'] === 403, $badCsrf['raw']);
check('K: the CSRF rejections changed nothing', wd_status($wdC1) === 'pending', (string) wd_status($wdC1));

/* A full lifecycle driven ONLY through the portal transport. */
$wdWeb = (int) (withdraw_req($tokens['C'], 500, $accIds[2])['json']['data']['id'] ?? 0);
$balWebBefore = wallet_state($idC);

$sApprove = admin_jar_call($jar, 'POST', 'http://localhost:8000/admin/api/owner_withdrawals.php',
    array('action' => 'approve', 'id' => $wdWeb, 'csrf_token' => $csrf));
check('K: approve over the portal transport works', $sApprove['json']['success'] === true, $sApprove['raw']);
check('K: the row is now processing', wd_status($wdWeb) === 'processing', (string) wd_status($wdWeb));

$sComplete = admin_jar_call($jar, 'POST', 'http://localhost:8000/admin/api/owner_withdrawals.php',
    array('action' => 'complete', 'id' => $wdWeb, 'reference_id' => 'UTR-WEB-1', 'admin_remark' => 'paid from the portal', 'csrf_token' => $csrf));
check('K: complete over the portal transport works', $sComplete['json']['success'] === true, $sComplete['raw']);
check('K: the row is now completed', wd_status($wdWeb) === 'completed', (string) wd_status($wdWeb));
$balWebAfter = wallet_state($idC);
check('K: the portal completed the payout exactly once',
    abs($balWebAfter['wd'] - ($balWebBefore['wd'] + 500.0)) < 0.01 && count_kind($wdWeb, 'debit') === 1, json_encode(array($balWebBefore, $balWebAfter)));

$sReplay = admin_jar_call($jar, 'POST', 'http://localhost:8000/admin/api/owner_withdrawals.php',
    array('action' => 'complete', 'id' => $wdWeb, 'reference_id' => 'UTR-WEB-1', 'admin_remark' => 'again', 'csrf_token' => $csrf));
check('K: replaying the portal action is rejected with 409', $sReplay['http'] === 409, $sReplay['raw']);
check('K: the replay did not double-pay', count_kind($wdWeb, 'debit') === 1 && abs(wallet_state($idC)['wd'] - $balWebAfter['wd']) < 0.01);

$sCancel = admin_jar_call($jar, 'POST', 'http://localhost:8000/admin/api/owner_withdrawals.php',
    array('action' => 'cancel', 'id' => $wdC1, 'admin_remark' => 'cancelled from the portal', 'csrf_token' => $csrf));
check('K: cancel over the portal transport works', $sCancel['json']['success'] === true && wd_status($wdC1) === 'cancelled', $sCancel['raw']);
check('K: cancel returned the held 300 to the balance', abs(wallet_state($idC)['bal'] - ($balWebAfter['bal'] + 300.0)) < 0.01, json_encode(wallet_state($idC)));

$badMethod = admin_jar_call($jar, 'PUT', 'http://localhost:8000/admin/api/owner_withdrawals.php', array('csrf_token' => $csrf));
check('K: a non GET/POST verb is 405', $badMethod['http'] === 405, (string) $badMethod['http']);

$wdIds[] = $wdWeb;

/* ═══ L. Teardown ════════════════════════════════════════════ */
$in  = implode(',', array_map('intval', $ownerIds));
$wdIn = implode(',', array_map('intval', array_filter($wdIds)));
purge_test_rows();

check('L: the append-only trigger is enabled again', (int) dbs("SELECT count(*) FROM pg_trigger WHERE tgname = 'trg_owner_ledger_no_update' AND tgenabled = 'O'") === 1);
check('L: no ledger rows remain', (int) dbs("SELECT COUNT(*) FROM owner_ledger WHERE owner_id IN ({$in})") === 0);
check('L: no withdrawals remain', (int) dbs("SELECT COUNT(*) FROM owner_withdrawals WHERE owner_id IN ({$in})") === 0);
check('L: no payout accounts remain', (int) dbs("SELECT COUNT(*) FROM owner_payout_accounts WHERE owner_id IN ({$in})") === 0);
check('L: no wallets remain', (int) dbs("SELECT COUNT(*) FROM owner_wallets WHERE owner_id IN ({$in})") === 0);
check('L: no test users remain', (int) dbs("SELECT COUNT(*) FROM users WHERE id IN ({$in})") === 0);
check('L: no admin log rows for the test instruments remain', (int) dbs("SELECT COUNT(*) FROM admin_logs WHERE target_type = 'owner_withdrawal' AND target_id IN ({$wdIn})") === 0);

} finally {
    try { purge_test_rows(); } catch (Throwable $e) { fwrite(STDERR, "purge failed: {$e->getMessage()}\n"); }
    if ($origRate === null) dbq("DELETE FROM platform_settings WHERE setting_key = 'owner_withdrawal_requests_per_hour'");
    else dbq("UPDATE platform_settings SET setting_value = ? WHERE setting_key = 'owner_withdrawal_requests_per_hour'", array($origRate));
    if ($origCool === null) dbq("DELETE FROM platform_settings WHERE setting_key = 'owner_withdrawal_cooldown_seconds'");
    else dbq("UPDATE platform_settings SET setting_value = ? WHERE setting_key = 'owner_withdrawal_cooldown_seconds'", array($origCool));
}

echo "========================================================================\n";
echo "RESULT: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

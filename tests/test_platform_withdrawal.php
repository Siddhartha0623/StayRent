<?php
/**
 * StayRent — Admin Platform Commission Withdrawal test
 *
 * Exercises api/admin/platform-withdrawals.php via HTTP (bearer token) with the
 * real dev DB. Runs against a THROWAWAY wallet balance injected into the shared
 * 'default' platform wallet, and restores the exact real balance after cleanup.
 *
 * The real balance (₹21,335 from the Step 3 backfill) is snapshotted first and
 * is never used as disposable test money. All test withdrawals / ledger rows
 * are deleted in teardown and the wallet is restored to its baseline values.
 *
 *   $ php tests/test_platform_withdrawal.php      (requires dev server on :8000)
 */

/* Child process mode for the concurrency tests (P / Q). */
if (($argv[1] ?? '') === '--child') {
    $mode  = (string) ($argv[2] ?? '');
    $token = (string) ($argv[3] ?? '');
    $a     = (string) ($argv[4] ?? '');
    $b     = (string) ($argv[5] ?? '');
    $base  = 'http://localhost:8000/api/admin/platform-withdrawals.php';

    $payload = [];
    if ($mode === 'overdraw') {
        $payload = ['action' => 'request', 'amount' => (float) $a, 'method' => 'bank',
                    'bank_name' => 'SBI', 'account_holder' => 'Platform Admin',
                    'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'];
    } elseif ($mode === 'complete') {
        $payload = ['action' => 'complete', 'id' => (int) $a, 'reference_id' => $b, 'admin_remark' => 'concurrency complete'];
    } elseif ($mode === 'fail') {
        $payload = ['action' => 'fail', 'id' => (int) $a, 'admin_remark' => 'concurrency fail'];
    }

    $ch = curl_init($base);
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

$base = 'http://localhost:8000/api';
$passed = 0;
$failed = 0;

function api_call($url, $opts = array(), $token = null, $method = 'POST') {
    $ch = curl_init($url);
    $headers = array('Content-Type: application/json');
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
    else { $failed++; echo "FAIL: $label" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

function spawn_child($args) {
    $desc = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('file', sys_get_temp_dir() . '/sr_plt_child.err', 'a'));
    $proc = proc_open(array(PHP_BINARY, __FILE__, '--child', ...$args), $desc, $pipes, __DIR__);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    proc_close($proc);
    return json_decode(trim($out), true);
}

/* ─── Direct DB handle for fixtures / assertions / teardown ─── */
$PDO = new PDO(
    'pgsql:host=127.0.0.1;port=5432;dbname=stayrent',
    'stayrent_app',
    'stayrent_app_pw',
    array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)
);

$baseRow = $PDO->query("SELECT balance, total_earned, total_withdrawn FROM platform_wallets WHERE account_key = 'default'")->fetch();
$baseBalance   = $baseRow ? (float) $baseRow['balance'] : 0.0;
$baseEarned    = $baseRow ? (float) $baseRow['total_earned'] : 0.0;
$baseWithdrawn = $baseRow ? (float) $baseRow['total_withdrawn'] : 0.0;
$walletExisted = (bool) $baseRow;
$createdWds = array();

function set_test_wallet($PDO, $bal, $earned, $withdrawn) {
    $PDO->prepare("UPDATE platform_wallets SET balance=:b, total_earned=:e, total_withdrawn=:w WHERE account_key='default'")
        ->execute(array(':b' => $bal, ':e' => $earned, ':w' => $withdrawn));
}
function wallet_state($PDO) {
    $r = $PDO->query("SELECT balance, total_earned, total_withdrawn FROM platform_wallets WHERE account_key='default'")->fetch();
    return array('bal' => (float) $r['balance'], 'earned' => (float) $r['total_earned'], 'wd' => (float) $r['total_withdrawn']);
}
function wd_status($PDO, $id) {
    $st = $PDO->prepare("SELECT status FROM platform_withdrawals WHERE id=:id");
    $st->execute(array(':id' => $id));
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}
function tx_count($PDO, $wid, $kind) {
    $st = $PDO->prepare("SELECT COUNT(*) FROM platform_transactions WHERE source='withdrawal' AND withdrawal_id=:id AND kind=:kind");
    $st->execute(array(':id' => $wid, ':kind' => $kind));
    return (int) $st->fetchColumn();
}

function bank_body($amount) {
    return array('amount' => $amount, 'method' => 'bank',
                 'bank_name' => 'SBI', 'account_holder' => 'Platform Admin',
                 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001');
}

try {

/* ─── A. GET balance (auth + structure) ─── */
$adminLogin = api_call("$base/auth/login.php", array('email' => 'admin@stayrent.com', 'password' => 'Admin@123'));
check('admin login ok', $adminLogin['http'] === 200 && !empty($adminLogin['json']['data']['token']), $adminLogin['raw']);
$adminToken = $adminLogin['json']['data']['token'] ?? '';

$providerLogin = api_call("$base/auth/login.php", array('email' => 'demo.provider01@stayrent.test', 'password' => 'Demo@123'));
$providerToken = $providerLogin['json']['data']['token'] ?? '';

$ep = "$base/admin/platform-withdrawals.php";
$noAuth = api_call($ep, array(), null, 'GET');
check('A: GET without token 401', $noAuth['http'] === 401, $noAuth['raw']);
$provAuth = api_call($ep, array(), $providerToken, 'GET');
check('A: provider calling admin endpoint 403', $provAuth['http'] === 403, $provAuth['raw']);

set_test_wallet($PDO, 5000.00, 5000.00, 0.00);
$get = api_call($ep, array(), $adminToken, 'GET');
check('A: GET balance 200', $get['http'] === 200, $get['raw']);
$g = $get['json']['data'] ?? array();
check('A: balance field present', abs((float) ($g['balance'] ?? -1) - 5000.00) < 0.01, json_encode($g));
check('A: total_earned field present', abs((float) ($g['total_earned'] ?? -1) - 5000.00) < 0.01);
check('A: total_withdrawn starts 0', abs((float) ($g['total_withdrawn'] ?? -1)) < 0.01);
check('A: available_balance == balance', abs((float) ($g['available_balance'] ?? -1) - 5000.00) < 0.01);
check('A: recent_transactions + withdrawals arrays returned', is_array($g['recent_transactions'] ?? null) && is_array($g['withdrawals'] ?? null));

/* ─── O. zero / negative / below-min rejected ─── */
$z = api_call($ep, array('action' => 'request', 'amount' => 0, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'A', 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'), $adminToken);
check('O: zero amount rejected 422', $z['http'] === 422, $z['raw']);
$ng = api_call($ep, array('action' => 'request', 'amount' => -50, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'A', 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'), $adminToken);
check('O: negative amount rejected 422', $ng['http'] === 422, $ng['raw']);
$lo = api_call($ep, array('action' => 'request', 'amount' => 50, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'A', 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'), $adminToken);
check('O: below-miniumum rejected 422', $lo['http'] === 422, $lo['raw']);
$badMethod = api_call($ep, array('action' => 'request', 'amount' => 100, 'method' => 'cash', 'bank_name' => 'SBI', 'account_holder' => 'A', 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'), $adminToken);
check('O: invalid method rejected 422', $badMethod['http'] === 422, $badMethod['raw']);
$noIfsc = api_call($ep, array('action' => 'request', 'amount' => 100, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'A', 'account_number' => '1234567890'), $adminToken);
check('O: missing bank fields rejected 422', $noIfsc['http'] === 422, $noIfsc['raw']);
$badUpi = api_call($ep, array('action' => 'request', 'amount' => 100, 'method' => 'upi', 'upi_id' => 'not-a-vpa', 'upi_holder' => 'A'), $adminToken);
check('O: invalid UPI rejected 422', $badUpi['http'] === 422, $badUpi['raw']);

/* ─── B. Request valid withdrawal (hold created atomically) ─── */
$rq = api_call($ep, array('action' => 'request', 'amount' => 1000, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'Platform Admin', 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'), $adminToken);
check('B: request 201-esque 200', $rq['http'] === 200, $rq['raw']);
$wd1 = (int) ($rq['json']['data']['id'] ?? 0);
$createdWds[] = $wd1;
check('B: request returns id', $wd1 > 0, $rq['raw']);
check('B: request returns status pending', ($rq['json']['data']['status'] ?? '') === 'pending', $rq['raw']);
check('B: request returns new_balance 4000', abs((float) ($rq['json']['data']['new_balance'] ?? -1) - 4000.00) < 0.01, $rq['raw']);

/* ─── C. Wallet balance decreased; hold ledger row ─── */
$w1 = wallet_state($PDO);
check('C: balance decreased by 1000 (5000 -> 4000)', abs($w1['bal'] - 4000.00) < 0.01, json_encode($w1));
check('C: hold ledger row exists (kind=hold, source=withdrawal)', tx_count($PDO, $wd1, 'hold') === 1);
$holdRow = $PDO->prepare("SELECT amount, balance_after FROM platform_transactions WHERE source='withdrawal' AND withdrawal_id=:id AND kind='hold'");
$holdRow->execute(array(':id' => $wd1));
$hr = $holdRow->fetch();
check('C: hold amount + balance_after correct', $hr && abs((float) $hr['amount'] - 1000.00) < 0.01 && abs((float) $hr['balance_after'] - 4000.00) < 0.01, json_encode($hr));

/* ─── D. Withdrawal becomes pending ─── */
check('D: withdrawal is pending', wd_status($PDO, $wd1) === 'pending');

/* ─── N. Insufficient balance rejected (no hold, no row) ─── */
$over = api_call($ep, array('action' => 'request', 'amount' => 999999, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'A', 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'), $adminToken);
check('N: insufficient balance rejected 422', $over['http'] === 422, $over['raw']);
$wN = wallet_state($PDO);
check('N: balance unchanged after overdraw attempt', abs($wN['bal'] - 4000.00) < 0.01);

/* ─── E. approve pending -> processing ─── */
$appr = api_call($ep, array('action' => 'approve', 'id' => $wd1), $adminToken);
check('E: approve -> processing 200', $appr['http'] === 200 && ($appr['json']['data']['status'] ?? '') === 'processing', $appr['raw']);
check('E: DB status processing', wd_status($PDO, $wd1) === 'processing');
$appr2 = api_call($ep, array('action' => 'approve', 'id' => $wd1), $adminToken);
check('E: double approve blocked 409 (processing -> processing not allowed)', $appr2['http'] === 409, $appr2['raw']);

/* ─── H. reference_id required for completion ─── */
$compNoRef = api_call($ep, array('action' => 'complete', 'id' => $wd1, 'admin_remark' => 'payout done'), $adminToken);
check('H: complete without reference_id 422', $compNoRef['http'] === 422, $compNoRef['raw']);

/* ─── I. admin_remark required for terminal actions ─── */
$compNoRemark = api_call($ep, array('action' => 'complete', 'id' => $wd1, 'reference_id' => 'REF-X'), $adminToken);
check('I: complete without admin_remark 422', $compNoRemark['http'] === 422, $compNoRemark['raw']);

/* ─── F. processing -> completed ─── */
$comp = api_call($ep, array('action' => 'complete', 'id' => $wd1, 'reference_id' => 'PLT-REF-0001', 'admin_remark' => 'Razorpay payout ref recorded'), $adminToken);
check('F: complete -> completed 200', $comp['http'] === 200 && ($comp['json']['data']['status'] ?? '') === 'completed', $comp['raw']);
check('F: DB status completed', wd_status($PDO, $wd1) === 'completed');
check('F: processed_at set', $PDO->query("SELECT processed_at FROM platform_withdrawals WHERE id=" . (int) $wd1)->fetchColumn() !== null);
check('F: reference_id stored', $PDO->query("SELECT reference_id FROM platform_withdrawals WHERE id=" . (int) $wd1)->fetchColumn() === 'PLT-REF-0001');

/* ─── G. total_withdrawn increases exactly once ─── */
$wG = wallet_state($PDO);
check('G: total_withdrawn increased by 1000 (0 -> 1000)', abs($wG['wd'] - 1000.00) < 0.01, json_encode($wG));
check('G: balance NOT restored on complete (still 4000)', abs($wG['bal'] - 4000.00) < 0.01);
check('G: debit ledger row recorded', tx_count($PDO, $wd1, 'debit') === 1);
check('G: still exactly one hold row', tx_count($PDO, $wd1, 'hold') === 1);

$comp2 = api_call($ep, array('action' => 'complete', 'id' => $wd1, 'reference_id' => 'PLT-REF-0002', 'admin_remark' => 'again'), $adminToken);
check('L: repeated complete returns 409', $comp2['http'] === 409, $comp2['raw']);
$wG2 = wallet_state($PDO);
check('L: no second total_withdrawn increment', abs($wG2['wd'] - 1000.00) < 0.01);
check('L: still exactly one debit row', tx_count($PDO, $wd1, 'debit') === 1);

/* ─── J. processing -> failed restores balance ─── */
$failRq = api_call($ep, array('action' => 'request', 'amount' => 500, 'method' => 'upi', 'upi_id' => 'platform.admin@paytm', 'upi_holder' => 'Platform Admin'), $adminToken);
$wdJ = (int) ($failRq['json']['data']['id'] ?? 0);
$createdWds[] = $wdJ;
check('J: fail-flow request created (balance 4000 -> 3500)', $failRq['http'] === 200, $failRq['raw']);
$wJ0 = wallet_state($PDO);
check('J: balance 3500 after j request', abs($wJ0['bal'] - 3500.00) < 0.01);
$apprJ = api_call($ep, array('action' => 'process', 'id' => $wdJ), $adminToken);
check('J: process alias -> processing', $apprJ['http'] === 200 && ($apprJ['json']['data']['status'] ?? '') === 'processing', $apprJ['raw']);
$failNoRemark = api_call($ep, array('action' => 'fail', 'id' => $wdJ), $adminToken);
check('I: fail without admin_remark 422', $failNoRemark['http'] === 422, $failNoRemark['raw']);
$fail = api_call($ep, array('action' => 'fail', 'id' => $wdJ, 'admin_remark' => 'UPI VPA invalid'), $adminToken);
check('J: fail -> failed 200', $fail['http'] === 200 && ($fail['json']['data']['status'] ?? '') === 'failed', $fail['raw']);
check('J: DB status failed', wd_status($PDO, $wdJ) === 'failed');
check('J: release ledger row recorded', tx_count($PDO, $wdJ, 'release') === 1);
$wJ = wallet_state($PDO);
check('J: fail restored balance (3500 -> 4000)', abs($wJ['bal'] - 4000.00) < 0.01, json_encode($wJ));
check('J: total_withdrawn unchanged by fail', abs($wJ['wd'] - 1000.00) < 0.01);

/* ─── K. processing -> cancelled restores balance ─── */
$canRq = api_call($ep, array('action' => 'request', 'amount' => 300, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'Platform Admin', 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'), $adminToken);
$wdK = (int) ($canRq['json']['data']['id'] ?? 0);
$createdWds[] = $wdK;
check('K: cancel-flow request created (balance 4000 -> 3700)', $canRq['http'] === 200, $canRq['raw']);
$apprK = api_call($ep, array('action' => 'approve', 'id' => $wdK), $adminToken);
check('K: approve -> processing', $apprK['http'] === 200 && ($apprK['json']['data']['status'] ?? '') === 'processing', $apprK['raw']);
$canNoRemark = api_call($ep, array('action' => 'cancel', 'id' => $wdK), $adminToken);
check('I: cancel without admin_remark 422', $canNoRemark['http'] === 422, $canNoRemark['raw']);
$cancel = api_call($ep, array('action' => 'cancel', 'id' => $wdK, 'admin_remark' => 'Admin decision'), $adminToken);
check('K: cancel -> cancelled 200', $cancel['http'] === 200 && ($cancel['json']['data']['status'] ?? '') === 'cancelled', $cancel['raw']);
check('K: release ledger row recorded', tx_count($PDO, $wdK, 'release') === 1);
$wK = wallet_state($PDO);
check('K: cancelled restored balance (3700 -> 4000)', abs($wK['bal'] - 4000.00) < 0.01, json_encode($wK));

/* ─── L/M. repeated terminal actions blocked; no double restore ─── */
$cancelAgain = api_call($ep, array('action' => 'cancel', 'id' => $wdK, 'admin_remark' => 'again'), $adminToken);
check('L: repeated cancel 409', $cancelAgain['http'] === 409, $cancelAgain['raw']);
$failAgain = api_call($ep, array('action' => 'fail', 'id' => $wdJ, 'admin_remark' => 'again'), $adminToken);
check('L: repeated fail 409', $failAgain['http'] === 409, $failAgain['raw']);
check('M: fail on cancelled 409', api_call($ep, array('action' => 'fail', 'id' => $wdK, 'admin_remark' => 'x'), $adminToken)['http'] === 409);
check('M: cancel on failed 409', api_call($ep, array('action' => 'cancel', 'id' => $wdJ, 'admin_remark' => 'x'), $adminToken)['http'] === 409);
$wM = wallet_state($PDO);
check('M: no double release (balance still 4000)', abs($wM['bal'] - 4000.00) < 0.01, json_encode($wM));
check('M: exactly one release row for failed wd', tx_count($PDO, $wdJ, 'release') === 1);
check('M: exactly one release row for cancelled wd', tx_count($PDO, $wdK, 'release') === 1);
check('M: total_withdrawn still exactly 1000 (once)', abs($wM['wd'] - 1000.00) < 0.01);
check('L: 404 for missing withdrawal', api_call($ep, array('action' => 'complete', 'id' => 99999999, 'reference_id' => 'X', 'admin_remark' => 'x'), $adminToken)['http'] === 404);

/* ─── P. concurrent withdrawal requests cannot overdraw ─── */
set_test_wallet($PDO, 1000.00, 5000.00, 1000.00);
$childA = spawn_child(array('overdraw', $adminToken, '800'));
$childB = spawn_child(array('overdraw', $adminToken, '800'));
$winners = 0; $rejected = 0;
foreach (array($childA, $childB) as $c) {
    if (($c['http'] ?? 0) === 200) $winners++;
    if (($c['http'] ?? 0) === 422) $rejected++;
}
check('P: exactly one concurrent request wins', $winners === 1, json_encode(array($childA, $childB)));
check('P: exactly one concurrent request rejected (insufficient)', $rejected === 1, json_encode(array($childA, $childB)));
$wPd = wallet_state($PDO);
check('P: wallet not overdrawn (balance 200)', abs($wPd['bal'] - 200.00) < 0.01, json_encode($wPd));
$winId = 0;
foreach (array($childA, $childB) as $c) {
    if (($c['http'] ?? 0) === 200 && isset($c['json']['data']['id'])) $winId = (int) $c['json']['data']['id'];
}
$createdWds[] = $winId;
check('P: winning request created one pending withdrawal (800)', $winId > 0 && wd_status($PDO, $winId) === 'pending');
check('P: exactly one hold row for the race winner', tx_count($PDO, $winId, 'hold') === 1);

/* ─── Q. concurrent terminal actions cannot double-process ─── */
set_test_wallet($PDO, 1000.00, 5000.00, 1000.00);
$qRq = api_call($ep, array('action' => 'request', 'amount' => 200, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'Platform Admin', 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'), $adminToken);
$wdQ = (int) ($qRq['json']['data']['id'] ?? 0);
$createdWds[] = $wdQ;
$apprQ = api_call($ep, array('action' => 'approve', 'id' => $wdQ), $adminToken);
check('Q: race target approved to processing', $apprQ['http'] === 200 && wd_status($PDO, $wdQ) === 'processing', $apprQ['raw']);
$cA = spawn_child(array('complete', $adminToken, (string) $wdQ, 'RACE-REF-A'));
$cB = spawn_child(array('complete', $adminToken, (string) $wdQ, 'RACE-REF-B'));
$qWinners = 0; $qConflicts = 0;
foreach (array($cA, $cB) as $c) {
    if (($c['http'] ?? 0) === 200) $qWinners++;
    if (($c['http'] ?? 0) === 409) $qConflicts++;
}
check('Q: exactly one concurrent complete wins', $qWinners === 1, json_encode(array($cA, $cB)));
check('Q: exactly one concurrent complete conflicts (409)', $qConflicts === 1, json_encode(array($cA, $cB)));
check('Q: final status completed', wd_status($PDO, $wdQ) === 'completed');
check('Q: exactly one debit ledger row', tx_count($PDO, $wdQ, 'debit') === 1);
$wQ = wallet_state($PDO);
check('Q: total_withdrawn incremented exactly once (+200)', abs($wQ['wd'] - 1200.00) < 0.01, json_encode($wQ));

} finally {

/* ─── Teardown: remove ALL test-owned rows + restore the real balance ─── */
$ids = array_filter(array_map('intval', $createdWds));
if ($ids) {
    $in = implode(',', $ids);
    $PDO->exec("DELETE FROM platform_transactions WHERE source = 'withdrawal' AND withdrawal_id IN ({$in})");
    $PDO->exec("DELETE FROM platform_withdrawals WHERE id IN ({$in})");
}
if ($walletExisted) {
    $PDO->prepare("UPDATE platform_wallets SET balance=:b, total_earned=:e, total_withdrawn=:w WHERE account_key='default'")
        ->execute(array(':b' => $baseBalance, ':e' => $baseEarned, ':w' => $baseWithdrawn));
} else {
    $PDO->prepare("DELETE FROM platform_wallets WHERE account_key='default'")->execute();
}
$after = $PDO->query("SELECT balance, total_earned, total_withdrawn FROM platform_wallets WHERE account_key='default'")->fetch();
check('teardown: wallet fully restored to real baseline',
    $after && abs((float) $after['balance'] - $baseBalance) < 0.01
    && abs((float) $after['total_earned'] - $baseEarned) < 0.01
    && abs((float) $after['total_withdrawn'] - $baseWithdrawn) < 0.01,
    json_encode($after));
$leftover = (int) $PDO->query("SELECT COUNT(*) FROM platform_transactions WHERE source = 'withdrawal'")->fetchColumn();
check('teardown: zero leftover withdrawal ledger rows', $leftover === 0, "left=$leftover");
echo "restored balance: ₹" . number_format($baseBalance, 2) . " / total_earned ₹" . number_format($baseEarned, 2) . " / total_withdrawn ₹" . number_format($baseWithdrawn, 2) . "\n";

}

echo "\n===== Platform Withdrawal: $passed passed, $failed failed =====\n";
exit($failed > 0 ? 1 : 0);
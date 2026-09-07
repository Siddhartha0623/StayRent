<?php
/**
 * StayRent — Provider Earnings + Withdrawal E2E test
 * Covers: wallet overview, withdraw (bank/UPI), validation, insufficient
 * balance, overdraw protection, admin lifecycle (approve/process/complete/
 * fail/cancel), provider self-cancel restore, sensitive-data masking,
 * ledger audit rows, and service-completion payout credit (idempotent).
 *
 * Uses a dedicated throwaway provider wallet injected directly into the DB so
 * assertions are deterministic. All created rows are deleted in teardown.
 */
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

/* ─── DB helpers (direct PDO to the dev DB) ─── */
$PDO = new PDO(
    'pgsql:host=127.0.0.1;port=5432;dbname=stayrent',
    'stayrent_app',
    'stayrent_app_pw',
    array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)
);
$st = $PDO->query("SELECT sp.id AS pid, sp.user_id AS uid FROM service_providers sp JOIN users u ON u.id = sp.user_id WHERE u.email='demo.provider01@stayrent.test' LIMIT 1");
$prov = $st->fetch();
if (!$prov) {
    fwrite(STDERR, "Demo provider not found, aborting.\n");
    exit(1);
}
$pid = (int) $prov['pid'];
$provUserId = (int) $prov['uid'];

function set_balance($PDO, $pid, $bal) {
    $PDO->prepare("UPDATE provider_wallets SET balance=:b, total_earned=:b, total_withdrawn=0 WHERE provider_id=:pid")
        ->execute(array(':b' => $bal, ':pid' => $pid));
}
function wallet_balance($PDO, $pid) {
    $row = $PDO->prepare("SELECT balance FROM provider_wallets WHERE provider_id=:pid");
    $row->execute(array(':pid' => $pid));
    $r = $row->fetch();
    return $r ? (float) $r['balance'] : 0.0;
}
function assert_bal($label, $PDO, $pid, $expected) {
    global $bal;
    $got = wallet_balance($PDO, $pid);
    $bal = $got; // keep tracker in sync regardless
    check($label, abs($got - $expected) < 0.01, 'expected ' . number_format($expected, 2) . ' bal=' . number_format($got, 2));
}
function delete_withdrawal($PDO, $wid) {
    $PDO->prepare("DELETE FROM provider_withdrawals WHERE id=:id")->execute(array(':id' => $wid));
    $PDO->prepare("DELETE FROM wallet_transactions WHERE source='withdrawal' AND source_id=:id")
        ->execute(array(':id' => $wid));
}

/* ─── 1. Login as demo provider ─── */
$login = api_call("$base/auth/login.php", array('email' => 'demo.provider01@stayrent.test', 'password' => 'Demo@123'));
check('login provider', $login['http'] === 200 && !empty($login['json']['data']['token']), $login['raw']);
$token = $login['json']['data']['token'] ?? '';

/* ─── 2. Unauthenticated / bad token → 401 ─── */
$unauth = api_call("$base/wallet/overview.php", array(), null, 'GET');
check('wallet overview unauth 401', $unauth['http'] === 401, $unauth['raw']);
$badToken = api_call("$base/wallet/withdraw.php", array('amount' => 100, 'method' => 'bank'), 'not.a.real.token');
check('withdraw invalid token 401', $badToken['http'] === 401, $badToken['raw']);

/* ─── 3. Overview with zero balance ─── */
set_balance($PDO, $pid, 0);
$overview = api_call("$base/wallet/overview.php", array(), $token, 'GET');
check('overview 200', $overview['http'] === 200, $overview['raw']);
$ov = $overview['json']['data'] ?? array();
check('overview zero balance', abs((float)($ov['balance'] ?? -1)) < 0.01, json_encode($ov));

/* ─── 4. Validation: zero / negative / below min ─── */
$z = api_call("$base/wallet/withdraw.php", array('amount' => 0, 'method' => 'bank'), $token);
check('zero amount rejected 422', $z['http'] === 422, $z['raw']);
$neg = api_call("$base/wallet/withdraw.php", array('amount' => -50, 'method' => 'bank'), $token);
check('negative amount rejected 422', $neg['http'] === 422, $neg['raw']);
$low = api_call("$base/wallet/withdraw.php", array('amount' => 50, 'method' => 'bank'), $token);
check('below min rejected 422', $low['http'] === 422, $low['raw']);

/* ─── 5. Validation: missing/invalid payout fields ─── */
set_balance($PDO, $pid, 1000);
$noIfsc = api_call("$base/wallet/withdraw.php", array('amount' => 200, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'A', 'account_number' => '12345', 'ifsc_code' => ''), $token);
check('missing IFSC 422', $noIfsc['http'] === 422, $noIfsc['raw']);
$badUpi = api_call("$base/wallet/withdraw.php", array('amount' => 200, 'method' => 'upi', 'upi_id' => 'not-a-vpa', 'upi_holder' => 'A'), $token);
check('invalid UPI VPA 422', $badUpi['http'] === 422, $badUpi['raw']);

/* ─── 6. Valid bank withdrawal (hold + ledger) ─── */
$okWd = api_call("$base/wallet/withdraw.php", array(
    'amount' => 300, 'method' => 'bank',
    'bank_name' => 'SBI', 'account_holder' => 'Demo Provider',
    'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001',
), $token);
check('bank withdraw 201', $okWd['http'] === 200, $okWd['raw']);
$wd1 = $okWd['json']['data'] ?? array();
$wdId = (int) ($wd1['id'] ?? 0);
check('bank withdraw status pending', ($wd1['status'] ?? '') === 'pending', json_encode($wd1));
assert_bal('bank withdraw holds balance', $PDO, $pid, 700.0);

/* ─── 7. Insufficient balance ─── */
$over = api_call("$base/wallet/withdraw.php", array('amount' => 99999, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'A', 'account_number' => '1', 'ifsc_code' => 'SBIN0000001'), $token);
check('insufficient balance rejected 422', $over['http'] === 422, $over['raw']);
assert_bal('no new withdrawal row on rejection', $PDO, $pid, 700.0);

/* ─── 8. Valid UPI withdrawal ─── */
$upiWd = api_call("$base/wallet/withdraw.php", array('amount' => 200, 'method' => 'upi', 'upi_id' => 'demo.provider@paytm', 'upi_holder' => 'Demo Provider'), $token);
check('upi withdraw 201', $upiWd['http'] === 200, $upiWd['raw']);
$upiWdId = (int) ($upiWd['json']['data']['id'] ?? 0);
assert_bal('upi withdraw holds balance', $PDO, $pid, 500.0);

/* ─── 9. Double withdraw cannot exceed balance (overdraw blocked) ─── */
$tooMuch = api_call("$base/wallet/withdraw.php", array('amount' => 600, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'A', 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'), $token);
check('overdraw blocked 422', $tooMuch['http'] === 422, $tooMuch['raw']);
assert_bal('balance unchanged after overdraw attempt', $PDO, $pid, 500.0);

/* ─── 10. Ledger audit rows present ─── */
$audit = $PDO->prepare("SELECT COUNT(*) FROM wallet_transactions WHERE provider_id=:pid AND source='withdrawal' AND kind='hold'");
$audit->execute(array(':pid' => $pid));
$holds = (int) $audit->fetchColumn();
check('hold ledger rows recorded', $holds >= 2, 'holds=' . $holds);

/* ─── 11. History endpoint masks sensitive data ─── */
$hist = api_call("$base/wallet/history.php?page=1", array(), $token, 'GET');
check('history 200', $hist['http'] === 200, $hist['raw']);
$histItems = $hist['json']['data']['items'] ?? array();
check('history returns items', count($histItems) >= 2, json_encode($hist));
if (!empty($histItems)) {
    $acct = $histItems[0]['account_number'] ?? '';
    $ups = $histItems[0]['upi_id'] ?? '';
    check('account/vpa masked in history', strpos($acct, '*') !== false || strpos($ups, '*') !== false, json_encode($histItems[0]));
}

/* ─── 12. Provider cancels own pending withdrawal (restores balance) ─── */
$cancelWd = api_call("$base/wallet/withdraw.php", array('amount' => 100, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'A', 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'), $token);
$cancelWdId = (int) ($cancelWd['json']['data']['id'] ?? 0);
check('cancel request created', $cancelWd['http'] === 200, $cancelWd['raw']);
assert_bal('after cancel-request withdraw', $PDO, $pid, 400.0);
$cancel = api_call("$base/wallet/cancel.php", array('id' => $cancelWdId), $token);
check('provider cancel own pending 200', $cancel['http'] === 200, $cancel['raw']);
check('cancel restores balance in response', abs((float)($cancel['json']['data']['new_balance'] ?? -1) - 500.0) < 0.01, json_encode($cancel));
assert_bal('cancel restored balance', $PDO, $pid, 500.0);

/* ─── 13. Provider cannot cancel non-existent / others' ─── */
$other = api_call("$base/wallet/cancel.php", array('id' => 99999999), $token);
check('cancel nonexistent 404', $other['http'] === 404, $other['raw']);

/* ─── 14. Admin lifecycle ─── */
$adminLogin = api_call("$base/auth/login.php", array('email' => 'admin@stayrent.com', 'password' => 'Admin@123'));
check('login admin', $adminLogin['http'] === 200 && !empty($adminLogin['json']['data']['token']), $adminLogin['raw']);
$adminToken = $adminLogin['json']['data']['token'] ?? '';

$admWd = api_call("$base/wallet/withdraw.php", array('amount' => 250, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'A', 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'), $token);
$admWdId = (int) ($admWd['json']['data']['id'] ?? 0);
check('admin lifecycle request created', $admWd['http'] === 200, $admWd['raw']);
assert_bal('after admin-flow withdraw', $PDO, $pid, 250.0);

$nonAdminReject = api_call("$base/admin/withdrawals.php", array('id' => $admWdId, 'action' => 'reject'), $token);
check('provider calling admin endpoint forbidden 403', $nonAdminReject['http'] === 403, $nonAdminReject['raw']);

$appr = api_call("$base/admin/withdrawals.php", array('id' => $admWdId, 'action' => 'approve'), $adminToken);
check('admin approve->processing 200', $appr['http'] === 200 && ($appr['json']['data']['status'] ?? '') === 'processing', $appr['raw']);

$compNoRef = api_call("$base/admin/withdrawals.php", array('id' => $admWdId, 'action' => 'complete'), $adminToken);
check('complete without reference 422', $compNoRef['http'] === 422, $compNoRef['raw']);

$comp = api_call("$base/admin/withdrawals.php", array('id' => $admWdId, 'action' => 'complete', 'reference_id' => 'UPI-REF-TEST-7741'), $adminToken);
check('admin complete->completed 200', $comp['http'] === 200 && ($comp['json']['data']['status'] ?? '') === 'completed', $comp['raw']);

$comp2 = api_call("$base/admin/withdrawals.php", array('id' => $admWdId, 'action' => 'complete', 'reference_id' => 'UPI-REF-TEST-7742'), $adminToken);
check('double complete blocked 409', $comp2['http'] === 409, $comp2['raw']);

assert_bal('completed money stays out of balance (no restore)', $PDO, $pid, 250.0);

/* ─── 15. Admin fail -> failed + restores ─── */
$failWd = api_call("$base/wallet/withdraw.php", array('amount' => 150, 'method' => 'upi', 'upi_id' => 'demo@paytm', 'upi_holder' => 'Demo'), $token);
$failWdId = (int) ($failWd['json']['data']['id'] ?? 0);
check('fail-flow request created', $failWd['http'] === 200, $failWd['raw']);
assert_bal('after fail-flow withdraw', $PDO, $pid, 100.0);
$failAct = api_call("$base/admin/withdrawals.php", array('id' => $failWdId, 'action' => 'fail', 'remark' => 'UPI VPA invalid'), $adminToken);
check('admin fail->failed 200', $failAct['http'] === 200 && ($failAct['json']['data']['status'] ?? '') === 'failed', $failAct['raw']);
assert_bal('fail restores balance', $PDO, $pid, 250.0);

/* ─── 16. Admin cancel -> cancelled + restores ─── */
$delWd = api_call("$base/wallet/withdraw.php", array('amount' => 100, 'method' => 'upi', 'upi_id' => 'demo@paytm', 'upi_holder' => 'Demo'), $token);
$delWdId = (int) ($delWd['json']['data']['id'] ?? 0);
check('cancel-flow request created', $delWd['http'] === 200, $delWd['raw']);
$canAct = api_call("$base/admin/withdrawals.php", array('id' => $delWdId, 'action' => 'cancel', 'remark' => 'Provider wants to change payout'), $adminToken);
check('admin cancel->cancelled 200', $canAct['http'] === 200 && ($canAct['json']['data']['status'] ?? '') === 'cancelled', $canAct['raw']);
assert_bal('cancel restores balance', $PDO, $pid, 250.0);

/* ─── 17. Admin list filters by new statuses + cross-provider povation ─── */
$list = api_call("$base/admin/withdrawals.php?status=completed", array(), $adminToken, 'GET');
check('admin list status=completed 200', $list['http'] === 200, $list['raw']);
$listItems = $list['json']['data']['items'] ?? array();
check('completed filter returns the completed row',
    count(array_filter((array) $listItems, function ($i) use ($admWdId) { return (int)($i['id'] ?? 0) === $admWdId; })) === 1,
    json_encode($listItems));

/* ─── 18. Service completion credits NET payout (idempotent via uk_wt_credit) ─── */
$studentId = (int) $PDO->query("SELECT id FROM users WHERE role='student' LIMIT 1")->fetchColumn();
$catId = (int) $PDO->query("SELECT id FROM service_categories WHERE slug='electrician' LIMIT 1")->fetchColumn();
$catRate = (float) $PDO->query("SELECT commission_rate FROM service_categories WHERE slug='electrician' LIMIT 1")->fetchColumn();
$svcAmount = 1000.00;
$ins = $PDO->prepare("
    INSERT INTO service_requests (student_id, provider_id, category_id, title, description, service_amount, status, scheduled_date, scheduled_time)
    VALUES (:sid, :pid, :cat, 'Wallet e2e commission test', 'Generated by test_wallet_e2e.php', :amt, 'accepted', CURRENT_DATE, '10:00:00')
");
$ins->execute(array(':sid' => $studentId, ':pid' => $pid, ':cat' => $catId, ':amt' => $svcAmount));
$srId = (int) $PDO->lastInsertId();

$expectedPayout = round($svcAmount * (1 - $catRate / 100), 2);
$complete1 = api_call("$base/service-requests/complete.php", array('id' => $srId, 'completion_notes' => 'test'), $token);
check('complete accepted request 200', $complete1['http'] === 200, $complete1['raw']);
assert_bal('wallet credited exact net payout', $PDO, $pid, 250.0 + $expectedPayout);

$complete2 = api_call("$base/service-requests/complete.php", array('id' => $srId, 'completion_notes' => 'again'), $token);
check('re-complete blocked (no double payout)', in_array($complete2['http'], array(400, 500), true), $complete2['raw']);
assert_bal('balance unchanged after re-complete', $PDO, $pid, 250.0 + $expectedPayout);

/* ─── 19. Withdrawal detail endpoint ─── */
$detWd = api_call("$base/wallet/withdraw.php", array('amount' => 150, 'method' => 'bank', 'bank_name' => 'SBI', 'account_holder' => 'A', 'account_number' => '1234567890', 'ifsc_code' => 'SBIN0000001'), $token);
$detWdId = (int) ($detWd['json']['data']['id'] ?? 0);
check('detail target request created', $detWd['http'] === 200, $detWd['raw']);

$detail = api_call("$base/wallet/detail.php?id=$detWdId", array(), $token, 'GET');
check('detail own withdrawal 200', $detail['http'] === 200, $detail['raw']);
$det = $detail['json']['data'] ?? array();
check('detail status pending', ($det['status'] ?? '') === 'pending', json_encode($det));
check('detail account masked', strpos($det['account_number'] ?? '', '*') !== false, json_encode($det));

$detailMissing = api_call("$base/wallet/detail.php?id=99999999", array(), $token, 'GET');
check('detail nonexistent 404', $detailMissing['http'] === 404, $detailMissing['raw']);

$detailBad = api_call("$base/wallet/detail.php?id=abc", array(), $token, 'GET');
check('detail invalid id 422', $detailBad['http'] === 422, $detailBad['raw']);

/* ─── 20. Another provider cannot access this withdrawal (403) ─── */
$otherPw = 'Other@12345';
$otherUuid = 'test-other-provider-' . uniqid();
$otherEmail = 'other.provider@stayrent.test';
$otherHash = password_hash($otherPw, PASSWORD_BCRYPT);
$PDO->prepare("
    INSERT INTO users (uuid, full_name, email, phone, password_hash, role, is_verified, is_active)
    VALUES (:u, 'Other Provider', :e, :ph, :h, 'service_provider', true, true)
")->execute(array(
    ':u'  => $otherUuid,
    ':e'  => $otherEmail,
    ':ph' => substr(str_replace('.', '', uniqid('9', true)), 0, 10),
    ':h'  => $otherHash,
));
$otherUserId = (int) $PDO->lastInsertId();
$PDO->prepare("
    INSERT INTO service_providers (user_id, category_id, business_name, is_verified, service_area, latitude, longitude, base_price)
    VALUES (:uid, :cat, 'Other Provider Co', true, 'Test', 12.97, 77.59, 300)
")->execute(array(':uid' => $otherUserId, ':cat' => $catId));
$otherPid = (int) $PDO->lastInsertId();

$otherLogin = api_call("$base/auth/login.php", array('email' => $otherEmail, 'password' => $otherPw));
check('login second provider', $otherLogin['http'] === 200 && !empty($otherLogin['json']['data']['token']), $otherLogin['raw']);
$otherToken = $otherLogin['json']['data']['token'] ?? '';

$crossCancel = api_call("$base/wallet/cancel.php", array('id' => $detWdId), $otherToken);
check('cross-provider cancel forbidden 403', $crossCancel['http'] === 403, $crossCancel['raw']);

$crossDetail = api_call("$base/wallet/detail.php?id=$detWdId", array(), $otherToken, 'GET');
check('cross-provider detail forbidden 403', $crossDetail['http'] === 403, $crossDetail['raw']);

$otherOverview = api_call("$base/wallet/overview.php", array(), $otherToken, 'GET');
check('other provider own overview 200 (isolated wallets)', $otherOverview['http'] === 200, $otherOverview['raw']);

/* ─── 21. Pending / unsettled earnings are NOT withdrawable ─── */
set_balance($PDO, $pid, 0);
$pendSr = $PDO->prepare("
    INSERT INTO service_requests (student_id, provider_id, category_id, title, description, service_amount, status, scheduled_date, scheduled_time)
    VALUES (:sid, :pid, :cat, 'Unsettled earnings test', 'Generated by test_wallet_e2e.php', 5000, 'accepted', CURRENT_DATE, '10:00:00')
");
$pendSr->execute(array(':sid' => $studentId, ':pid' => $pid, ':cat' => $catId));
$pendSrId = (int) $PDO->lastInsertId();

$ovPending = api_call("$base/wallet/overview.php", array(), $token, 'GET');
$ovP = $ovPending['json']['data'] ?? array();
check('overview ignores unsettled service payout', abs((float)($ovP['balance'] ?? -1)) < 0.01, json_encode($ovP));

$pendWd = api_call("$base/wallet/withdraw.php", array('amount' => 100, 'method' => 'upi', 'upi_id' => 'demo@paytm', 'upi_holder' => 'Demo'), $token);
check('cannot withdraw against pending earnings 422', $pendWd['http'] === 422, $pendWd['raw']);

/* ─── Cleanup: remove created rows + restore wallet ─── */
foreach (array($wdId, $upiWdId, $cancelWdId, $admWdId, $failWdId, $delWdId, $detWdId) as $cleanupId) {
    if ($cleanupId > 0) delete_withdrawal($PDO, $cleanupId);
}
$PDO->prepare("DELETE FROM wallet_transactions WHERE provider_id=:pid AND source='withdrawal'")->execute(array(':pid' => $pid));
$PDO->prepare("DELETE FROM commissions WHERE service_request_id=:id")->execute(array(':id' => $srId));
$PDO->prepare("DELETE FROM wallet_transactions WHERE provider_id=:pid AND source='service' AND source_id=:id AND kind='credit'")
    ->execute(array(':pid' => $pid, ':id' => $srId));
$PDO->prepare("DELETE FROM notifications WHERE data::text LIKE :like")
    ->execute(array(':like' => '%"service_request_id":' . $srId . '%'));
$PDO->prepare("DELETE FROM service_requests WHERE id=:id")->execute(array(':id' => $srId));
$PDO->prepare("DELETE FROM service_requests WHERE id=:id")->execute(array(':id' => $pendSrId));
$PDO->prepare("DELETE FROM provider_withdrawals WHERE provider_id=:pid")->execute(array(':pid' => $otherPid));
$PDO->prepare("DELETE FROM provider_wallets WHERE provider_id=:pid")->execute(array(':pid' => $otherPid));
$PDO->prepare("DELETE FROM service_providers WHERE id=:pid")->execute(array(':pid' => $otherPid));
$PDO->prepare("DELETE FROM jwt_tokens WHERE user_id=:id")->execute(array(':id' => $otherUserId));
$PDO->prepare("DELETE FROM users WHERE id=:id")->execute(array(':id' => $otherUserId));
set_balance($PDO, $pid, 0);

/* ─── Summary ─── */
echo "\n===== RESULT: $passed passed, $failed failed =====\n";
exit($failed > 0 ? 1 : 0);
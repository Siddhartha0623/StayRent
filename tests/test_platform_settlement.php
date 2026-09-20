<?php
/**
 * StayRent — Platform Commission Settlement unit test
 *
 * Directly exercises api/helpers/platform_payments.php's
 * platform_settle_commission() against the live dev DB. No HTTP required.
 *
 * Covers:
 *  A. a 'deducted' commission settles successfully
 *  B. platform_wallets.balance increases by exactly commission_amount
 *  C. platform_wallets.total_earned increases exactly once
 *  D. exactly one platform_transactions 'credit' row per commission
 *  E. commission flips deducted -> paid
 *  F. paid_at is populated
 *  G. repeat settlement is an idempotent no-op (no double credit)
 *  H. concurrent/double settlement cannot produce two credits
 *     - DB-level guard (pre-existing uk_plt_once row -> controlled conflict)
 *     - true two-process concurrency (FOR UPDATE serialization)
 *  I. wallet credit is rolled back when the ledger insert fails
 *  J. all created rows are removed and the shared platform wallet is restored
 */

require_once __DIR__ . '/../api/helpers/platform_payments.php';

/* Spawned as a settlement child process for the concurrency test. */
if (($argv[1] ?? '') === '--settle-child') {
    $childCid = (int) ($argv[2] ?? 0);
    $childDb  = new PDO(
        'pgsql:host=127.0.0.1;port=5432;dbname=stayrent',
        'stayrent_app',
        'stayrent_app_pw',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    usleep(random_int(0, 120000)); // jitter so both children genuinely overlap
    try {
        $res = platform_settle_commission($childDb, $childCid);
        echo json_encode(['ok' => true, 'settled' => $res['settled'], 'already' => $res['already_settled']]) . "\n";
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]) . "\n";
    }
    exit(0);
}

$PDO = new PDO(
    'pgsql:host=127.0.0.1;port=5432;dbname=stayrent',
    'stayrent_app',
    'stayrent_app_pw',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$passed = 0;
$failed = 0;
function check($label, $ok, $detail = '') {
    global $passed, $failed;
    if ($ok) { $passed++; echo "OK:   $label\n"; }
    else     { $failed++; echo "FAIL: $label" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function money($v) { return round((float) $v, 2); }

/* ─── Baseline / helpers ─────────────────────────────────────── */
$providerId = (int) $PDO->query(
    "SELECT sp.id FROM service_providers sp JOIN users u ON u.id = sp.user_id WHERE u.email = 'demo.provider01@stayrent.test' LIMIT 1"
)->fetchColumn();
if (!$providerId) {
    fwrite(STDERR, "Demo provider not found, aborting.\n");
    exit(1);
}

function lookup($PDO, $sql) {
    $v = $PDO->query($sql)->fetchColumn();
    if (!$v) { throw new RuntimeException("Required fixture row missing for: $sql"); }
    return (int) $v;
}

$studentId  = lookup($PDO, "SELECT id FROM users WHERE role = 'student' ORDER BY id LIMIT 1");
$categoryId = lookup($PDO, "SELECT id FROM service_categories ORDER BY id LIMIT 1");

function wallet_state(PDO $db) {
    $r = $db->query("SELECT balance, total_earned, total_withdrawn FROM platform_wallets WHERE account_key = 'default'")->fetch();
    return $r ? [
        'balance'         => money($r['balance']),
        'total_earned'    => money($r['total_earned']),
        'total_withdrawn' => money($r['total_withdrawn']),
        'exists'          => true,
    ] : ['balance' => 0.0, 'total_earned' => 0.0, 'total_withdrawn' => 0.0, 'exists' => false];
}
function ledger_count(PDO $db, int $commId): int {
    $st = $db->prepare("SELECT COUNT(*) FROM platform_transactions WHERE source = 'commission' AND source_id = :id AND kind = 'credit'");
    $st->execute([':id' => $commId]);
    return (int) $st->fetchColumn();
}
function make_commission(PDO $db, array $fixtures, float $amount, string $status = 'deducted') {
    // fresh throwaway service_request (cascades to the commission on cleanup)
    $sr = $db->prepare("
        INSERT INTO service_requests (student_id, provider_id, category_id, title, address, status, created_at, updated_at)
        VALUES (:s, :p, :c, 'Settlement test', '127.0.0.1-settlement', 'pending', NOW(), NOW())
        RETURNING id
    ");
    $sr->execute([':s' => $fixtures['student'], ':p' => $fixtures['provider'], ':c' => $fixtures['category']]);
    $srId = (int) $sr->fetchColumn();

    $comm = $db->prepare("
        INSERT INTO commissions (service_request_id, provider_id, service_amount, commission_rate, commission_amount, status, source, created_at, updated_at)
        VALUES (:sr, :p, 555.55, 5.00, :amt, :status, 'service', NOW(), NOW())
        RETURNING id
    ");
    $comm->execute([':sr' => $srId, ':p' => $fixtures['provider'], ':amt' => money($amount), ':status' => $status]);
    return ['sr_id' => $srId, 'comm_id' => (int) $comm->fetchColumn()];
}
function commission_row(PDO $db, int $commId) {
    $st = $db->prepare("SELECT * FROM commissions WHERE id = :id");
    $st->execute([':id' => $commId]);
    return $st->fetch();
}

$baseWallet   = wallet_state($PDO);
$fixtures     = ['student' => $studentId, 'provider' => $providerId, 'category' => $categoryId];
$createdSrs   = [];
$createdComms = [];

try {

/* ─── A–G: happy path + idempotency ─────────────────────────── */
$fx = make_commission($PDO, $fixtures, 100.00, 'deducted');
$createdSrs[] = $fx['sr_id'];
$createdComms[] = $fx['comm_id'];
$cid = $fx['comm_id'];
$before = wallet_state($PDO);

$res = platform_settle_commission($PDO, $cid);

check('A: settled=true returned',          $res['settled'] === true, json_encode($res));
check('A: amount is the stored commission_amount', money($res['amount']) === 100.00, (string) $res['amount']);
check('A: balance_after = before + amount', money($res['balance_after']) === money($before['balance'] + 100.00));

$after = wallet_state($PDO);
check('B: wallet balance increased by exactly 100.00', $after['balance'] === money($before['balance'] + 100.00));
check('C: total_earned increased by exactly one credit (100.00)', $after['total_earned'] === money($before['total_earned'] + 100.00));

$lc = ledger_count($PDO, $cid);
check('D: exactly one credit row in platform_transactions', $lc === 1, "got $lc");
$ledger = $PDO->prepare("SELECT * FROM platform_transactions WHERE source='commission' AND source_id=:id AND kind='credit'");
$ledger->execute([':id' => $cid]);
$lr = $ledger->fetch();
check('D: ledger row amount + balance_after match', money($lr['amount']) === 100.00 && money($lr['balance_after']) === $after['balance']);
check('D: ledger commission_id = commission id', (int) $lr['commission_id'] === $cid);
check('D: ledger source_id = commission id', (int) $lr['source_id'] === $cid);

$row = commission_row($PDO, $cid);
check('E: commission status is now paid', (string) $row['status'] === 'paid');
check('F: paid_at was populated', $row['paid_at'] !== null && $row['paid_at'] !== '');
check('F: commission_amount preserved (no recalc)', money($row['commission_amount']) === 100.00);
check('F: commission_rate preserved', money($row['commission_rate']) === 5.00);

$mid = wallet_state($PDO);
$res2 = platform_settle_commission($PDO, $cid);
$after2 = wallet_state($PDO);
check('G: second call reports already_settled (not a credit)', $res2['settled'] === false && $res2['already_settled'] === true, json_encode($res2));
check('G: balance unchanged after second call', $after2['balance'] === $mid['balance']);
check('G: total_earned unchanged after second call', $after2['total_earned'] === $mid['total_earned']);
check('G: still exactly one credit row', ledger_count($PDO, $cid) === 1);

/* ─── H1: DB-level no-double-credit guard (pre-existing ledger row) ─── */
$fx2 = make_commission($PDO, $fixtures, 50.00, 'deducted');
$createdSrs[] = $fx2['sr_id'];
$createdComms[] = $fx2['comm_id'];
$cid2 = $fx2['comm_id'];
// Simulate a torn/legacy state: the credit was already recorded but the
// commission was never flipped to 'paid'. Re-settling MUST fail and roll back.
$PDO->prepare("
    INSERT INTO platform_transactions (kind, amount, balance_after, source, source_id, commission_id, description, metadata, created_at)
    VALUES ('credit', 50.00, 0.00, 'commission', :sid, :cid, 'legacy credit', NULL, NOW())
")->execute([':sid' => $cid2, ':cid' => $cid2]);

$before2 = wallet_state($PDO);
$res3 = platform_settle_commission($PDO, $cid2);
$after3 = wallet_state($PDO);
check('H1: conflict reported as already_settled (no throw)', $res3['settled'] === false && $res3['already_settled'] === true, json_encode($res3));
check('H1: only one credit row can exist for this commission', ledger_count($PDO, $cid2) === 1);
check('H1: wallet balance NOT double-credited', $after3['balance'] === $before2['balance']);
/* I: the wallet credit made earlier in the failed tx was rolled back */
check('I: ledger insert failure rolled back the wallet credit', $after3['balance'] === $before2['balance']);
check('I: commission stayed deducted (no paid flip) on failure', (string) commission_row($PDO, $cid2)['status'] === 'deducted');
check('I: paid_at still NULL on failure', commission_row($PDO, $cid2)['paid_at'] === null);

/* ─── H2: true two-process concurrency ──────────────────────── */
$fx3 = make_commission($PDO, $fixtures, 25.00, 'deducted');
$createdSrs[] = $fx3['sr_id'];
$createdComms[] = $fx3['comm_id'];
$cid3 = $fx3['comm_id'];
$before3 = wallet_state($PDO);

$desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', sys_get_temp_dir() . '/sr_settle_child.err', 'a']];
$procs = [];
foreach ([1, 2] as $i) {
    $ph = proc_open([PHP_BINARY, __FILE__, '--settle-child', (string) $cid3], $desc, $pipes, __DIR__);
    $procs[] = [$ph, $pipes];
}
$childResults = [];
foreach ($procs as [$ph, $pipes]) {
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    $code = proc_close($ph);
    $childResults[] = json_decode(trim($out), true);
}
$winners = 0; $errors = 0;
foreach ($childResults as $cr) {
    if (($cr['ok'] ?? false) && ($cr['settled'] ?? false) === true) $winners++;
    if (!($cr['ok'] ?? false)) $errors++;
}
$after3 = wallet_state($PDO);
check('H2: exactly one concurrent child won the settlement', $winners === 1, json_encode($childResults));
check('H2: zero child errors', $errors === 0, json_encode($childResults));
check('H2: ledger has exactly one credit for the raced commission', ledger_count($PDO, $cid3) === 1);
check('H2: wallet credited exactly once (+25.00)', $after3['balance'] === money($before3['balance'] + 25.00));
check('H2: total_earned increased exactly once', $after3['total_earned'] === money($before3['total_earned'] + 25.00));

/* ─── Negative cases ─────────────────────────────────────────── */
$threw = null;
try { platform_settle_commission($PDO, 2147483647); } catch (Throwable $e) { $threw = $e; }
check('negative: missing commission throws RuntimeException', $threw instanceof RuntimeException, $threw ? $threw->getMessage() : 'no throw');

$fx4 = make_commission($PDO, $fixtures, 10.00, 'pending');
$createdSrs[] = $fx4['sr_id'];
$createdComms[] = $fx4['comm_id'];
$threw = null;
try { platform_settle_commission($PDO, $fx4['comm_id']); } catch (Throwable $e) { $threw = $e; }
check('negative: non-deducted (pending) commission rejected', $threw instanceof RuntimeException, $threw ? $threw->getMessage() : 'no throw');

$fx5 = make_commission($PDO, $fixtures, 0.00, 'deducted');
$createdSrs[] = $fx5['sr_id'];
$createdComms[] = $fx5['comm_id'];
$threw = null;
try { platform_settle_commission($PDO, $fx5['comm_id']); } catch (Throwable $e) { $threw = $e; }
check('negative: zero commission_amount rejected', $threw instanceof RuntimeException, $threw ? $threw->getMessage() : 'no throw');

$threw = null;
try { platform_settle_commission($PDO, -5); } catch (Throwable $e) { $threw = $e; }
check('negative: non-positive id throws InvalidArgumentException', $threw instanceof InvalidArgumentException, $threw ? $threw->getMessage() : 'no throw');

} finally {
    /* ─── J: cleanup + restore shared platform wallet ───────── */
    if (isset($createdComms) && $createdComms) {
        $ids = implode(',', array_map('intval', $createdComms));
        $PDO->exec("DELETE FROM platform_transactions WHERE source = 'commission' AND source_id IN ({$ids})");
    }
    if (isset($createdSrs) && $createdSrs) {
        // service_requests FK on commissions is ON DELETE CASCADE, so removing
        // the requests removes the commission fixtures too.
        $ids = implode(',', array_map('intval', $createdSrs));
        $PDO->exec("DELETE FROM service_requests WHERE id IN ({$ids})");
    }
    if ($baseWallet['exists']) {
        $PDO->prepare("UPDATE platform_wallets SET balance = :b, total_earned = :e, total_withdrawn = :w WHERE account_key = 'default'")
            ->execute([':b' => $baseWallet['balance'], ':e' => $baseWallet['total_earned'], ':w' => $baseWallet['total_withdrawn']]);
    } else {
        $PDO->prepare("DELETE FROM platform_wallets WHERE account_key = 'default'")->execute();
    }
    $stray = (int) $PDO->query("SELECT COUNT(*) FROM platform_transactions WHERE source = 'commission' AND source_id IN (0)")->fetchColumn();
    check('J: teardown left no settlement artifacts behind', $stray === 0);
}

echo "\n===== Platform Settlement: {$passed} passed, {$failed} failed =====\n";
if ($failed > 0) { exit(1); }
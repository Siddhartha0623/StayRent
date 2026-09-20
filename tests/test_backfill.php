<?php
/**
 * StayRent — Existing Commission Backfill (Step 3) + Idempotency test
 *
 * Moves every existing collectible commission:
 *     commissions.status = 'deducted' AND commission_amount > 0
 * through the ONLY sanctioned mechanism: platform_settle_commission().
 *
 * The backfill NEVER touches platform_wallets / platform_transactions
 * directly; the helper owns the per-commission transaction, so the whole run
 * is a series of short transactions (no single huge lock held). -Refunded /
 * paid / pending commissions are left untouched.
 *
 * Idempotent: already-paid commissions return already_settled -> re-running
 * this test is a clean no-op (no double credit).
 */

require_once __DIR__ . '/../api/helpers/platform_payments.php';

$db = new PDO(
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

function wallet_state(PDO $db): array {
    $r = $db->query("SELECT balance, total_earned, total_withdrawn FROM platform_wallets WHERE account_key = 'default'")->fetch();
    return $r ? [
        'balance'         => money($r['balance']),
        'total_earned'    => money($r['total_earned']),
        'total_withdrawn' => money($r['total_withdrawn']),
        'exists'          => true,
    ] : ['balance' => 0.0, 'total_earned' => 0.0, 'total_withdrawn' => 0.0, 'exists' => false];
}

/* Settle one batch of commission ids through the helper; never touches the
   wallet/ledger tables directly. */
function run_backfill(PDO $db, array $ids): array {
    $settled = 0;
    $amount  = 0.0;
    $errors  = [];
    foreach ($ids as $cid) {
        try {
            $res = platform_settle_commission($db, (int) $cid);
            if (!empty($res['settled'])) {
                $settled++;
                $amount = money($amount + (float) $res['amount']);
            } elseif (empty($res['already_settled'])) {
                $errors[] = ['id' => (int) $cid, 'error' => 'No-op result: ' . json_encode($res)];
            }
        } catch (Throwable $e) {
            $errors[] = ['id' => (int) $cid, 'error' => $e->getMessage()];
        }
    }
    return ['settled' => $settled, 'amount' => $amount, 'errors' => $errors];
}

try {

/* ─── BEFORE: snapshot + pre-run report (req 8) ─────────────── */
$before      = $db->query("SELECT COUNT(*) AS c, COALESCE(SUM(commission_amount), 0) AS t FROM commissions WHERE status = 'deducted' AND commission_amount > 0")->fetch();
$beforeCount = (int) $before['c'];
$beforeTotal = money($before['t']);
$wallet0     = wallet_state($db);

echo "───────────────────────────── PRE-BACKFILL REPORT ─────────────────────────────\n";
echo "deducted commissions found (commission_amount > 0): {$beforeCount}\n";
echo "total commission_amount:                          ₹{$beforeTotal}\n";
echo "previous platform balance:                        ₹{$wallet0['balance']}\n";
echo "expected platform balance after:                  ₹" . money($wallet0['balance'] + $beforeTotal) . "\n";
echo "────────────────────────────────────────────────────────────────────────────────\n";

$ids = [];
$settledCount1 = 0;
$settledAmount1 = 0.0;
if ($beforeCount > 0) {
    $st = $db->query("SELECT id, service_amount, commission_rate, commission_amount FROM commissions WHERE status = 'deducted' AND commission_amount > 0 ORDER BY id");
    while ($row = $st->fetch()) { $ids[] = (int) $row['id']; }
}

/* ═══ BEFORE-run : cross-table ledger invariants (valid pre or post backfill) ═══ */
$paidBefore   = $db->query("SELECT COUNT(*) AS c, COALESCE(SUM(commission_amount), 0) AS t FROM commissions WHERE status = 'paid'")->fetch();
$credBefore   = (int) $db->query("SELECT COUNT(*) FROM platform_transactions WHERE source = 'commission'")->fetchColumn();
$credSumBefore = money($db->query("SELECT COALESCE(SUM(amount), 0) FROM platform_transactions WHERE source = 'commission'")->fetchColumn());
$dupsBefore   = $db->query("SELECT source_id, COUNT(*) FROM platform_transactions WHERE source = 'commission' GROUP BY source_id HAVING COUNT(*) > 1")->fetchAll();

check('pre: every paid commission has exactly one credit row', (int) $paidBefore['c'] === $credBefore,
    "paid={$paidBefore['c']} credits=$credBefore");
check('pre: zero duplicated commission settlements', count($dupsBefore) === 0, json_encode($dupsBefore));
check('pre: wallet balance == sum of commission credits (closed ledger)', $wallet0['balance'] === $credSumBefore,
    "balance={$wallet0['balance']} creditSum=$credSumBefore");

/* ═══ STEP 1: real backfill (per-commission transactions, req 12/13) ═══ */
if ($beforeCount === 0) {
    echo "\n(nothing to backfill — deducted>0 commissions found: 0)\n";
} else {
    echo "\nSettling {$beforeCount} commissions one-by-one via platform_settle_commission()...\n";
    $result = run_backfill($db, $ids);
    echo "settled: {$result['settled']}, total: ₹{$result['amount']}\n";
    foreach ($result['errors'] as $err) {
        echo "FAILED COMMISSION #{$err['id']}: {$err['error']}\n";
        check('error reported for commission #' . $err['id'] . ' (no silent continue)', true);
    }
    check('all deducted>0 commissions settled (0 errors)', count($result['errors']) === 0,
        count($result['errors']) . ' error(s): ' . implode('; ', array_column($result['errors'], 'error')));
    check('settled count matches pre-backfill count', $result['settled'] === $beforeCount, "{$result['settled']} vs $beforeCount");
    check('settled amount matches pre-backfill total', money($result['amount']) === $beforeTotal);

    $settledCount1 = $result['settled'];
    $settledAmount1 = $result['amount'];
}

/* ═══ STEP 2: verification after backfill (req 10/11) ═══ */
$after  = $db->query("SELECT COUNT(*) AS c, COALESCE(SUM(commission_amount), 0) AS t FROM commissions WHERE status = 'deducted' AND commission_amount > 0")->fetch();
$paid   = $db->query("SELECT COUNT(*) AS c, COALESCE(SUM(commission_amount), 0) AS t FROM commissions WHERE status = 'paid'")->fetch();
$wallet1 = wallet_state($db);
$credN  = (int) $db->query("SELECT COUNT(*) FROM platform_transactions WHERE source = 'commission'")->fetchColumn();
$credSum = money($db->query("SELECT COALESCE(SUM(amount), 0) FROM platform_transactions WHERE source = 'commission'")->fetchColumn());

check('no deducted>0 commissions remain', (int) $after['c'] === 0, "{$after['c']} remain");
check('this run paid exactly the settled commissions',
    (int) $paid['c'] - (int) $paidBefore['c'] === $settledCount1,
    "paid={$paid['c']} (+{$settledCount1} expected)");
check('this run settled exactly the pre-backfill deducted total',
    money($paid['t'] - $paidBefore['t']) === money($settledAmount1),
    money($paid['t'] - $paidBefore['t']) . " vs $settledAmount1");
check('previous balance + backfilled amount = final balance',
    money($wallet1['balance']) === money($wallet0['balance'] + $settledAmount1),
    "{$wallet1['balance']} vs " . money($wallet0['balance'] + $settledAmount1));
check('total_earned == previous total_earned + backfilled amount',
    money($wallet1['total_earned']) === money($wallet0['total_earned'] + $settledAmount1),
    "{$wallet1['total_earned']} vs " . money($wallet0['total_earned'] + $settledAmount1));
check('exactly one commission credit row per this-run settlement',
    $credN - $credBefore === $settledCount1,
    "credits={$credN} (+{$settledCount1} expected), before={$credBefore}");
check('sum of commission credits increased by exactly the settled amount',
    money($credSum - $credSumBefore) === money($settledAmount1),
    "$credSum vs $credSumBefore + $settledAmount1");
if ($credN > 0) {
    check('final wallet balance == last ledger balance_after (ledger continuity)',
        money($wallet1['balance']) === money($db->query("SELECT balance_after FROM platform_transactions WHERE source = 'commission' ORDER BY id DESC LIMIT 1")->fetchColumn()),
        "{$wallet1['balance']} vs last balance_after");
} else {
    check('final wallet balance == last ledger balance_after (empty ledger)',
        money($wallet1['balance']) === 0.0, "balance={$wallet1['balance']}");
}
$dups = $db->query("SELECT source_id, COUNT(*) FROM platform_transactions WHERE source = 'commission' GROUP BY source_id HAVING COUNT(*) > 1")->fetchAll();
check('zero duplicated commission settlements', count($dups) === 0, json_encode($dups));

/* ═══ STEP 3: idempotent re-run (req 5) ═══ */
$result2 = run_backfill($db, $ids);
$wallet2 = wallet_state($db);
check('re-run settles 0 commissions (already paid → no-op)', $result2['settled'] === 0 && count($result2['errors']) === 0,
    json_encode($result2));
check('re-run did not change balance', $wallet2['balance'] === $wallet1['balance']);
check('re-run did not change total_earned', $wallet2['total_earned'] === $wallet1['total_earned']);
check('re-run created no extra credits',
    (int) $db->query("SELECT COUNT(*) FROM platform_transactions WHERE source = 'commission'")->fetchColumn() === $credN);

/* ═══ FINAL REPORT (req: report exactly) ═══ */
echo "\n───────────────────────────── BACKFILL REPORT ──────────────────────────────────\n";
echo "deducted commissions found before backfill:       {$beforeCount}\n";
echo "total amount before backfill:                     ₹{$beforeTotal}\n";
echo "number successfully settled:                      " . ($settledCount1 ?? 0) . "\n";
echo "total amount settled:                             ₹" . ($settledAmount1 ?? 0.0) . "\n";
echo "previous platform balance:                        ₹{$wallet0['balance']}\n";
echo "final platform balance:                           ₹{$wallet1['balance']}\n";
echo "platform total_earned before:                     ₹{$wallet0['total_earned']}\n";
echo "platform total_earned after:                      ₹{$wallet1['total_earned']}\n";
echo "commission credits created:                       {$credN}\n";
echo "sum of commission ledger credits:                 ₹{$credSum}\n";
echo "duplicate settlements detected:                   " . count($dups) . "\n";
echo "failures:                                         " . (($result['errors'] ?? []) ? implode('; ', array_map(fn ($e) => '#' . $e['id'] . ': ' . $e['error'], $result['errors'])) : 'none') . "\n";
echo "──────────────────────────────────────────────────────────────────────────────────\n";

} catch (Throwable $e) {
    fwrite(STDERR, "BACKFILL ABORTED: " . $e->getMessage() . "\n");
    exit(2);
}

echo "\n===== Backfill test: {$passed} passed, {$failed} failed =====\n";
if ($failed > 0) { exit(1); }
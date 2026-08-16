<?php
/**
 * StayRent Service Provider Portal - Withdraw API
 *
 * POST /services/api/wallet/withdraw.php
 * { amount, bank_name, account_holder, account_number, ifsc_code }
 */

require_once __DIR__ . '/../../includes/init.php';
require_once dirname(__DIR__, 3) . '/api/helpers/payments.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$pid = svc_provider_id();

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    $raw = $_POST;
}

$amount        = round((float) ($raw['amount'] ?? 0), 2);
$bankName      = trim((string) ($raw['bank_name'] ?? ''));
$accountHolder = trim((string) ($raw['account_holder'] ?? ''));
$accountNumber = trim((string) ($raw['account_number'] ?? ''));
$ifsc          = strtoupper(trim((string) ($raw['ifsc_code'] ?? '')));

$errors = [];
if ($amount < 100) {
    $errors['amount'] = 'Minimum withdrawal is ₹100.';
}
if ($bankName === '')      { $errors['bank_name'] = 'Bank name is required.'; }
if ($accountHolder === '') { $errors['account_holder'] = 'Account holder name is required.'; }
if ($accountNumber === '') { $errors['account_number'] = 'Account number is required.'; }
if (strlen($ifsc) < 6)     { $errors['ifsc_code'] = 'Valid IFSC code is required.'; }
if ($errors) {
    sendError('Please fix the highlighted fields.', 422, $errors);
}

try {
    $db = db();
    $db->beginTransaction();

    // Ensure wallet exists, then check balance
    $db->prepare("INSERT INTO provider_wallets (provider_id) VALUES (:pid) ON DUPLICATE KEY UPDATE provider_id = provider_id")
        ->execute([':pid' => $pid]);

    // Lock the wallet row for the duration of the transaction so concurrent
    // withdrawals are serialized and cannot overdraw.
    $w = $db->prepare("SELECT balance FROM provider_wallets WHERE provider_id = :pid FOR UPDATE");
    $w->execute([':pid' => $pid]);
    $balance = (float) $w->fetch()['balance'];

    if ($amount > $balance) {
        $db->rollBack();
        sendError('Insufficient wallet balance.', 422, ['amount' => 'Available balance is ₹' . number_format($balance, 2)]);
    }

    // Hold the money immediately; admin refunds on rejection.
    $hold = $db->prepare("
        UPDATE provider_wallets
        SET balance = balance - :amount, total_withdrawn = total_withdrawn + :amount2
        WHERE provider_id = :pid
    ");
    $hold->execute([':pid' => $pid, ':amount' => $amount, ':amount2' => $amount]);

    $ins = $db->prepare("
        INSERT INTO provider_withdrawals
            (provider_id, amount, status, bank_name, account_holder, account_number, ifsc_code)
        VALUES (:pid, :amount, 'pending', :bank, :holder, :acc, :ifsc)
    ");
    $ins->execute([
        ':pid'    => $pid,
        ':amount' => $amount,
        ':bank'   => $bankName,
        ':holder' => $accountHolder,
        ':acc'    => $accountNumber,
        ':ifsc'   => $ifsc,
    ]);
    $withdrawalId = (int) $db->lastInsertId();

    // Append the immutable hold audit row so this withdrawal is fully
    // traceable; admin rejection restores the balance with a matching 'release'
    // row (see api/admin/withdrawals.php).
    payment_wallet_log($db, (int) $pid, 'hold', $amount, round($balance - $amount, 2), 'withdrawal', $withdrawalId, [
        'withdrawal_id' => $withdrawalId,
        'description'   => 'Withdrawal #' . $withdrawalId . ' hold',
    ]);

    $db->commit();

    sendSuccess([
        'requested' => $amount,
        'new_balance' => round($balance - $amount, 2),
    ], 'Withdrawal request submitted for review.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    sendError('Failed to submit withdrawal.', 500);
}

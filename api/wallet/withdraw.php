<?php
/**
 * StayRent API - Provider Withdrawal Request
 *
 * POST /api/wallet/withdraw.php
 *
 * Auth: service_provider only
 *
 * Body (bank):
 *   { "amount": 500, "method": "bank",
 *     "bank_name": "SBI", "account_holder": "A. Kumar",
 *     "account_number": "1234567890", "ifsc_code": "SBIN0000001" }
 *
 * Body (UPI):
 *   { "amount": 500, "method": "upi", "upi_id": "9876543210@paytm" }
 *
 * Money is held at request time (debit wallet + hold ledger row). Admin
 * completes / rejects / cancels / fails the request on the portal / API.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('service_provider');
$input = getJsonInput();
if (!is_array($input)) {
    sendError('Invalid JSON body');
}

$amount = round((float) ($input['amount'] ?? 0), 2);
$method = strtolower(trim((string) ($input['method'] ?? 'bank')));
$errors = [];

if (!in_array($method, ['bank', 'upi'], true)) {
    $errors['method'] = 'Method must be bank or upi.';
}
if ($amount < 100) {
    $errors['amount'] = 'Minimum withdrawal is ₹100.';
}

if ($method === 'upi') {
    $upiId = trim((string) ($input['upi_id'] ?? ''));
    if ($upiId === '') {
        $errors['upi_id'] = 'UPI VPA is required.';
    } elseif (!preg_match('/^[a-zA-Z0-9._-]+@[a-zA-Z][a-zA-Z0-9._-]*$/', $upiId)) {
        $errors['upi_id'] = 'Invalid UPI VPA format (expected user@provider).';
    }
    $upiHolder = trim((string) ($input['upi_holder'] ?? ''));
    if ($upiHolder === '') {
        $errors['upi_holder'] = 'Account holder name is required.';
    }
    // Bank fields ignored when method=upi
} else {
    $bankName  = trim((string) ($input['bank_name'] ?? ''));
    $holder    = trim((string) ($input['account_holder'] ?? ''));
    $accountNo = trim((string) ($input['account_number'] ?? ''));
    $ifsc      = strtoupper(trim((string) ($input['ifsc_code'] ?? '')));

    if ($bankName === '') { $errors['bank_name'] = 'Bank name is required.'; }
    if ($holder === '')   { $errors['account_holder'] = 'Account holder name is required.'; }
    if ($accountNo === ''){ $errors['account_number'] = 'Account number is required.'; }
    if (strlen($ifsc) < 6){ $errors['ifsc_code'] = 'Valid IFSC code is required.'; }
}

if ($errors) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $db->beginTransaction();

    $provStmt = $db->prepare("SELECT id FROM service_providers WHERE user_id = :uid");
    $provStmt->execute([':uid' => $user['id']]);
    $prov = $provStmt->fetch();
    if (!$prov) {
        $db->rollBack();
        sendError('Provider profile not found');
    }
    $pid = (int) $prov['id'];

    $db->prepare("INSERT INTO provider_wallets (provider_id) VALUES (:pid) ON CONFLICT (provider_id) DO NOTHING")
        ->execute([':pid' => $pid]);

    $w = $db->prepare("SELECT balance FROM provider_wallets WHERE provider_id = :pid FOR UPDATE");
    $w->execute([':pid' => $pid]);
    $wallet = $w->fetch();
    $balance = (float) ($wallet['balance'] ?? 0);

    if ($amount > $balance) {
        $db->rollBack();
        sendError('Insufficient wallet balance.', 422, [
            'amount' => 'Available balance is ₹' . number_format($balance, 2),
        ]);
    }

    // Hold: debit wallet + bump total_withdrawn
    $hold = $db->prepare("
        UPDATE provider_wallets
        SET balance = balance - :amount, total_withdrawn = total_withdrawn + :amount2
        WHERE provider_id = :pid
    ");
    $hold->execute([':pid' => $pid, ':amount' => $amount, ':amount2' => $amount]);

    if ($method === 'upi') {
        $ins = $db->prepare("
            INSERT INTO provider_withdrawals
                (provider_id, amount, status, method, upi_id, upi_holder)
            VALUES (:pid, :amount, 'pending', 'upi', :upi_id, :upi_holder)
        ");
        $ins->execute([
            ':pid'        => $pid,
            ':amount'     => $amount,
            ':upi_id'     => $input['upi_id'],
            ':upi_holder' => $input['upi_holder'],
        ]);
    } else {
        $ins = $db->prepare("
            INSERT INTO provider_withdrawals
                (provider_id, amount, status, method, bank_name, account_holder, account_number, ifsc_code)
            VALUES (:pid, :amount, 'pending', 'bank', :bank, :holder, :acc, :ifsc)
        ");
        $ins->execute([
            ':pid'    => $pid,
            ':amount' => $amount,
            ':bank'   => $bankName,
            ':holder' => $holder,
            ':acc'    => $accountNo,
            ':ifsc'   => $ifsc,
        ]);
    }

    $wdId = (int) $db->lastInsertId();
    $newBalance = round($balance - $amount, 2);

    payment_wallet_log($db, $pid, 'hold', $amount, $newBalance, 'withdrawal', $wdId, [
        'withdrawal_id' => $wdId,
        'description'   => 'Withdrawal #' . $wdId . ' hold',
    ]);

    $db->commit();

    sendSuccess([
        'id'         => $wdId,
        'amount'     => $amount,
        'status'     => 'pending',
        'method'     => $method,
        'new_balance' => $newBalance,
    ], 'Withdrawal request submitted for review.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to submit withdrawal.');
    }
}

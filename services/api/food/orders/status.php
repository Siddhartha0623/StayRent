<?php
/**
 * StayRent Service Provider Portal - Food Order / Subscription Status API
 *
 * POST /services/api/food/orders/status.php
 *
 * Body: {
 *   "kind": "order" | "subscription",
 *   "id": 123,
 *   "status": "completed" | "delivered"
 * }
 *
 * Only the food provider who owns the order/subscription may update it.
 * When an order/subscription becomes completed/delivered for the first time
 * AND its payment is successful:
 *   * the food provider commission is exactly 10% (FOOD_COMMISSION_RATE),
 *   * 90% of the amount is credited to the provider wallet,
 *   * the 10% platform commission is recorded in `commissions`,
 *   * an immutable audit row is appended to `wallet_transactions`
 *     (uk_wt_credit makes the payout strictly once per food entity),
 * all inside a single database transaction. The payout is idempotent -
 * calling the endpoint twice can never credit the provider twice.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/food.php';
require_once dirname(__DIR__, 4) . '/api/helpers/payments.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$prov = svc_provider();
if (!$prov) {
    sendError('Provider profile not found.', 404);
}
$pid = (int) $prov['id'];

if (!svc_is_food_provider()) {
    sendError('The Food module is available for Home Cook and Home Kitchen providers only.', 403);
}

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    $raw = $_POST;
}

$kind   = (string) ($raw['kind'] ?? '');
$itemId = (int) ($raw['id'] ?? 0);
$status = strtolower(trim((string) ($raw['status'] ?? '')));

if (!in_array($kind, ['order', 'subscription'], true)) {
    sendError('Invalid kind. Use "order" or "subscription".', 422);
}
if ($itemId <= 0) {
    sendError('A valid food order/subscription id is required.', 422);
}
if (!in_array($status, ['completed', 'delivered'], true)) {
    sendError('Status must be "completed" or "delivered".', 422);
}

try {
    $db = db();

    $db->beginTransaction();

    if ($kind === 'order') {
        $stmt = $db->prepare("SELECT * FROM food_orders WHERE id = :id AND provider_id = :pid FOR UPDATE");
    } else {
        $stmt = $db->prepare("SELECT * FROM food_subscriptions WHERE id = :id AND provider_id = :pid FOR UPDATE");
    }
    $stmt->execute([':id' => $itemId, ':pid' => $pid]);
    $item = $stmt->fetch();

    if (!$item) {
        $db->rollBack();
        sendError('Food ' . $kind . ' not found for this provider.', 404);
    }

    $current = $item['status'];
    if (in_array($current, ['completed', 'cancelled', 'expired'], true)) {
        $db->rollBack();
        sendError("Cannot change status from '{$current}' to '{$status}'.", 422);
    }
    if ($item['payment_status'] !== 'paid') {
        $db->rollBack();
        sendError('Payment has not been received for this food ' . $kind . '. No payout can be made.', 422);
    }

    // Payout math: food providers are charged exactly FOOD_COMMISSION_RATE (10%).
    $amount    = (float) ($kind === 'order' ? $item['amount'] : $item['total_amount']);
    $rate      = (float) FOOD_COMMISSION_RATE;
    $commission = round($amount * $rate / 100, 2);
    $payout     = round($amount - $commission, 2);

    $source   = $kind === 'order' ? 'food_order' : 'food_subscription';
    $idColumn = $kind === 'order' ? 'food_order_id' : 'food_subscription_id';
    $now      = date('Y-m-d H:i:s');

    // 1. Update status + completion timestamp (idempotent guard also below)
    if ($kind === 'order') {
        $upd = $db->prepare("UPDATE food_orders SET status = 'completed', completed_at = :completed_at, updated_at = :updated_at WHERE id = :id");
        $upd->execute([':completed_at' => $now, ':updated_at' => $now, ':id' => $itemId]);
    } else {
        $upd = $db->prepare("UPDATE food_subscriptions SET status = 'completed', updated_at = :updated_at WHERE id = :id");
        $upd->execute([':updated_at' => $now, ':id' => $itemId]);
    }

    // 2. Commission record (idempotent via the unique food_order/subscription key)
    $comm = $db->prepare("
        INSERT INTO commissions ($idColumn, provider_id, service_amount, commission_rate, commission_amount, status, source, created_at, updated_at)
        VALUES (:item_id, :pid, :amount, :rate, :comm, 'deducted', :source, :created_at, :updated_at)
        ON CONFLICT ($idColumn) DO UPDATE SET
            commission_amount = EXCLUDED.commission_amount,
            status = 'deducted',
            updated_at = EXCLUDED.updated_at
    ");
    $comm->execute([
        ':item_id'    => $itemId,
        ':pid'        => $pid,
        ':amount'     => $amount,
        ':rate'       => $rate,
        ':comm'       => $commission,
        ':source'     => $source,
        ':created_at' => $now,
        ':updated_at' => $now,
    ]);

    $selComm = $db->prepare("SELECT id FROM commissions WHERE {$idColumn} = :item_id LIMIT 1");
    $selComm->execute([':item_id' => $itemId]);
    $commId = (int) ($selComm->fetchColumn() ?: 0);

    // 3. Credit provider wallet + append the immutable audit row. The
    // uk_wt_credit (food_order|food_subscription, item_id, 'credit') unique key
    // enforces one payout per food order/subscription at the DB level - a
    // replayed completion rolls the transaction back.
    payment_wallet_credit($db, $pid, $payout, $source, $itemId, [
        'commission_id' => $commId,
        'description'   => 'Food payout for ' . $kind . ' #' . $itemId,
        'metadata'      => [
            'amount'      => $amount,
            'commission'  => $commission,
        ],
    ]);

    // 4. Provider lifetime stats
    $pstats = $db->prepare("
        UPDATE service_providers
        SET total_services_completed = total_services_completed + 1,
            total_earnings = total_earnings + :amount
        WHERE id = :pid
    ");
    $pstats->execute([':pid' => $pid, ':amount' => $payout]);

    // 5. Notify the customer
    $message = 'Your food ' . $kind . ' #' . $itemId . ' has been ' . $status . '.';
    $stmt = $db->prepare("SELECT full_name FROM users WHERE id = :uid");
    $stmt->execute([':uid' => $item['student_id']]);
    $stuName = (string) ($stmt->fetchColumn() ?: 'Customer');
    $notif = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'food', :data, :now)
    ");
    $notif->execute([
        ':uid'     => $item['student_id'],
        ':title'   => 'Food ' . ucfirst($kind) . ' Delivered',
        ':message' => $message,
        ':data'    => json_encode([$kind . '_id' => $itemId]),
        ':now'     => $now,
    ]);

    $db->commit();

    sendSuccess([
        'id'                  => $itemId,
        'kind'                => $kind,
        'status'              => 'completed',
        'amount'              => $amount,
        'commission_rate'     => $rate,
        'commission_amount'   => $commission,
        'provider_payout'     => $payout,
        'payment_status'      => $item['payment_status'],
    ], 'Food ' . $kind . ' marked ' . $status . '. Payout credited to your wallet.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (defined('APP_DEBUG') && APP_DEBUG) {
        sendError('Failed to update food status: ' . $e->getMessage(), 500);
    }
    sendError('Failed to update food status.', 500);
}

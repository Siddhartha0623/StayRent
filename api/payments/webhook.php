<?php
/**
 * StayRent API - Payment Webhook (Razorpay)
 *
 * POST /api/payments/webhook.php
 *
 * This endpoint is PUBLIC (no auth header). Its only protection is the signed
 * request: the x-razorpay-signature header must equal HMAC-SHA256(raw body,
 * RAZORPAY_WEBHOOK_SECRET). Only the server knows the secret.
 *
 * Verified capture events drive the payment_orders lifecycle
 * (created -> paid) and apply the ledger. Processing is idempotent:
 *   * a re-delivered event for the same gateway payment is a no-op (unique
 *     uk_po_gateway_payment key + status guard), and
 *   * every entity transition is guarded (FOR UPDATE + state check) so
 *     duplicate notifications can never double-confirm or double-credit.
 *
 * Handled events:
 *   payment.captured  -> verify + apply ledger
 *   order.paid        -> verify + apply ledger (order-centric fallback)
 *   payment.failed    -> mark payment order failed, notify user
 *   payment.refunded  -> full reversal: payment order + ledger refunded, and
 *                        (full refund of a paid food order/subscription) the
 *                        provider payout + commission are reversed and logged
 *                        in wallet_transactions (see payment_process_refund)
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$rawBody   = file_get_contents('php://input');
$signature = (string) ($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '');

// Reject unsigned/invalid webhooks before doing any work.
if (!razorpay_verify_webhook_signature($rawBody, $signature)) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Invalid webhook signature']);
    exit;
}

$event = json_decode($rawBody, true);
if (!is_array($event)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Invalid webhook payload']);
    exit;
}

$eventName = (string) ($event['event'] ?? '');
$payment   = $event['payload']['payment']['entity'] ?? null;
$order     = $event['payload']['order']['entity'] ?? null;

/**
 * Locate our payment order from a gateway event. Prefers the gateway order id;
 * falls back to the receipt echoed on the order entity.
 */
$findOrderId = function () use ($payment, $order): ?int {
    $db = db();
    $gid = '';
    if (is_array($payment) && !empty($payment['order_id'])) {
        $gid = (string) $payment['order_id'];
    }
    if ($gid === '' && is_array($order) && !empty($order['id'])) {
        $gid = (string) $order['id'];
    }

    $stmt = $db->prepare("SELECT id FROM payment_orders WHERE gateway_order_id = :gid LIMIT 1");
    $stmt->execute([':gid' => $gid]);
    $found = $stmt->fetchColumn();
    if ($found) {
        return (int) $found;
    }

    // Fallback: match by receipt (order.paid carries our receipt).
    if (is_array($order) && !empty($order['receipt'])) {
        $stmt = $db->prepare("SELECT id FROM payment_orders WHERE receipt = :r LIMIT 1");
        $stmt->execute([':r' => (string) $order['receipt']]);
        $byReceipt = $stmt->fetchColumn();
        if ($byReceipt) {
            return (int) $byReceipt;
        }
    }
    return null;
};

try {
    switch ($eventName) {
        case 'payment.captured':
        case 'order.paid':
            if (!is_array($payment) && !is_array($order)) {
                ackWebhook(); // nothing to verify without capture data
            }
            $poId = $findOrderId();
            if ($poId === null) {
                ackWebhook(); // not an order we created - ignore quietly
            }

            // Reject events that do not represent a genuinely captured/paid
            // state.  "authorized" is deliberately excluded: authorization
            // means the card is blocked but money has not moved.  Only
            // captured/paid events trigger the financial ledger.
            $paymentStatus  = (string) ($payment['status'] ?? ($order['status'] ?? ''));
            $paymentCaptured = $payment
                ? (bool) ($payment['captured'] ?? false)
                : (int) ($order['amount_paid'] ?? 0) > 0;
            if (!in_array($paymentStatus, ['captured', 'paid'], true) || !$paymentCaptured) {
                payment_set_status($poId, 'failed');
                ackWebhook();
            }

            $amountPaise = (int) ($payment['amount'] ?? ($order['amount'] ?? ($order['amount_paid'] ?? 0)));
            $currency    = (string) ($payment['currency'] ?? ($order['currency'] ?? 'INR'));
            $method      = (string) ($payment['method'] ?? '');
            $gatewayPaymentId = (string) ($payment['id'] ?? '');
            if ($gatewayPaymentId === '' && is_array($order) && !empty($order['id'])) {
                // order.paid without a nested payment entity: key idempotency off
                // the gateway order id so a re-delivery is still a no-op.
                $gatewayPaymentId = 'order_' . $order['id'];
            }

            if ($gatewayPaymentId === '') {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Webhook payload missing payment id']);
                exit;
            }

            $result = payment_process_capture($poId, $gatewayPaymentId, $method, $amountPaise, $currency, $eventName);
            if ($result['status'] === 'rejected') {
                payment_set_status($poId, 'failed');
            }
            ackWebhook();

        case 'payment.failed':
            if (is_array($payment) && !empty($payment['order_id'])) {
                $poId = $findOrderId();
                if ($poId !== null) {
                    payment_set_status($poId, 'failed');
                }
            }
            ackWebhook();

        case 'payment.refunded':
            // Full/partial refund events originate from the Razorpay dashboard.
            // payment_process_refund() marks the payment order + ledger refunded
            // and, for a full refund of a paid food order/subscription, reverses
            // the already-credited provider payout and commission - all inside
            // one transaction, idempotent per gateway refund id.
            $refund = $event['payload']['refund']['entity'] ?? null;
            $refundId = is_array($refund) ? (string) ($refund['id'] ?? '') : '';
            $payIdForRefund = is_array($payment) ? (string) ($payment['id'] ?? '') : '';
            if ($payIdForRefund === '' && is_array($refund) && !empty($refund['payment_id'])) {
                $payIdForRefund = (string) $refund['payment_id'];
            }
            if ($refundId !== '' && $payIdForRefund !== '') {
                $refundAmount  = (int) (is_array($refund) ? ($refund['amount'] ?? 0) : 0);
                $refundCurr    = (string) (is_array($refund) ? ($refund['currency'] ?? 'INR') : 'INR');
                payment_process_refund($refundId, $payIdForRefund, $refundAmount, $refundCurr, is_array($refund) ? $refund : []);
            } elseif ($payIdForRefund !== '') {
                // Refund event without refund entity data: legacy fallback that
                // only marks the ledger row refunded (no wallet reversal).
                markLedgerRefunded($payIdForRefund);
            }
            ackWebhook();

        default:
            // payment.authorized (informational), unknown events: acknowledge.
            ackWebhook();
    }
} catch (Throwable $e) {
    // Logged locally; never leak internals to the gateway caller.
    error_log('[webhook] ' . $eventName . ': ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Webhook processing error']);
    exit;
}

/** Acknowledge a webhook so the gateway stops retrying. */
function ackWebhook(): void
{
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'message' => 'Webhook received']);
    exit;
}

/**
 * Mark the ledger payment row refunded when the gateway reports a refund for a
 * transaction we recorded as completed.
 */
function markLedgerRefunded(string $gatewayPaymentId): void
{
    $stmt = db()->prepare("UPDATE payments SET status = 'refunded', updated_at = :now WHERE transaction_id = :txn AND status = 'completed'");
    $stmt->execute([':now' => date('Y-m-d H:i:s'), ':txn' => $gatewayPaymentId]);
}

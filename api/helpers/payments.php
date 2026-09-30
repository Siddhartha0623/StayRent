<?php
/**
 * StayRent API - Payment Gateway Helpers
 *
 * Server-side verified payment lifecycle. Client-submitted "payment complete"
 * requests are NEVER treated as proof of payment.
 *
 * Lifecycle:
 *   payment_orders  CREATED -> PAID/VERIFIED (via signed gateway webhook)
 *
 * Driver abstraction:
 *   * 'manual'   - dev/test only. The legacy pay endpoints (bookings/payment,
 *                  food/pay, subscriptions/subscribe) confirm immediately and
 *                  record an audit row. Disabled in production (config guard).
 *   * 'razorpay' - production. Orders are created server-side; success is only
 *                  accepted from a signed webhook that verifies gateway order,
 *                  amount, currency, user and entity. Wallet credits and entity
 *                  confirmations happen ONLY in payment_process_capture().
 *
 * No SDK is used - Razorpay REST APIs are called over cURL so the project keeps
 * its zero-dependency, plain-PHP architecture.
 */

if (function_exists('payment_driver')) {
    return;
}

/**
 * Active payment driver ('manual' | 'razorpay').
 */
function payment_driver(): string
{
    return PAYMENT_DRIVER;
}

/**
 * Whether the manual (dev-only) driver is active.
 */
function payment_manual_mode(): bool
{
    return PAYMENT_DRIVER === 'manual';
}

/**
 * Guard for the legacy pay endpoints: they are allowed in manual (dev) mode
 * only. In production the client must go through create-order + webhook.
 */
function payment_require_manual(): void
{
    if (!payment_manual_mode()) {
        sendError('Online payment required. Use the payment checkout to pay for this.', 409);
    }
}

/**
 * Create a payment order row. Must be called inside an open transaction so it
 * rolls back with the entity it belongs to.
 */
function payment_insert_order(PDO $db, int $userId, string $kind, int $refId, float $amount, string $gateway = ''): array
{
    $gateway = $gateway !== '' ? $gateway : PAYMENT_DRIVER;
    $receipt = 'sr_' . bin2hex(random_bytes(12));
    $stmt = $db->prepare("
        INSERT INTO payment_orders (user_id, kind, ref_id, amount, currency, gateway, status, receipt, created_at, updated_at)
        VALUES (:uid, :kind, :ref, :amount, :currency, :gateway, 'created', :receipt, :created, :updated)
    ");
    $stmt->execute([
        ':uid'      => $userId,
        ':kind'     => $kind,
        ':ref'      => $refId,
        ':amount'   => $amount,
        ':currency' => RAZORPAY_CURRENCY,
        ':gateway'  => $gateway,
        ':receipt'  => $receipt,
        ':created'  => date('Y-m-d H:i:s'),
        ':updated'  => date('Y-m-d H:i:s'),
    ]);
    return [
        'id'       => (int) $db->lastInsertId(),
        'receipt'  => $receipt,
        'amount'   => (float) $amount,
        'currency' => RAZORPAY_CURRENCY,
    ];
}

/**
 * Invalidate any previously created (still open) payment orders for the same
 * entity so there is only one live order per booking/subscription/order.
 * Must be called inside a transaction.
 */
function payment_expire_open_orders(PDO $db, int $userId, string $kind, int $refId): void
{
    $stmt = $db->prepare("
        UPDATE payment_orders
        SET status = 'expired', updated_at = NOW()
        WHERE user_id = :uid AND kind = :kind AND ref_id = :ref AND status = 'created'
    ");
    $stmt->execute([':uid' => $userId, ':kind' => $kind, ':ref' => $refId]);
}

/**
 * Attach the gateway order id to a payment order (called after the network
 * round-trip to the gateway).
 */
function payment_attach_gateway_order(int $poId, string $gatewayOrderId): void
{
    $stmt = db()->prepare("UPDATE payment_orders SET gateway_order_id = :g, updated_at = :now WHERE id = :id");
    $stmt->execute([':g' => $gatewayOrderId, ':now' => date('Y-m-d H:i:s'), ':id' => $poId]);
}

/**
 * Transition a payment order to a terminal non-paid state.
 */
function payment_set_status(int $poId, string $status): void
{
    $stmt = db()->prepare("UPDATE payment_orders SET status = :status, updated_at = :now WHERE id = :id");
    $stmt->execute([':status' => $status, ':now' => date('Y-m-d H:i:s'), ':id' => $poId]);
}

/**
 * Latest payment order for an entity.
 */
function payment_status_for(string $kind, int $refId): ?array
{
    $stmt = db()->prepare("SELECT * FROM payment_orders WHERE kind = :kind AND ref_id = :ref ORDER BY id DESC LIMIT 1");
    $stmt->execute([':kind' => $kind, ':ref' => $refId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    return [
        'payment_order_id'   => (int) $row['id'],
        'status'             => $row['status'],
        'amount'             => (float) $row['amount'],
        'currency'           => $row['currency'],
        'gateway'            => $row['gateway'],
        'gateway_order_id'   => $row['gateway_order_id'],
        'gateway_payment_id' => $row['gateway_payment_id'],
        'paid_at'            => $row['paid_at'],
    ];
}

/**
 * Full order-creation flow used by POST /api/payments/create-order.php.
 * Returns checkout data for the client (key_id is public; secrets never leave
 * the server).
 *
 * @throws RuntimeException when the gateway is unreachable.
 */
function payment_create_order(int $userId, string $kind, int $refId, float $amount): array
{
    $db = db();
    $db->beginTransaction();
    try {
        payment_expire_open_orders($db, $userId, $kind, $refId);
        $po = payment_insert_order($db, $userId, $kind, $refId, $amount);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    if (PAYMENT_DRIVER === 'razorpay') {
        try {
            $gatewayOrderId = razorpay_create_order($po['receipt'], $po['amount'], [
                'kind'   => $kind,
                'ref_id' => $refId,
            ]);
        } catch (Throwable $e) {
            payment_set_status($po['id'], 'failed');
            throw new RuntimeException('Payment gateway is unavailable. Please try again.', 502, $e);
        }
        payment_attach_gateway_order($po['id'], $gatewayOrderId);
    } else {
        $gatewayOrderId = 'manual_' . $po['receipt'];
        payment_attach_gateway_order($po['id'], $gatewayOrderId);
    }

    return [
        'payment_order_id'   => $po['id'],
        'gateway_order_id'   => $gatewayOrderId,
        'amount'             => $po['amount'],
        'currency'           => $po['currency'],
        'gateway'            => PAYMENT_DRIVER,
        'key_id'             => PAYMENT_DRIVER === 'razorpay' ? RAZORPAY_KEY_ID : null,
    ];
}

/**
 * Record an audit payment order for a manual (dev-only) confirmation. The
 * legacy endpoints call this so dev traffic keeps a payment_orders trail, but
 * it is a no-op whenever the razorpay driver is active.
 */
function payment_record_manual(int $userId, string $kind, int $refId, float $amount): void
{
    if (!payment_manual_mode()) {
        return;
    }
    try {
        $db = db();
        $receipt = 'manual_' . bin2hex(random_bytes(10));
        $stmt = $db->prepare("
            INSERT INTO payment_orders (user_id, kind, ref_id, amount, currency, gateway, gateway_order_id, status, receipt, event_type, paid_at, created_at, updated_at)
            VALUES (:uid, :kind, :ref, :amount, :currency, 'manual', :goid, 'paid', :receipt, 'manual', :paid, :created, :updated)
        ");
        $stmt->execute([
            ':uid'      => $userId,
            ':kind'     => $kind,
            ':ref'      => $refId,
            ':amount'   => $amount,
            ':currency' => RAZORPAY_CURRENCY,
            ':goid'     => 'manual_' . $receipt,
            ':receipt'  => $receipt,
            ':paid'     => date('Y-m-d H:i:s'),
            ':created'  => date('Y-m-d H:i:s'),
            ':updated'  => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        // Audit rows must never break the primary action.
    }
}

/**
 * Verify a Razorpay webhook signature. The signature is the HMAC-SHA256 of the
 * RAW request body using RAZORPAY_WEBHOOK_SECRET - only the server holds this.
 */
function razorpay_verify_webhook_signature(string $rawBody, string $signature): bool
{
    $secret = (string) RAZORPAY_WEBHOOK_SECRET;
    if ($secret === '' || $signature === '') {
        return false;
    }
    $expected = hash_hmac('sha256', $rawBody, $secret);
    return hash_equals($expected, $signature);
}

/**
 * Create a Razorpay order server-side. Returns the gateway order id.
 *
 * @throws RuntimeException when the gateway call fails.
 */
function razorpay_create_order(string $receipt, float $amount, array $notes = []): string
{
    $payload = [
        'amount'   => (int) round($amount * 100),
        'currency' => RAZORPAY_CURRENCY,
        'receipt'  => $receipt,
        'notes'    => $notes,
    ];

    $ch = curl_init(RAZORPAY_API_BASE . '/orders');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'POST',
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_USERPWD        => RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($body === false || $code !== 200) {
        throw new RuntimeException('Razorpay order creation failed' . ($err !== '' ? ": {$err}" : " (HTTP {$code})"));
    }
    $data = json_decode((string) $body, true);
    $id = (string) ($data['id'] ?? '');
    if ($id === '') {
        throw new RuntimeException('Razorpay returned no order id');
    }
    return $id;
}

/**
 * Process a verified capture (from the webhook). This is the ONLY place where
 * the ledger is applied for gateway payments - wallet credits and entity
 * confirmations never originate from client requests.
 *
 * Idempotent: a duplicate webhook delivery (same gateway_payment_id) is a no-op.
 *
 * @return array{status: 'applied'|'duplicate'|'rejected', message: string}
 */
function payment_process_capture(int $poId, string $gatewayPaymentId, string $paymentMethod, int $amountPaise, string $currency, string $eventType = 'payment.captured'): array
{
    $db = db();
    try {
        $db->beginTransaction();

        $stmt = $db->prepare("SELECT * FROM payment_orders WHERE id = :id FOR UPDATE");
        $stmt->execute([':id' => $poId]);
        $po = $stmt->fetch();

        if (!$po) {
            $db->rollBack();
            return ['status' => 'rejected', 'message' => 'Unknown payment order'];
        }

        if ($po['status'] === 'paid') {
            // Duplicate delivery of the same capture, or a replayed old event.
            $db->commit();
            return ['status' => 'duplicate', 'message' => 'Payment already processed'];
        }
        if ($po['status'] !== 'created') {
            $db->rollBack();
            return ['status' => 'rejected', 'message' => 'Payment order is not in a payable state'];
        }

        // Verify amount and currency against the order we created - never trust
        // the client or the event for these.
        if ((int) round((float) $po['amount'] * 100) !== (int) $amountPaise) {
            $db->rollBack();
            return ['status' => 'rejected', 'message' => 'Payment amount mismatch'];
        }
        if (strtoupper((string) $currency) !== strtoupper((string) $po['currency'])) {
            $db->rollBack();
            return ['status' => 'rejected', 'message' => 'Payment currency mismatch'];
        }

        $upd = $db->prepare("
            UPDATE payment_orders
            SET status = 'paid', gateway_payment_id = :gpid, event_type = :etype, paid_at = :paid_at, updated_at = :updated_at
            WHERE id = :id
        ");
        $upd->execute([
            ':gpid'       => $gatewayPaymentId,
            ':etype'      => $eventType,
            ':paid_at'    => date('Y-m-d H:i:s'),
            ':updated_at' => date('Y-m-d H:i:s'),
            ':id'         => $poId,
        ]);

        $entity = payment_apply_ledger($db, $po, $gatewayPaymentId, $paymentMethod);

        // Owner earnings ledger (reporting balance, NOT custodial funds).
        // Additive only: it reads the paid installments this capture just
        // stamped and appends idempotent owner_ledger credits. Deposits,
        // tenancy_settlements and bookings.total_amount are never touched.
        owner_wallet_credit_rent_paid($db, $po, $gatewayPaymentId);

        $db->commit();
        return ['status' => 'applied', 'message' => 'Payment verified and applied', 'entity' => $entity];

    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        // Unique uk_po_gateway_payment collision => the capture was already
        // recorded against this (or another) order.
        if ($e->getCode() === '23000') {
            return ['status' => 'duplicate', 'message' => 'Duplicate payment notification ignored'];
        }
        throw $e;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['status' => 'rejected', 'message' => $e->getMessage()];
    }
}

/**
 * Apply the ledger consequences of a verified payment for the entity. Runs
 * inside the payment_process_capture transaction. Every transition is guarded
 * (FOR UPDATE + state check) so replaying a capture can never double-confirm
 * or double-credit. Food payouts remain in services/api/food/orders/status.php
 * which itself refuses to pay out unless payment_status='paid'.
 */
/**
 * Add months to a date (Y-m-d) and return Y-m-d, clamping short months to the
 * last day (e.g. Jan 31 + 1 month = Feb 28/29).
 */
function rent_date_add_months(string $date, int $months): string
{
    $d = new DateTime($date);
    $day = (int) $d->format('d');
    $d->modify("+{$months} months");
    $last = (int) $d->format('t');
    $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($day, $last));
    return $d->format('Y-m-d');
}

/**
 * Generate the monthly rent schedule for a tenancy. Called inside the
 * payment_apply_ledger transaction for the 'tenancy' kind.
 *
 * For full_upfront all installments are already covered by the upfront rent
 * and are marked 'paid'. For monthly, month 1 is covered by the checkout
 * (first month rent) and months 2..N stay pending with monthly due dates.
 *
 * Returns the updated installment summary.
 */
function rent_generate_schedule(PDO $db, array $tenancy, array $booking, int $poId, string $paymentMethod, string $gatewayPaymentId): array
{
    $plan      = (string) ($tenancy['payment_plan'] ?? 'full_upfront');
    $months    = max(1, (int) $tenancy['num_months']);
    $rent      = (float) $tenancy['rent_per_month'];
    $startDate = (string) $tenancy['start_date'];
    $firstDue  = $startDate;

    $upfront  = $plan === 'full_upfront';
    $lastId   = null;
    $rentPaid = 0.0;

    for ($m = 1; $m <= $months; $m++) {
        $dueDate = $m === 1 ? $firstDue : rent_date_add_months($firstDue, $m - 1);
        $status  = $upfront ? 'paid' : ($m === 1 ? 'paid' : 'pending');
        $paidAt  = $status === 'paid' ? date('Y-m-d H:i:s') : null;
        $paidAmt = $status === 'paid' ? $rent : null;

        $stmt = $db->prepare("
            INSERT INTO rent_installments
                (tenancy_id, month_number, due_date, amount, status, payment_order_id, paid_amount, paid_at, created_at, updated_at)
            VALUES
                (:tid, :mo, :due, :amount, :status, :po, :paid_amt, :paid_at, :now, :now)
        ");
        $stmt->execute([
            ':tid'       => (int) $tenancy['id'],
            ':mo'        => $m,
            ':due'       => $dueDate,
            ':amount'    => $rent,
            ':status'    => $status,
            ':po'        => $status === 'paid' ? $poId : null,
            ':paid_amt'  => $paidAmt,
            ':paid_at'   => $paidAt,
            ':now'       => date('Y-m-d H:i:s'),
        ]);
        $lastId = (int) $db->lastInsertId();
        if ($status === 'paid') {
            $rentPaid += $rent;
        }
    }

    // The next payable installment (only relevant for monthly plans).
    $next = $upfront ? null : $lastId; // last installment is the furthest; corrected below
    if (!$upfront && $months >= 2) {
        $nxt = $db->prepare("SELECT id FROM rent_installments WHERE tenancy_id = :tid AND month_number = 2");
        $nxt->execute([':tid' => (int) $tenancy['id']]);
        $next = (int) $nxt->fetchColumn();
    }

    $upd = $db->prepare("UPDATE tenancies SET rent_paid = :rp, current_installment_id = :cid, updated_at = :now WHERE id = :id");
    $upd->execute([
        ':rp'   => round($rentPaid, 2),
        ':cid'  => $next ?: null,
        ':now'  => date('Y-m-d H:i:s'),
        ':id'   => (int) $tenancy['id'],
    ]);

    return [
        'plan'      => $plan,
        'months'    => $months,
        'rent_paid' => round($rentPaid, 2),
    ];
}

/**
 * Grant a rent payment's ledger consequence. Shared by the 'tenancy' checkout
 * (which only covers the first month for monthly plans) and monthly
 * 'rent_installment' payments.
 */
function rent_apply_paid(PDO $db, int $tenancyId, int $installmentId, int $poId, float $paidAmount, string $paymentMethod, string $gatewayPaymentId): void
{
    $now    = date('Y-m-d H:i:s');
    $stmt = $db->prepare("SELECT * FROM tenancies WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $tenancyId]);
    $tenancy = $stmt->fetch();
    if (!$tenancy) {
        throw new RuntimeException('Tenancy not found');
    }

    $stmt = $db->prepare("SELECT * FROM rent_installments WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $installmentId]);
    $inst = $stmt->fetch();
    if (!$inst || (int) $inst['tenancy_id'] !== (int) $tenancyId) {
        throw new RuntimeException('Installment not found for this tenancy');
    }
    if (!in_array($inst['status'], ['pending', 'overdue'], true)) {
        throw new RuntimeException('Installment is not payable');
    }

    $upd = $db->prepare("
        UPDATE rent_installments
        SET status = 'paid', paid_amount = :amt, payment_order_id = :po, paid_at = :now, updated_at = :now
        WHERE id = :id AND status IN ('pending','overdue')
    ");
    $upd->execute([':amt' => $paidAmount, ':po' => $poId, ':now' => $now, ':id' => $installmentId]);
    if ($upd->rowCount() === 0) {
        throw new RuntimeException('Installment already paid');
    }

    $newPaid = round((float) $tenancy['rent_paid'] + $paidAmount, 2);

    // Advance current_installment_id to the next not-yet-paid installment.
    $nextId = null;
    $nxt = $db->prepare("
        SELECT id FROM rent_installments
        WHERE tenancy_id = :tid AND status IN ('pending','overdue')
        ORDER BY month_number ASC LIMIT 1
    ");
    $nxt->execute([':tid' => $tenancyId]);
    $fetched = $nxt->fetchColumn();
    if ($fetched) {
        $nextId = (int) $fetched;
    }

    $upd = $db->prepare("UPDATE tenancies SET rent_paid = :rp, current_installment_id = :cid, updated_at = :now WHERE id = :id");
    $upd->execute([':rp' => $newPaid, ':cid' => $nextId, ':now' => $now, ':id' => $tenancyId]);
}

function payment_apply_ledger(PDO $db, array $po, string $gatewayPaymentId, string $paymentMethod): array
{
    $now    = date('Y-m-d H:i:s');
    $kind   = (string) $po['kind'];
    $refId  = (int) $po['ref_id'];
    $amount = (float) $po['amount'];
    $userId = (int) $po['user_id'];
    $method = $paymentMethod !== '' ? $paymentMethod : 'gateway';

    switch ($kind) {
        case 'booking':
            $stmt = $db->prepare("SELECT * FROM bookings WHERE id = :id FOR UPDATE");
            $stmt->execute([':id' => $refId]);
            $b = $stmt->fetch();
            if (!$b) {
                throw new RuntimeException('Booking not found');
            }
            if ($b['status'] !== 'confirmed') {
                throw new RuntimeException('Booking is not in a payable state');
            }
            $upd = $db->prepare("UPDATE bookings SET status = 'active', updated_at = :now WHERE id = :id AND status = 'confirmed'");
            $upd->execute([':now' => $now, ':id' => $refId]);
            if ($upd->rowCount() === 0) {
                throw new RuntimeException('Booking already active');
            }
            payment_insert_ledger_row($db, $userId, [
                'booking_id' => $refId,
            ], (int) $po['id'], $amount, $method, $gatewayPaymentId, "Payment for booking #{$refId}");
            payment_notify($db, (int) $b['owner_id'], 'Payment Received',
                "Payment of ₹" . number_format($amount, 2) . " received for booking #{$refId}. Booking is now active.",
                'payment', ['booking_id' => $refId]);
            return ['kind' => 'booking', 'ref_id' => $refId, 'status' => 'active'];

        case 'subscription':
            $stmt = $db->prepare("
                SELECT os.*, sp.duration_days, sp.name AS plan_name
                FROM owner_subscriptions os
                JOIN subscription_plans sp ON sp.id = os.plan_id
                WHERE os.id = :id FOR UPDATE
            ");
            $stmt->execute([':id' => $refId]);
            $s = $stmt->fetch();
            if (!$s) {
                throw new RuntimeException('Subscription not found');
            }
            if ($s['status'] !== 'pending') {
                throw new RuntimeException('Subscription is not in a payable state');
            }
            $duration = max(1, (int) ($s['duration_days'] ?? 30));
            $start    = date('Y-m-d');
            $end      = date('Y-m-d', strtotime($start . " +{$duration} days"));
            $upd = $db->prepare("
                UPDATE owner_subscriptions
                SET status = 'active', start_date = :start, end_date = :end,
                    payment_method = :method, payment_reference = :ref, updated_at = :now
                WHERE id = :id AND status = 'pending'
            ");
            $upd->execute([
                ':start'   => $start,
                ':end'     => $end,
                ':method'  => $method,
                ':ref'     => $gatewayPaymentId,
                ':now'     => $now,
                ':id'      => $refId,
            ]);
            if ($upd->rowCount() === 0) {
                throw new RuntimeException('Subscription already active');
            }
            payment_insert_ledger_row($db, $userId, [
                'subscription_id' => $refId,
            ], (int) $po['id'], $amount, $method, $gatewayPaymentId, "Subscription: {$s['plan_name']}");
            payment_notify($db, $userId, 'Subscription Active',
                "Your {$s['plan_name']} plan is now active. Enjoy the benefits!",
                'payment', ['subscription_id' => $refId]);
            return ['kind' => 'subscription', 'ref_id' => $refId, 'status' => 'active'];

        case 'food_order':
        case 'food_subscription':
            $isOrder = $kind === 'food_order';
            $table   = $isOrder ? 'food_orders' : 'food_subscriptions';
            $stmt = $db->prepare("SELECT * FROM {$table} WHERE id = :id FOR UPDATE");
            $stmt->execute([':id' => $refId]);
            $item = $stmt->fetch();
            if (!$item) {
                throw new RuntimeException('Food ' . ($isOrder ? 'order' : 'subscription') . ' not found');
            }
            if ($item['payment_status'] !== 'unpaid') {
                throw new RuntimeException('Food ' . ($isOrder ? 'order' : 'subscription') . ' already paid');
            }
            if ($isOrder) {
                $upd = $db->prepare("UPDATE food_orders SET payment_status = 'paid', paid_at = :paid, status = 'accepted', updated_at = :upd WHERE id = :id AND payment_status != 'paid'");
            } else {
                $upd = $db->prepare("UPDATE food_subscriptions SET payment_status = 'paid', paid_at = :paid, updated_at = :upd WHERE id = :id AND payment_status != 'paid'");
            }
            $upd->execute([':paid' => $now, ':upd' => $now, ':id' => $refId]);
            if ($upd->rowCount() === 0) {
                throw new RuntimeException('Food ' . ($isOrder ? 'order' : 'subscription') . ' already paid');
            }

            $providerUserId = 0;
            try {
                $pstmt = $db->prepare("SELECT user_id FROM service_providers WHERE id = :pid LIMIT 1");
                $pstmt->execute([':pid' => (int) $item['provider_id']]);
                $providerUserId = (int) ($pstmt->fetchColumn() ?: 0);
            } catch (Throwable $e) {
                // ignore - notification is best effort
            }

            $entityId = $isOrder ? ['food_order_id' => $refId] : ['food_subscription_id' => $refId];
            $meta = ['provider_id' => (int) $item['provider_id']];
            payment_insert_ledger_row($db, $userId, $entityId, (int) $po['id'], $amount, $method, $gatewayPaymentId,
                "Payment for food " . ($isOrder ? 'order' : 'subscription') . " #{$refId}", $meta);

            if ($providerUserId > 0) {
                payment_notify($db, $providerUserId, 'Payment Received',
                    "Payment of ₹" . number_format($amount, 2) . " received for food " . ($isOrder ? 'order' : 'subscription') . " #{$refId}.",
                    'payment', $entityId + ['provider_id' => (int) $item['provider_id']]);
            }
            return ['kind' => $kind, 'ref_id' => $refId, 'status' => 'paid'];

        case 'tenancy':
            // ref_id = booking_id (the binding agreement). The tenancy record is
            // created here when the checkout is verified, and property + booking
            // are activated. For monthly plans only the first month rent (plus the
            // deposit the owner already received) is covered; full_upfront covers
            // the entire rent.
            $stmt = $db->prepare("SELECT * FROM bookings WHERE id = :id FOR UPDATE");
            $stmt->execute([':id' => $refId]);
            $bk = $stmt->fetch();
            if (!$bk) {
                throw new RuntimeException('Booking not found for tenancy');
            }
            if ($bk['status'] !== 'confirmed') {
                throw new RuntimeException('Booking is not in a payable state');
            }

            $plan      = (string) ($bk['payment_plan'] ?? 'full_upfront');
            $numMonths = max(1, (int) ($bk['num_months'] ?? 1));
            $rent      = (float) ($bk['rent_per_month'] ?? 0.0);
            $deposit   = (float) ($bk['deposit_amount'] ?? 0.0);
            $totalRent = round($rent * $numMonths, 2);
            $startDate = (string) $bk['start_date'];
            $endDate   = (string) ($bk['end_date'] ?: rent_date_add_months($startDate, $numMonths - 1));

            // Rent component actually covered by THIS checkout payment.
            $coveredRent = $plan === 'full_upfront' ? $totalRent : $rent;

            $ins = $db->prepare("
                INSERT INTO tenancies
                    (booking_id, property_id, student_id, owner_id, payment_plan,
                     start_date, end_date, num_months, rent_per_month, deposit_amount,
                     total_rent, status, created_at, updated_at)
                VALUES
                    (:bid, :pid, :sid, :oid, :plan,
                     :start, :end, :months, :rent, :dep,
                     :total, 'active', :now, :now)
            ");
            $ins->execute([
                ':bid'    => $refId,
                ':pid'    => (int) $bk['property_id'],
                ':sid'    => (int) $bk['student_id'],
                ':oid'    => (int) $bk['owner_id'],
                ':plan'   => $plan,
                ':start'  => $startDate,
                ':end'    => $endDate,
                ':months' => $numMonths,
                ':rent'   => round($rent, 2),
                ':dep'    => round($deposit, 2),
                ':total'  => $totalRent,
                ':now'    => $now,
            ]);
            $tenancyId = (int) $db->lastInsertId();

            // Activate the booking and mark the property unavailable.
            $upd = $db->prepare("UPDATE bookings SET status = 'active', updated_at = :now WHERE id = :id AND status = 'confirmed'");
            $upd->execute([':now' => $now, ':id' => $refId]);
            if ($upd->rowCount() === 0) {
                throw new RuntimeException('Booking already active');
            }
            $upd = $db->prepare("UPDATE properties SET is_available = false, updated_at = :now WHERE id = :id");
            $upd->execute([':now' => $now, ':id' => (int) $bk['property_id']]);

            $tenancy = [
                'id'            => $tenancyId,
                'payment_plan'  => $plan,
                'num_months'    => $numMonths,
                'rent_per_month'=> $rent,
                'start_date'    => $startDate,
            ];
            rent_generate_schedule($db, $tenancy, $bk, (int) $po['id'], $paymentMethod, $gatewayPaymentId);

            payment_insert_ledger_row($db, $userId, [
                'booking_id' => $refId,
                'tenancy_id' => $tenancyId,
            ], (int) $po['id'], $amount, $method, $gatewayPaymentId, "Rent+/deposit for tenancy start (booking #{$refId})");

            payment_notify($db, (int) $bk['owner_id'], 'Tenancy Started',
                "Tenancy for property #{$bk['property_id']} is active. First installment and deposit of ₹" . number_format($amount, 2) . " received.",
                'tenancy', ['tenancy_id' => $tenancyId, 'booking_id' => $refId]);
            payment_notify($db, $userId, 'Tenancy Active',
                "Your tenancy is now active. Welcome to your new home!", 'tenancy', ['tenancy_id' => $tenancyId]);

            return ['kind' => 'tenancy', 'ref_id' => $refId, 'tenancy_id' => $tenancyId, 'status' => 'active'];

        case 'rent_installment':
            // ref_id = rent_installment_id (a monthly rent payment).
            $stmt = $db->prepare("SELECT * FROM rent_installments WHERE id = :id FOR UPDATE");
            $stmt->execute([':id' => $refId]);
            $inst = $stmt->fetch();
            if (!$inst) {
                throw new RuntimeException('Rent installment not found');
            }
            rent_apply_paid($db, (int) $inst['tenancy_id'], $refId, (int) $po['id'], $amount, $paymentMethod, $gatewayPaymentId);

            $tStmt = $db->prepare("SELECT owner_id, property_id FROM tenancies WHERE id = :id");
            $tStmt->execute([':id' => (int) $inst['tenancy_id']]);
            $tenantRow = $tStmt->fetch();

            payment_insert_ledger_row($db, $userId, [
                'tenancy_id'          => (int) $inst['tenancy_id'],
                'rent_installment_id' => $refId,
            ], (int) $po['id'], $amount, $method, $gatewayPaymentId, "Rent for month {$inst['month_number']} (tenancy #{$inst['tenancy_id']})");

            if ($tenantRow) {
                payment_notify($db, (int) $tenantRow['owner_id'], 'Rent Received',
                    "Rent of ₹" . number_format($amount, 2) . " received for month {$inst['month_number']} of tenancy #{$inst['tenancy_id']}.",
                    'rent', ['tenancy_id' => (int) $inst['tenancy_id'], 'installment_id' => $refId]);
            }

            return ['kind' => 'rent_installment', 'ref_id' => $refId, 'status' => 'paid'];

        default:
            throw new RuntimeException('Unsupported payment kind');
    }
}

/**
 * Insert the verified payment into the ledger `payments` table. The gateway is
 * always razorpay here (manual confirmations write their own legacy rows).
 */
function payment_insert_ledger_row(PDO $db, int $userId, array $entityIds, int $poId, float $amount, string $method, string $gatewayPaymentId, string $description, ?array $meta = null): void
{
    $stmt = $db->prepare("
        INSERT INTO payments
            (user_id, subscription_id, booking_id, food_order_id, food_subscription_id,
             tenancy_id, rent_installment_id, payment_order_id,
             amount, payment_method, payment_gateway, transaction_id, status, description, metadata, created_at, updated_at)
        VALUES
            (:uid, :sub_id, :booking_id, :fo_id, :fs_id,
             :tenancy_id, :rent_inst_id, :po_id,
             :amount, :method, 'razorpay', :txn, 'completed', :desc, :meta, :created, :updated)
    ");
    $stmt->execute([
        ':uid'          => $userId,
        ':sub_id'       => $entityIds['subscription_id'] ?? null,
        ':booking_id'   => $entityIds['booking_id'] ?? null,
        ':fo_id'        => $entityIds['food_order_id'] ?? null,
        ':fs_id'        => $entityIds['food_subscription_id'] ?? null,
        ':tenancy_id'   => $entityIds['tenancy_id'] ?? null,
        ':rent_inst_id' => $entityIds['rent_installment_id'] ?? null,
        ':po_id'        => $poId,
        ':amount'     => $amount,
        ':method'     => $method,
        ':txn'        => $gatewayPaymentId,
        ':desc'       => $description,
        ':meta'       => $meta !== null ? json_encode($meta) : null,
        ':created'    => date('Y-m-d H:i:s'),
        ':updated'    => date('Y-m-d H:i:s'),
    ]);
}

/**
 * Best-effort notification helper used inside ledger transactions.
 * Persists the in-app notification row (unchanged) and, in addition, sends a
 * Firebase push to the user's registered devices when FCM is configured.
 */
function payment_notify(PDO $db, int $userId, string $title, string $message, string $type = 'payment', array $data = []): void
{
    try {
        $stmt = $db->prepare("
            INSERT INTO notifications (user_id, title, message, type, data, created_at)
            VALUES (:uid, :title, :message, :type, :data, :now)
        ");
        $stmt->execute([
            ':uid'     => $userId,
            ':title'   => $title,
            ':message' => $message,
            ':type'    => $type,
            ':data'    => json_encode($data, JSON_UNESCAPED_UNICODE),
            ':now'     => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        // Notifications must never break the payment action.
    }

    // Complement with an FCM push (silent no-op when FCM is not configured).
    // Runs outside the DB try above so push failures can't affect payments.
    notification_push($db, $userId, $title, $message, $type, $data);
}

/**
 * Append an immutable wallet audit row. Every wallet movement (service/food
 * payout credit, refund debit, withdrawal hold/release) MUST go through this
 * so `wallet_transactions` is the complete, verifiable per-provider history.
 * Must be called inside an open transaction.
 *
 * The uk_wt_credit (source, source_id, kind) unique key is the DB-level
 * idempotency guard: a replayed completion / capture / full-refund can never
 * mutate a wallet twice for the same entity (PDOException 23000 -> caller rolls
 * back).
 *
 * @throws PDOException on duplicate credit/refund
 */
function payment_wallet_log(PDO $db, int $providerId, string $kind, float $amount, float $balanceAfter, string $source, int $sourceId, array $opts = []): void
{
    $stmt = $db->prepare("
        INSERT INTO wallet_transactions
            (provider_id, kind, amount, balance_after, source, source_id, payment_order_id,
             withdrawal_id, commission_id, gateway_payment_id, gateway_refund_id, description, metadata)
        VALUES
            (:pid, :kind, :amount, :bal_after, :source, :source_id, :po_id,
             :wd_id, :comm_id, :gpid, :gref, :desc, :meta)
    ");
    $stmt->execute([
        ':pid'       => $providerId,
        ':kind'      => $kind,
        ':amount'    => round($amount, 2),
        ':bal_after' => round($balanceAfter, 2),
        ':source'    => $source,
        ':source_id' => $sourceId,
        ':po_id'     => $opts['payment_order_id'] ?? null,
        ':wd_id'     => $opts['withdrawal_id'] ?? null,
        ':comm_id'   => $opts['commission_id'] ?? null,
        ':gpid'      => $opts['gateway_payment_id'] ?? null,
        ':gref'      => $opts['gateway_refund_id'] ?? null,
        ':desc'      => $opts['description'] ?? null,
        ':meta'      => isset($opts['metadata']) ? json_encode($opts['metadata'], JSON_UNESCAPED_UNICODE) : null,
    ]);
}

/**
 * Credit a provider wallet inside an open transaction (service/food payout).
 * Serializes per provider with a FOR UPDATE lock, then appends an audit row.
 *
 * Idempotent at the DB level: a duplicate credit for the same (source,
 * source_id) violates uk_wt_credit and the caller must let the transaction
 * roll back - a replayed completion can never credit twice.
 *
 * @return float new balance after the credit
 */
function payment_wallet_credit(PDO $db, int $providerId, float $amount, string $source, int $sourceId, array $opts = []): float
{
    $amount = round($amount, 2);

    $stmt = $db->prepare("INSERT INTO provider_wallets (provider_id) VALUES (:pid) ON CONFLICT (provider_id) DO NOTHING");
    $stmt->execute([':pid' => $providerId]);

    $stmt = $db->prepare("SELECT balance FROM provider_wallets WHERE provider_id = :pid FOR UPDATE");
    $stmt->execute([':pid' => $providerId]);
    $row           = $stmt->fetch();
    $balanceBefore = (float) ($row['balance'] ?? 0);
    $balanceAfter  = round($balanceBefore + $amount, 2);

    $upd = $db->prepare("UPDATE provider_wallets SET balance = :bal, total_earned = total_earned + :amount, updated_at = NOW() WHERE provider_id = :pid");
    $upd->execute([':bal' => $balanceAfter, ':amount' => $amount, ':pid' => $providerId]);

    payment_wallet_log($db, $providerId, 'credit', $amount, $balanceAfter, $source, $sourceId, $opts);
    return $balanceAfter;
}

/**
 * Debit a provider wallet inside an open transaction (refund reversal).
 * Serialized per provider; the balance is clamped at 0 so a refund can never
 * drive it negative. Any shortfall (claw-back impossible because the provider
 * already withdrew) is captured in the audit metadata.
 *
 * @return float new balance after the debit
 */
function payment_wallet_debit(PDO $db, int $providerId, float $amount, string $source, int $sourceId, array $opts = []): float
{
    $amount = round($amount, 2);

    $stmt = $db->prepare("INSERT INTO provider_wallets (provider_id) VALUES (:pid) ON CONFLICT (provider_id) DO NOTHING");
    $stmt->execute([':pid' => $providerId]);

    $stmt = $db->prepare("SELECT balance FROM provider_wallets WHERE provider_id = :pid FOR UPDATE");
    $stmt->execute([':pid' => $providerId]);
    $row           = $stmt->fetch();
    $balanceBefore = (float) ($row['balance'] ?? 0);
    $shortfall     = round(max(0, $amount - $balanceBefore), 2);
    $balanceAfter  = round(max(0, $balanceBefore - $amount), 2);

    $upd = $db->prepare("UPDATE provider_wallets SET balance = :bal, total_earned = GREATEST(total_earned - :amount, 0), updated_at = NOW() WHERE provider_id = :pid");
    $upd->execute([':bal' => $balanceAfter, ':amount' => $amount, ':pid' => $providerId]);

    if ($shortfall > 0) {
        $opts['metadata']           = $opts['metadata'] ?? [];
        $opts['metadata']['shortfall']      = $shortfall;
        $opts['metadata']['balance_before'] = $balanceBefore;
    }
    payment_wallet_log($db, $providerId, 'debit', $amount, $balanceAfter, $source, $sourceId, $opts);
    return $balanceAfter;
}

/**
 * Reverse a food payout that was already credited, after a fully refunded
 * payment. Runs inside the payment_process_refund transaction:
 *   1. debit the provider wallet by the net payout (balance clamped at 0),
 *   2. if the commission had already been SETTLED into the platform wallet
 *      ('paid'), compensate on the platform side too: balance -= commission
 *      amount with EXACTLY ONE immutable platform_transactions row
 *      (source = 'refund', kind = 'debit', commission_id = the commission).
 *      uk_plt_once  (source, source_id, kind) on platform_transactions is the
 *      DB-level guard that prevents the same commission from ever being
 *      reversed twice - a duplicate insert would roll back the whole refund.
 *      A 'deducted' commission ("withheld from the payout, never settled")
 *      keeps the original behavior: provider clawback + flip to 'refunded',
 *      with NO platform ledger involvement.
 *   3. a settled 'paid' commission keeps its status; see note below.
 *
 * Both reversals are recorded in wallet_transactions / platform_transactions
 * for the full audit trail. Locking order inside this transaction is
 * commission -> provider_wallets -> platform_wallets, matching the settlement
 * helper so concurrent refunds/settlements cannot deadlock.
 *
 * Insufficient available platform balance (the admin already withdrew part of
 * the commission): there is no receivable/debt ledger in the existing
 * architecture, so the reversal is REFUSED - an exception rolls back the
 * ENTIRE refund (student refund not applied on our side, provider not
 * clawed back, platform untouched). A negative platform balance is never
 * written.
 *
 * Commission status semantics: a 'paid' commission is deliberately NOT moved
 * back to 'refunded'. In this codebase 'refunded' means "provider was paid
 * out then clawed back and the commission was never settled to the platform"
 * - a different economic event from "settled into the platform wallet then
 * reversed out". Keeping 'paid' preserves platform_settle_commission()'s
 * already_settled idempotency (no re-credit) and the paid<->credit parity the
 * backfill/audit tooling relies on. The reversal itself is fully audited by
 * the platform 'refund'/'debit' ledger row.
 */
function payment_reverse_food_payout(PDO $db, array $po, string $gatewayPaymentId, string $gatewayRefundId, array $metadata): void
{
    $isOrder  = $po['kind'] === 'food_order';
    $table    = $isOrder ? 'food_orders' : 'food_subscriptions';
    $entCol   = $isOrder ? 'food_order_id' : 'food_subscription_id';

    $stmt = $db->prepare("SELECT * FROM {$table} WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => (int) $po['ref_id']]);
    $item = $stmt->fetch();
    if (!$item) {
        return; // entity gone - nothing to reverse
    }
    $providerId = (int) $item['provider_id'];

    // Lock the commission row regardless of status so the reversal decision is
    // made under the lock and concurrent refunds serialize on it. Only one
    // commission row exists per food order/subscription.
    $commStmt = $db->prepare("SELECT * FROM commissions WHERE {$entCol} = :id ORDER BY id LIMIT 1 FOR UPDATE");
    $commStmt->execute([':id' => (int) $po['ref_id']]);
    $comm = $commStmt->fetch();
    if (!$comm) {
        // Provider was never paid out (no commission row) - nothing to claw
        // back or reverse. The ledger/order are still marked refunded above.
        return;
    }
    if ($comm['status'] === 'refunded') {
        // Already reversed by a prior refund (the po-level idempotency check in
        // payment_process_refund should normally stop a re-entry before this).
        return;
    }
    if (!in_array($comm['status'], ['deducted', 'paid'], true)) {
        // 'pending' (payout/commission not yet applied) or unknown state:
        // nothing reversible on the provider or platform side.
        return;
    }

    $commissionAmount = round((float) $comm['commission_amount'], 2);
    $payout           = round((float) $comm['service_amount'] - $commissionAmount, 2);

    // ── 1. Provider payout clawback (identical for 'deducted' and 'paid') ──
    if ($payout > 0) {
        payment_wallet_debit($db, $providerId, $payout, 'refund', (int) $po['id'], [
            'payment_order_id'   => (int) $po['id'],
            'commission_id'      => (int) $comm['id'],
            'gateway_payment_id' => $gatewayPaymentId,
            'gateway_refund_id'  => $gatewayRefundId,
            'description'        => 'Refund reversal for ' . ($isOrder ? 'food order' : 'food subscription') . ' #' . $po['ref_id'],
            'metadata'           => $metadata,
        ]);
    }

    // ── 2. Platform commission reversal when it was already settled ──
    if ($comm['status'] === 'paid' && $commissionAmount > 0) {
        // Lock the shared platform wallet so the balance read + update are
        // serialized against concurrent settlements, withdrawals and refunds.
        $walStmt = $db->prepare("SELECT balance FROM platform_wallets WHERE account_key = 'default' FOR UPDATE");
        $walStmt->execute();
        $wallet       = $walStmt->fetch();
        $balance      = (float) ($wallet['balance'] ?? 0);

        if ($balance < $commissionAmount) {
            // The admin already withdrew part/all of this commission and there
            // is no receivable/debt ledger to record the exposure. Refuse the
            // reversal rather than write a negative balance or half-reverse:
            // the exception rolls back the whole refund atomically.
            error_log("[platform-commission] refund {$gatewayRefundId}: insufficient platform balance ({$balance}) to reverse settled commission #{$comm['id']} ({$commissionAmount}); refund rejected.");
            throw new RuntimeException(
                "Insufficient platform wallet balance to reverse settled commission {$comm['id']} (need {$commissionAmount}, have {$balance})."
            );
        }
        $balanceAfter = round($balance - $commissionAmount, 2);

        $upd = $db->prepare("UPDATE platform_wallets SET balance = :bal, updated_at = CURRENT_TIMESTAMP WHERE account_key = 'default'");
        $upd->execute([':bal' => $balanceAfter]);

        // Append EXACTLY ONE immutable ledger row. uk_plt_once refuses a
        // duplicate (source, source_id, kind) at the DB level; a 23505 below
        // rolls back the whole transaction (platform + provider + order).
        $ins = $db->prepare("
            INSERT INTO platform_transactions
                (kind, amount, balance_after, source, source_id, commission_id, description, metadata, created_at)
            VALUES
                ('debit', :amt, :bal, 'refund', :sid, :cid, :desc, :meta, CURRENT_TIMESTAMP)
        ");
        try {
            $ins->execute([
                ':amt'  => $commissionAmount,
                ':bal'  => $balanceAfter,
                ':sid'  => (int) $comm['id'],
                ':cid'  => (int) $comm['id'],
                ':desc' => 'Commission refund reversal (settled commission) #' . $comm['id'],
                ':meta' => json_encode([
                    'payment_order_id'   => (int) $po['id'],
                    'gateway_payment_id' => $gatewayPaymentId,
                    'gateway_refund_id'  => $gatewayRefundId,
                    'full_refund'        => (bool) ($metadata['full_refund'] ?? true),
                    'refund_amount'      => round((float) ($metadata['refund_amount'] ?? 0), 2),
                ], JSON_UNESCAPED_UNICODE),
            ]);
        } catch (PDOException $e) {
            if ((int) $e->getCode() === 23505) {
                // uk_plt_once fired: this commission was already reversed by a
                // prior refund. Refuse - nothing may be double-applied.
                error_log("[platform-commission] refund {$gatewayRefundId}: duplicate reversal attempt for settled commission #{$comm['id']}; refund rejected.");
                throw new RuntimeException("Duplicate platform commission reversal for settled commission {$comm['id']} (refund {$gatewayRefundId}).");
            }
            throw $e;
        }
    }

    // ── 3. Commission status ──
    // 'deducted' -> 'refunded' (unchanged original behavior). A settled 'paid'
    // commission keeps 'paid' by design (see the docblock note above).
    if ($comm['status'] === 'deducted') {
        $upd = $db->prepare("UPDATE commissions SET status = 'refunded', updated_at = :now WHERE id = :id");
        $upd->execute([':now' => date('Y-m-d H:i:s'), ':id' => $comm['id']]);
    }
}

/**
 * Process a verified FULL refund (from the signed payment.refunded webhook).
 * Refunds originate on the gateway side (Razorpay dashboard); this applies the
 * server-side consequences in one transaction:
 *   1. payment_orders -> 'refunded' (+ refunded_at)
 *   2. payments ledger row -> 'refunded'
 *   3. food_order / food_subscription with a 'deducted' commission: debit the
 *      provider wallet by the net payout and flip the commission to 'refunded'
 *      (all logged in wallet_transactions)
 *   4. owner subscription: cancelled (a refunded plan must not stay active)
 *   5. owner earnings: any credited rent for a fully refunded tenancy /
 *      rent_installment payment is reversed in owner_ledger (see
 *      owner_wallet_reverse_rent_paid)
 *   6. payment_refunds row recorded (unique per gateway refund id)
 *
 * Partial refunds are recorded as audit rows but never touch the wallet (the
 * gateway's full-refund event is the only wallet-reversing signal we trust).
 *
 * Idempotent: a re-delivered refund event for the same gateway_refund_id is a
 * no-op (uk_pr_gateway_refund + early check).
 *
 * @return array{status: 'applied'|'duplicate'|'rejected', message: string}
 */
function payment_process_refund(string $gatewayRefundId, string $gatewayPaymentId, int $amountPaise, string $currency, array $rawRefund = []): array
{
    $db = db();
    try {
        $db->beginTransaction();

        $check = $db->prepare("SELECT id FROM payment_refunds WHERE gateway_refund_id = :gref LIMIT 1");
        $check->execute([':gref' => $gatewayRefundId]);
        if ($check->fetchColumn()) {
            $db->commit();
            return ['status' => 'duplicate', 'message' => 'Refund already processed'];
        }

        $stmt = $db->prepare("SELECT * FROM payment_orders WHERE gateway_payment_id = :gpid ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $stmt->execute([':gpid' => $gatewayPaymentId]);
        $po = $stmt->fetch();

        if (!$po) {
            // Refund for a transaction we never recorded as a payment order:
            // best-effort mark the legacy ledger row refunded, then ack.
            $upd = $db->prepare("UPDATE payments SET status = 'refunded', updated_at = :now WHERE transaction_id = :txn AND status = 'completed'");
            $upd->execute([':now' => date('Y-m-d H:i:s'), ':txn' => $gatewayPaymentId]);
            $db->commit();
            return ['status' => 'applied', 'message' => 'Ledger marked refunded'];
        }

        if ($po['status'] === 'refunded') {
            $db->rollBack();
            return ['status' => 'duplicate', 'message' => 'Payment order already refunded'];
        }
        if ($po['status'] !== 'paid') {
            $db->rollBack();
            return ['status' => 'rejected', 'message' => 'Payment order is not in a refundable state'];
        }

        // Only reverse money and flip state when the refund covers the full
        // paid amount. The gateway's full-refund event (payment.refunded) is the
        // only wallet-reversing signal we trust; partial refunds are recorded as
        // audit rows below but never touch order state or the wallet.
        $isFullRefund = (int) round((float) $po['amount'] * 100) === (int) $amountPaise;
        $now          = date('Y-m-d H:i:s');
        $kind         = (string) $po['kind'];
        $refundAmount = round((float) $amountPaise / 100, 2);
        $metadata     = ['full_refund' => $isFullRefund, 'refund_amount' => $refundAmount];

        if ($isFullRefund) {
            // 1. payment_orders -> refunded
            $upd = $db->prepare("UPDATE payment_orders SET status = 'refunded', refunded_at = NOW(), updated_at = NOW() WHERE id = :id");
            $upd->execute([':id' => $po['id']]);

            // 2. payments ledger -> refunded
            $ledger = $db->prepare("SELECT id FROM payments WHERE payment_order_id = :po AND transaction_id = :txn AND status = 'completed' LIMIT 1");
            $ledger->execute([':po' => $po['id'], ':txn' => $gatewayPaymentId]);
            $paymentId = $ledger->fetchColumn();
            if ($paymentId) {
                $upd = $db->prepare("UPDATE payments SET status = 'refunded', updated_at = :now WHERE id = :id AND status = 'completed'");
                $upd->execute([':now' => $now, ':id' => $paymentId]);
            }

            // 3. entity-specific reversal
            if ($kind === 'food_order' || $kind === 'food_subscription') {
                payment_reverse_food_payout($db, $po, $gatewayPaymentId, $gatewayRefundId, $metadata);
            } elseif ($kind === 'subscription') {
                // A refunded plan must not remain active.
                $upd = $db->prepare("UPDATE owner_subscriptions SET status = 'cancelled', updated_at = :now WHERE id = :sid AND status = 'active'");
                $upd->execute([':now' => $now, ':sid' => (int) $po['ref_id']]);
            } elseif ($kind === 'tenancy') {
                // A fully refunded tenancy checkout reverses the newly-started
                // tenancy: booking + tenancy cancelled, property released.
                $bkStmt = $db->prepare("SELECT * FROM bookings WHERE id = :id FOR UPDATE");
                $bkStmt->execute([':id' => (int) $po['ref_id']]);
                $bk = $bkStmt->fetch();
                if ($bk) {
                    $upd = $db->prepare("UPDATE bookings SET status = 'cancelled', cancellation_reason = 'Rent payment refunded', updated_at = :now WHERE id = :id AND status = 'active'");
                    $upd->execute([':now' => $now, ':id' => (int) $po['ref_id']]);
                    $tenStmt = $db->prepare("SELECT * FROM tenancies WHERE booking_id = :bid LIMIT 1 FOR UPDATE");
                    $tenStmt->execute([':bid' => (int) $po['ref_id']]);
                    $ten = $tenStmt->fetch();
                    if ($ten) {
                        $upd = $db->prepare("UPDATE tenancies SET status = 'cancelled', cancelled_at = :now, updated_at = :now WHERE id = :id AND status = 'active'");
                        $upd->execute([':now' => $now, ':id' => (int) $ten['id']]);
                        $upd = $db->prepare("UPDATE properties SET is_available = true, updated_at = :now WHERE id = :id");
                        $upd->execute([':now' => $now, ':id' => (int) $ten['property_id']]);
                    }
                }
            } elseif ($kind === 'rent_installment') {
                // A fully refunded monthly rent reverses the installment back to
                // payable and reduces the tenancy's paid rent.
                $iStmt = $db->prepare("SELECT * FROM rent_installments WHERE id = :id FOR UPDATE");
                $iStmt->execute([':id' => (int) $po['ref_id']]);
                $inst = $iStmt->fetch();
                if ($inst && $inst['status'] === 'paid') {
                    $tStmt = $db->prepare("SELECT * FROM tenancies WHERE id = :id FOR UPDATE");
                    $tStmt->execute([':id' => (int) $inst['tenancy_id']]);
                    $ten = $tStmt->fetch();
                    $newPaid = $ten ? round(max(0, (float) $ten['rent_paid'] - (float) $inst['paid_amount']), 2) : 0;
                    $upd = $db->prepare("UPDATE rent_installments SET status = 'pending', paid_amount = NULL, payment_order_id = NULL, paid_at = NULL, updated_at = :now WHERE id = :id AND status = 'paid'");
                    $upd->execute([':now' => $now, ':id' => (int) $po['ref_id']]);
                    if ($ten) {
                        $upd = $db->prepare("UPDATE tenancies SET rent_paid = :rp, current_installment_id = :cid, updated_at = :now WHERE id = :id");
                        $upd->execute([':rp' => $newPaid, ':cid' => (int) $po['ref_id'], ':now' => $now, ':id' => (int) $ten['id']]);
                    }
                }
            }

            // 4. Owner earnings reversal. Only for a fully refunded rent
            // payment, matching the "only full refunds reverse money" policy
            // above. The amounts come from the recorded owner_ledger credit
            // rows (not from rent_installments, whose paid_amount was just
            // cleared), and each reversal is a one-shot 'debit' under the
            // SAME (source, source_id) as the original credit - so a replayed
            // refund event can never reverse twice and can never reverse more
            // than was credited. A negative resulting balance is allowed and
            // surfaced as `overdrawn` rather than clamped, so the wallet never
            // silently disagrees with the ledger.
            if ($kind === 'tenancy' || $kind === 'rent_installment') {
                owner_wallet_reverse_rent_paid($db, $po, $gatewayRefundId, $gatewayPaymentId, $refundAmount);
            }
        }

        // 5. refund event audit row (uk_pr_gateway_refund = idempotency)
        $ins = $db->prepare("
            INSERT INTO payment_refunds
                (payment_order_id, payment_id, user_id, kind, ref_id, amount, currency,
                 gateway_payment_id, gateway_refund_id, status, metadata, created_at)
            VALUES
                (:po, :pay, :uid, :kind, :ref, :amount, :currency,
                 :gpid, :gref, 'refunded', :meta, :now)
        ");
        $ins->execute([
            ':po'       => $po['id'],
            ':pay'      => isset($paymentId) && $paymentId ? (int) $paymentId : null,
            ':uid'      => $po['user_id'],
            ':kind'     => $kind,
            ':ref'      => $po['ref_id'],
            ':amount'   => $refundAmount,
            ':currency' => (string) $currency !== '' ? (string) $currency : $po['currency'],
            ':gpid'     => $gatewayPaymentId,
            ':gref'     => $gatewayRefundId,
            ':meta'     => json_encode($metadata, JSON_UNESCAPED_UNICODE),
            ':now'      => $now,
        ]);

        payment_notify($db, (int) $po['user_id'], 'Payment Refunded',
            'Your payment of ₹' . number_format($refundAmount, 2) . ' has been refunded to your account.',
            'payment', ['payment_order_id' => (int) $po['id']]);

        $db->commit();
        return ['status' => 'applied', 'message' => $isFullRefund ? 'Refund applied' : 'Partial refund recorded'];

    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        if ($e->getCode() === '23000') {
            return ['status' => 'duplicate', 'message' => 'Duplicate refund notification ignored'];
        }
        throw $e;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['status' => 'rejected', 'message' => $e->getMessage()];
    }
}

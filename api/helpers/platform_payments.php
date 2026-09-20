<?php
/**
 * StayRent Platform - Commission Settlement Helper
 *
 * Settles a 'deducted' commission into the single platform wallet ('default').
 * This is the ONLY way commission money enters the platform side; provider /
 * owner wallet code is untouched.
 *
 * Money flow (one transaction):
 *   commissions.id (status 'deducted')
 *     -> platform_wallets.balance / total_earned  += commission_amount
 *     -> platform_transactions                    +1 'credit' row
 *     -> commissions.status  'deducted' -> 'paid', paid_at = CURRENT_TIMESTAMP
 *
 * Idempotency / concurrency:
 *   * uk_plt_once (source, source_id, kind) on platform_transactions is the
 *     DB-level one-shot guard - a second credit for the same commission can
 *     never be recorded.
 *   * The commission row is locked FOR UPDATE, so concurrent settlements
 *     serialize: the loser re-reads status='paid' under the lock and is a
 *     clean already-settled no-op (no double credit).
 *   * This helper owns its transaction: beginTransaction on entry, commit on
 *     success, rollback on any failure. Call it OUTSIDE an open transaction.
 */

if (function_exists('platform_settle_commission')) {
    return;
}

/**
 * Settle one 'deducted' commission into the default platform wallet.
 *
 * @param PDO $db          Live PostgreSQL connection (public schema).
 * @param int $commissionId commissions.id to settle.
 *
 * @return array{
 *   settled: bool,
 *   already_settled: bool,
 *   conflict?: bool,
 *   commission_id: int,
 *   amount?: float,
 *   balance_after?: float,
 *   ledger_id?: int,
 * }
 *
 * @throws RuntimeException     commission invalid / already paid during a race
 *                              with an existing ledger row, or not settleable.
 * @throws InvalidArgumentException positive commission id required.
 * @throws PDOException         on unexpected DB failure (nothing committed).
 */
function platform_settle_commission(PDO $db, int $commissionId): array
{
    $commissionId = (int) $commissionId;
    if ($commissionId <= 0) {
        throw new InvalidArgumentException('A valid commission id is required.');
    }

    if ($db->inTransaction()) {
        throw new RuntimeException('platform_settle_commission must be called outside an open transaction; it owns its transaction.');
    }

    $db->beginTransaction();
    try {
        // 1. Lock the commission row so concurrent settlements serialize and
        //    the deducted->paid decision is made under the lock.
        $commStmt = $db->prepare("SELECT * FROM commissions WHERE id = :id FOR UPDATE");
        $commStmt->execute([':id' => $commissionId]);
        $comm = $commStmt->fetch();

        if (!$comm) {
            $db->rollBack();
            throw new RuntimeException("Commission {$commissionId} not found.");
        }

        $amount = round((float) $comm['commission_amount'], 2);

        // 2. Required state: status = 'deducted', commission_amount > 0.
        if ($comm['status'] === 'paid') {
            // Idempotent no-op - this commission was already settled.
            $db->rollBack();
            return [
                'settled'         => false,
                'already_settled' => true,
                'commission_id'   => $commissionId,
                'status'          => 'paid',
                'amount'          => $amount,
            ];
        }
        if ($comm['status'] !== 'deducted') {
            $db->rollBack();
            throw new RuntimeException("Commission {$commissionId} cannot be settled from status '{$comm['status']}'.");
        }
        if ($amount <= 0) {
            $db->rollBack();
            throw new RuntimeException("Commission {$commissionId} has a non-positive commission_amount.");
        }

        // 3. Ensure the default platform account exists, then lock it.
        $db->prepare("INSERT INTO platform_wallets (account_key) VALUES ('default') ON CONFLICT (account_key) DO NOTHING")
            ->execute();

        $walStmt = $db->prepare("SELECT balance FROM platform_wallets WHERE account_key = 'default' FOR UPDATE");
        $walStmt->execute();
        $wallet       = $walStmt->fetch();
        $balanceBefore = (float) ($wallet['balance'] ?? 0);
        $balanceAfter  = round($balanceBefore + $amount, 2);

        // 4. Credit the platform wallet.
        $db->prepare("
            UPDATE platform_wallets
            SET balance = :bal, total_earned = total_earned + :amt, updated_at = CURRENT_TIMESTAMP
            WHERE account_key = 'default'
        ")->execute([':bal' => $balanceAfter, ':amt' => $amount]);

        // 5. Append exactly ONE immutable ledger row. uk_plt_once refuses a
        //    duplicate (source, source_id, kind) at the DB level - if this
        //    insert raises 23505 below, the whole transaction (incl. the wallet
        //    credit) is rolled back.
        $ins = $db->prepare("
            INSERT INTO platform_transactions
                (kind, amount, balance_after, source, source_id, commission_id, description, metadata, created_at)
            VALUES
                ('credit', :amt, :bal, 'commission', :sid, :cid, :desc, :meta, CURRENT_TIMESTAMP)
            RETURNING id
        ");
        $ins->execute([
            ':amt'  => $amount,
            ':bal'  => $balanceAfter,
            ':sid'  => $commissionId,
            ':cid'  => $commissionId,
            ':desc' => 'Commission settlement #' . $commissionId,
            ':meta' => json_encode([
                'service_amount'  => (float) $comm['service_amount'],
                'commission_rate' => (float) $comm['commission_rate'],
                'source'          => (string) $comm['source'],
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $ledgerId = (int) $ins->fetchColumn();

        // 6. Flip deducted -> paid in the same transaction.
        $flip = $db->prepare("
            UPDATE commissions
            SET status = 'paid', paid_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
            WHERE id = :id AND status = 'deducted'
        ");
        $flip->execute([':id' => $commissionId]);
        if ($flip->rowCount() !== 1) {
            // Commission left 'deducted' under our own FOR UPDATE lock only if
            // a previous ledger row exists (rare torn/legacy state) - refuse to
            // double-credit; the uk_plt_once insert above would already have
            // failed first, but guard anyway.
            $db->rollBack();
            throw new RuntimeException("Commission {$commissionId} is already paid (ledger conflict).");
        }

        $db->commit();

        return [
            'settled'         => true,
            'already_settled' => false,
            'commission_id'   => $commissionId,
            'amount'          => $amount,
            'balance_after'   => $balanceAfter,
            'ledger_id'       => $ledgerId,
        ];

    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        if ((int) $e->getCode() === 23505) {
            // uk_plt_once fired: this commission's credit was already recorded.
            // Controlled conflict - nothing was double-credited.
            return [
                'settled'         => false,
                'already_settled' => true,
                'conflict'        => true,
                'commission_id'   => $commissionId,
            ];
        }
        throw $e;

    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
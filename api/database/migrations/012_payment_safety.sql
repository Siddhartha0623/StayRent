-- 012_payment_safety.sql
-- Phase 1.5: wallet credit, refund and payment state safety.
--
-- Adds:
--   1. payment_orders   - a 'refunded' terminal state (+ refunded_at timestamp)
--      so a refunded payment is a first-class, observable state.
--   2. payments         - index on transaction_id for refund lookups.
--   3. commissions      - a 'refunded' state (10% food / 5% service commission
--      can be reversed when the underlying payment is fully refunded).
--   4. payment_refunds  - gateway refund events, idempotent per
--      gateway_refund_id (uk_pr_gateway_refund).
--   5. wallet_transactions - append-only per-provider financial audit ledger
--      (credit / debit / hold / release) with balance_after snapshots. Wallet
--      movement in service/food payouts, refund reversals and withdrawals MUST
--      go through this table so the full history is verifiable.
--      The uk_wt_credit (source, source_id, kind) unique key is a DB-level
--      idempotency guard: a replayed completion / capture can never credit the
--      same provider twice for the same entity.
--
-- Idempotent: safe to run multiple times against a migrated database.

-- ─── 1. payment_orders: add the 'refunded' terminal state ────────────────
ALTER TABLE payment_orders
    MODIFY COLUMN status ENUM('created','paid','failed','expired','refunded') NOT NULL DEFAULT 'created';

SET @has_refunded_at := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'payment_orders' AND column_name = 'refunded_at');
SET @sql := IF(@has_refunded_at = 0,
    'ALTER TABLE payment_orders ADD COLUMN refunded_at TIMESTAMP NULL DEFAULT NULL AFTER paid_at',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ─── 2. payments: index transaction_id for refund lookups ────────────────
SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'payments' AND index_name = 'idx_pay_txn');
SET @sql := IF(@idx = 0, 'ALTER TABLE payments ADD INDEX idx_pay_txn (transaction_id)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ─── 3. commissions: add the 'refunded' state ────────────────────────────
ALTER TABLE commissions
    MODIFY COLUMN status ENUM('pending','deducted','paid','refunded') NOT NULL DEFAULT 'pending';

-- ─── 4. payment_refunds: gateway refund events ───────────────────────────
CREATE TABLE IF NOT EXISTS payment_refunds (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_order_id   INT UNSIGNED DEFAULT NULL,
    payment_id         INT UNSIGNED DEFAULT NULL,
    user_id            INT UNSIGNED NOT NULL,
    kind               ENUM('booking','subscription','food_order','food_subscription') DEFAULT NULL,
    ref_id             INT UNSIGNED DEFAULT NULL,
    amount             DECIMAL(10,2) NOT NULL,
    currency           CHAR(3) NOT NULL DEFAULT 'INR',
    gateway_payment_id VARCHAR(64) NOT NULL,
    gateway_refund_id  VARCHAR(64) NOT NULL,
    status             ENUM('refunded') NOT NULL DEFAULT 'refunded',
    metadata           JSON DEFAULT NULL,
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_pr_gateway_refund (gateway_refund_id),
    INDEX idx_pr_po (payment_order_id),
    INDEX idx_pr_payment (payment_id),
    CONSTRAINT fk_pr_po FOREIGN KEY (payment_order_id) REFERENCES payment_orders(id) ON DELETE SET NULL,
    CONSTRAINT fk_pr_pay FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ─── 5. wallet_transactions: per-provider append-only audit ledger ───────
CREATE TABLE IF NOT EXISTS wallet_transactions (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id        INT UNSIGNED NOT NULL,
    kind               ENUM('credit','debit','hold','release') NOT NULL,
    amount             DECIMAL(10,2) NOT NULL,
    balance_after      DECIMAL(10,2) NOT NULL,
    source             ENUM('service','food_order','food_subscription','refund','withdrawal') NOT NULL,
    source_id          INT UNSIGNED NOT NULL,
    payment_order_id   INT UNSIGNED DEFAULT NULL,
    withdrawal_id      INT UNSIGNED DEFAULT NULL,
    commission_id      INT UNSIGNED DEFAULT NULL,
    gateway_payment_id VARCHAR(64) DEFAULT NULL,
    gateway_refund_id  VARCHAR(64) DEFAULT NULL,
    description        VARCHAR(255) DEFAULT NULL,
    metadata           JSON DEFAULT NULL,
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    -- One credit/debit per (source, source_id, kind): a replayed completion,
    -- capture or full-refund can never mutate the wallet twice for the same
    -- entity. Withdrawal hold/release rows use the same guard per withdrawal.
    UNIQUE KEY uk_wt_credit (source, source_id, kind),
    -- One refund debit per gateway refund event (NULLs never collide).
    UNIQUE KEY uk_wt_gateway_refund (gateway_refund_id),
    INDEX idx_wt_provider (provider_id, created_at),
    CONSTRAINT fk_wt_provider FOREIGN KEY (provider_id) REFERENCES service_providers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

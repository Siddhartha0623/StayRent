-- 011_payment_orders.sql
-- Phase 1 (P0 payment security): verified payment lifecycle.
--
-- The old flow trusted client-submitted "payment complete" requests and
-- recorded them as payment_gateway='manual' / status='completed', which let
-- anyone activate paid plans, confirm bookings or mark food paid without
-- actually paying. This migration introduces a server-side payment-order
-- lifecycle:
--
--   payment_orders  CREATED -> PAID/VERIFIED (via signed gateway webhook)
--
-- and links the ledger `payments` table to the exact entity that was paid
-- for (booking / owner subscription / food order / food subscription).
-- Idempotent: safe to run multiple times against a migrated database.

-- ─── 1. payment_orders: one row per payment attempt / gateway order ───────
CREATE TABLE IF NOT EXISTS payment_orders (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id            INT UNSIGNED NOT NULL,
    kind               ENUM('booking','subscription','food_order','food_subscription') NOT NULL,
    ref_id             INT UNSIGNED NOT NULL,
    amount             DECIMAL(10,2) NOT NULL,
    currency           CHAR(3) NOT NULL DEFAULT 'INR',
    gateway            ENUM('razorpay','manual') NOT NULL,
    gateway_order_id   VARCHAR(64) DEFAULT NULL,
    gateway_payment_id VARCHAR(64) DEFAULT NULL,
    status             ENUM('created','paid','failed','expired') NOT NULL DEFAULT 'created',
    receipt            VARCHAR(64) NOT NULL,
    event_type         VARCHAR(64) DEFAULT NULL,
    paid_at            TIMESTAMP NULL DEFAULT NULL,
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_po_receipt (receipt),
    UNIQUE KEY uk_po_gateway_order (gateway_order_id),
    UNIQUE KEY uk_po_gateway_payment (gateway_payment_id),
    INDEX idx_po_user (user_id),
    INDEX idx_po_ref (kind, ref_id, status),
    CONSTRAINT fk_po_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─── 2. payments: link the ledger to the paid entity ──────────────────────
SET @pay_cols := (SELECT GROUP_CONCAT(column_name) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'payments');
SET @sql := IF(LOCATE('booking_id', COALESCE(@pay_cols, '')) = 0,
    'ALTER TABLE payments
       ADD COLUMN booking_id INT UNSIGNED DEFAULT NULL AFTER subscription_id,
       ADD COLUMN food_order_id INT UNSIGNED DEFAULT NULL AFTER booking_id,
       ADD COLUMN food_subscription_id INT UNSIGNED DEFAULT NULL AFTER food_order_id,
       ADD COLUMN payment_order_id INT UNSIGNED DEFAULT NULL AFTER food_subscription_id',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'payments' AND index_name = 'idx_pay_booking');
SET @sql := IF(@idx = 0, 'ALTER TABLE payments ADD INDEX idx_pay_booking (booking_id)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'payments' AND index_name = 'idx_pay_food_order');
SET @sql := IF(@idx = 0, 'ALTER TABLE payments ADD INDEX idx_pay_food_order (food_order_id)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'payments' AND index_name = 'idx_pay_food_sub');
SET @sql := IF(@idx = 0, 'ALTER TABLE payments ADD INDEX idx_pay_food_sub (food_subscription_id)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ─── 3. owner_subscriptions: add a 'pending' (awaiting verified payment) ──
ALTER TABLE owner_subscriptions
    MODIFY COLUMN status ENUM('pending','active','expired','cancelled') NOT NULL DEFAULT 'active';

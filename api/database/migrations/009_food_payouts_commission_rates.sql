-- ============================================================
-- StayRent Migration 009 - Food payouts + explicit commission rates
--
-- Fixes:
--   * P1: food providers never received wallet credit / no commission
--     rows were written for food orders or subscriptions.
--   * P2: service category commission rates are now explicit per
--     provider type - 5% for general services, 10% for food
--     (Home Cook / Home Kitchen). The 5% rule is only applied to
--     general service providers; food stays 10%.
--
-- Idempotent: safe to run multiple times on both MySQL 8.0+ and
-- MariaDB 10.2+.
-- ============================================================

SET @sr_db = DATABASE();

-- ── Helper procedure: add column if it does not exist ─────────
-- Works on both MySQL 8.0+ and MariaDB 10.2+.
DELIMITER //
CREATE PROCEDURE IF NOT EXISTS sr_add_col(
    IN p_table VARCHAR(64), IN p_column VARCHAR(64),
    IN p_def   TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @sr_db AND TABLE_NAME = p_table AND COLUMN_NAME = p_column
    ) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_def);
        PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;
END //
DELIMITER ;

-- ── Helper: add index if it does not exist ────────────────────
DELIMITER //
CREATE PROCEDURE IF NOT EXISTS sr_add_idx(
    IN p_table VARCHAR(64), IN p_index VARCHAR(64), IN p_cols TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = @sr_db AND TABLE_NAME = p_table AND INDEX_NAME = p_index
    ) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD INDEX `', p_index, '` (', p_cols, ')');
        PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;
END //
DELIMITER ;

-- ── Helper: add unique key if it does not exist ───────────────
DELIMITER //
CREATE PROCEDURE IF NOT EXISTS sr_add_uk(
    IN p_table VARCHAR(64), IN p_key VARCHAR(64), IN p_cols TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = @sr_db AND TABLE_NAME = p_table AND INDEX_NAME = p_key AND NON_UNIQUE = 0
    ) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD UNIQUE KEY `', p_key, '` (', p_cols, ')');
        PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;
END //
DELIMITER ;

-- 1. payment_status + paid_at on food_orders
CALL sr_add_col('food_orders', 'payment_status', "ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid' AFTER address");
CALL sr_add_col('food_orders', 'paid_at',         "TIMESTAMP NULL DEFAULT NULL AFTER payment_status");
CALL sr_add_col('food_orders', 'completed_at',    "TIMESTAMP NULL DEFAULT NULL AFTER paid_at");
CALL sr_add_idx('food_orders', 'idx_ford_payment', 'payment_status');

-- 2. payment_status + paid_at on food_subscriptions
CALL sr_add_col('food_subscriptions', 'payment_status', "ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid' AFTER address");
CALL sr_add_col('food_subscriptions', 'paid_at',        "TIMESTAMP NULL DEFAULT NULL AFTER payment_status");
CALL sr_add_idx('food_subscriptions', 'idx_fsub_payment', 'payment_status');

-- 3. commissions: make service_request_id optional; add food columns + unique keys
ALTER TABLE commissions MODIFY COLUMN service_request_id INT UNSIGNED NULL;

CALL sr_add_col('commissions', 'food_order_id',        "INT UNSIGNED NULL AFTER service_request_id");
CALL sr_add_col('commissions', 'food_subscription_id', "INT UNSIGNED NULL AFTER food_order_id");
CALL sr_add_col('commissions', 'source',               "ENUM('service','food_order','food_subscription') NOT NULL DEFAULT 'service' AFTER food_subscription_id");
CALL sr_add_idx('commissions', 'idx_comm_food_order',        'food_order_id');
CALL sr_add_idx('commissions', 'idx_comm_food_subscription', 'food_subscription_id');
CALL sr_add_idx('commissions', 'idx_comm_source',            'source');
CALL sr_add_uk('commissions',  'uk_comm_request',            'service_request_id');
CALL sr_add_uk('commissions',  'uk_comm_food_order',         'food_order_id');
CALL sr_add_uk('commissions',  'uk_comm_food_subscription',  'food_subscription_id');

-- 4. Explicit rates by provider type.
--    General services: 5%. Food categories: 10%.
UPDATE service_categories SET commission_rate = 5.00
WHERE slug NOT IN ('home-cook', 'home-kitchen');
UPDATE service_categories SET commission_rate = 10.00
WHERE slug IN ('home-cook', 'home-kitchen');

-- 5. Platform-level default (service rate) - kept explicit.
INSERT INTO platform_settings (setting_key, setting_value, setting_type, description) VALUES
('platform_commission_rate', '5', 'int', 'Default service commission percentage (5%), food providers are 10%')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

-- ── Cleanup helper procedures ─────────────────────────────────
DROP PROCEDURE IF EXISTS sr_add_col;
DROP PROCEDURE IF EXISTS sr_add_idx;
DROP PROCEDURE IF EXISTS sr_add_uk;

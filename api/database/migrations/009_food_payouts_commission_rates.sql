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
-- Idempotent: safe to run multiple times (MariaDB ADD COLUMN IF NOT EXISTS
-- is used throughout).
-- ============================================================

-- 1. payment_status + paid_at on food_orders
ALTER TABLE food_orders
    ADD COLUMN IF NOT EXISTS payment_status ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid' AFTER address,
    ADD COLUMN IF NOT EXISTS paid_at TIMESTAMP NULL DEFAULT NULL AFTER payment_status,
    ADD COLUMN IF NOT EXISTS completed_at TIMESTAMP NULL DEFAULT NULL AFTER paid_at,
    ADD INDEX IF NOT EXISTS idx_ford_payment (payment_status);

-- 2. payment_status + paid_at on food_subscriptions
ALTER TABLE food_subscriptions
    ADD COLUMN IF NOT EXISTS payment_status ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid' AFTER address,
    ADD COLUMN IF NOT EXISTS paid_at TIMESTAMP NULL DEFAULT NULL AFTER payment_status,
    ADD INDEX IF NOT EXISTS idx_fsub_payment (payment_status);

-- 3. commissions now also tracks food orders / subscriptions.
--    service_request_id becomes optional; food payouts are idempotent via
--    unique keys on food_order_id / food_subscription_id.
ALTER TABLE commissions
    MODIFY COLUMN service_request_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS food_order_id INT UNSIGNED NULL AFTER service_request_id,
    ADD COLUMN IF NOT EXISTS food_subscription_id INT UNSIGNED NULL AFTER food_order_id,
    ADD COLUMN IF NOT EXISTS source ENUM('service','food_order','food_subscription') NOT NULL DEFAULT 'service' AFTER food_subscription_id,
    ADD INDEX IF NOT EXISTS idx_comm_food_order (food_order_id),
    ADD INDEX IF NOT EXISTS idx_comm_food_subscription (food_subscription_id),
    ADD INDEX IF NOT EXISTS idx_comm_source (source),
    ADD UNIQUE KEY IF NOT EXISTS uk_comm_request (service_request_id),
    ADD UNIQUE KEY IF NOT EXISTS uk_comm_food_order (food_order_id),
    ADD UNIQUE KEY IF NOT EXISTS uk_comm_food_subscription (food_subscription_id);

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

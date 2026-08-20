-- 010_food_subscription_completed_status.sql
-- The food subscription status enum lacks 'completed', but the provider food
-- status endpoint marks completed subscriptions as 'completed' (so the wallet
-- payout can be recorded). Extend the enum.
-- Idempotent: safe to run multiple times on both MySQL 8.0+ and MariaDB 10.2+.

ALTER TABLE food_subscriptions
    MODIFY COLUMN status ENUM('active','paused','cancelled','expired','completed') NOT NULL DEFAULT 'active';

-- Wire up the food commission FKs so deleting a food order/subscription
-- cascades to its commission row.
-- Safe to run multiple times: we check for existing constraints first.

SET @sr_db = DATABASE();

-- FK on commissions.food_order_id
SET @fk1 = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = @sr_db AND TABLE_NAME = 'commissions'
    AND CONSTRAINT_NAME = 'fk_comm_food_order' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @s1 := IF(@fk1 = 0,
    'ALTER TABLE commissions ADD CONSTRAINT fk_comm_food_order FOREIGN KEY (food_order_id) REFERENCES food_orders(id) ON DELETE CASCADE',
    'SELECT 1');
PREPARE stmt1 FROM @s1; EXECUTE stmt1; DEALLOCATE PREPARE stmt1;

-- FK on commissions.food_subscription_id
SET @fk2 = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = @sr_db AND TABLE_NAME = 'commissions'
    AND CONSTRAINT_NAME = 'fk_comm_food_subscription' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @s2 := IF(@fk2 = 0,
    'ALTER TABLE commissions ADD CONSTRAINT fk_comm_food_subscription FOREIGN KEY (food_subscription_id) REFERENCES food_subscriptions(id) ON DELETE CASCADE',
    'SELECT 1');
PREPARE stmt2 FROM @s2; EXECUTE stmt2; DEALLOCATE PREPARE stmt2;

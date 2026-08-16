-- 010_food_subscription_completed_status.sql
-- The food subscription status enum lacks 'completed', but the provider food
-- status endpoint marks completed subscriptions as 'completed' (so the wallet
-- payout can be recorded). Extend the enum.

ALTER TABLE food_subscriptions
    MODIFY COLUMN status ENUM('active','paused','cancelled','expired','completed') NOT NULL DEFAULT 'active';

-- Also wire up the food commission FKs (declared in database/schema.sql but
-- never created on migrated databases) so deleting a food order/subscription
-- cascades to its commission row.
-- Note: MariaDB does not support ADD CONSTRAINT IF NOT EXISTS for foreign
-- keys; these statements are safe to run once against a migrated database.
ALTER TABLE commissions
    ADD CONSTRAINT fk_comm_food_order FOREIGN KEY (food_order_id) REFERENCES food_orders(id) ON DELETE CASCADE;
ALTER TABLE commissions
    ADD CONSTRAINT fk_comm_food_subscription FOREIGN KEY (food_subscription_id) REFERENCES food_subscriptions(id) ON DELETE CASCADE;

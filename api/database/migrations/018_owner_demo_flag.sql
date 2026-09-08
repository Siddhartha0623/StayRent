-- StayRent Migration 018: Owner demo/E2E flag
-- Marks demo/test owner accounts so production user-facing queries
-- (e.g. Featured Properties) can exclude seeded/test records cleanly.
-- Idempotent: guarded ADD COLUMN IF NOT EXISTS.
--
-- Live deployment is PostgreSQL; apply the equivalent as:
--   ALTER TABLE users ADD COLUMN IF NOT EXISTS is_demo boolean DEFAULT false NOT NULL;
-- Then backfill demo + @e2e.test accounts:
--   UPDATE users SET is_demo = TRUE
--   WHERE email = 'demo.owner@stayrent.test' OR email ILIKE '%@e2e.test';

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS is_demo TINYINT(1) NOT NULL DEFAULT 0
        AFTER is_active;

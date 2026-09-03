-- StayRent Migration 019: Showcase (development-only) flag
-- Distinguishes realistic DEVELOPMENT SHOWCASE accounts from real users.
-- Showcase records are visible only when APP_ENV=development and are
-- NEVER exposed in production (Featured Properties excludes them there).
-- Idempotent: guarded ADD COLUMN IF NOT EXISTS.
--
-- Live deployment is PostgreSQL; apply the equivalent as:
--   ALTER TABLE users ADD COLUMN IF NOT EXISTS is_showcase boolean DEFAULT false NOT NULL;
--
-- Showcase accounts are seeded by database/seeds/showcase_data.pg.sql
-- (development environments only). No plaintext passwords are stored;
-- password_hash uses the app's bcrypt mechanism.

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS is_showcase TINYINT(1) NOT NULL DEFAULT 0
        AFTER is_demo;

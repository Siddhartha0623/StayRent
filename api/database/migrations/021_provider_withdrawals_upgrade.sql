-- ================================================================
-- 021_provider_withdrawals_upgrade.sql
-- StayRent Provider earnings withdrawal upgrade. PostgreSQL. Idempotent.
--
-- Extends the mobile-app provider withdrawal lifecycle to support the
-- admin-managed states used by the provider app:
--   pending -> processing -> completed   (payout made)
--   pending -> cancelled                 (admin rejects a pending request)
--   processing -> failed                  (payout failed, balance restored)
--
-- Backward compatible: the legacy enum labels 'processed' / 'rejected' are
-- preserved, so existing web-portal (services/api/wallet/*) and admin
-- (api/admin/withdrawals.php) flows keep working with the same enum.
--
-- Adds:
--   1. stayrent_enum_27 gains 'processing', 'completed', 'failed', 'cancelled'.
--   2. provider_withdrawals gains: method, upi_id, upi_holder, reference_id.
--      method  = payout instrument: 'bank' (legacy default) or 'upi'.
--      upi_id  = VPA when method = 'upi' (bank IFSC/account still allowed).
--      reference_id = admin-set payout reference/transaction id on completion.
-- ================================================================

-- ─── 1. Extend withdrawal status enum ────────────────────────
DO $$ BEGIN
    ALTER TYPE stayrent_enum_27 ADD VALUE IF NOT EXISTS 'processing';
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

DO $$ BEGIN
    ALTER TYPE stayrent_enum_27 ADD VALUE IF NOT EXISTS 'completed';
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

DO $$ BEGIN
    ALTER TYPE stayrent_enum_27 ADD VALUE IF NOT EXISTS 'failed';
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

DO $$ BEGIN
    ALTER TYPE stayrent_enum_27 ADD VALUE IF NOT EXISTS 'cancelled';
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

-- ─── 2. provider_withdrawals payout-instrument columns ────────
ALTER TABLE provider_withdrawals ADD COLUMN IF NOT EXISTS method       VARCHAR(20);
ALTER TABLE provider_withdrawals ADD COLUMN IF NOT EXISTS upi_id       VARCHAR(254);
ALTER TABLE provider_withdrawals ADD COLUMN IF NOT EXISTS upi_holder   VARCHAR(255);
ALTER TABLE provider_withdrawals ADD COLUMN IF NOT EXISTS reference_id VARCHAR(255);

-- Default legacy rows to bank method (they were created via the bank-only
-- web-portal flow).
DO $$ BEGIN
    UPDATE provider_withdrawals SET method = 'bank' WHERE method IS NULL;
EXCEPTION WHEN OTHERS THEN NULL; END $$;

CREATE INDEX IF NOT EXISTS idx_pwd_status          ON provider_withdrawals (status);
CREATE INDEX IF NOT EXISTS idx_pwd_provider_request ON provider_withdrawals (provider_id, requested_at);
CREATE INDEX IF NOT EXISTS idx_pwd_reference        ON provider_withdrawals (reference_id) WHERE reference_id IS NOT NULL;
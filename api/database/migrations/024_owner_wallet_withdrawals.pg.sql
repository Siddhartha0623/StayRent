-- ================================================================
-- 024_owner_wallet_withdrawals.pg.sql
-- StayRent owner (landlord) wallet + withdrawal foundation.
-- PostgreSQL. Idempotent: safe to run multiple times.
--
-- SCOPE / MODEL
--   This is a SETTLEMENT / REPORTING balance, NOT a custodial funds
--   account. Rent is still paid by the tenant straight to the owner
--   through the existing Razorpay tenant->owner payment flow, which
--   this migration does not touch in any way. The wallet simply
--   records what the owner has *earned* (settled rent that was
--   actually collected) so it can be reported and later paid out as
--   an external bank/UPI transfer.
--
-- EARNINGS RULES (enforced in api/helpers/owner_wallet.php)
--   * Only rent installments that reached status='paid' AND whose
--     payment_orders row reached status='paid' are credited.
--   * Deposits are NEVER credited. The tenancy checkout charge mixes
--     rent + deposit, but only the per-installment `paid_amount`
--     (which never contains deposit money) is credited.
--   * tenancy_settlements are NEVER credited.
--   * bookings.total_amount is NEVER used.
--
-- Structurally mirrors the provider/platform wallets (022) but is
-- completely separate. Nothing here is shared with, or depends on,
-- provider_wallets / wallet_transactions / platform_* :
--   owner_wallets          ~ provider_wallets / platform_wallets
--   owner_ledger           ~ wallet_transactions / platform_transactions
--   owner_payout_accounts  (no equivalent exists yet)
--   owner_withdrawals      ~ provider_withdrawals / platform_withdrawals
--
-- Adds:
--   1. Enum types: stayrent_enum_44 (ledger kind), stayrent_enum_45
--      (ledger source), stayrent_enum_46 (withdrawal status).
--   2. owner_wallets          - one row per owner (users.id, role='owner').
--   3. owner_ledger           - append-only ledger. uk_owner_ledger_once
--      UNIQUE (source, source_id, kind) is the DB-level guard that makes
--      a webhook retry or a replayed refund incapable of double-crediting
--      or double-reversing the same installment. A reversal reuses the
--      ORIGINAL (source, source_id) with kind='debit', so a credit and its
--      matching reversal are each individually one-shot.
--   4. owner_payout_accounts  - reusable bank / UPI instruments, one
--      default per owner, admin-verifiable.
--   5. owner_withdrawals      - pending -> processing -> completed, with
--      failed / cancelled terminal. Holds the amount at request time.
--
-- No backfill of historical rent (there is no trustworthy
-- "collected" signal for pre-existing rows), no Razorpay payout
-- integration, no PHP changes beyond the additive helper.
-- ================================================================

-- ─── 1. Enum types ────────────────────────────────────────────
-- owner ledger kind (stayrent_enum_44) - mirrors wallet_transactions.kind
DO $$ BEGIN
    CREATE TYPE stayrent_enum_44 AS ENUM ('credit', 'debit', 'hold', 'release');
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

-- owner ledger source (stayrent_enum_45)
-- 'rent_installment' is the only EARNINGS source. 'withdrawal' is the
-- hold/release/debit lifecycle. 'manual' is reserved for an operator
-- adjustment (not exposed in this phase).
DO $$ BEGIN
    CREATE TYPE stayrent_enum_45 AS ENUM ('rent_installment', 'withdrawal', 'manual');
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

-- owner withdrawal status (stayrent_enum_46) - identical lifecycle to
-- stayrent_enum_43 (platform) so the two admin flows stay symmetric
DO $$ BEGIN
    CREATE TYPE stayrent_enum_46 AS ENUM ('pending', 'processing', 'completed', 'failed', 'cancelled');
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

-- ─── 2. owner_wallets (one row per owner) ─────────────────────
-- `balance` is the cached available amount. It may legitimately go
-- NEGATIVE when a credited rent payment is later refunded after the
-- owner already spent the credit: there is no receivable/debt ledger
-- in this architecture, so clamping at zero (as provider_wallets does)
-- would desynchronise balance from the ledger. The negative value is
-- surfaced to the owner as `overdrawn` and simply blocks new
-- withdrawals until earned rent brings it back.
CREATE TABLE IF NOT EXISTS owner_wallets (
    owner_id        INTEGER PRIMARY KEY,
    balance         NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    total_earned    NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    total_withdrawn NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_owner_wallet_user FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
);

DO $$ BEGIN
    CREATE TRIGGER trg_owner_wallets_upd
    BEFORE UPDATE ON owner_wallets
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

-- ─── 3. owner_payout_accounts (reusable bank / UPI instruments) ──
-- Full account_number / upi_id are stored here and are NEVER returned
-- by any API endpoint - callers only ever receive the masked_* forms
-- built by owner_wallet masking helpers in api/helpers/owner_wallet.php.
CREATE TABLE IF NOT EXISTS owner_payout_accounts (
    id              BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
    owner_id        INTEGER NOT NULL,
    method          VARCHAR(20) NOT NULL CHECK (method IN ('bank', 'upi')),
    bank_name       VARCHAR(150),
    account_holder  VARCHAR(150),
    account_number  VARCHAR(50),
    ifsc_code       VARCHAR(20),
    upi_id          VARCHAR(254),
    upi_holder      VARCHAR(255),
    label           VARCHAR(60),
    is_default      BOOLEAN NOT NULL DEFAULT FALSE,
    is_verified     BOOLEAN NOT NULL DEFAULT FALSE,
    verified_by     INTEGER DEFAULT NULL,
    verified_at     TIMESTAMP DEFAULT NULL,
    is_active       BOOLEAN NOT NULL DEFAULT TRUE,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_opa_owner       FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_opa_verified_by FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT ck_opa_bank CHECK (
        method <> 'bank' OR (bank_name IS NOT NULL AND account_holder IS NOT NULL
                             AND account_number IS NOT NULL AND ifsc_code IS NOT NULL)
    ),
    CONSTRAINT ck_opa_upi CHECK (
        method <> 'upi' OR (upi_id IS NOT NULL AND upi_holder IS NOT NULL)
    )
);

CREATE UNIQUE INDEX IF NOT EXISTS uk_opa_default_per_owner
    ON owner_payout_accounts (owner_id) WHERE is_default = TRUE AND is_active = TRUE;
CREATE INDEX IF NOT EXISTS idx_opa_owner ON owner_payout_accounts (owner_id, is_active);

DO $$ BEGIN
    CREATE TRIGGER trg_owner_payout_accounts_upd
    BEFORE UPDATE ON owner_payout_accounts
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

-- ─── 4. owner_withdrawals ─────────────────────────────────────
-- Created BEFORE owner_ledger because the ledger references it.
--
-- The payout instrument is SNAPSHOTTED here at request time (exactly
-- like platform_withdrawals) so a later edit to the owner's default
-- account can never rewrite the history of what was actually sent.
CREATE TABLE IF NOT EXISTS owner_withdrawals (
    id              BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
    owner_id        INTEGER NOT NULL,
    amount          NUMERIC(12,2) NOT NULL,
    status          stayrent_enum_46 NOT NULL DEFAULT 'pending',
    payout_account_id BIGINT DEFAULT NULL,
    method          VARCHAR(20) NOT NULL CHECK (method IN ('bank', 'upi')),
    bank_name       VARCHAR(150),
    account_holder  VARCHAR(150),
    account_number  VARCHAR(50),
    ifsc_code       VARCHAR(20),
    upi_id          VARCHAR(254),
    upi_holder      VARCHAR(255),
    reference_id    VARCHAR(255),
    admin_remark    TEXT,
    admin_id        INTEGER DEFAULT NULL,
    requested_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processed_at    TIMESTAMP DEFAULT NULL,

    CONSTRAINT fk_ow_owner      FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ow_account    FOREIGN KEY (payout_account_id) REFERENCES owner_payout_accounts(id) ON DELETE SET NULL,
    CONSTRAINT fk_ow_admin      FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT ck_ow_amount     CHECK (amount > 0)
);

CREATE INDEX IF NOT EXISTS idx_ow_owner ON owner_withdrawals (owner_id, id DESC);
CREATE INDEX IF NOT EXISTS idx_ow_status ON owner_withdrawals (status);
CREATE INDEX IF NOT EXISTS idx_ow_requested ON owner_withdrawals (requested_at);
CREATE INDEX IF NOT EXISTS idx_ow_reference ON owner_withdrawals (reference_id) WHERE reference_id IS NOT NULL;
-- Rate-limit support: per-owner request counting over a time window.
CREATE INDEX IF NOT EXISTS idx_ow_owner_requested ON owner_withdrawals (owner_id, requested_at);

-- ─── 5. owner_ledger (append-only) ───────────────────────────
CREATE TABLE IF NOT EXISTS owner_ledger (
    id                 BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
    owner_id           INTEGER NOT NULL,
    kind               stayrent_enum_44 NOT NULL,
    amount             NUMERIC(12,2) NOT NULL,
    balance_after      NUMERIC(12,2) NOT NULL,
    source             stayrent_enum_45 NOT NULL,
    source_id          BIGINT NOT NULL,
    tenancy_id         BIGINT DEFAULT NULL,
    rent_installment_id BIGINT DEFAULT NULL,
    payment_order_id   BIGINT DEFAULT NULL,
    withdrawal_id      BIGINT DEFAULT NULL,
    gateway_payment_id VARCHAR(64),
    gateway_refund_id  VARCHAR(64),
    description        VARCHAR(255),
    metadata           TEXT,
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    -- One-shot guard: a given (source, source_id, kind) may appear at
    -- most once. A replayed webhook credit, a replayed refund reversal
    -- and a repeated hold/release/complete all collide here and are
    -- rejected by PostgreSQL, so money can never be applied twice.
    CONSTRAINT uk_owner_ledger_once UNIQUE (source, source_id, kind),
    -- RESTRICT, not SET NULL or CASCADE: PostgreSQL implements SET NULL as an
    -- UPDATE of the referencing row (which the append-only trigger below
    -- would correctly reject), and CASCADE as a DELETE (which it would also
    -- reject, but with a confusing error). RESTRICT makes the real rule
    -- explicit instead: a financial audit row may never be silently
    -- orphaned or purged, and a parent may not be deleted while a ledger
    -- entry references it. No API endpoint hard-deletes a user, an account is
    -- deactivated via is_active, and a withdrawal is never deleted either.
    CONSTRAINT fk_owner_ledger_owner     FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_owner_ledger_tenancy   FOREIGN KEY (tenancy_id) REFERENCES tenancies(id) ON DELETE RESTRICT,
    CONSTRAINT fk_owner_ledger_installment FOREIGN KEY (rent_installment_id) REFERENCES rent_installments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_owner_ledger_po        FOREIGN KEY (payment_order_id) REFERENCES payment_orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_owner_ledger_withdrawal FOREIGN KEY (withdrawal_id) REFERENCES owner_withdrawals(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_owner_ledger_owner ON owner_ledger (owner_id, id DESC);
CREATE INDEX IF NOT EXISTS idx_owner_ledger_source ON owner_ledger (source, created_at);
CREATE INDEX IF NOT EXISTS idx_owner_ledger_installment ON owner_ledger (rent_installment_id);
CREATE INDEX IF NOT EXISTS idx_owner_ledger_withdrawal ON owner_ledger (withdrawal_id);

-- Append-only enforcement: rows may be inserted, but never updated or
-- deleted. The lifecycle columns (owner_wallets.balance etc.) are the
-- mutable cached projection; the ledger is the immutable audit trail.
-- NOTE: the function body uses a different dollar-quote tag ($fn$) than
-- any surrounding block, because PostgreSQL's dollar quoting cannot nest a
-- block that uses the SAME tag.
CREATE OR REPLACE FUNCTION owner_ledger_append_only() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'owner_ledger is append-only (attempted %)', TG_OP
        USING ERRCODE = 'restrict_violation';
END;
$fn$ LANGUAGE plpgsql;

DO $do$ BEGIN
    CREATE TRIGGER trg_owner_ledger_no_update
    BEFORE UPDATE OR DELETE ON owner_ledger
    FOR EACH ROW EXECUTE FUNCTION owner_ledger_append_only();
EXCEPTION WHEN duplicate_object THEN NULL; END $do$;

-- ─── 6. Configurable limits (platform_settings) ───────────────
-- Same mechanism the admin settings screen already uses. ON CONFLICT
-- DO NOTHING so an operator's tuned value is never overwritten by a
-- re-run of this migration.
INSERT INTO platform_settings (setting_key, setting_value, setting_type, description, updated_at) VALUES
    ('owner_min_withdrawal_amount',      '100',      'int',    'Minimum owner withdrawal request amount (INR).', NOW()),
    ('owner_max_withdrawal_amount',      '1000000',  'int',    'Maximum owner withdrawal request amount (INR).', NOW()),
    ('owner_withdrawal_requests_per_hour', '3',       'int',    'Max owner withdrawal requests per owner per hour.', NOW()),
    ('owner_withdrawal_cooldown_seconds',  '0',       'int',    'Min seconds between two owner withdrawal requests.', NOW())
ON CONFLICT (setting_key) DO NOTHING;

-- ================================================================
-- 025_tenancy_settlement_deposit_once.pg.sql
-- StayRent tenancy settlement integrity — one-shot guard for the
-- refundable security-deposit credit. PostgreSQL. Idempotent.
--
-- ROOT CAUSE
--   api/settlements/create.php inserted a 'security_deposit' + 'credit'
--   row unconditionally, so the same tenancy could accumulate several
--   refundable-deposit credits (replayed/repeated requests) with an
--   arbitrary amount, including after tenancies/complete.php had already
--   recorded the legitimate one. tenancy_settlements had no uniqueness
--   guard at all (only the PK on id).
--
-- WHAT THIS ADDS
--   A partial unique index so a tenancy may hold AT MOST ONE
--   'security_deposit' + 'credit' row. This is the DB-level, race-proof
--   final guard: two concurrent identical requests can never both
--   succeed, because the second INSERT collides (SQLSTATE 23505) and its
--   whole transaction is rolled back. It mirrors the existing one-shot
--   ledger guards (uk_plt_once / uk_owner_ledger_once).
--
-- SCOPE — DELIBERATELY NARROW
--   The predicate applies ONLY to type='security_deposit' AND
--   direction='credit'. 'late_fee' (written by the rent-overdue cron),
--   'adjustment', and every 'debit' row (damage deductions) remain
--   freely repeatable, so no legitimate accounting flow is restricted.
--
-- SAFETY
--   No historical row is modified or deleted. Verified before authoring:
--   the live database contains 0 duplicate (tenancy_id, type, direction)
--   security_deposit+credit groups, so the index builds cleanly. If a
--   legacy duplicate ever existed, CREATE UNIQUE INDEX would fail loudly
--   rather than silently rewriting data.
-- ================================================================

-- Fail fast (and readably) if any legacy duplicate would block the index.
DO $$
DECLARE
    dup_count INTEGER;
BEGIN
    SELECT COUNT(*) INTO dup_count
    FROM (
        SELECT tenancy_id
        FROM tenancy_settlements
        WHERE type = 'security_deposit' AND direction = 'credit'
        GROUP BY tenancy_id
        HAVING COUNT(*) > 1
    ) d;
    IF dup_count > 0 THEN
        RAISE EXCEPTION
            'Cannot create uk_settlement_deposit_credit_once: % tenancy/tenancies already have more than one security_deposit credit row. Resolve them manually; this migration never deletes historical rows.',
            dup_count;
    END IF;
END $$;

-- One refundable security-deposit credit per tenancy.
CREATE UNIQUE INDEX IF NOT EXISTS uk_settlement_deposit_credit_once
    ON tenancy_settlements (tenancy_id)
    WHERE type = 'security_deposit' AND direction = 'credit';

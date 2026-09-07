-- StayRent Migration 017: Admin contact messages (support inbox)
-- Extends contact_messages with admin workflow columns.
-- Idempotent: guarded ADD COLUMN IF NOT EXISTS statements.

ALTER TABLE contact_messages
    ADD COLUMN IF NOT EXISTS status      ENUM('unread','read','replied','archived') NOT NULL DEFAULT 'unread'
        AFTER message,
    ADD COLUMN IF NOT EXISTS admin_reply TEXT NULL
        AFTER status,
    ADD COLUMN IF NOT EXISTS replied_at  TIMESTAMP NULL DEFAULT NULL
        AFTER admin_reply,
    ADD COLUMN IF NOT EXISTS read_at     TIMESTAMP NULL DEFAULT NULL
        AFTER replied_at,
    ADD COLUMN IF NOT EXISTS updated_at  TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
        AFTER read_at;

ALTER TABLE contact_messages
    ADD INDEX IF NOT EXISTS idx_cm_status (status);
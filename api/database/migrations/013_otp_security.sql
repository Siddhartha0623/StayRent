-- 013_otp_security.sql
-- Phase 2: OTP/SMS security hardening.
--
-- Adds:
--   1. phone_verifications - ip_address, device_info columns for auditing.
--   2. otp_sends           - append-only per-phone send log for daily caps.
--
-- Idempotent: safe to run multiple times against a migrated database.

-- ─── 1. phone_verifications: add audit columns ──────────────────
SET @col1 := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'phone_verifications' AND column_name = 'ip_address');
SET @sql := IF(@col1 = 0,
    'ALTER TABLE phone_verifications ADD COLUMN ip_address VARCHAR(45) DEFAULT NULL AFTER phone',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col2 := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'phone_verifications' AND column_name = 'device_info');
SET @sql := IF(@col2 = 0,
    'ALTER TABLE phone_verifications ADD COLUMN device_info VARCHAR(255) DEFAULT NULL AFTER ip_address',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ─── 2. otp_sends: per-phone daily send cap tracking ────────────
CREATE TABLE IF NOT EXISTS otp_sends (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone      VARCHAR(20) NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    sent_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_os_phone_sent (phone, sent_at),
    INDEX idx_os_ip_sent (ip_address, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

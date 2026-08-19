-- ============================================================
-- Migration 014: Password Reset Fixes
-- Adds single-use enforcement (used_at) to password_resets table
-- ============================================================

-- Add used_at column for single-use token enforcement
SET @exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'password_resets'
      AND COLUMN_NAME  = 'used_at'
);
SET @sql = IF(@exists = 0,
    'ALTER TABLE password_resets ADD COLUMN used_at TIMESTAMP NULL DEFAULT NULL AFTER expires_at',
    'SELECT "Column used_at already exists" AS status'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Index for expiry-based lookups and cleanup
SET @idx_exists = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'password_resets'
      AND INDEX_NAME   = 'idx_pr_expires'
);
SET @sql2 = IF(@idx_exists = 0,
    'CREATE INDEX idx_pr_expires ON password_resets (expires_at)',
    'SELECT "Index idx_pr_expires already exists" AS status'
);
PREPARE stmt2 FROM @sql2;
EXECUTE stmt2;
DEALLOCATE PREPARE stmt2;

-- ============================================================
-- StayRent Auth Migration 001 — Citizen role
-- Adds 'citizen' to the users.role enum.
-- Student & Citizen share the same portal; Citizen is a distinct
-- registration type so admins/users can tell them apart.
-- Idempotent: safe to run multiple times.
-- ============================================================

SET @has_citizen := (SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'users'
    AND column_type LIKE '%citizen%');

SET @sql := IF(@has_citizen = 0,
  "ALTER TABLE users MODIFY COLUMN role ENUM('student','citizen','owner','service_provider','admin') NOT NULL DEFAULT 'student'",
  'SELECT 1');

PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

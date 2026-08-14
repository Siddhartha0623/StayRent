-- ============================================================
-- StayRent Services Premium - Migration 004
-- Adds:
--   * users.area / users.pincode  (structured location for the
--     location-based Services module)
--   * service_providers.is_suspended (admin suspension flag that
--     hides providers from the marketplace while keeping the account)
--   * An 8-category service catalog:
--       Water Supplier, Electrician, Plumber, House Cleaning,
--       Carpenter, AC Repair, TV Repair, Home Cook
--     ("Cleaning" is renamed to "House Cleaning"; TV Repair and
--      Home Cook are added; the other legacy categories are
--      deactivated so they no longer appear in the customer flow).
-- Idempotent: safe to run multiple times.
-- ============================================================

-- 1. users.area + users.pincode
SET @c_area := (SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'area');
SET @sql := IF(@c_area = 0,
  'ALTER TABLE users ADD COLUMN area VARCHAR(100) DEFAULT NULL AFTER city',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c_pin := (SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'pincode');
SET @sql := IF(@c_pin = 0,
  'ALTER TABLE users ADD COLUMN pincode VARCHAR(20) DEFAULT NULL AFTER area',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. service_providers.is_suspended
SET @c_susp := (SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'service_providers' AND column_name = 'is_suspended');
SET @sql := IF(@c_susp = 0,
  'ALTER TABLE service_providers ADD COLUMN is_suspended TINYINT(1) NOT NULL DEFAULT 0 AFTER is_available',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. Rename Cleaning -> House Cleaning (slug house-cleaning)
UPDATE service_categories SET name = 'House Cleaning', slug = 'house-cleaning'
WHERE slug = 'cleaning';

-- 4. Add the two missing required categories (TV Repair, Home Cook)
INSERT IGNORE INTO service_categories (name, slug, description, icon, commission_rate) VALUES
('TV Repair', 'tv-repair', 'TV, display, set-top box and audio repairs', 'live_tv', 10.00),
('Home Cook', 'home-cook', 'Daily tiffin, home-cooked meals and meal plans', 'restaurant', 10.00);

-- 5. Deactivate legacy categories outside the 8-service catalog.
--    Providers already registered under these keep their history; the
--    categories simply stop appearing in the customer-facing flow.
UPDATE service_categories SET is_active = 0
WHERE slug IN ('ro-repair', 'pest-control', 'painting', 'moving', 'internet', 'laundry', 'gas-cylinder');

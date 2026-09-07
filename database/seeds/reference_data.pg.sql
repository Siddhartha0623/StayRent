-- ============================================================
-- StayRent - REFERENCE / CATALOG SEED (PostgreSQL 14+)
-- ============================================================
-- Purpose: populate the reference/catalog tables a fresh database
-- needs before application seeds (dev_baseline) or runtime data can
-- be loaded. The MySQL canonical schema (database/schema.sql) embeds
-- this data directly; since database/schema.pg.sql is a pg_dump
-- --schema-only export, this file reproduces that catalog data for
-- PostgreSQL.
--
-- Usage (after database/schema.pg.sql):
--   psql -U stayrent_app -d stayrent -f database/seeds/reference_data.pg.sql
--
-- Idempotent: all inserts use ON CONFLICT ... DO UPDATE / DO NOTHING,
-- so re-running is safe.
-- ============================================================

-- ──────────────────────────────────────────────────────────────
-- 1. PROPERTY TYPES
--    unique on slug (uk_pt_slug)
-- ──────────────────────────────────────────────────────────────
INSERT INTO property_types (name, slug, icon) VALUES
('Apartment', 'apartment', 'apartment'),
('House', 'house', 'home'),
('Villa', 'villa', 'villa'),
('PG', 'pg', 'bed'),
('Hostel', 'hostel', 'hotel'),
('Flat', 'flat', 'domain'),
('Studio', 'studio', 'weekend')
ON CONFLICT (slug) DO UPDATE SET name = EXCLUDED.name, icon = EXCLUDED.icon;

-- ──────────────────────────────────────────────────────────────
-- 2. ROOM TYPES
--    unique on slug (uk_rt_slug)
-- ──────────────────────────────────────────────────────────────
INSERT INTO room_types (name, slug) VALUES
('Single Room', 'single_room'),
('Shared Room', 'shared_room'),
('1 RK', '1_rk'),
('1 BHK', '1_bhk'),
('2 BHK', '2_bhk'),
('3 BHK', '3_bhk'),
('4 BHK', '4_bhk'),
('PG', 'pg'),
('Hostel', 'hostel'),
('Flat', 'flat'),
('House', 'house')
ON CONFLICT (slug) DO UPDATE SET name = EXCLUDED.name;

-- ──────────────────────────────────────────────────────────────
-- 3. AMENITIES
--    unique on name (uk_amenities_name)
-- ──────────────────────────────────────────────────────────────
INSERT INTO amenities (name, icon, category) VALUES
('WiFi', 'wifi', 'utilities'),
('AC', 'ac_unit', 'comfort'),
('Furnished', 'chair', 'comfort'),
('Parking', 'local_parking', 'facilities'),
('Gym', 'fitness_center', 'facilities'),
('Swimming Pool', 'pool', 'facilities'),
('Security', 'security', 'safety'),
('CCTV', 'videocam', 'safety'),
('Power Backup', 'power', 'utilities'),
('Water Supply', 'water_drop', 'utilities'),
('Gas Pipeline', 'local_gas_station', 'utilities'),
('Lift', 'elevator', 'facilities'),
('Garden', 'park', 'facilities'),
('Play Area', 'sports_soccer', 'facilities'),
('Housekeeping', 'cleaning_services', 'services'),
('Laundry', 'local_laundry_service', 'services'),
('Mess', 'restaurant', 'services'),
('RO Water', 'water', 'utilities'),
('Fire Safety', 'fire_extinguisher', 'safety'),
('Lockers', 'lock', 'facilities')
ON CONFLICT (name) DO UPDATE SET icon = EXCLUDED.icon, category = EXCLUDED.category;

-- ──────────────────────────────────────────────────────────────
-- 4. SERVICE CATEGORIES
--    unique on slug (uk_sc_slug).
--    The first 9 come from database/schema.sql; 'laundry' and
--    'gas-cylinder' come from services/migrations.sql.
-- ──────────────────────────────────────────────────────────────
INSERT INTO service_categories (name, slug, description, icon, commission_rate) VALUES
('Water Supplier', 'water-supplier', 'Home drinking water supply', 'fa-tint', 5.00),
('Electrician', 'electrician', 'Electrical repairs, wiring, installations', 'bolt', 5.00),
('Plumber', 'plumber', 'Pipe repair, leakage fixing, installations', 'plumbing', 5.00),
('House Cleaning', 'house-cleaning', 'Home cleaning, deep cleaning, sofa cleaning', 'cleaning_services', 5.00),
('Carpenter', 'carpenter', 'Furniture repair, woodwork, installations', 'carpenter', 5.00),
('AC Repair', 'ac-repair', 'AC installation, servicing, gas refilling', 'ac_unit', 5.00),
('TV Repair', 'tv-repair', 'TV, display, set-top box and audio repairs', 'live_tv', 5.00),
('Home Cook', 'home-cook', 'Daily tiffin, home-cooked meals and meal plans', 'restaurant', 10.00),
('Home Kitchen', 'home-kitchen', 'Home kitchens cooking fresh, daily meals and meal plans', 'fa-kitchen-set', 10.00),
('Laundry', 'laundry', 'Washing and ironing services', 'fa-shirt', 5.00),
('Gas Cylinder Delivery', 'gas-cylinder', 'LPG cylinder home delivery', 'fa-fire', 5.00)
ON CONFLICT (slug) DO UPDATE SET
  name = EXCLUDED.name, description = EXCLUDED.description,
  icon = EXCLUDED.icon, commission_rate = EXCLUDED.commission_rate;

-- ──────────────────────────────────────────────────────────────
-- 5. SUBSCRIPTION PLANS
--    unique on slug (uk_sp_slug)
-- ──────────────────────────────────────────────────────────────
INSERT INTO subscription_plans (name, slug, description, price, duration_days, max_properties, features) VALUES
('Free', 'free', 'Basic listing for new owners', 0.00, 30, 2, '["2 property listings", "Basic analytics", "Standard support"]'),
('Basic', 'basic', 'For individual property owners', 499.00, 30, 5, '["5 property listings", "Analytics dashboard", "Priority support", "Featured badge"]'),
('Premium', 'premium', 'For professional property owners', 999.00, 30, 20, '["20 property listings", "Advanced analytics", "Priority support", "Featured listings", "Top search ranking"]'),
('Enterprise', 'enterprise', 'For property managers and builders', 2999.00, 30, 100, '["100 property listings", "Full analytics suite", "Dedicated support", "Featured listings", "Top ranking", "Custom branding"]')
ON CONFLICT (slug) DO UPDATE SET
  name = EXCLUDED.name, description = EXCLUDED.description,
  price = EXCLUDED.price, duration_days = EXCLUDED.duration_days,
  max_properties = EXCLUDED.max_properties, features = EXCLUDED.features;

-- ──────────────────────────────────────────────────────────────
-- 6. PLATFORM SETTINGS
--    unique on setting_key (uk_ps_key)
-- ──────────────────────────────────────────────────────────────
INSERT INTO platform_settings (setting_key, setting_value, setting_type, description) VALUES
('platform_name', 'StayRent', 'string', 'Platform display name'),
('platform_email', 'support@stayrent.com', 'string', 'Support email'),
('platform_phone', '+91-9999999999', 'string', 'Support phone'),
('platform_commission_rate', '5', 'int', 'Default service commission percentage (5%), food providers are 10%'),
('min_booking_days', '1', 'int', 'Minimum booking duration in days'),
('max_property_images', '3', 'int', 'Max images per property'),
('emergency_police_number', '100', 'string', 'Police emergency number'),
('emergency_ambulance_number', '108', 'string', 'Ambulance emergency number'),
('emergency_fire_number', '101', 'string', 'Fire emergency number'),
('social_facebook_url', NULL, 'string', 'Facebook page URL'),
('social_instagram_url', NULL, 'string', 'Instagram profile URL'),
('social_youtube_url', NULL, 'string', 'YouTube channel URL'),
('social_linkedin_url', NULL, 'string', 'LinkedIn company/profile URL'),
('social_twitter_url', NULL, 'string', 'Twitter/X profile URL')
ON CONFLICT (setting_key) DO UPDATE SET
  setting_value = EXCLUDED.setting_value, setting_type = EXCLUDED.setting_type,
  description = EXCLUDED.description;

-- ============================================================
-- DONE
-- ============================================================
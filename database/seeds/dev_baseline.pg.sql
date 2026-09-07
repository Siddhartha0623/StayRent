-- ============================================================
-- StayRent - DEV/TEST BASELINE SEED (not part of production data)
-- ============================================================
-- Purpose: reproduce the data shape the regression suites expect on
-- a FRESH PostgreSQL database. Prerequisite: database/seeds/reference_data.pg.sql
-- must be loaded first (it supplies service_categories, property_types,
-- room_types, amenities, subscription_plans and platform_settings that a
-- pg_dump --schema-only schema carries no rows for).
--
-- What it adds (all additive, idempotent, never deletes):
--   1. 16 demo service providers so the two demo food providers
--      (Priya's Home Kitchen, Saffron Hotel Tiffins) land at provider
--      ids 17 / 18 -- ids the food E2E suite hardcodes.
--      One of the 16 is a home-cook provider WITHOUT a food-settings
--      row (category default food_type 'home_cook'), so nearby lists
--      return >= 3 food providers without breaking the home_kitchen /
--      hotel filters that expect exactly one of each.
--   2. The two demo food providers (home_kitchen + hotel) under the
--      real 'home-cook' category resolved by slug (the repository's
--      database/seeds/demo_food_providers.sql hardcodes category_id
--      15 which no longer exists on a fresh schema -- it is therefore
--      NOT loaded; its data is reproduced here correctly).
--   3. A demo owner + 2 active properties with coordinates (property
--      ids 1, 2) required by test_college_geodata (nearby rooms) and
--      ui_smoke (property detail / booking create).
--   4. Zero-balance provider wallets for every seeded provider.
--
-- Password for every demo account below is: Secret@123
-- Login users: demo.owner@stayrent.test (owner),
--              priya.homekitchen@demo.stayrent / saffron.hotel@demo.stayrent
--              (service providers). The 16 numbered providers never log in.
-- The seeded admin (admin@stayrent.com / Admin@123) lives here too -- it is
-- NOT part of production schema.sql, so a production install never ships a
-- well-known admin credential.
-- ============================================================

-- ──────────────────────────────────────────────────────────────
-- 0. ADMIN (dev/test only; schema.sql intentionally has no default admin)
-- ──────────────────────────────────────────────────────────────
INSERT INTO users (uuid, full_name, email, phone, password_hash, role, is_verified, is_active) VALUES
('a0eebc99-9c0b-4ef8-bb6d-6bb9bd380a11', 'Super Admin', 'admin@stayrent.com', '+919999999999',
 '$2y$12$WDaYYVthes6AB7iNh.HATOHVvlwa0bi6a.qznfwgKrFi8tmVu.owu', 'admin', TRUE, TRUE)
ON CONFLICT (uuid) DO UPDATE SET full_name = EXCLUDED.full_name;

-- ──────────────────────────────────────────────────────────────
-- 1. USERS (16 demo providers + 2 food providers + 1 demo owner)
-- ──────────────────────────────────────────────────────────────
INSERT INTO users (uuid, full_name, email, phone, password_hash, role,
                   is_verified, is_active, city, area, latitude, longitude)
VALUES
  ('a0000001-0000-4000-8000-000000000001', 'Demo Provider 1',  'demo.provider01@stayrent.test',  '+919900000001', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Indiranagar',     12.9719000, 77.6412000),
  ('a0000001-0000-4000-8000-000000000002', 'Demo Provider 2',  'demo.provider02@stayrent.test',  '+919900000002', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Indiranagar',     12.9783000, 77.6341000),
  ('a0000001-0000-4000-8000-000000000003', 'Demo Provider 3',  'demo.provider03@stayrent.test',  '+919900000003', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Koramangala',     12.9352000, 77.6245000),
  ('a0000001-0000-4000-8000-000000000004', 'Demo Provider 4',  'demo.provider04@stayrent.test',  '+919900000004', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Koramangala',     12.9342000, 77.6145000),
  ('a0000001-0000-4000-8000-000000000005', 'Demo Provider 5',  'demo.provider05@stayrent.test',  '+919900000005', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'HSR Layout',       12.9116000, 77.6343000),
  ('a0000001-0000-4000-8000-000000000006', 'Demo Provider 6',  'demo.provider06@stayrent.test',  '+919900000006', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'HSR Layout',       12.9158000, 77.6355000),
  ('a0000001-0000-4000-8000-000000000007', 'Demo Provider 7',  'demo.provider07@stayrent.test',  '+919900000007', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Jayanagar',        12.9250000, 77.5838000),
  ('a0000001-0000-4000-8000-000000000008', 'Demo Provider 8',  'demo.provider08@stayrent.test',  '+919900000008', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Jayanagar',        12.9312000, 77.5850000),
  ('a0000001-0000-4000-8000-000000000009', 'Demo Provider 9',  'demo.provider09@stayrent.test',  '+919900000009', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'MG Road',          12.9757000, 77.6067000),
  ('a0000001-0000-4000-8000-000000000010', 'Demo Provider 10', 'demo.provider10@stayrent.test',  '+919900000010', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'MG Road',          12.9708000, 77.6058000),
  ('a0000001-0000-4000-8000-000000000011', 'Demo Provider 11', 'demo.provider11@stayrent.test',  '+919900000011', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Frazer Town',      12.9941000, 77.6110000),
  ('a0000001-0000-4000-8000-000000000012', 'Demo Provider 12', 'demo.provider12@stayrent.test',  '+919900000012', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Frazer Town',      12.9963000, 77.6130000),
  ('a0000001-0000-4000-8000-000000000013', 'Demo Provider 13', 'demo.provider13@stayrent.test',  '+919900000013', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Malleshwaram',     13.0033000, 77.5603000),
  ('a0000001-0000-4000-8000-000000000014', 'Demo Provider 14', 'demo.provider14@stayrent.test',  '+919900000014', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Malleshwaram',     13.0009000, 77.5580000),
  ('a0000001-0000-4000-8000-000000000015', 'Demo Provider 15', 'demo.provider15@stayrent.test',  '+919900000015', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Ulsoor',           12.9815000, 77.6229000),
  ('a0000001-0000-4000-8000-000000000016', 'Demo Provider 16', 'demo.provider16@stayrent.test',  '+919900000016', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Ulsoor',           12.9838000, 77.6190000),
  ('5d89fed3-ac25-4c09-9554-bdfeb50eef4d', 'Priya Sharma',     'priya.homekitchen@demo.stayrent', '9880011224',    '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'Indiranagar',     12.9719000, 77.6412000),
  ('b87a442a-5f94-4a26-be98-1398711190ef', 'Ramesh Kumar',     'saffron.hotel@demo.stayrent',     '9880011225',    '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider', TRUE, TRUE, 'Bengaluru', 'MG Road',          12.9757000, 77.6067000),
  ('a0000001-0000-4000-8000-000000000020', 'Demo Owner',       'demo.owner@stayrent.test',        '+919900000020', '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'owner',            TRUE, TRUE, 'Bengaluru', 'Koramangala',     12.9716000, 77.5946000)
ON CONFLICT (uuid) DO UPDATE SET
  full_name = EXCLUDED.full_name, phone = EXCLUDED.phone,
  is_verified = EXCLUDED.is_verified, is_active = EXCLUDED.is_active,
  city = EXCLUDED.city, area = EXCLUDED.area,
  latitude = EXCLUDED.latitude, longitude = EXCLUDED.longitude;

-- ──────────────────────────────────────────────────────────────
-- 2. SERVICE PROVIDERS (ids 1..16 demo, 17 Priya, 18 Saffron)
--    category_id resolved by slug so this is schema-proof.
-- ──────────────────────────────────────────────────────────────
INSERT INTO service_providers
  (id, user_id, category_id, business_name, description, experience_years,
   service_area, latitude, longitude, service_radius_km, base_price,
   price_unit, is_verified, is_available)
SELECT d.id, u.id, c.id, d.business_name, d.description, d.experience_years,
       d.service_area, d.latitude, d.longitude, d.service_radius_km,
       d.base_price, d.price_unit, TRUE, TRUE
FROM (
  SELECT 1  AS id, 'demo.provider01@stayrent.test'  AS email, 'electrician'      AS slug, 'Urban Electricians'   AS business_name, 'Wiring, fixtures and electrical repairs'         AS description, 6 AS experience_years, 'Indiranagar, Bengaluru'    AS service_area, 12.9719 AS latitude, 77.6412 AS longitude, 10.0 AS service_radius_km, 300.00 AS base_price, 'per visit' AS price_unit
  UNION ALL SELECT 2,  'demo.provider02@stayrent.test', 'electrician', 'Shree Electricals', 'Home wiring, switchboards and repairs', 8, 'Indiranagar, Bengaluru', 12.9783, 77.6341, 10.0, 350.00, 'per visit'
  UNION ALL SELECT 3,  'demo.provider03@stayrent.test', 'plumber', 'Aqua Plumbers', 'Pipe repair, leakage fixing, installations', 7, 'Koramangala, Bengaluru', 12.9352, 77.6245, 10.0, 250.00, 'per visit'
  UNION ALL SELECT 4,  'demo.provider04@stayrent.test', 'plumber', 'Fixit Plumbing Co', 'Drainage, taps, bathroom fittings', 5, 'Koramangala, Bengaluru', 12.9342, 77.6145, 10.0, 240.00, 'per visit'
  UNION ALL SELECT 5,  'demo.provider05@stayrent.test', 'carpenter', 'WoodCraft Carpentry', 'Furniture repair, wardrobes and fixtures', 9, 'HSR Layout, Bengaluru', 12.9116, 77.6343, 12.0, 400.00, 'per visit'
  UNION ALL SELECT 6,  'demo.provider06@stayrent.test', 'carpenter', 'A-1 Carpentry Works', 'Doors, windows, custom woodwork', 6, 'HSR Layout, Bengaluru', 12.9158, 77.6355, 12.0, 380.00, 'per visit'
  UNION ALL SELECT 7,  'demo.provider07@stayrent.test', 'ac-repair', 'CoolBreeze AC Services', 'AC installation, servicing, gas refilling', 7, 'Jayanagar, Bengaluru', 12.9250, 77.5838, 10.0, 450.00, 'per visit'
  UNION ALL SELECT 8,  'demo.provider08@stayrent.test', 'ac-repair', 'Frost AC Care', 'Split and window AC repair and maintenance', 5, 'Jayanagar, Bengaluru', 12.9312, 77.5850, 10.0, 420.00, 'per visit'
  UNION ALL SELECT 9,  'demo.provider09@stayrent.test', 'tv-repair', 'Sharp TV & Audio Repairs', 'TV, display and set-top box repairs', 8, 'MG Road, Bengaluru', 12.9757, 77.6067, 8.0, 350.00, 'per visit'
  UNION ALL SELECT 10, 'demo.provider10@stayrent.test', 'tv-repair', 'DisplayCare Services', 'LED/LCD panel and audio repair', 6, 'MG Road, Bengaluru', 12.9708, 77.6058, 8.0, 330.00, 'per visit'
  UNION ALL SELECT 11, 'demo.provider11@stayrent.test', 'water-supplier', 'PureAqua Water Supply', 'Home drinking water supply, 20L cans', 5, 'Frazer Town, Bengaluru', 12.9941, 77.6110, 10.0, 60.00, 'per can'
  UNION ALL SELECT 12, 'demo.provider12@stayrent.test', 'water-supplier', 'HydroFresh Water', 'Purified water cans and cooler cleaning', 4, 'Frazer Town, Bengaluru', 12.9963, 77.6130, 10.0, 60.00, 'per can'
  UNION ALL SELECT 13, 'demo.provider13@stayrent.test', 'house-cleaning', 'Sparkle Home Cleaning', 'Home and deep cleaning services', 6, 'Malleshwaram, Bengaluru', 13.0033, 77.5603, 10.0, 1200.00, 'per visit'
  UNION ALL SELECT 14, 'demo.provider14@stayrent.test', 'house-cleaning', 'FreshNest Cleaners', 'Sofa, kitchen and bathroom deep cleaning', 5, 'Malleshwaram, Bengaluru', 13.0009, 77.5580, 10.0, 1100.00, 'per visit'
  UNION ALL SELECT 15, 'demo.provider15@stayrent.test', 'laundry', 'QuickWash Laundry', 'Washing, ironing and dry cleaning', 4, 'Ulsoor, Bengaluru', 12.9815, 77.6229, 8.0, 30.00, 'per kg'
  UNION ALL SELECT 16, 'demo.provider16@stayrent.test', 'home-cook', 'Desi Home Tiffins', 'Daily home-cooked tiffin near Ulsoor', 3, 'Ulsoor, Bengaluru', 12.9838, 77.6190, 8.0, 120.00, 'per plate'
) d
JOIN users u ON u.email = d.email
JOIN service_categories c ON c.slug = d.slug
ON CONFLICT (id) DO UPDATE SET
  business_name = EXCLUDED.business_name, description = EXCLUDED.description,
  experience_years = EXCLUDED.experience_years, service_area = EXCLUDED.service_area,
  latitude = EXCLUDED.latitude, longitude = EXCLUDED.longitude,
  service_radius_km = EXCLUDED.service_radius_km, base_price = EXCLUDED.base_price,
  price_unit = EXCLUDED.price_unit, is_verified = EXCLUDED.is_verified, is_available = EXCLUDED.is_available;

-- Priya's Home Kitchen -> provider id 17
INSERT INTO service_providers
  (id, user_id, category_id, business_name, description, experience_years,
   service_area, latitude, longitude, service_radius_km, base_price, price_unit,
   is_verified, is_available)
SELECT 17, u.id, c.id, 'Priya''s Home Kitchen',
       'Authentic home kitchen cooking - rotis, sabzis, dal, rice and seasonal specials. Customisable weekly menus for students and working professionals.',
       5, 'Indiranagar, Domlur, HAL, Old Airport Road', 12.9719000, 77.6412000, 12.0, 160.00, 'per plate', TRUE, TRUE
FROM users u JOIN service_categories c ON c.slug = 'home-cook'
WHERE u.email = 'priya.homekitchen@demo.stayrent'
ON CONFLICT (id) DO UPDATE SET
  business_name = EXCLUDED.business_name, description = EXCLUDED.description,
  experience_years = EXCLUDED.experience_years, service_area = EXCLUDED.service_area,
  latitude = EXCLUDED.latitude, longitude = EXCLUDED.longitude,
  service_radius_km = EXCLUDED.service_radius_km, base_price = EXCLUDED.base_price,
  price_unit = EXCLUDED.price_unit, is_verified = EXCLUDED.is_verified, is_available = EXCLUDED.is_available;

-- Saffron Hotel Tiffins -> provider id 18
INSERT INTO service_providers
  (id, user_id, category_id, business_name, description, experience_years,
   service_area, latitude, longitude, service_radius_km, base_price, price_unit,
   is_verified, is_available)
SELECT 18, u.id, c.id, 'Saffron Hotel Tiffins',
       'Hotel-style kitchen delivering multi-cuisine lunch and dinner tiffins - biryani specials, North Indian and South Indian thalis prepared by trained chefs.',
       9, 'MG Road, Shivajinagar, Richmond Town, Frazer Town', 12.9757000, 77.6067000, 8.0, 220.00, 'per plate', TRUE, TRUE
FROM users u JOIN service_categories c ON c.slug = 'home-cook'
WHERE u.email = 'saffron.hotel@demo.stayrent'
ON CONFLICT (id) DO UPDATE SET
  business_name = EXCLUDED.business_name, description = EXCLUDED.description,
  experience_years = EXCLUDED.experience_years, service_area = EXCLUDED.service_area,
  latitude = EXCLUDED.latitude, longitude = EXCLUDED.longitude,
  service_radius_km = EXCLUDED.service_radius_km, base_price = EXCLUDED.base_price,
  price_unit = EXCLUDED.price_unit, is_verified = EXCLUDED.is_verified, is_available = EXCLUDED.is_available;

-- ──────────────────────────────────────────────────────────────
-- 3. PROVIDER FOOD SETTINGS (home_kitchen + hotel)
-- ──────────────────────────────────────────────────────────────
INSERT INTO provider_food_settings
  (provider_id, food_type, meal_preference, package_types, delivery_radius_km, cover_photo)
SELECT sp.id, 'home_kitchen', 'both', '{weekly,monthly}', 12.0, '/api/uploads/food/demo_cover.jpg'
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'priya.homekitchen@demo.stayrent'
ON CONFLICT (provider_id) DO UPDATE SET
  food_type = EXCLUDED.food_type, meal_preference = EXCLUDED.meal_preference,
  package_types = EXCLUDED.package_types, delivery_radius_km = EXCLUDED.delivery_radius_km,
  cover_photo = EXCLUDED.cover_photo;

INSERT INTO provider_food_settings
  (provider_id, food_type, meal_preference, package_types, delivery_radius_km, cover_photo)
SELECT sp.id, 'hotel', 'both', '{weekly,monthly}', 8.0, '/api/uploads/food/demo_biryani.jpg'
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'saffron.hotel@demo.stayrent'
ON CONFLICT (provider_id) DO UPDATE SET
  food_type = EXCLUDED.food_type, meal_preference = EXCLUDED.meal_preference,
  package_types = EXCLUDED.package_types, delivery_radius_km = EXCLUDED.delivery_radius_km,
  cover_photo = EXCLUDED.cover_photo;

-- ──────────────────────────────────────────────────────────────
-- 4. MEAL PLANS (incl. the four_meals plan the E2E tests use)
-- ──────────────────────────────────────────────────────────────
INSERT INTO meal_plans
  (provider_id, plan_name, description, price, duration, included_meals, delivery_time, available_days, is_active)
SELECT sp.id, '7-Day Veg Thali', 'Three home-cooked meals daily - breakfast, lunch and dinner. Weekly rotating menu, no repeats.',
       1050.00, 'weekly', '{breakfast,lunch,dinner}', '08:00:00', '{mon,tue,wed,thu,fri,sat,sun}', TRUE
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'priya.homekitchen@demo.stayrent'
  AND NOT EXISTS (SELECT 1 FROM meal_plans mp WHERE mp.provider_id = sp.id AND mp.plan_name = '7-Day Veg Thali');

INSERT INTO meal_plans
  (provider_id, plan_name, description, price, duration, included_meals, delivery_time, available_days, is_active)
SELECT sp.id, 'Monthly Home Kitchen Full Board', 'All-day home kitchen - breakfast, lunch, dinner plus an evening four-meal special. Best value for long stays.',
       5400.00, 'monthly', '{breakfast,lunch,dinner,four_meals}', '08:00:00', '{mon,tue,wed,thu,fri,sat,sun}', TRUE
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'priya.homekitchen@demo.stayrent'
  AND NOT EXISTS (SELECT 1 FROM meal_plans mp WHERE mp.provider_id = sp.id AND mp.plan_name = 'Monthly Home Kitchen Full Board');

INSERT INTO meal_plans
  (provider_id, plan_name, description, price, duration, included_meals, delivery_time, available_days, is_active)
SELECT sp.id, 'Weekday Hotel Lunch', 'Hotel-style lunch tiffin from Monday to Friday. Unlimited dal and rice on request.',
       1400.00, 'weekly', '{lunch}', '12:30:00', '{mon,tue,wed,thu,fri}', TRUE
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'saffron.hotel@demo.stayrent'
  AND NOT EXISTS (SELECT 1 FROM meal_plans mp WHERE mp.provider_id = sp.id AND mp.plan_name = 'Weekday Hotel Lunch');

INSERT INTO meal_plans
  (provider_id, plan_name, description, price, duration, included_meals, delivery_time, available_days, is_active)
SELECT sp.id, 'Full Month Hotel Board', 'Lunch and dinner from the hotel kitchen every day, including weekend specials.',
       8200.00, 'monthly', '{lunch,dinner}', '12:30:00', '{mon,tue,wed,thu,fri,sat,sun}', TRUE
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'saffron.hotel@demo.stayrent'
  AND NOT EXISTS (SELECT 1 FROM meal_plans mp WHERE mp.provider_id = sp.id AND mp.plan_name = 'Full Month Hotel Board');

-- ──────────────────────────────────────────────────────────────
-- 5. WEEKLY MENU (includes the sun/four_meals cell the E2E checks)
-- ──────────────────────────────────────────────────────────────
INSERT INTO weekly_menu (provider_id, day, meal, item_name, description)
SELECT sp.id, d.day::stayrent_enum_35, d.meal::stayrent_enum_9, d.item, d."desc"
FROM service_providers sp JOIN users u ON u.id = sp.user_id
JOIN (
  SELECT 'mon' AS day, 'breakfast' AS meal, 'Poha + Chutney' AS item, 'Fresh cooked poha with coconut chutney' AS "desc" UNION ALL
  SELECT 'mon', 'lunch', 'Dal Tadka + Jeera Rice + Salad', 'Rotating dal specials' UNION ALL
  SELECT 'mon', 'dinner', 'Chapati + Mixed Veg + Kheer', 'Light dinner with kheer on Monday' UNION ALL
  SELECT 'tue', 'breakfast', 'Idli + Sambar', 'Soft idlis with hot sambar' UNION ALL
  SELECT 'tue', 'lunch', 'Rajma Chawal + Pickle', 'Classic rajma with jeera rice' UNION ALL
  SELECT 'tue', 'dinner', 'Paneer Butter Masala + Roti', 'Rich paneer gravy' UNION ALL
  SELECT 'sun', 'four_meals', 'Sunday Special Full Board', 'Brunch, lunch, high tea and dinner - a full festive spread'
) d ON TRUE
WHERE u.email = 'priya.homekitchen@demo.stayrent'
ON CONFLICT (provider_id, day, meal) DO UPDATE SET item_name = EXCLUDED.item_name, description = EXCLUDED.description;

INSERT INTO weekly_menu (provider_id, day, meal, item_name, description)
SELECT sp.id, d.day::stayrent_enum_35, d.meal::stayrent_enum_9, d.item, d."desc"
FROM service_providers sp JOIN users u ON u.id = sp.user_id
JOIN (
  SELECT 'mon' AS day, 'lunch' AS meal, 'Chicken Biryani + Raita' AS item, 'Hotel signature biryani' AS "desc" UNION ALL
  SELECT 'tue', 'lunch', 'Sambar Rice + Rasam + Poriyal', 'South Indian thali' UNION ALL
  SELECT 'wed', 'lunch', 'Butter Chicken + Naan', 'Mughlai special' UNION ALL
  SELECT 'thu', 'lunch', 'Veg Pulao + Kadhi + Boondi', 'Light and flavourful' UNION ALL
  SELECT 'fri', 'lunch', 'Mutton Curry + Ghee Rice', 'Weekend starter special'
) d ON TRUE
WHERE u.email = 'saffron.hotel@demo.stayrent'
ON CONFLICT (provider_id, day, meal) DO UPDATE SET item_name = EXCLUDED.item_name, description = EXCLUDED.description;

-- ──────────────────────────────────────────────────────────────
-- 6. FOOD MEDIA (food photo + menu PDF per provider)
-- ──────────────────────────────────────────────────────────────
INSERT INTO food_media (provider_id, media_type, file_path, caption)
SELECT sp.id, 'food_photo', '/api/uploads/food/demo_thali.jpg', 'Veg thali'
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'priya.homekitchen@demo.stayrent'
  AND NOT EXISTS (SELECT 1 FROM food_media fm WHERE fm.provider_id = sp.id AND fm.file_path = '/api/uploads/food/demo_thali.jpg');

INSERT INTO food_media (provider_id, media_type, file_path, caption)
SELECT sp.id, 'menu_pdf', '/api/uploads/food/demo_menu.pdf', 'Weekly menu PDF'
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'priya.homekitchen@demo.stayrent'
  AND NOT EXISTS (SELECT 1 FROM food_media fm WHERE fm.provider_id = sp.id AND fm.file_path = '/api/uploads/food/demo_menu.pdf');

INSERT INTO food_media (provider_id, media_type, file_path, caption)
SELECT sp.id, 'food_photo', '/api/uploads/food/demo_biryani.jpg', 'Chicken biryani'
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'saffron.hotel@demo.stayrent'
  AND NOT EXISTS (SELECT 1 FROM food_media fm WHERE fm.provider_id = sp.id AND fm.file_path = '/api/uploads/food/demo_biryani.jpg');

INSERT INTO food_media (provider_id, media_type, file_path, caption)
SELECT sp.id, 'menu_pdf', '/api/uploads/food/demo_menu.pdf', 'Hotel menu PDF'
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'saffron.hotel@demo.stayrent'
  AND NOT EXISTS (SELECT 1 FROM food_media fm WHERE fm.provider_id = sp.id AND fm.file_path = '/api/uploads/food/demo_menu.pdf');

-- ──────────────────────────────────────────────────────────────
-- 7. PROVIDER WALLETS (zero balance for every seeded provider)
-- ──────────────────────────────────────────────────────────────
INSERT INTO provider_wallets (provider_id, balance, total_earned, total_withdrawn)
SELECT sp.id, 0, 0, 0 FROM service_providers sp
ON CONFLICT (provider_id) DO UPDATE SET balance = EXCLUDED.balance;

-- ──────────────────────────────────────────────────────────────
-- 8. DEMO OWNER + ACTIVE PROPERTIES with coordinates
-- ──────────────────────────────────────────────────────────────
INSERT INTO properties
  (owner_id, title, description, property_type_id, room_type_id, address, city, state,
   latitude, longitude, rent_amount, deposit_amount, available_from,
   is_available, is_featured, status, total_rooms, total_bathrooms, furnishing_status)
SELECT u.id, 'Sunrise PG Koramangala', 'Furnished PG for students, 2 mins from Koramangala bus stand.',
       pt.id, rt.id, '80 Feet Road, Koramangala 1st Block, Bengaluru', 'Bengaluru', 'Karnataka',
       12.9716000, 77.5946000, 12000.00, 60000.00, CURRENT_DATE, TRUE, TRUE, 'active', 1, 1, 'semi_furnished'
FROM users u
JOIN property_types pt ON pt.slug = 'pg'
JOIN room_types rt ON rt.slug = 'single_room'
WHERE u.email = 'demo.owner@stayrent.test'
  AND NOT EXISTS (SELECT 1 FROM properties p WHERE p.title = 'Sunrise PG Koramangala');

INSERT INTO properties
  (owner_id, title, description, property_type_id, room_type_id, address, city, state,
   latitude, longitude, rent_amount, deposit_amount, available_from,
   is_available, is_featured, status, total_rooms, total_bathrooms, furnishing_status)
SELECT u.id, 'GreenView Hostel', 'Clean shared hostel rooms with WiFi, common kitchen and laundry.',
       pt.id, rt.id, '5th Cross, Koramangala 1st Block, Bengaluru', 'Bengaluru', 'Karnataka',
       12.9709000, 77.5932000, 8000.00, 30000.00, CURRENT_DATE, TRUE, FALSE, 'active', 2, 2, 'fully_furnished'
FROM users u
JOIN property_types pt ON pt.slug = 'hostel'
JOIN room_types rt ON rt.slug = 'shared_room'
WHERE u.email = 'demo.owner@stayrent.test'
  AND NOT EXISTS (SELECT 1 FROM properties p WHERE p.title = 'GreenView Hostel');

-- ──────────────────────────────────────────────────────────────
-- 9. CITIES REFERENCE TABLE (dev-recovered data)
--    api/locations/cities.php reads a seeded cities table that the
--    current database/schema.sql does not create. The table was part
--    of the original database but is missing from the repo's schema.
--    Recreated here as reference data (name/state/is_active shape the
--    endpoint expects). NOTE for the repo owner: this table should be
--    restored into the production schema/seed as well.
-- ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cities (
    id          BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    state       VARCHAR(100) NOT NULL,
    is_active   BOOLEAN NOT NULL DEFAULT TRUE,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uk_city_state UNIQUE (name, state)
);

INSERT INTO cities (name, state, is_active) VALUES
  ('Bengaluru', 'Karnataka', TRUE),
  ('Delhi',     'Delhi',     TRUE),
  ('Mumbai',    'Maharashtra', TRUE),
  ('Kolkata',   'West Bengal', TRUE),
  ('Hyderabad', 'Telangana', TRUE),
  ('Chennai',   'Tamil Nadu', TRUE),
  ('Pune',      'Maharashtra', TRUE),
  ('Jaipur',    'Rajasthan', TRUE),
  ('Ahmedabad', 'Gujarat',   TRUE),
  ('Kharagpur', 'West Bengal', TRUE)
ON CONFLICT (name, state) DO UPDATE SET is_active = EXCLUDED.is_active;

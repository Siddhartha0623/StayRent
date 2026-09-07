-- ============================================================
-- StayRent Food Module - Demo Providers (new food types)
-- Adds two demo food providers exercising the new food_type values
-- introduced by migration 006:
--   * Priya's Home Kitchen    -> food_type = 'home_kitchen'
--   * Saffron Hotel Tiffins   -> food_type = 'hotel'
-- Both register under the existing 'home-cook' service category.
-- Demo login: <email> / Secret@123
-- Idempotent: safe to run multiple times.
-- ============================================================

-- ── 1. Demo users ──
INSERT INTO users (uuid, full_name, email, phone, password_hash, role,
                   is_verified, is_active, city, area, latitude, longitude)
VALUES
  ('5d89fed3-ac25-4c09-9554-bdfeb50eef4d', 'Priya Sharma', 'priya.homekitchen@demo.stayrent', '9880011224',
   '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider',
   TRUE, TRUE, 'Bengaluru', 'Indiranagar', 12.9719000, 77.6412000),
  ('b87a442a-5f94-4a26-be98-1398711190ef', 'Ramesh Kumar', 'saffron.hotel@demo.stayrent', '9880011225',
   '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider',
   TRUE, TRUE, 'Bengaluru', 'MG Road', 12.9757000, 77.6067000)
ON CONFLICT (uuid) DO UPDATE SET
  full_name = EXCLUDED.full_name, phone = EXCLUDED.phone,
  is_verified = EXCLUDED.is_verified, is_active = EXCLUDED.is_active,
  city = EXCLUDED.city, area = EXCLUDED.area,
  latitude = EXCLUDED.latitude, longitude = EXCLUDED.longitude;

-- ── 2. Service provider profiles (category resolved by slug 'home-cook') ──
INSERT INTO service_providers
  (user_id, category_id, business_name, description, experience_years,
   service_area, latitude, longitude, service_radius_km, base_price, price_unit,
   is_verified, is_available)
SELECT u.id, c.id, 'Priya''s Home Kitchen',
       'Authentic home kitchen cooking - rotis, sabzis, dal, rice and seasonal specials. Customisable weekly menus for students and working professionals.',
       5, 'Indiranagar, Domlur, HAL, Old Airport Road', 12.9719000, 77.6412000, 12.0, 160.00, 'per plate',
       TRUE, TRUE
FROM users u JOIN service_categories c ON c.slug = 'home-cook'
WHERE u.email = 'priya.homekitchen@demo.stayrent'
ON CONFLICT (user_id) DO UPDATE SET
  business_name = EXCLUDED.business_name, description = EXCLUDED.description,
  experience_years = EXCLUDED.experience_years, service_area = EXCLUDED.service_area,
  latitude = EXCLUDED.latitude, longitude = EXCLUDED.longitude,
  service_radius_km = EXCLUDED.service_radius_km, base_price = EXCLUDED.base_price,
  price_unit = EXCLUDED.price_unit, is_verified = EXCLUDED.is_verified, is_available = EXCLUDED.is_available;

INSERT INTO service_providers
  (user_id, category_id, business_name, description, experience_years,
   service_area, latitude, longitude, service_radius_km, base_price, price_unit,
   is_verified, is_available)
SELECT u.id, c.id, 'Saffron Hotel Tiffins',
       'Hotel-style kitchen delivering multi-cuisine lunch and dinner tiffins - biryani specials, North Indian and South Indian thalis prepared by trained chefs.',
       9, 'MG Road, Shivajinagar, Richmond Town, Frazer Town', 12.9757000, 77.6067000, 8.0, 220.00, 'per plate',
       TRUE, TRUE
FROM users u JOIN service_categories c ON c.slug = 'home-cook'
WHERE u.email = 'saffron.hotel@demo.stayrent'
ON CONFLICT (user_id) DO UPDATE SET
  business_name = EXCLUDED.business_name, description = EXCLUDED.description,
  experience_years = EXCLUDED.experience_years, service_area = EXCLUDED.service_area,
  latitude = EXCLUDED.latitude, longitude = EXCLUDED.longitude,
  service_radius_km = EXCLUDED.service_radius_km, base_price = EXCLUDED.base_price,
  price_unit = EXCLUDED.price_unit, is_verified = EXCLUDED.is_verified, is_available = EXCLUDED.is_available;

-- ── 3. Food settings ──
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

-- ── 4. Meal plans ──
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

-- ── 5. Weekly menu (sample cells) ──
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

-- ── 6. Food media (reuse demo uploads) ──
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

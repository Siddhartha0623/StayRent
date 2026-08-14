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
   1, 1, 'Bengaluru', 'Indiranagar', 12.9719000, 77.6412000),
  ('b87a442a-5f94-4a26-be98-1398711190ef', 'Ramesh Kumar', 'saffron.hotel@demo.stayrent', '9880011225',
   '$2y$10$S9qX64OA2UDw7T9F3jScXuUBbEQ1tynQAdQx.Z25FiQZNL7TWEjBS', 'service_provider',
   1, 1, 'Bengaluru', 'MG Road', 12.9757000, 77.6067000)
ON DUPLICATE KEY UPDATE
  full_name = VALUES(full_name), phone = VALUES(phone),
  is_verified = VALUES(is_verified), is_active = VALUES(is_active),
  city = VALUES(city), area = VALUES(area),
  latitude = VALUES(latitude), longitude = VALUES(longitude);

-- ── 2. Service provider profiles (Home Cook category id 15) ──
INSERT INTO service_providers
  (user_id, category_id, business_name, description, experience_years,
   service_area, latitude, longitude, service_radius_km, base_price, price_unit,
   is_verified, is_available)
SELECT u.id, 15, 'Priya''s Home Kitchen',
       'Authentic home kitchen cooking - rotis, sabzis, dal, rice and seasonal specials. Customisable weekly menus for students and working professionals.',
       5, 'Indiranagar, Domlur, HAL, Old Airport Road', 12.9719000, 77.6412000, 12.0, 160.00, 'per plate',
       1, 1
FROM users u WHERE u.email = 'priya.homekitchen@demo.stayrent'
ON DUPLICATE KEY UPDATE
  business_name = VALUES(business_name), description = VALUES(description),
  experience_years = VALUES(experience_years), service_area = VALUES(service_area),
  latitude = VALUES(latitude), longitude = VALUES(longitude),
  service_radius_km = VALUES(service_radius_km), base_price = VALUES(base_price),
  price_unit = VALUES(price_unit), is_verified = VALUES(is_verified), is_available = VALUES(is_available);

INSERT INTO service_providers
  (user_id, category_id, business_name, description, experience_years,
   service_area, latitude, longitude, service_radius_km, base_price, price_unit,
   is_verified, is_available)
SELECT u.id, 15, 'Saffron Hotel Tiffins',
       'Hotel-style kitchen delivering multi-cuisine lunch and dinner tiffins - biryani specials, North Indian and South Indian thalis prepared by trained chefs.',
       9, 'MG Road, Shivajinagar, Richmond Town, Frazer Town', 12.9757000, 77.6067000, 8.0, 220.00, 'per plate',
       1, 1
FROM users u WHERE u.email = 'saffron.hotel@demo.stayrent'
ON DUPLICATE KEY UPDATE
  business_name = VALUES(business_name), description = VALUES(description),
  experience_years = VALUES(experience_years), service_area = VALUES(service_area),
  latitude = VALUES(latitude), longitude = VALUES(longitude),
  service_radius_km = VALUES(service_radius_km), base_price = VALUES(base_price),
  price_unit = VALUES(price_unit), is_verified = VALUES(is_verified), is_available = VALUES(is_available);

-- ── 3. Food settings ──
INSERT INTO provider_food_settings
  (provider_id, food_type, meal_preference, package_types, delivery_radius_km, cover_photo)
SELECT sp.id, 'home_kitchen', 'both', 'weekly,monthly', 12.0, '/api/uploads/food/demo_cover.jpg'
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'priya.homekitchen@demo.stayrent'
ON DUPLICATE KEY UPDATE
  food_type = VALUES(food_type), meal_preference = VALUES(meal_preference),
  package_types = VALUES(package_types), delivery_radius_km = VALUES(delivery_radius_km),
  cover_photo = VALUES(cover_photo);

INSERT INTO provider_food_settings
  (provider_id, food_type, meal_preference, package_types, delivery_radius_km, cover_photo)
SELECT sp.id, 'hotel', 'both', 'weekly,monthly', 8.0, '/api/uploads/food/demo_biryani.jpg'
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'saffron.hotel@demo.stayrent'
ON DUPLICATE KEY UPDATE
  food_type = VALUES(food_type), meal_preference = VALUES(meal_preference),
  package_types = VALUES(package_types), delivery_radius_km = VALUES(delivery_radius_km),
  cover_photo = VALUES(cover_photo);

-- ── 4. Meal plans ──
INSERT INTO meal_plans
  (provider_id, plan_name, description, price, duration, included_meals, delivery_time, available_days, is_active)
SELECT sp.id, '7-Day Veg Thali', 'Three home-cooked meals daily - breakfast, lunch and dinner. Weekly rotating menu, no repeats.',
       1050.00, 'weekly', 'breakfast,lunch,dinner', '08:00:00', 'mon,tue,wed,thu,fri,sat,sun', 1
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'priya.homekitchen@demo.stayrent'
  AND NOT EXISTS (SELECT 1 FROM meal_plans mp WHERE mp.provider_id = sp.id AND mp.plan_name = '7-Day Veg Thali');

INSERT INTO meal_plans
  (provider_id, plan_name, description, price, duration, included_meals, delivery_time, available_days, is_active)
SELECT sp.id, 'Monthly Home Kitchen Full Board', 'All-day home kitchen - breakfast, lunch, dinner plus an evening four-meal special. Best value for long stays.',
       5400.00, 'monthly', 'breakfast,lunch,dinner,four_meals', '08:00:00', 'mon,tue,wed,thu,fri,sat,sun', 1
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'priya.homekitchen@demo.stayrent'
  AND NOT EXISTS (SELECT 1 FROM meal_plans mp WHERE mp.provider_id = sp.id AND mp.plan_name = 'Monthly Home Kitchen Full Board');

INSERT INTO meal_plans
  (provider_id, plan_name, description, price, duration, included_meals, delivery_time, available_days, is_active)
SELECT sp.id, 'Weekday Hotel Lunch', 'Hotel-style lunch tiffin from Monday to Friday. Unlimited dal and rice on request.',
       1400.00, 'weekly', 'lunch', '12:30:00', 'mon,tue,wed,thu,fri', 1
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'saffron.hotel@demo.stayrent'
  AND NOT EXISTS (SELECT 1 FROM meal_plans mp WHERE mp.provider_id = sp.id AND mp.plan_name = 'Weekday Hotel Lunch');

INSERT INTO meal_plans
  (provider_id, plan_name, description, price, duration, included_meals, delivery_time, available_days, is_active)
SELECT sp.id, 'Full Month Hotel Board', 'Lunch and dinner from the hotel kitchen every day, including weekend specials.',
       8200.00, 'monthly', 'lunch,dinner', '12:30:00', 'mon,tue,wed,thu,fri,sat,sun', 1
FROM service_providers sp JOIN users u ON u.id = sp.user_id
WHERE u.email = 'saffron.hotel@demo.stayrent'
  AND NOT EXISTS (SELECT 1 FROM meal_plans mp WHERE mp.provider_id = sp.id AND mp.plan_name = 'Full Month Hotel Board');

-- ── 5. Weekly menu (sample cells) ──
INSERT INTO weekly_menu (provider_id, day, meal, item_name, description)
SELECT sp.id, d.day, d.meal, d.item, d.desc
FROM service_providers sp JOIN users u ON u.id = sp.user_id
JOIN (
  SELECT 'mon' AS day, 'breakfast' AS meal, 'Poha + Chutney' AS item, 'Fresh cooked poha with coconut chutney' AS `desc` UNION ALL
  SELECT 'mon', 'lunch', 'Dal Tadka + Jeera Rice + Salad', 'Rotating dal specials' UNION ALL
  SELECT 'mon', 'dinner', 'Chapati + Mixed Veg + Kheer', 'Light dinner with kheer on Monday' UNION ALL
  SELECT 'tue', 'breakfast', 'Idli + Sambar', 'Soft idlis with hot sambar' UNION ALL
  SELECT 'tue', 'lunch', 'Rajma Chawal + Pickle', 'Classic rajma with jeera rice' UNION ALL
  SELECT 'tue', 'dinner', 'Paneer Butter Masala + Roti', 'Rich paneer gravy' UNION ALL
  SELECT 'sun', 'four_meals', 'Sunday Special Full Board', 'Brunch, lunch, high tea and dinner - a full festive spread'
) d
WHERE u.email = 'priya.homekitchen@demo.stayrent'
ON DUPLICATE KEY UPDATE item_name = VALUES(item_name), description = VALUES(description);

INSERT INTO weekly_menu (provider_id, day, meal, item_name, description)
SELECT sp.id, d.day, d.meal, d.item, d.desc
FROM service_providers sp JOIN users u ON u.id = sp.user_id
JOIN (
  SELECT 'mon' AS day, 'lunch' AS meal, 'Chicken Biryani + Raita' AS item, 'Hotel signature biryani' AS `desc` UNION ALL
  SELECT 'tue', 'lunch', 'Sambar Rice + Rasam + Poriyal', 'South Indian thali' UNION ALL
  SELECT 'wed', 'lunch', 'Butter Chicken + Naan', 'Mughlai special' UNION ALL
  SELECT 'thu', 'lunch', 'Veg Pulao + Kadhi + Boondi', 'Light and flavourful' UNION ALL
  SELECT 'fri', 'lunch', 'Mutton Curry + Ghee Rice', 'Weekend starter special'
) d
WHERE u.email = 'saffron.hotel@demo.stayrent'
ON DUPLICATE KEY UPDATE item_name = VALUES(item_name), description = VALUES(description);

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

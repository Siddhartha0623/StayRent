-- ============================================================
-- StayRent Food Service Module - Migration 005
-- Adds the Food Service upgrade on top of the Home Cook category:
--   * provider_food_settings  - per-provider food config
--       (food type: Home Cook / Restaurant / Mess; Veg/Non-Veg/Both
--        preference; weekly/monthly package availability; delivery
--        radius; cover photo)
--   * meal_plans              - multiple plans per provider
--       (name, price, duration weekly/monthly, included meals
--        breakfast/lunch/evening_snacks/dinner, delivery time,
--        available days, active flag)
--   * weekly_menu             - Monday-Sunday x Breakfast/Lunch/
--        Snacks/Dinner menu entries (one row per day+meal)
--   * food_media              - menu PDFs, menu images and food photos
--   * food_subscriptions      - customer subscribes to a meal plan
--   * food_orders             - customer one-time direct meal orders
-- Idempotent: safe to run multiple times.
-- ============================================================

-- 1. provider_food_settings
SET @t_food_settings := (SELECT COUNT(*) FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name = 'provider_food_settings');
SET @sql := IF(@t_food_settings = 0,
  'CREATE TABLE provider_food_settings (
     id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
     provider_id INT UNSIGNED NOT NULL,
     food_type ENUM(''home_cook'',''restaurant'',''mess'') NOT NULL DEFAULT ''home_cook'',
     meal_preference ENUM(''veg'',''non_veg'',''both'') NOT NULL DEFAULT ''both'',
     package_types SET(''weekly'',''monthly'') NOT NULL DEFAULT ''weekly,monthly'',
     delivery_radius_km DECIMAL(5,1) NOT NULL DEFAULT 10.0,
     cover_photo VARCHAR(500) DEFAULT NULL,
     created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
     updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
     UNIQUE KEY uk_pfs_provider (provider_id),
     INDEX idx_pfs_type (food_type),
     INDEX idx_pfs_pref (meal_preference)
   ) ENGINE=InnoDB',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. meal_plans
SET @t_meal_plans := (SELECT COUNT(*) FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name = 'meal_plans');
SET @sql := IF(@t_meal_plans = 0,
  'CREATE TABLE meal_plans (
     id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
     provider_id INT UNSIGNED NOT NULL,
     plan_name VARCHAR(100) NOT NULL,
     description TEXT DEFAULT NULL,
     price DECIMAL(10,2) NOT NULL DEFAULT 0,
     duration ENUM(''weekly'',''monthly'') NOT NULL DEFAULT ''monthly'',
     included_meals SET(''breakfast'',''lunch'',''evening_snacks'',''dinner'') DEFAULT NULL,
     delivery_time TIME DEFAULT NULL,
     available_days SET(''mon'',''tue'',''wed'',''thu'',''fri'',''sat'',''sun'') DEFAULT NULL,
     is_active TINYINT(1) NOT NULL DEFAULT 1,
     created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
     updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
     INDEX idx_mp_provider (provider_id),
     INDEX idx_mp_duration (duration)
   ) ENGINE=InnoDB',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. weekly_menu
SET @t_weekly_menu := (SELECT COUNT(*) FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name = 'weekly_menu');
SET @sql := IF(@t_weekly_menu = 0,
  'CREATE TABLE weekly_menu (
     id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
     provider_id INT UNSIGNED NOT NULL,
     day ENUM(''mon'',''tue'',''wed'',''thu'',''fri'',''sat'',''sun'') NOT NULL,
     meal ENUM(''breakfast'',''lunch'',''evening_snacks'',''dinner'') NOT NULL,
     item_name VARCHAR(200) NOT NULL,
     description VARCHAR(500) DEFAULT NULL,
     created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
     updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
     UNIQUE KEY uk_wm_cell (provider_id, day, meal),
     INDEX idx_wm_provider (provider_id)
   ) ENGINE=InnoDB',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. food_media
SET @t_food_media := (SELECT COUNT(*) FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name = 'food_media');
SET @sql := IF(@t_food_media = 0,
  'CREATE TABLE food_media (
     id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
     provider_id INT UNSIGNED NOT NULL,
     media_type ENUM(''menu_pdf'',''menu_image'',''food_photo'') NOT NULL,
     file_path VARCHAR(500) NOT NULL,
     caption VARCHAR(200) DEFAULT NULL,
     created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
     INDEX idx_fm_provider (provider_id),
     INDEX idx_fm_type (media_type)
   ) ENGINE=InnoDB',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. food_subscriptions
SET @t_food_sub := (SELECT COUNT(*) FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name = 'food_subscriptions');
SET @sql := IF(@t_food_sub = 0,
  'CREATE TABLE food_subscriptions (
     id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
     student_id INT UNSIGNED NOT NULL,
     provider_id INT UNSIGNED NOT NULL,
     plan_id INT UNSIGNED NOT NULL,
     status ENUM(''active'',''paused'',''cancelled'',''expired'',''completed'') NOT NULL DEFAULT ''active'',
     start_date DATE NOT NULL,
     end_date DATE NOT NULL,
     total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
     address TEXT DEFAULT NULL,
     payment_status ENUM(''unpaid'',''paid'') NOT NULL DEFAULT ''unpaid'',
     paid_at TIMESTAMP NULL DEFAULT NULL,
     created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
     updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
     INDEX idx_fsub_student (student_id),
     INDEX idx_fsub_provider (provider_id),
     INDEX idx_fsub_status (status),
     INDEX idx_fsub_payment (payment_status)
   ) ENGINE=InnoDB',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 6. food_orders
SET @t_food_orders := (SELECT COUNT(*) FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name = 'food_orders');
SET @sql := IF(@t_food_orders = 0,
  'CREATE TABLE food_orders (
     id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
     student_id INT UNSIGNED NOT NULL,
     provider_id INT UNSIGNED NOT NULL,
     plan_id INT UNSIGNED DEFAULT NULL,
     meal ENUM(''breakfast'',''lunch'',''evening_snacks'',''dinner'') NOT NULL,
     item_name VARCHAR(200) DEFAULT NULL,
     quantity TINYINT UNSIGNED NOT NULL DEFAULT 1,
     scheduled_date DATE NOT NULL,
     scheduled_time TIME DEFAULT NULL,
     amount DECIMAL(10,2) NOT NULL DEFAULT 0,
     status ENUM(''pending'',''accepted'',''completed'',''cancelled'') NOT NULL DEFAULT ''pending'',
     address TEXT DEFAULT NULL,
     payment_status ENUM(''unpaid'',''paid'') NOT NULL DEFAULT ''unpaid'',
     paid_at TIMESTAMP NULL DEFAULT NULL,
     completed_at TIMESTAMP NULL DEFAULT NULL,
     created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
     updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
     INDEX idx_ford_student (student_id),
     INDEX idx_ford_provider (provider_id),
     INDEX idx_ford_status (status),
     INDEX idx_ford_payment (payment_status)
   ) ENGINE=InnoDB',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

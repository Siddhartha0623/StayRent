-- ============================================================
-- StayRent Food Service Upgrade - Migration 006
-- Expands the food module from 3 to 5 provider types and reworks
-- the meal slots to Breakfast / Lunch / Dinner + Four Meals.
--
-- Changes:
--   * provider_food_settings.food_type
--       'home_cook','restaurant','mess'
--       -> 'home_cook','home_kitchen','restaurant','hotel','mess'
--   * meal_plans.included_meals  (SET)
--       'breakfast','lunch','evening_snacks','dinner'
--       -> 'breakfast','lunch','dinner','four_meals'
--       Existing 'evening_snacks' entries are converted to 'four_meals'.
--   * weekly_menu.meal           (ENUM) same rework, data converted
--   * food_orders.meal           (ENUM) same rework, data converted
--
-- Ordering matters: the new enum values are added FIRST so existing
-- rows can be migrated, and the retired 'evening_snacks' slot is only
-- dropped AFTER the data has been converted.
-- Idempotent: safe to run multiple times.
-- ============================================================

-- 1. Expand provider food types
ALTER TABLE provider_food_settings
  MODIFY COLUMN food_type ENUM('home_cook','home_kitchen','restaurant','hotel','mess')
    NOT NULL DEFAULT 'home_cook';

-- 2. Add the four_meals slot (keep evening_snacks until data is converted)
ALTER TABLE meal_plans
  MODIFY COLUMN included_meals SET('breakfast','lunch','evening_snacks','dinner','four_meals') DEFAULT NULL;

ALTER TABLE weekly_menu
  MODIFY COLUMN meal ENUM('breakfast','lunch','evening_snacks','dinner','four_meals') NOT NULL;

ALTER TABLE food_orders
  MODIFY COLUMN meal ENUM('breakfast','lunch','evening_snacks','dinner','four_meals') NOT NULL;

-- 3. Convert existing evening_snacks references to four_meals
UPDATE meal_plans
   SET included_meals = REPLACE(included_meals, 'evening_snacks', 'four_meals')
 WHERE included_meals LIKE '%evening_snacks%';

UPDATE weekly_menu
   SET meal = 'four_meals'
 WHERE meal = 'evening_snacks';

UPDATE food_orders
   SET meal = 'four_meals'
 WHERE meal = 'evening_snacks';

-- 4. Drop the retired evening_snacks slot
ALTER TABLE meal_plans
  MODIFY COLUMN included_meals SET('breakfast','lunch','dinner','four_meals') DEFAULT NULL;

ALTER TABLE weekly_menu
  MODIFY COLUMN meal ENUM('breakfast','lunch','dinner','four_meals') NOT NULL;

ALTER TABLE food_orders
  MODIFY COLUMN meal ENUM('breakfast','lunch','dinner','four_meals') NOT NULL;

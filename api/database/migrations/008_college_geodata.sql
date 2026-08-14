-- StayRent Migration 008 - College geodata
-- Adds Google Places metadata for the optional College/University field.
-- All columns are nullable and the field stays optional for students & citizens.
-- Idempotent: each column is only added if it does not already exist.

SET @sr_db = DATABASE();

-- college_place_id: Google Place ID for the selected college
SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @sr_db AND TABLE_NAME = 'user_profiles' AND COLUMN_NAME = 'college_place_id');
SET @s1 := IF(@c1 = 0, 'ALTER TABLE user_profiles ADD COLUMN college_place_id VARCHAR(255) NULL AFTER college_name', 'SELECT 1');
PREPARE stmt FROM @s1; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- college_address: full formatted address of the college
SET @c2 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @sr_db AND TABLE_NAME = 'user_profiles' AND COLUMN_NAME = 'college_address');
SET @s2 := IF(@c2 = 0, 'ALTER TABLE user_profiles ADD COLUMN college_address VARCHAR(255) NULL AFTER college_place_id', 'SELECT 1');
PREPARE stmt FROM @s2; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- college_latitude / college_longitude: campus coordinates
SET @c3 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @sr_db AND TABLE_NAME = 'user_profiles' AND COLUMN_NAME = 'college_latitude');
SET @s3 := IF(@c3 = 0, 'ALTER TABLE user_profiles ADD COLUMN college_latitude DECIMAL(10,7) NULL AFTER college_address', 'SELECT 1');
PREPARE stmt FROM @s3; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c4 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @sr_db AND TABLE_NAME = 'user_profiles' AND COLUMN_NAME = 'college_longitude');
SET @s4 := IF(@c4 = 0, 'ALTER TABLE user_profiles ADD COLUMN college_longitude DECIMAL(10,7) NULL AFTER college_latitude', 'SELECT 1');
PREPARE stmt FROM @s4; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- college_city / college_state / college_country: address components
SET @c5 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @sr_db AND TABLE_NAME = 'user_profiles' AND COLUMN_NAME = 'college_city');
SET @s5 := IF(@c5 = 0, 'ALTER TABLE user_profiles ADD COLUMN college_city VARCHAR(100) NULL AFTER college_longitude', 'SELECT 1');
PREPARE stmt FROM @s5; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c6 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @sr_db AND TABLE_NAME = 'user_profiles' AND COLUMN_NAME = 'college_state');
SET @s6 := IF(@c6 = 0, 'ALTER TABLE user_profiles ADD COLUMN college_state VARCHAR(100) NULL AFTER college_city', 'SELECT 1');
PREPARE stmt FROM @s6; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c7 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @sr_db AND TABLE_NAME = 'user_profiles' AND COLUMN_NAME = 'college_country');
SET @s7 := IF(@c7 = 0, 'ALTER TABLE user_profiles ADD COLUMN college_country VARCHAR(100) NULL AFTER college_state', 'SELECT 1');
PREPARE stmt FROM @s7; EXECUTE stmt; DEALLOCATE PREPARE stmt;

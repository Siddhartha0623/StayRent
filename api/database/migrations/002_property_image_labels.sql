-- ============================================================
-- 002: Property Image Labels + Max Image Limit
-- Applies to the live StayRent schema (image_path/display_order/is_primary).
-- ============================================================

-- Add label column to categorize each property photo
-- (building = Building Front View, room = Room/Bedroom,
--  bathroom = Bathroom, kitchen = Kitchen, food = Food/Mess,
--  common_area = Common Area, parking = Parking, balcony = Balcony/Garden)
ALTER TABLE property_images
    ADD COLUMN label VARCHAR(60) NOT NULL DEFAULT 'room' AFTER image_path;

-- Backfill existing rows with a sensible default label
UPDATE property_images SET label = 'room' WHERE label = 'room' OR label IS NULL;

-- Enforce the product rule: maximum 3 images per property
UPDATE platform_settings
SET setting_value = '3'
WHERE setting_key = 'max_property_images';

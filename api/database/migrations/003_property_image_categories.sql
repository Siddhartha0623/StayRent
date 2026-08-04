-- ============================================================
-- 003: Property Image Categories + Cover Flag
-- Renames label -> category and is_primary -> is_cover,
-- aligning the schema with the per-category listing workflow
-- (building = Building Front View, bedroom = Room/Bedroom, etc.)
-- Idempotent: safe to run multiple times.
-- ============================================================

-- label -> category (canonical keys, 'room' remapped to 'bedroom')
SET @has_label := (SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'property_images' AND column_name = 'label');

SET @sql1 := IF(@has_label = 1,
  "ALTER TABLE property_images CHANGE COLUMN label category VARCHAR(60) NOT NULL DEFAULT 'building'",
  'SELECT 1');
PREPARE stmt1 FROM @sql1; EXECUTE stmt1; DEALLOCATE PREPARE stmt1;

UPDATE property_images SET category = 'bedroom' WHERE category = 'room';
UPDATE property_images SET category = 'building'
  WHERE category NOT IN ('building','bedroom','bathroom','kitchen','food','common_area','parking','balcony');

-- is_primary -> is_cover
SET @has_primary := (SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'property_images' AND column_name = 'is_primary');

SET @sql2 := IF(@has_primary = 1,
  "ALTER TABLE property_images CHANGE COLUMN is_primary is_cover TINYINT(1) NOT NULL DEFAULT 0",
  'SELECT 1');
PREPARE stmt2 FROM @sql2; EXECUTE stmt2; DEALLOCATE PREPARE stmt2;

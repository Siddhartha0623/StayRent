-- ============================================================================
-- StayRent — DEVELOPMENT SHOWCASE DATA SEED  (PostgreSQL)
-- ============================================================================
-- Creates a small set of REALISTIC owner accounts + property listings + photos
-- used ONLY for local development demos and manual testing.
--
--   * is_showcase = TRUE  -> shown in Featured Properties ONLY when
--                            APP_ENV = development (see api/properties/featured.php)
--   * NEVER seeded/visible in production. Production excludes:
--                              E2E records, demo records, showcase records,
--                              and test accounts.
--
-- Safe to run MULTIPLE TIMES (idempotent):
--   - Owners use ON CONFLICT (uuid) DO UPDATE
--   - A property is created only if that owner does not already have one
--   - property_images inserted only if that (property, path) pair is absent
--
-- DEV-ONLY password (documented, NEVER used in production):
--   Password: StayRent@2026!
--   Stored ONLY as a bcrypt (password_hash / PASSWORD_BCRYPT) hash -- never plaintext.
--
-- Apply against the live PostgreSQL dev DB with something like:
--   psql "postgresql://stayrent_app:stayrent_app_pw@127.0.0.1:5432/stayrent" -f database/seeds/showcase_data.pg.sql
-- ============================================================================

-- ---------------------------------------------------------------------------
-- 1. SHOWCASE OWNERS (role = 'owner', is_showcase = TRUE)
-- ---------------------------------------------------------------------------
INSERT INTO users (uuid, full_name, email, phone, password_hash, role,
                   is_verified, is_active, is_demo, is_showcase, city, area, latitude, longitude)
VALUES
  -- bcrypt hash of the DEV-ONLY password 'StayRent@2026!' (same hash, per-account unique not required)
  ('c0010000-0000-4000-8000-000000000001', 'Arjun Sharma',  'arjun.sharma@showcase.stayrent.local', '+919811000001',
   '$2y$10$n2l7r2QAKtKnBbfzC9/5WuBOfTjDNDZVqAOsfoFvg/2/ZT8pZPs3.', 'owner',
   TRUE, TRUE, FALSE, TRUE, 'Bengaluru', 'Koramangala',  12.9352000, 77.6245000),
  ('c0010000-0000-4000-8000-000000000002', 'Priya Nair',    'priya.nair@showcase.stayrent.local',  '+919811000002',
   '$2y$10$n2l7r2QAKtKnBbfzC9/5WuBOfTjDNDZVqAOsfoFvg/2/ZT8pZPs3.', 'owner',
   TRUE, TRUE, FALSE, TRUE, 'Kolkata',    'Salt Lake',    22.5967000, 88.4011000),
  ('c0010000-0000-4000-8000-000000000003', 'Rahul Das',     'rahul.das@showcase.stayrent.local',   '+919811000003',
   '$2y$10$n2l7r2QAKtKnBbfzC9/5WuBOfTjDNDZVqAOsfoFvg/2/ZT8pZPs3.', 'owner',
   TRUE, TRUE, FALSE, TRUE, 'Kolkata',    'New Town',      22.5800000, 88.4800000),
  ('c0010000-0000-4000-8000-000000000004', 'Sneha Roy',     'sneha.roy@showcase.stayrent.local',   '+919811000004',
   '$2y$10$n2l7r2QAKtKnBbfzC9/5WuBOfTjDNDZVqAOsfoFvg/2/ZT8pZPs3.', 'owner',
   TRUE, TRUE, FALSE, TRUE, 'Pune',       'Hinjewadi',     18.5900000, 73.7400000),
  ('c0010000-0000-4000-8000-000000000005', 'Ananya Mehta',  'ananya.mehta@showcase.stayrent.local','+919811000005',
   '$2y$10$n2l7r2QAKtKnBbfzC9/5WuBOfTjDNDZVqAOsfoFvg/2/ZT8pZPs3.', 'owner',
   TRUE, TRUE, FALSE, TRUE, 'Bengaluru',  'HSR Layout',    12.9116000, 77.6343000)
ON CONFLICT (uuid) DO UPDATE SET
  full_name = EXCLUDED.full_name,
  phone = EXCLUDED.phone,
  is_verified = EXCLUDED.is_verified,
  is_active = EXCLUDED.is_active,
  is_demo = FALSE,
  is_showcase = TRUE,
  city = EXCLUDED.city,
  area = EXCLUDED.area,
  latitude = EXCLUDED.latitude,
  longitude = EXCLUDED.longitude;

-- ---------------------------------------------------------------------------
-- 2. SHOWCASE PROPERTIES (status='active', featured, belong to showcase owners)
--    Guarded by owner_id so a showcase owner always has exactly one property
--    and re-seeding never creates duplicates, even after title/rent edits.
-- ---------------------------------------------------------------------------

-- Arjun Sharma -> UrbanNest PG (Koramangala, Bengaluru, 2 Sharing, ₹9,500)
INSERT INTO properties
  (owner_id, title, description, property_type_id, room_type_id, address, city, state,
   latitude, longitude, rent_amount, deposit_amount, available_from,
   is_available, is_featured, status, total_rooms, total_bathrooms, furnishing_status)
SELECT u.id, 'UrbanNest PG', 'Clean, fully-furnished PG for students in the heart of Koramangala. 2-sharing rooms with attached study desks, high-speed WiFi, daily housekeeping, and a common lounge. 5 minutes from the metro and major tech parks.',
       pt.id, rt.id, '80 Feet Road, 1st Block, Koramangala, Bengaluru', 'Bengaluru', 'Karnataka',
       12.9352000, 77.6245000, 9500.00, 38000.00, CURRENT_DATE, TRUE, TRUE, 'active', 1, 1, 'fully_furnished'
FROM users u
JOIN property_types pt ON pt.slug = 'pg'
JOIN room_types rt ON rt.slug = 'shared_room'
WHERE u.email = 'arjun.sharma@showcase.stayrent.local'
  AND NOT EXISTS (SELECT 1 FROM properties p WHERE p.owner_id = u.id);

-- Priya Nair -> Green Heights Residence (Salt Lake, Kolkata, 1 BHK, ₹8,000)
INSERT INTO properties
  (owner_id, title, description, property_type_id, room_type_id, address, city, state,
   latitude, longitude, rent_amount, deposit_amount, available_from,
   is_available, is_featured, status, total_rooms, total_bathrooms, furnishing_status)
SELECT u.id, 'Green Heights Residence', 'Bright 1 BHK apartment in a gated Salt Lake township. Open-plan kitchen, comfortable living space, power backup, and 24x7 security. Walking distance to colleges and Salt Lake market.',
       pt.id, rt.id, 'Sector 3, Bidhannagar, Salt Lake, Kolkata', 'Kolkata', 'West Bengal',
       22.5967000, 88.4011000, 8000.00, 32000.00, CURRENT_DATE, TRUE, TRUE, 'active', 1, 1, 'fully_furnished'
FROM users u
JOIN property_types pt ON pt.slug = 'apartment'
JOIN room_types rt ON rt.slug = '1_bhk'
WHERE u.email = 'priya.nair@showcase.stayrent.local'
  AND NOT EXISTS (SELECT 1 FROM properties p WHERE p.owner_id = u.id);

-- Rahul Das -> Lakeview Student Homes (New Town, Kolkata, 2 BHK, ₹7,500)
INSERT INTO properties
  (owner_id, title, description, property_type_id, room_type_id, address, city, state,
   latitude, longitude, rent_amount, deposit_amount, available_from,
   is_available, is_featured, status, total_rooms, total_bathrooms, furnishing_status)
SELECT u.id, 'Lakeview Student Homes', 'Spacious 2 BHK shared accommodation near the New Town tech hub and colleges. Two well-furnished bedrooms, modular kitchen, and a balcony overlooking the lake. Ideal for working professionals and students.',
       pt.id, rt.id, 'Action Area 1, New Town, Kolkata', 'Kolkata', 'West Bengal',
       22.5800000, 88.4800000, 7500.00, 30000.00, CURRENT_DATE, TRUE, TRUE, 'active', 2, 2, 'fully_furnished'
FROM users u
JOIN property_types pt ON pt.slug = 'apartment'
JOIN room_types rt ON rt.slug = '2_bhk'
WHERE u.email = 'rahul.das@showcase.stayrent.local'
  AND NOT EXISTS (SELECT 1 FROM properties p WHERE p.owner_id = u.id);

-- Sneha Roy -> MetroNest Living (Hinjewadi, Pune, 1 BHK, ₹10,000)
INSERT INTO properties
  (owner_id, title, description, property_type_id, room_type_id, address, city, state,
   latitude, longitude, rent_amount, deposit_amount, available_from,
   is_available, is_featured, status, total_rooms, total_bathrooms, furnishing_status)
SELECT u.id, 'MetroNest Living', 'Modern 1 BHK close to Phase 1 of Hinjewadi IT Park. Modular kitchen, wardrobe, high-speed internet, and covered parking. Move-in ready with all essential furnishings.',
       pt.id, rt.id, 'Phase 1, Hinjewadi Rajiv Gandhi IT Park, Pune', 'Pune', 'Maharashtra',
       18.5900000, 73.7400000, 10000.00, 40000.00, CURRENT_DATE, TRUE, TRUE, 'active', 1, 1, 'fully_furnished'
FROM users u
JOIN property_types pt ON pt.slug = 'apartment'
JOIN room_types rt ON rt.slug = '1_bhk'
WHERE u.email = 'sneha.roy@showcase.stayrent.local'
  AND NOT EXISTS (SELECT 1 FROM properties p WHERE p.owner_id = u.id);

-- Ananya Mehta -> Campus Comfort Homes (HSR Layout, Bengaluru, 2 Sharing, ₹8,500)
INSERT INTO properties
  (owner_id, title, description, property_type_id, room_type_id, address, city, state,
   latitude, longitude, rent_amount, deposit_amount, available_from,
   is_available, is_featured, status, total_rooms, total_bathrooms, furnishing_status)
SELECT u.id, 'Campus Comfort Homes', 'Comfortable 2-sharing PG in HSR Layout, minutes from tech campuses and the 27th Main food street. Furnished rooms, laundry service, and a dedicated study lounge with high-speed WiFi.',
       pt.id, rt.id, '27th Main, Sector 2, HSR Layout, Bengaluru', 'Bengaluru', 'Karnataka',
       12.9116000, 77.6343000, 8500.00, 34000.00, CURRENT_DATE, TRUE, TRUE, 'active', 1, 1, 'fully_furnished'
FROM users u
JOIN property_types pt ON pt.slug = 'pg'
JOIN room_types rt ON rt.slug = 'shared_room'
WHERE u.email = 'ananya.mehta@showcase.stayrent.local'
  AND NOT EXISTS (SELECT 1 FROM properties p WHERE p.owner_id = u.id);

-- ---------------------------------------------------------------------------
-- 3. SHOWCASE PROPERTY PHOTOS (one valid cover image per property)
--    Files live in api/uploads/properties/ and are served by the app.
--    Photo credit: Pexels (free license, no attribution required).
-- ---------------------------------------------------------------------------

INSERT INTO property_images (property_id, image_path, category, display_order, is_cover)
SELECT pr.id, 'showcase_urbannest_pg.jpg', 'building', 0, TRUE
FROM properties pr
JOIN users u ON u.id = pr.owner_id
WHERE u.email = 'arjun.sharma@showcase.stayrent.local'
  AND NOT EXISTS (SELECT 1 FROM property_images pi WHERE pi.property_id = pr.id AND pi.image_path = 'showcase_urbannest_pg.jpg');

INSERT INTO property_images (property_id, image_path, category, display_order, is_cover)
SELECT pr.id, 'showcase_green_heights.jpg', 'building', 0, TRUE
FROM properties pr
JOIN users u ON u.id = pr.owner_id
WHERE u.email = 'priya.nair@showcase.stayrent.local'
  AND NOT EXISTS (SELECT 1 FROM property_images pi WHERE pi.property_id = pr.id AND pi.image_path = 'showcase_green_heights.jpg');

INSERT INTO property_images (property_id, image_path, category, display_order, is_cover)
SELECT pr.id, 'showcase_lakeview_students.jpg', 'building', 0, TRUE
FROM properties pr
JOIN users u ON u.id = pr.owner_id
WHERE u.email = 'rahul.das@showcase.stayrent.local'
  AND NOT EXISTS (SELECT 1 FROM property_images pi WHERE pi.property_id = pr.id AND pi.image_path = 'showcase_lakeview_students.jpg');

INSERT INTO property_images (property_id, image_path, category, display_order, is_cover)
SELECT pr.id, 'showcase_metronest.jpg', 'building', 0, TRUE
FROM properties pr
JOIN users u ON u.id = pr.owner_id
WHERE u.email = 'sneha.roy@showcase.stayrent.local'
  AND NOT EXISTS (SELECT 1 FROM property_images pi WHERE pi.property_id = pr.id AND pi.image_path = 'showcase_metronest.jpg');

INSERT INTO property_images (property_id, image_path, category, display_order, is_cover)
SELECT pr.id, 'showcase_campus_comfort.jpg', 'building', 0, TRUE
FROM properties pr
JOIN users u ON u.id = pr.owner_id
WHERE u.email = 'ananya.mehta@showcase.stayrent.local'
  AND NOT EXISTS (SELECT 1 FROM property_images pi WHERE pi.property_id = pr.id AND pi.image_path = 'showcase_campus_comfort.jpg');

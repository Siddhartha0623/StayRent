-- StayRent Migration 007 - Home Kitchen category
-- Adds Home Kitchen as a first-class service category alongside Home Cook,
-- selectable by providers and browsable by customers.

INSERT INTO service_categories (name, slug, description, icon, commission_rate, is_active, created_at)
SELECT 'Home Kitchen', 'home-kitchen', 'Home kitchens cooking fresh, daily meals and meal plans', 'fa-kitchen-set', 10.00, 1, NOW()
WHERE NOT EXISTS (SELECT 1 FROM service_categories WHERE slug = 'home-kitchen');

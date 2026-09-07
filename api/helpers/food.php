<?php
/**
 * StayRent API - Food Module Helpers (customer-facing)
 *
 * Shared queries for surfacing meal plans, weekly menus and food media
 * alongside food providers on the customer side.
 */

const FOOD_CATEGORY_SLUG = 'home-cook';

/**
 * Category slugs that surface food providers (Home Cook and Home Kitchen).
 */
const FOOD_CATEGORY_SLUGS = ['home-cook', 'home-kitchen'];

const FOOD_TYPES = [
    'home_cook'    => 'Home Cook',
    'home_kitchen' => 'Home Kitchen',
    'restaurant'   => 'Restaurant',
    'hotel'        => 'Hotel',
    'mess'         => 'Mess / Tiffin Service',
];

const FOOD_PREFS = [
    'veg'     => 'Veg',
    'non_veg' => 'Non-Veg',
    'both'    => 'Veg & Non-Veg',
];

const FOOD_MEALS = [
    'breakfast'  => 'Breakfast',
    'lunch'      => 'Lunch',
    'dinner'     => 'Dinner',
    'four_meals' => 'Four Meals',
];

const FOOD_DAYS = [
    'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday',
    'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday',
];

const FOOD_DAY_ORDER = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
const FOOD_MEAL_ORDER = ['breakfast', 'lunch', 'dinner', 'four_meals'];

/**
 * Whether a category slug is the food category.
 */
function foodIsFoodSlug(?string $slug): bool
{
    return $slug !== null && in_array($slug, FOOD_CATEGORY_SLUGS, true);
}

/**
 * provider_food_settings row for a provider (or null).
 */
function foodSettingsRow(PDO $db, int $providerId): ?array
{
    $stmt = $db->prepare("SELECT provider_id, food_type, meal_preference,
        array_to_string(package_types, ',') AS package_types,
        delivery_radius_km, cover_photo
        FROM provider_food_settings WHERE provider_id = :pid LIMIT 1");
    $stmt->execute([':pid' => $providerId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Default food_type for a provider based on their category slug.
 */
function foodDefaultType(?string $categorySlug): string
{
    return $categorySlug === 'home-kitchen' ? 'home_kitchen' : 'home_cook';
}

/**
 * Default settings for a food provider who hasn't saved their own.
 */
function foodDefaultSettings(?string $categorySlug = null): array
{
    return [
        'food_type'          => foodDefaultType($categorySlug),
        'meal_preference'    => 'both',
        'package_types'      => 'weekly,monthly',
        'delivery_radius_km' => 10.0,
        'cover_photo'        => null,
    ];
}

/**
 * Active meal plans for a provider, decoded into arrays.
 */
function foodPlans(PDO $db, int $providerId): array
{
    $stmt = $db->prepare("SELECT id, plan_name, description, price, duration,
        array_to_string(included_meals, ',') AS included_meals,
        delivery_time,
        array_to_string(available_days, ',') AS available_days
        FROM meal_plans WHERE provider_id = :pid AND is_active = TRUE ORDER BY duration, price");
    $stmt->execute([':pid' => $providerId]);
    $rows = $stmt->fetchAll();
    return array_map(function ($p) {
        return [
            'id'              => (int) $p['id'],
            'plan_name'       => $p['plan_name'],
            'description'     => $p['description'],
            'price'           => (float) $p['price'],
            'duration'        => $p['duration'],
            'included_meals'  => $p['included_meals'] ? array_values(array_filter(explode(',', $p['included_meals']))) : [],
            'delivery_time'   => $p['delivery_time'],
            'available_days'  => $p['available_days'] ? array_values(array_filter(explode(',', $p['available_days']))) : [],
        ];
    }, $rows);
}

/**
 * Weekly menu as day => meal => item map (ordered).
 */
function foodWeeklyMenu(PDO $db, int $providerId): array
{
    $stmt = $db->prepare("SELECT * FROM weekly_menu WHERE provider_id = :pid");
    $stmt->execute([':pid' => $providerId]);
    $rows = $stmt->fetchAll();
    $grid = [];
    foreach (FOOD_DAY_ORDER as $d) {
        $grid[$d] = [];
    }
    foreach ($rows as $r) {
        $grid[$r['day']][$r['meal']] = [
            'id'          => (int) $r['id'],
            'item_name'   => $r['item_name'],
            'description' => $r['description'],
        ];
    }
    return $grid;
}

/**
 * Food media grouped by type.
 */
function foodMedia(PDO $db, int $providerId): array
{
    $stmt = $db->prepare("SELECT * FROM food_media WHERE provider_id = :pid ORDER BY media_type, id DESC");
    $stmt->execute([':pid' => $providerId]);
    $rows = $stmt->fetchAll();
    $grouped = ['menu_pdf' => [], 'menu_image' => [], 'food_photo' => []];
    foreach ($rows as $r) {
        $grouped[$r['media_type']][] = [
            'id'         => (int) $r['id'],
            'media_type' => $r['media_type'],
            'file_path'  => $r['file_path'],
            'caption'    => $r['caption'],
        ];
    }
    return $grouped;
}

/**
 * Complete customer-facing food bundle for a provider.
 * Returns null when the provider is not a food provider.
 */
function foodProviderBundle(PDO $db, int $providerId, ?string $categorySlug): ?array
{
    $isFood = $categorySlug !== null && foodIsFoodSlug($categorySlug);
    if (!$isFood) {
        $settings = foodSettingsRow($db, $providerId);
        if (!$settings) {
            return null;
        }
    }

    $settings = foodSettingsRow($db, $providerId) ?: foodDefaultSettings($categorySlug);

    return [
        'is_food'        => true,
        'food_type'      => $settings['food_type'],
        'food_type_name' => FOOD_TYPES[$settings['food_type']] ?? $settings['food_type'],
        'meal_preference'=> $settings['meal_preference'],
        'meal_pref_name' => FOOD_PREFS[$settings['meal_preference']] ?? $settings['meal_preference'],
        'package_types'  => $settings['package_types'] ? array_values(array_filter(explode(',', $settings['package_types']))) : [],
        'delivery_radius_km' => (float) $settings['delivery_radius_km'],
        'cover_photo'    => $settings['cover_photo'],
        'plans'          => foodPlans($db, $providerId),
        'menu'           => foodWeeklyMenu($db, $providerId),
        'media'          => foodMedia($db, $providerId),
    ];
}

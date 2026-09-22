<?php
/**
 * StayRent Service Provider Portal - Food Module Helpers
 *
 * Shared constants + helpers for the Food Service upgrade
 * (Home Cook / Home Kitchen / Restaurant / Hotel / Mess providers).
 */

/**
 * Slug of the customer-facing category that food providers register under.
 */
const FOOD_CATEGORY_SLUG = 'home-cook';

/**
 * Category slugs that surface food providers (Home Cook and Home Kitchen).
 */
const FOOD_CATEGORY_SLUGS = ['home-cook', 'home-kitchen'];

/**
 * Provider food types (stored in provider_food_settings.food_type).
 */
const FOOD_TYPES = [
    'home_cook'    => 'Home Cook',
    'home_kitchen' => 'Home Kitchen',
    'restaurant'   => 'Restaurant',
    'hotel'        => 'Hotel',
    'mess'         => 'Mess / Tiffin Service',
];

/**
 * Veg / Non-Veg / Both preference labels.
 */
const FOOD_PREFS = [
    'veg'     => 'Veg',
    'non_veg' => 'Non-Veg',
    'both'    => 'Veg & Non-Veg',
];

/**
 * Meals offered in plans and the weekly menu.
 */
const FOOD_MEALS = [
    'breakfast'  => 'Breakfast',
    'lunch'      => 'Lunch',
    'dinner'     => 'Dinner',
    'four_meals' => 'Four Meals',
];

/**
 * Seven-day week keys for the weekly menu (matches DB enum).
 */
const FOOD_DAYS = [
    'mon' => 'Monday',
    'tue' => 'Tuesday',
    'wed' => 'Wednesday',
    'thu' => 'Thursday',
    'fri' => 'Friday',
    'sat' => 'Saturday',
    'sun' => 'Sunday',
];

/**
 * Upload folder (under api/uploads) for food media.
 */
const FOOD_UPLOAD_DIR = 'food';

/**
 * Publishing requires the full media set: exactly 1 menu card image
 * (menu_image) plus exactly 3 food photos (food_photo). Draft plans may
 * be saved incomplete; they only go live once all four uploads exist.
 */
const FOOD_REQUIRE_MENU_IMAGES = 1;
const FOOD_REQUIRE_FOOD_PHOTOS = 3;

/**
 * Upload-time caps: at most 1 menu card image and 3 food photos.
 */
const FOOD_MAX_MENU_IMAGES = 1;
const FOOD_MAX_FOOD_PHOTOS = 3;

/**
 * Existing food media counts for a provider, grouped by media type.
 *
 * @param PDO  $db
 * @param int  $providerId
 * @return array['menu_image' => int, 'food_photo' => int]
 */
function food_media_counts(PDO $db, int $providerId): array
{
    $counts = ['menu_image' => 0, 'food_photo' => 0];
    $stmt = $db->prepare("SELECT media_type, COUNT(*) AS c FROM food_media WHERE provider_id = :pid GROUP BY media_type");
    $stmt->execute([':pid' => $providerId]);
    while ($row = $stmt->fetch()) {
        $type = $row['media_type'] ?? '';
        if (isset($counts[$type])) {
            $counts[$type] = (int) $row['c'];
        }
    }
    return $counts;
}

/**
 * Whether a provider's media set meets the publish requirement
 * (exactly 1 menu card image + exactly 3 food photos).
 *
 * @param array $counts output of food_media_counts()
 */
function food_media_complete(array $counts): bool
{
    return (int) ($counts['menu_image'] ?? 0) === FOOD_REQUIRE_MENU_IMAGES
        && (int) ($counts['food_photo'] ?? 0) === FOOD_REQUIRE_FOOD_PHOTOS;
}

/**
 * Human-readable description of what is missing to publish a plan.
 *
 * @param array $counts output of food_media_counts()
 */
function food_publish_media_missing(array $counts): array
{
    $missing = [];
    $menu = (int) ($counts['menu_image'] ?? 0);
    $food = (int) ($counts['food_photo'] ?? 0);
    if ($menu < FOOD_REQUIRE_MENU_IMAGES) {
        $missing[] = FOOD_REQUIRE_MENU_IMAGES . ' menu card image'; 
    } elseif ($menu > FOOD_REQUIRE_MENU_IMAGES) {
        $missing[] = 'at most ' . FOOD_REQUIRE_MENU_IMAGES . ' menu card image';
    }
    if ($food < FOOD_REQUIRE_FOOD_PHOTOS) {
        $missing[] = FOOD_REQUIRE_FOOD_PHOTOS . ' food photos';
    } elseif ($food > FOOD_REQUIRE_FOOD_PHOTOS) {
        $missing[] = 'exactly ' . FOOD_REQUIRE_FOOD_PHOTOS . ' food photos';
    }
    return $missing;
}

/**
 * Save a validated menu PDF into the food upload folder.
 * Mirrors the shared handleFileUpload() result shape.
 *
 * @param array $file Single file from $_FILES (already validated as PDF)
 */
function uploadFoodPdf(array $file): array
{
    $filename = time() . '_' . bin2hex(random_bytes(8)) . '.pdf';
    $uploadDir = UPLOAD_PATH . '/' . FOOD_UPLOAD_DIR;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    $filepath = $uploadDir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        return ['success' => false, 'filename' => '', 'path' => '', 'error' => 'Failed to save file'];
    }
    chmod($filepath, 0644);
    return [
        'success'  => true,
        'filename' => $filename,
        'path'     => '/api/uploads/' . FOOD_UPLOAD_DIR . '/' . $filename,
        'url'      => APP_URL . '/api/uploads/' . FOOD_UPLOAD_DIR . '/' . $filename,
        'error'    => '',
    ];
}


/**
 * Whether the logged-in provider belongs to the food category.
 */
function svc_is_food_provider(): bool
{
    $prov = svc_provider();
    if (!$prov) {
        return false;
    }
    foreach (svc_categories() as $c) {
        if ((int) $c['id'] === (int) $prov['category_id']) {
            return in_array($c['slug'], FOOD_CATEGORY_SLUGS, true);
        }
    }
    return false;
}

/**
 * The provider_food_settings row for the current provider (or null).
 */
function svc_food_settings(): ?array
{
    $pid = svc_provider_id();
    if (!$pid) {
        return null;
    }
    try {
        $stmt = db()->prepare("SELECT provider_id, food_type, meal_preference,
            array_to_string(package_types, ',') AS package_types,
            delivery_radius_km, cover_photo
            FROM provider_food_settings WHERE provider_id = :pid LIMIT 1");
        $stmt->execute([':pid' => $pid]);
        $row = $stmt->fetch();
        return $row ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Default food_type for a provider based on their category slug.
 */
function svc_food_default_type(?string $categorySlug): string
{
    return $categorySlug === 'home-kitchen' ? 'home_kitchen' : 'home_cook';
}

/**
 * Default food settings (used before the provider saves their own).
 * Food type defaults from the provider's category when known.
 */
function svc_food_default_settings(): array
{
    $slug = null;
    $prov = svc_provider();
    if ($prov) {
        foreach (svc_categories() as $c) {
            if ((int) $c['id'] === (int) $prov['category_id']) {
                $slug = $c['slug'];
                break;
            }
        }
    }
    return [
        'food_type'           => svc_food_default_type($slug),
        'meal_preference'     => 'both',
        'package_types'       => ['weekly', 'monthly'],
        'delivery_radius_km'  => 10.0,
        'cover_photo'         => null,
    ];
}

/**
 * Upsert provider_food_settings for the current provider.
 *
 * @return array the saved row (may carry a 'previous_cover_photo' key when
 *               the caller replaced an existing cover so it can be deleted)
 */
function svc_food_save_settings(array $fields): array
{
    $pid = svc_provider_id();
    $existing = svc_food_settings();

    $foodType = in_array($fields['food_type'] ?? '', ['home_cook', 'home_kitchen', 'restaurant', 'hotel', 'mess'], true)
        ? $fields['food_type'] : 'home_cook';
    $pref = in_array($fields['meal_preference'] ?? '', ['veg', 'non_veg', 'both'], true)
        ? $fields['meal_preference'] : 'both';
    $pkgs = $fields['package_types'] ?? ['weekly', 'monthly'];
    $pkgs = array_values(array_intersect(['weekly', 'monthly'], array_map('strval', $pkgs)));
    if (!$pkgs) {
        $pkgs = ['weekly', 'monthly'];
    }
    $radius = max(1, min(100, (float) ($fields['delivery_radius_km'] ?? 10)));
    $cover = $fields['cover_photo'] ?? ($existing['cover_photo'] ?? null);

    if ($existing) {
        db()->prepare("UPDATE provider_food_settings SET food_type = :ft, meal_preference = :pref,
            package_types = :pkgs, delivery_radius_km = :rad, cover_photo = :cover, updated_at = NOW()
            WHERE provider_id = :pid")
            ->execute([
                ':ft'    => $foodType,
                ':pref'  => $pref,
                ':pkgs'  => '{' . implode(',', $pkgs) . '}',
                ':rad'   => $radius,
                ':cover' => $cover,
                ':pid'   => $pid,
            ]);
    } else {
        db()->prepare("INSERT INTO provider_food_settings
            (provider_id, food_type, meal_preference, package_types, delivery_radius_km, cover_photo)
            VALUES (:pid, :ft, :pref, :pkgs, :rad, :cover)")
            ->execute([
                ':pid'   => $pid,
                ':ft'    => $foodType,
                ':pref'  => $pref,
                ':pkgs'  => '{' . implode(',', $pkgs) . '}',
                ':rad'   => $radius,
                ':cover' => $cover,
            ]);
    }

    return svc_food_settings();
}


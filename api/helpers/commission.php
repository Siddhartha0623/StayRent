<?php
/**
 * StayRent - Commission rate helpers
 *
 * Commission rates are explicit per provider type (see api/config/app.php):
 *   * General service providers  -> SERVICE_COMMISSION_RATE (5%)
 *   * Food providers             -> FOOD_COMMISSION_RATE   (10%)
 *
 * Included by the API bootstrap and by the Service Provider Portal init so
 * every payout path resolves a single source of truth instead of hardcoded
 * fallbacks.
 */

if (function_exists('commission_rate_for_category')) {
    return;
}

/**
 * Resolve the commission rate (%) for a service category id.
 * Food categories (Home Cook / Home Kitchen) resolve to FOOD_COMMISSION_RATE;
 * every other category uses the explicit per-category rate stored on the
 * category, defaulting to SERVICE_COMMISSION_RATE when it is missing.
 */
function commission_rate_for_category(PDO $db, ?int $categoryId): float
{
    $categoryId = (int) $categoryId;
    if ($categoryId > 0) {
        $stmt = $db->prepare("SELECT slug, commission_rate FROM service_categories WHERE id = :cid LIMIT 1");
        $stmt->execute([':cid' => $categoryId]);
        $cat = $stmt->fetch();
        if ($cat) {
            $slug = (string) ($cat['slug'] ?? '');
            if ($slug === 'home-cook' || $slug === 'home-kitchen') {
                return (float) FOOD_COMMISSION_RATE;
            }
            $rate = (float) ($cat['commission_rate'] ?? 0);
            return $rate > 0 ? $rate : (float) SERVICE_COMMISSION_RATE;
        }
    }
    return (float) SERVICE_COMMISSION_RATE;
}

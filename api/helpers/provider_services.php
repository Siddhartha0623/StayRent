<?php
/**
 * StayRent API - Service Provider "More Services" helpers
 *
 * Shared helpers around the service_provider_services junction table that lets
 * a provider offer more than one service category.
 *
 * Design invariant: service_providers.category_id stays the single
 * authoritative PRIMARY category (Food discovery, category chip, commission
 * display all key off it). Every provider has exactly one junction row with
 * is_primary = TRUE mirroring that column; any extra categories are junction
 * rows with is_primary = FALSE. The junction is what customer search + booking
 * guards use, so a provider is discoverable and bookable under every service
 * they offer.
 */

/**
 * Normalize a raw `additional_service_ids` input (JSON int array, PHP array,
 * or comma-separated numeric string) into a deduped list of positive ints.
 */
function provider_services_normalize($raw): array
{
    if (is_string($raw)) {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        if ($raw[0] === '[') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        } else {
            $raw = explode(',', $raw);
        }
    }
    if (!is_array($raw)) {
        return [];
    }
    $ids = [];
    foreach ($raw as $id) {
        if (is_numeric($id) && (int) $id > 0) {
            $ids[] = (int) $id;
        }
    }
    return array_values(array_unique($ids));
}

/**
 * Keep only the ids that reference existing, ACTIVE categories (deduped).
 * Categories that were deleted or deactivated are dropped from the set.
 */
function provider_services_existing_active(PDO $db, array $ids): array
{
    if (!$ids) {
        return [];
    }
    $in = implode(',', array_map('intval', $ids));
    $valid = [];
    foreach ($db->query("SELECT id FROM service_categories WHERE is_active = TRUE AND id IN ($in)")->fetchAll() as $r) {
        $valid[] = (int) $r['id'];
    }
    return array_values(array_intersect($ids, $valid));
}

/**
 * Supported Government ID types (slug => label).
 * Providers MUST supply one of these + the matching number at registration,
 * and the portal keeps them editable but non-clearable.
 * NOTE: police-verification is intentionally NOT part of the provider flow.
 */
function provider_services_gov_id_types(): array
{
    return [
        'aadhaar'         => 'Aadhaar',
        'pan'             => 'PAN Card',
        'passport'        => 'Passport',
        'voter_id'        => 'Voter ID',
        'driving_license' => 'Driving Licence',
        'other'           => 'Other Government ID',
    ];
}

/**
 * Validate a Government ID type+number for a service provider. Returns
 * null when valid, or an error string keyed to the offending field.
 */
function provider_services_gov_id_error(?string $type, ?string $number): ?string
{
    $type = trim((string) $type);
    $number = trim((string) $number);
    if ($type === '' || $number === '') {
        return 'Government ID type and number are required';
    }
    $types = provider_services_gov_id_types();
    if (!isset($types[$type])) {
        return 'Invalid government ID type';
    }
    if ($type === 'aadhaar') {
        $digits = preg_replace('/[\s\-]/', '', $number);
        if (!preg_match('/^\d{12}$/', $digits)) {
            return 'Aadhaar must be 12 digits (e.g. 1234-5678-9012)';
        }
    }
    return null;
}

/**
 * Does this provider cover the given category (primary OR additional)?
 * The authoritative service_providers.category_id always counts, and the
 * junction rows add the extra categories — so a legacy/directly-seeded
 * provider without junction rows still matches its own primary category.
 */
function provider_services_matches(PDO $db, int $providerId, int $categoryId): bool
{
    $stmt = $db->prepare("
        SELECT 1 FROM service_providers sp
        WHERE sp.id = :pid
          AND (sp.category_id = :cid OR EXISTS (
              SELECT 1 FROM service_provider_services sps
              WHERE sps.provider_id = sp.id AND sps.service_category_id = :cid
          ))
    ");
    $stmt->execute([':pid' => $providerId, ':cid' => $categoryId]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Full category list (with is_primary) for a provider — for API responses.
 */
function provider_services_categories(PDO $db, int $providerId): array
{
    $stmt = $db->prepare("
        SELECT sc.id, sc.name, sc.slug, sc.icon, sps.is_primary
        FROM service_provider_services sps
        JOIN service_categories sc ON sc.id = sps.service_category_id
        WHERE sps.provider_id = :pid
        ORDER BY sps.is_primary DESC, sc.name ASC
    ");
    $stmt->execute([':pid' => $providerId]);
    return array_map(function ($r) {
        return [
            'id'         => (int) $r['id'],
            'name'       => $r['name'],
            'slug'       => $r['slug'],
            'icon'       => $r['icon'],
            'is_primary' => (bool) $r['is_primary'],
        ];
    }, $stmt->fetchAll());
}

/**
 * Replace a provider's service links. Guarantees the single is_primary row
 * (mirroring service_providers.category_id) and swaps the non-primary rows for
 * $additionalIds (deduped; tries to link an invalid id are ignored — validate
 * BEFORE calling with provider_services_existing_active if you need errors).
 * Intended to run inside the caller's transaction. Returns the final list.
 */
function provider_services_sync(PDO $db, int $providerId, int $primaryCategoryId, array $additionalIds): array
{
    $upsertPrimary = $db->prepare("
        INSERT INTO service_provider_services (provider_id, service_category_id, is_primary)
        VALUES (:pid, :cid, TRUE)
        ON CONFLICT (provider_id, service_category_id) DO UPDATE SET is_primary = TRUE
    ");
    $upsertPrimary->execute([':pid' => $providerId, ':cid' => $primaryCategoryId]);

    $deleteAdditional = $db->prepare(
        "DELETE FROM service_provider_services WHERE provider_id = :pid AND is_primary = FALSE"
    );
    $deleteAdditional->execute([':pid' => $providerId]);

    $upsertAdditional = $db->prepare("
        INSERT INTO service_provider_services (provider_id, service_category_id, is_primary)
        VALUES (:pid, :cid, FALSE)
        ON CONFLICT (provider_id, service_category_id) DO UPDATE SET is_primary = FALSE
    ");
    foreach ($additionalIds as $cid) {
        $upsertAdditional->execute([':pid' => $providerId, ':cid' => (int) $cid]);
    }

    return provider_services_categories($db, $providerId);
}
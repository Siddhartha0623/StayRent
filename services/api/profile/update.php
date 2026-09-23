<?php
/**
 * StayRent Service Provider Portal - Profile Update API
 *
 * POST /services/api/profile/update.php
 * Accepts any of: business_name, description, experience_years, base_price,
 * price_unit, service_area, service_radius_km, working_hours (JSON string),
 * government_id_type + government_id_number (required pair; cannot be cleared),
 * additional_service_ids (JSON array or comma-separated ids — replaces the
 * provider's non-primary service links), city, location
 *
 * Note: police-verification fields are NOT accepted here; provider
 * verification is admin-driven via is_verified.
 */

require_once __DIR__ . '/../../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$user = svc_user();
$pid  = svc_provider_id();

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    $raw = $_POST;
}

$allowed = [
    'business_name', 'description', 'experience_years', 'base_price',
    'price_unit', 'service_area', 'service_radius_km', 'latitude', 'longitude',
    'working_hours',
];

// Government ID is a required pair that can be updated but never cleared.
$hasGov = array_key_exists('government_id_type', $raw) || array_key_exists('government_id_number', $raw);
if ($hasGov) {
    $govErr = provider_services_gov_id_error(
        $raw['government_id_type'] ?? '',
        $raw['government_id_number'] ?? ''
    );
    if ($govErr !== null) {
        sendValidationErrors(['government_id_type' => $govErr]);
    }
}

$sets = [];
$params = [':pid' => $pid];
foreach ($allowed as $field) {
    if (array_key_exists($field, $raw)) {
        $val = trim((string) $raw[$field]);
        if ($field === 'experience_years' || $field === 'service_radius_km') {
            $val = (string) max(0, (float) $val);
        }
        if ($field === 'base_price') {
            $val = (string) max(0, (float) $val);
        }
        if ($field === 'working_hours') {
            $decoded = json_decode($val, true);
            if (is_null($decoded) && $val !== '' && $val !== 'null') {
                sendError('Working hours must be valid JSON.', 422, ['working_hours' => 'Invalid JSON format.']);
            }
            $val = json_encode($decoded ?: [], JSON_UNESCAPED_UNICODE);
        }
        $sets[] = "{$field} = :{$field}";
        $params[":{$field}"] = $val;
    }
}
if ($hasGov) {
    $sets[] = 'government_id_type = :government_id_type';
    $params[':government_id_type'] = trim((string) $raw['government_id_type']);
    $sets[] = 'government_id_number = :government_id_number';
    $params[':government_id_number'] = trim((string) $raw['government_id_number']);
}

// "More Services": replace the provider's non-primary service links in full.
// The primary category is always re-asserted as the is_primary row.
$hasAdditionalServices = array_key_exists('additional_service_ids', $raw);
if ($hasAdditionalServices) {
    $additionalIds = provider_services_existing_active(
        db(),
        provider_services_normalize($raw['additional_service_ids'])
    );
    $primaryCategoryId = (int) db()->query("SELECT category_id FROM service_providers WHERE id = $pid")->fetchColumn();
    $additionalIds = array_values(array_diff($additionalIds, [$primaryCategoryId]));
}

if (!$sets && !$hasAdditionalServices) {
    sendError('Nothing to update.', 422);
}

try {
    $db = db();
    $db->beginTransaction();

    if ($sets) {
        $sql = "UPDATE service_providers SET " . implode(', ', $sets) . " WHERE id = :pid";
        db()->prepare($sql)->execute($params);
    }

    if ($hasAdditionalServices) {
        provider_services_sync($db, $pid, $primaryCategoryId, $additionalIds);
    }

    // Optional linked user fields
    if (array_key_exists('city', $raw)) {
        db()->prepare("UPDATE users SET city = :city WHERE id = :uid")
            ->execute([':city' => trim((string) $raw['city']), ':uid' => $user['id']]);
    }
    if (array_key_exists('location', $raw)) {
        db()->prepare("UPDATE users SET location = :loc WHERE id = :uid")
            ->execute([':loc' => trim((string) $raw['location']), ':uid' => $user['id']]);
    }

    $db->commit();

    sendSuccess(['profile' => svc_provider_summary()], 'Profile updated.');

} catch (PDOException $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    sendError('Failed to update profile.', 500);
}

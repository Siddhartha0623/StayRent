<?php
/**
 * StayRent Service Provider Portal - Profile Update API
 *
 * POST /services/api/profile/update.php
 * Accepts any of: business_name, description, experience_years, base_price,
 * price_unit, service_area, service_radius_km, government_id_type,
 * government_id_number, working_hours (JSON string), city, location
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
    'government_id_type', 'government_id_number', 'working_hours',
];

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

if (!$sets) {
    sendError('Nothing to update.', 422);
}

try {
    $sql = "UPDATE service_providers SET " . implode(', ', $sets) . " WHERE id = :pid";
    db()->prepare($sql)->execute($params);

    // Optional linked user fields
    if (array_key_exists('city', $raw)) {
        db()->prepare("UPDATE users SET city = :city WHERE id = :uid")
            ->execute([':city' => trim((string) $raw['city']), ':uid' => $user['id']]);
    }
    if (array_key_exists('location', $raw)) {
        db()->prepare("UPDATE users SET location = :loc WHERE id = :uid")
            ->execute([':loc' => trim((string) $raw['location']), ':uid' => $user['id']]);
    }

    sendSuccess(['profile' => svc_provider_summary()], 'Profile updated.');

} catch (PDOException $e) {
    sendError('Failed to update profile.', 500);
}

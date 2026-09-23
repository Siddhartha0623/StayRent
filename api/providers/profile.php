<?php
/**
 * StayRent API - Provider Update Profile
 *
 * PUT /api/providers/profile.php
 *
 * Body: { "business_name": "...", "description": "...", "experience_years": 5, "base_price": 500,
 *        "additional_service_ids": [2,5] }  // optional — replaces non-primary services
 *
 * Auth: service_provider only
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('service_provider');

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // Get provider profile
    $stmt = $db->prepare("SELECT id FROM service_providers WHERE user_id = :uid");
    $stmt->execute([':uid' => $user['id']]);
    $prov = $stmt->fetch();

    if (!$prov) {
        sendError('Provider profile not found');
    }

    // Allowed fields
    $allowed = ['business_name', 'description', 'experience_years', 'service_area',
                'base_price', 'price_unit', 'latitude', 'longitude', 'service_radius_km'];

    $updates = [];
    $params = [':pid' => $prov['id'], ':now' => $now];

    foreach ($allowed as $f) {
        if (array_key_exists($f, $input)) {
            $updates[] = "$f = :$f";
            $params[":$f"] = $input[$f];
        }
    }

    // Handle skills as JSON
    if (array_key_exists('skills', $input)) {
        $updates[] = 'skills = :skills';
        $params[':skills'] = is_array($input['skills']) ? json_encode($input['skills']) : $input['skills'];
    }

    // Handle certificates as JSON
    if (array_key_exists('certificates', $input)) {
        $updates[] = 'certificates = :certs';
        $params[':certs'] = is_array($input['certificates']) ? json_encode($input['certificates']) : $input['certificates'];
    }

    if (empty($updates) && !array_key_exists('additional_service_ids', $input)) {
        sendValidationErrors(['body' => 'No fields to update']);
    }

    $db->beginTransaction();

    if (!empty($updates)) {
        $updates[] = 'updated_at = :now';
        $sql = "UPDATE service_providers SET " . implode(', ', $updates) . " WHERE id = :pid";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
    }

    // "More Services": replace the provider's non-primary service links.
    if (array_key_exists('additional_service_ids', $input)) {
        $additionalIds = provider_services_existing_active(
            $db,
            provider_services_normalize($input['additional_service_ids'])
        );
        $primaryCategoryId = (int) $db->query("SELECT category_id FROM service_providers WHERE id = {$prov['id']}")->fetchColumn();
        $additionalIds = array_values(array_diff($additionalIds, [$primaryCategoryId]));
        provider_services_sync($db, (int) $prov['id'], $primaryCategoryId, $additionalIds);
    }

    $db->commit();

    sendSuccess([], 'Provider profile updated successfully.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to update profile.');
    }
}

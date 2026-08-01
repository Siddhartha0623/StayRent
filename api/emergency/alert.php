<?php
/**
 * StayRent API - Create Emergency Alert
 *
 * POST /api/emergency/alert.php
 *
 * Body: { "latitude": 12.97, "longitude": 77.59, "alert_type": "sos", "message": "Need help!" }
 *
 * Auth: Any authenticated user
 * Alert types: sos, fire, medical, theft, other
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$errors = [];
if (empty($input['latitude']) || empty($input['longitude'])) {
    $errors['location'] = 'Latitude and longitude are required';
}
if (!empty($input['alert_type']) && !in_array($input['alert_type'], ['sos', 'fire', 'medical', 'theft', 'other'])) {
    $errors['alert_type'] = 'Invalid alert type';
}

if (!empty($errors)) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');
    $alertType = $input['alert_type'] ?? 'sos';

    // Get nearby emergency contacts (police, hospitals) - simulated
    $sentTo = json_encode([
        'police'   => ['name' => 'Local Police Station', 'phone' => '100'],
        'hospital' => ['name' => 'Nearest Hospital', 'phone' => '108'],
        'contacts' => [],
    ]);

    $stmt = $db->prepare("
        INSERT INTO emergency_alerts (user_id, latitude, longitude, message, alert_type, status, sent_to, created_at)
        VALUES (:uid, :lat, :lng, :message, :type, 'sent', :sent_to, :created_at)
    ");
    $stmt->execute([
        ':uid'        => $user['id'],
        ':lat'        => $input['latitude'],
        ':lng'        => $input['longitude'],
        ':message'    => $input['message'] ?? null,
        ':type'       => $alertType,
        ':sent_to'    => $sentTo,
        ':created_at' => $now,
    ]);

    $alertId = (int) $db->lastInsertId();

    // Emergency nearby services lookup
    $nearbyServices = findNearbyEmergencyServices($db, (float) $input['latitude'], (float) $input['longitude']);

    sendCreated([
        'id'               => $alertId,
        'alert_type'       => $alertType,
        'status'           => 'sent',
        'nearby_services'  => $nearbyServices,
    ], 'Emergency alert sent. Stay safe.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to send emergency alert.');
    }
}

function findNearbyEmergencyServices($db, float $lat, float $lng): array
{
    // Returns service providers (electrician, plumber etc) within 10km who could help
    $stmt = $db->prepare("
        SELECT sp.id, sp.business_name, sp.base_price, sp.latitude, sp.longitude,
               sc.name AS category_name,
               u.full_name, u.phone
        FROM service_providers sp
        JOIN users u ON u.id = sp.user_id
        JOIN service_categories sc ON sc.id = sp.category_id
        WHERE sp.is_available = 1
          AND sp.latitude IS NOT NULL AND sp.longitude IS NOT NULL
    ");
    $stmt->execute();
    $all = $stmt->fetchAll();

    $results = [];
    foreach ($all as $p) {
        $dist = haversineDistance($lat, $lng, (float) $p['latitude'], (float) $p['longitude']);
        if ($dist <= 10) {
            $results[] = [
                'name'       => $p['full_name'],
                'business'   => $p['business_name'],
                'category'   => $p['category_name'],
                'phone'      => $p['phone'],
                'distance_km' => round($dist, 2),
            ];
        }
    }

    return $results;
}

function haversineDistance(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earthRadius = 6371;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) * sin($dLat / 2)
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
       * sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earthRadius * $c;
}

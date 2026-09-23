<?php
/**
 * StayRent API - Create Service Request
 *
 * POST /api/service-requests/create.php
 *
 * Body: {
 *   "category_id": 1,
 *   "title": "Fan not working",
 *   "description": "Ceiling fan stopped spinning",
 *   "property_id": 1,
 *   "address": "123 Koramangala, Bangalore",
 *   "latitude": 12.9352,
 *   "longitude": 77.6245,
 *   "scheduled_date": "2026-07-25",
 *   "scheduled_time": "10:00:00"
 * }
 *
 * Auth: Student, Citizen or Owner
 * Optionally assigns a specific provider via "provider_id" field
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole(['student', 'citizen', 'owner']);

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$errors = [];
if (empty($input['category_id'])) $errors['category_id'] = 'Service category is required';
if (empty($input['title'])) $errors['title'] = 'Title is required';
if (empty($input['address'])) $errors['address'] = 'Address is required';

if (!empty($errors)) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // Validate category
    $catStmt = $db->prepare("SELECT id, name FROM service_categories WHERE id = :cid AND is_active = TRUE");
    $catStmt->execute([':cid' => $input['category_id']]);
    $category = $catStmt->fetch();
    if (!$category) {
        sendNotFound('Service category not found');
    }

    // If provider specified, validate (verified, active, not suspended, matching category)
    $providerId = null;
    if (!empty($input['provider_id'])) {
        $provStmt = $db->prepare("
            SELECT sp.id, sp.category_id AS provider_category FROM service_providers sp
            JOIN users u ON u.id = sp.user_id
            WHERE sp.id = :pid AND sp.is_available = TRUE AND sp.is_suspended = FALSE AND u.is_active = TRUE
        ");
        $provStmt->execute([':pid' => $input['provider_id']]);
        $provider = $provStmt->fetch();
        if (!$provider) {
            sendNotFound('Provider not found or not available');
        }
        if (!provider_services_matches($db, (int) $provider['id'], (int) $input['category_id'])) {
            sendValidationErrors(['provider_id' => 'Provider does not offer this service category']);
        }
        $providerId = $provider['id'];
    }

    // Insert
    $stmt = $db->prepare("
        INSERT INTO service_requests (student_id, provider_id, category_id, property_id,
            title, description, address, latitude, longitude,
            scheduled_date, scheduled_time, status, created_at, updated_at)
        VALUES (:student_id, :provider_id, :category_id, :property_id,
            :title, :description, :address, :lat, :lng,
            :sched_date, :sched_time, 'pending', :created_at, :updated_at)
    ");
    $stmt->execute([
        ':student_id'  => $user['id'],
        ':provider_id' => $providerId,
        ':category_id' => $input['category_id'],
        ':property_id' => $input['property_id'] ?? null,
        ':title'       => $input['title'],
        ':description' => $input['description'] ?? null,
        ':address'     => $input['address'],
        ':lat'         => $input['latitude'] ?? null,
        ':lng'         => $input['longitude'] ?? null,
        ':sched_date'  => $input['scheduled_date'] ?? null,
        ':sched_time'  => $input['scheduled_time'] ?? null,
        ':created_at'  => $now,
        ':updated_at'  => $now,
    ]);

    $requestId = (int) $db->lastInsertId();

    // If provider assigned, notify them
    if ($providerId) {
        $provUserStmt = $db->prepare("SELECT user_id FROM service_providers WHERE id = :pid");
        $provUserStmt->execute([':pid' => $providerId]);
        $provUserId = $provUserStmt->fetch()['user_id'];

        $notifStmt = $db->prepare("
            INSERT INTO notifications (user_id, title, message, type, data, created_at)
            VALUES (:uid, :title, :message, 'service_request', :data, :now)
        ");
        $notifStmt->execute([
            ':uid'     => $provUserId,
            ':title'   => 'New Service Request',
            ':message' => "You have a new {$category['name']} service request: {$input['title']}",
            ':data'    => json_encode(['service_request_id' => $requestId]),
            ':now'     => $now,
        ]);

        notification_push(
            $db,
            $provUserId,
            'New Service Request',
            "You have a new {$category['name']} service request: {$input['title']}",
            'service_request',
            ['service_request_id' => $requestId],
        );
    }

    sendCreated([
        'id'       => $requestId,
        'status'   => 'pending',
        'category' => $category['name'],
    ], 'Service request created successfully.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to create service request.');
    }
}

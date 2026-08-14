<?php
/**
 * StayRent API - Service Review
 *
 * POST /api/reviews/service.php
 *
 * Body: { "service_request_id": 1, "rating": 5, "comment": "Great service!" }
 *
 * Auth: Student, Citizen or Owner
 * Requirements: the user must have a completed service request with the provider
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
if (empty($input['service_request_id'])) {
    $errors['service_request_id'] = 'Service request ID is required';
}
if (empty($input['rating']) || $input['rating'] < 1 || $input['rating'] > 5) {
    $errors['rating'] = 'Rating must be between 1 and 5';
}
if (!empty($errors)) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // Verify service request exists and is completed by this student
    $srStmt = $db->prepare("
        SELECT id, provider_id, student_id
        FROM service_requests
        WHERE id = :srid AND student_id = :sid AND status = 'completed'
    ");
    $srStmt->execute([':srid' => $input['service_request_id'], ':sid' => $user['id']]);
    $serviceRequest = $srStmt->fetch();

    if (!$serviceRequest) {
        sendError('Completed service request not found.');
    }

    // Check for duplicate review
    $dupStmt = $db->prepare("
        SELECT id FROM service_reviews
        WHERE service_request_id = :srid AND student_id = :sid
    ");
    $dupStmt->execute([':srid' => $input['service_request_id'], ':sid' => $user['id']]);
    if ($dupStmt->fetch()) {
        sendError('You have already reviewed this service request.');
    }

    // Insert review
    $insStmt = $db->prepare("
        INSERT INTO service_reviews (service_request_id, student_id, provider_id, rating, comment, created_at)
        VALUES (:srid, :sid, :pid, :rating, :comment, :now)
    ");
    $insStmt->execute([
        ':srid'    => $input['service_request_id'],
        ':sid'     => $user['id'],
        ':pid'     => $serviceRequest['provider_id'],
        ':rating'  => $input['rating'],
        ':comment' => $input['comment'] ?? null,
        ':now'     => $now,
    ]);

    $reviewId = (int) $db->lastInsertId();

    // Update provider aggregate rating
    $avgStmt = $db->prepare("
        UPDATE service_providers
        SET rating = (SELECT COALESCE(AVG(rating), 0) FROM service_reviews WHERE provider_id = :pid1),
            total_reviews  = (SELECT COUNT(*) FROM service_reviews WHERE provider_id = :pid2),
            updated_at = :now
        WHERE user_id = :pid3
    ");
    $avgStmt->execute([
        ':pid1' => $serviceRequest['provider_id'],
        ':pid2' => $serviceRequest['provider_id'],
        ':pid3' => $serviceRequest['provider_id'],
        ':now'  => $now,
    ]);

    sendCreated([
        'id'      => $reviewId,
        'rating'  => (int) $input['rating'],
        'comment' => $input['comment'] ?? null,
    ], 'Review submitted successfully');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to submit review.');
    }
}

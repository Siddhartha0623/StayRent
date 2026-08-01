<?php
/**
 * StayRent API - Create Review
 *
 * POST /api/reviews/create.php
 *
 * Body: { "property_id": 1, "booking_id": 2, "rating": 5, "comment": "Great place!" }
 *
 * Auth: Student only
 * Requirements: student must have a completed/active booking for the property
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('student');

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$errors = [];
if (empty($input['property_id'])) $errors['property_id'] = 'Property ID is required';
if (empty($input['rating']) || $input['rating'] < 1 || $input['rating'] > 5) {
    $errors['rating'] = 'Rating must be between 1 and 5';
}

if (!empty($errors)) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    // Verify property exists
    $stmt = $db->prepare("SELECT id FROM properties WHERE id = :pid AND status = 'active'");
    $stmt->execute([':pid' => $input['property_id']]);
    if (!$stmt->fetch()) {
        sendNotFound('Property not found');
    }

    // Verify student has a completed/active booking for this property
    $bookStmt = $db->prepare("
        SELECT id FROM bookings
        WHERE student_id = :sid AND property_id = :pid AND status IN ('completed', 'active')
    ");
    $bookStmt->execute([':sid' => $user['id'], ':pid' => $input['property_id']]);
    $booking = $bookStmt->fetch();

    if (!$booking) {
        sendError('You can only review properties you have booked and stayed at.');
    }

    // Check if already reviewed this property
    $dupStmt = $db->prepare("
        SELECT id FROM reviews WHERE student_id = :sid AND property_id = :pid
    ");
    $dupStmt->execute([':sid' => $user['id'], ':pid' => $input['property_id']]);
    if ($dupStmt->fetch()) {
        sendError('You have already reviewed this property.');
    }

    // Insert review
    $stmt = $db->prepare("
        INSERT INTO reviews (property_id, booking_id, student_id, rating, comment, created_at, updated_at)
        VALUES (:property_id, :booking_id, :student_id, :rating, :comment, :created_at, :updated_at)
    ");
    $stmt->execute([
        ':property_id'  => $input['property_id'],
        ':booking_id'   => $booking['id'],
        ':student_id'   => $user['id'],
        ':rating'       => $input['rating'],
        ':comment'      => $input['comment'] ?? null,
        ':created_at'   => $now,
        ':updated_at'   => $now,
    ]);

    $reviewId = (int) $db->lastInsertId();

    // Update property aggregate rating
    $avgStmt = $db->prepare("
        UPDATE properties
        SET average_rating = (SELECT COALESCE(AVG(rating), 0) FROM reviews WHERE property_id = :pid1),
            total_reviews  = (SELECT COUNT(*) FROM reviews WHERE property_id = :pid2),
            updated_at = :now
        WHERE id = :pid3
    ");
    $avgStmt->execute([':pid1' => $input['property_id'], ':pid2' => $input['property_id'], ':pid3' => $input['property_id'], ':now' => $now]);

    sendCreated([
        'id'       => $reviewId,
        'rating'   => (int) $input['rating'],
        'comment'  => $input['comment'] ?? null,
    ], 'Review submitted successfully.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to create review.');
    }
}

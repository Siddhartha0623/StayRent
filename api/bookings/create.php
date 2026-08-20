<?php
/**
 * StayRent API - Create Booking
 *
 * POST /api/bookings/create.php
 *
 * Body: { "property_id": 1, "start_date": "2026-08-01", "end_date": "2026-12-31", "notes": "Optional" }
 *
 * Auth: Student only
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
if (empty($input['start_date'])) $errors['start_date'] = 'Start date is required';

if (!empty($errors)) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $db->beginTransaction();

    // 1. Validate property exists and is active — lock the row to serialize bookings.
    $stmt = $db->prepare("
        SELECT id, owner_id, rent_amount, status, is_available
        FROM properties WHERE id = :pid FOR UPDATE
    ");
    $stmt->execute([':pid' => $input['property_id']]);
    $property = $stmt->fetch();

    if (!$property) {
        $db->rollBack();
        sendNotFound('Property not found');
    }
    if ($property['status'] !== 'active') {
        $db->rollBack();
        sendError('Property is not available for booking');
    }
    if (!$property['is_available']) {
        $db->rollBack();
        sendError('Property is not currently available');
    }
    if ($property['owner_id'] == $user['id']) {
        $db->rollBack();
        sendError('You cannot book your own property');
    }

    // 2. Check no overlapping active/pending bookings for this property
    $startDate = $input['start_date'];
    $endDate = $input['end_date'] ?? null;

    $overlapSql = "
        SELECT COUNT(*) AS cnt FROM bookings
        WHERE property_id = :pid
          AND status IN ('pending', 'confirmed', 'active')
          AND start_date <= :end_check
          AND (end_date IS NULL OR end_date >= :start_check)
    ";
    $overlapStmt = $db->prepare($overlapSql);
    $overlapStmt->execute([
        ':pid'        => $input['property_id'],
        ':end_check'  => $endDate ?: '9999-12-31',
        ':start_check' => $startDate,
    ]);
    $overlaps = (int) $overlapStmt->fetch()['cnt'];

    if ($overlaps > 0) {
        $db->rollBack();
        sendError('Property is already booked for the selected dates');
    }

    // 3. Check student doesn't already have a pending/active booking for this property
    $dupStmt = $db->prepare("
        SELECT COUNT(*) AS cnt FROM bookings
        WHERE student_id = :sid AND property_id = :pid
          AND status IN ('pending', 'confirmed', 'active')
    ");
    $dupStmt->execute([':sid' => $user['id'], ':pid' => $input['property_id']]);
    if ((int) $dupStmt->fetch()['cnt'] > 0) {
        $db->rollBack();
        sendError('You already have an active booking for this property');
    }

    // 4. Calculate total amount (months * rent)
    $totalAmount = (float) $property['rent_amount'];
    if ($endDate && $startDate) {
        $start = new DateTime($startDate);
        $end   = new DateTime($endDate);
        $months = max(1, (int) $start->diff($end)->m + (int) $start->diff($end)->y * 12);
        $totalAmount = $property['rent_amount'] * $months;
    }

    // 5. Insert booking — atomic with the overlap check above
    $stmt = $db->prepare("
        INSERT INTO bookings (property_id, student_id, owner_id, start_date, end_date,
            total_amount, status, notes, created_at, updated_at)
        VALUES (:property_id, :student_id, :owner_id, :start_date, :end_date,
            :total_amount, 'pending', :notes, :created_at, :updated_at)
    ");
    $stmt->execute([
        ':property_id'  => $input['property_id'],
        ':student_id'   => $user['id'],
        ':owner_id'     => $property['owner_id'],
        ':start_date'   => $startDate,
        ':end_date'     => $endDate,
        ':total_amount' => $totalAmount,
        ':notes'        => $input['notes'] ?? null,
        ':created_at'   => $now,
        ':updated_at'   => $now,
    ]);

    $bookingId = (int) $db->lastInsertId();

    // 6. Create notification for owner
    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'booking', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $property['owner_id'],
        ':title'   => 'New Booking Request',
        ':message' => "Student {$user['full_name']} has requested to book your property.",
        ':data'    => json_encode(['booking_id' => $bookingId]),
        ':now'     => $now,
    ]);

    $db->commit();

    sendCreated([
        'id'             => $bookingId,
        'property_id'    => (int) $input['property_id'],
        'start_date'     => $startDate,
        'end_date'       => $endDate,
        'total_amount'   => $totalAmount,
        'status'         => 'pending',
    ], 'Booking created successfully. Waiting for owner approval.');

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to create booking.');
    }
}

<?php
/**
 * StayRent API - Booking Detail
 *
 * GET /api/bookings/detail.php?id=1
 *
 * Auth: student (own booking), owner (booking for their property)
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$bookingId = (int) ($_GET['id'] ?? 0);
if ($bookingId <= 0) {
    sendValidationErrors(['id' => 'Booking ID is required']);
}

try {
    $db = db();

    $stmt = $db->prepare("
        SELECT b.*,
               p.title AS property_title,
               p.city AS property_city,
               p.address AS property_address,
               p.rent_amount AS property_rent,
               p.total_rooms AS property_rooms,
               s.full_name AS student_name,
               s.phone AS student_phone,
               o.full_name AS owner_name,
               o.phone AS owner_phone
        FROM bookings b
        JOIN properties p ON p.id = b.property_id
        JOIN users s ON s.id = b.student_id
        JOIN users o ON o.id = b.owner_id
        WHERE b.id = :id
    ");
    $stmt->execute([':id' => $bookingId]);
    $b = $stmt->fetch();

    if (!$b) {
        sendNotFound('Booking not found');
    }

    // Authorization: only student who owns it or owner of the property
    if ($user['role'] === 'student' && $b['student_id'] != $user['id']) {
        sendForbidden('Access denied');
    }
    if ($user['role'] === 'owner' && $b['owner_id'] != $user['id']) {
        sendForbidden('Access denied');
    }

    sendSuccess([
        'id'                 => (int) $b['id'],
        'property'           => [
            'id'       => (int) $b['property_id'],
            'title'    => $b['property_title'],
            'city'     => $b['property_city'],
            'address'  => $b['property_address'],
            'rent'     => (float) $b['property_rent'],
            'rooms'    => (int) $b['property_rooms'],
        ],
        'student'            => [
            'id'    => (int) $b['student_id'],
            'name'  => $b['student_name'],
            'phone' => $b['student_phone'],
        ],
        'owner'              => [
            'id'    => (int) $b['owner_id'],
            'name'  => $b['owner_name'],
            'phone' => $b['owner_phone'],
        ],
        'start_date'         => $b['start_date'],
        'end_date'           => $b['end_date'],
        'total_amount'       => (float) $b['total_amount'],
        'rent_per_month'     => (float) $b['rent_per_month'],
        'deposit_amount'     => (float) $b['deposit_amount'],
        'num_months'         => (int) $b['num_months'],
        'payment_plan'       => $b['payment_plan'],
        'status'             => $b['status'],
        'notes'              => $b['notes'],
        'cancellation_reason' => $b['cancellation_reason'],
        'created_at'         => $b['created_at'],
        'updated_at'         => $b['updated_at'],
    ]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load booking.');
    }
}

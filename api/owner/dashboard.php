<?php
/**
 * StayRent API - Owner Dashboard Stats
 *
 * GET /api/owner/dashboard.php
 *
 * Auth: Owner only
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

try {
    $db = db();
    $uid = $user['id'];

    // Properties
    $propStmt = $db->prepare("
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active,
               SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
               SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) AS inactive
        FROM properties WHERE owner_id = :uid
    ");
    $propStmt->execute([':uid' => $uid]);
    $propStats = $propStmt->fetch();

    // Bookings
    $bookStmt = $db->prepare("
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
               SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active,
               SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed,
               SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled,
               COALESCE(SUM(total_amount), 0) AS total_revenue
        FROM bookings WHERE owner_id = :uid
    ");
    $bookStmt->execute([':uid' => $uid]);
    $bookStats = $bookStmt->fetch();

    // Average rating across properties
    $ratingStmt = $db->prepare("
        SELECT COALESCE(AVG(average_rating), 0) AS avg_rating, SUM(total_reviews) AS total_reviews
        FROM properties WHERE owner_id = :uid
    ");
    $ratingStmt->execute([':uid' => $uid]);
    $ratingStats = $ratingStmt->fetch();

    // Subscription (active preferred; pending = paid, awaiting gateway confirm)
    $subStmt = $db->prepare("
        SELECT sp.name AS plan_name, os.end_date, os.status
        FROM owner_subscriptions os
        JOIN subscription_plans sp ON sp.id = os.plan_id
        WHERE os.owner_id = :uid AND os.status IN ('active', 'pending')
        ORDER BY (os.status = 'active') DESC, os.end_date DESC LIMIT 1
    ");
    $subStmt->execute([':uid' => $uid]);
    $sub = $subStmt->fetch();

    // Recent bookings
    $recentStmt = $db->prepare("
        SELECT b.id, b.total_amount, b.status, b.start_date,
               p.title AS property_title, u.full_name AS student_name
        FROM bookings b
        JOIN properties p ON p.id = b.property_id
        JOIN users u ON u.id = b.student_id
        WHERE b.owner_id = :uid
        ORDER BY b.created_at DESC LIMIT 5
    ");
    $recentStmt->execute([':uid' => $uid]);
    $recentBookings = $recentStmt->fetchAll();

    // Unread notifications
    $notifStmt = $db->prepare("SELECT COUNT(*) AS unread FROM notifications WHERE user_id = :uid AND is_read = FALSE");
    $notifStmt->execute([':uid' => $uid]);
    $unread = (int) $notifStmt->fetch()['unread'];

    sendSuccess([
        'properties' => [
            'total'   => (int) $propStats['total'],
            'active'  => (int) $propStats['active'],
            'pending' => (int) $propStats['pending'],
            'inactive' => (int) $propStats['inactive'],
        ],
        'bookings' => [
            'total'        => (int) $bookStats['total'],
            'pending'      => (int) $bookStats['pending'],
            'active'       => (int) $bookStats['active'],
            'completed'    => (int) $bookStats['completed'],
            'cancelled'    => (int) $bookStats['cancelled'],
            'total_revenue' => (float) $bookStats['total_revenue'],
        ],
        'reviews' => [
            'average_rating' => round((float) $ratingStats['avg_rating'], 1),
            'total_reviews'  => (int) $ratingStats['total_reviews'],
        ],
        'subscription' => $sub ? [
            'plan'      => $sub['plan_name'],
            'end_date'  => $sub['end_date'],
            'status'    => $sub['status'],
        ] : null,
        'recent_bookings' => array_map(function ($b) {
            return [
                'id'              => (int) $b['id'],
                'property'        => $b['property_title'],
                'student'         => $b['student_name'],
                'amount'          => (float) $b['total_amount'],
                'status'          => $b['status'],
                'start_date'      => $b['start_date'],
            ];
        }, $recentBookings),
        'unread_notifications' => $unread,
    ]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load dashboard.');
    }
}

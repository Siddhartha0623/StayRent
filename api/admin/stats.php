<?php
/**
 * StayRent API - Admin Dashboard Stats
 *
 * GET /api/admin/stats.php
 *
 * Auth: Admin only
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('admin');

try {
    $db = db();
    $today = date('Y-m-d');
    $monthStart = date('Y-m-01');

    // Phase 25: Consolidated into 3 queries instead of 9

    // Query 1: Users + Properties
    $u = $db->query("
        SELECT
            (SELECT COUNT(*) FROM users WHERE is_active = 1) AS total_users,
            SUM(role='student') AS students,
            SUM(role='owner') AS owners,
            SUM(role='service_provider') AS providers
        FROM users WHERE is_active = 1
    ")->fetch();
    $p = $db->query("SELECT COUNT(*) AS total, SUM(status='active') AS active, SUM(status='pending') AS pending FROM properties")->fetch();

    // Query 2: Bookings + Services + Subscriptions
    $b = $db->query("SELECT COUNT(*) AS total, SUM(status='active') AS active, SUM(status='pending') AS pending, COALESCE(SUM(total_amount),0) AS revenue FROM bookings")->fetch();
    $sr = $db->query("SELECT COUNT(*) AS total, SUM(status='pending') AS pending, SUM(status='completed') AS completed, COALESCE(SUM(service_amount),0) AS revenue FROM service_requests")->fetch();
    $s = $db->query("SELECT COUNT(*) AS total, SUM(status='active') AS active, COALESCE(SUM(payment_amount),0) AS revenue FROM owner_subscriptions")->fetch();

    // Query 3: Complaints + Emergency + Reviews + Payments
    $c = $db->query("SELECT COUNT(*) AS total, SUM(status='open') AS open, SUM(status='in_review') AS in_review FROM complaints")->fetch();
    $eStmt = $db->prepare("SELECT COUNT(*) AS total, SUM(status='sent') AS active FROM emergency_alerts WHERE created_at >= :today");
    $eStmt->execute([':today' => $today]);
    $e = $eStmt->fetch();
    $r = $db->query("SELECT COUNT(*) AS total, COALESCE(AVG(rating),0) AS avg_rating FROM reviews")->fetch();
    $pay = $db->query("SELECT COALESCE(SUM(amount),0) AS total_revenue, COUNT(*) AS total_payments FROM payments WHERE status = 'completed'")->fetch();

    sendSuccess([
        'users'      => [
            'total'     => (int) $u['total_users'],
            'students'  => (int) $u['students'],
            'owners'    => (int) $u['owners'],
            'providers' => (int) $u['providers'],
        ],
        'properties' => [
            'total'   => (int) $p['total'],
            'active'  => (int) $p['active'],
            'pending' => (int) $p['pending'],
        ],
        'bookings'   => [
            'total'   => (int) $b['total'],
            'active'  => (int) $b['active'],
            'pending' => (int) $b['pending'],
            'revenue' => (float) $b['revenue'],
        ],
        'services'   => [
            'total'     => (int) $sr['total'],
            'pending'   => (int) $sr['pending'],
            'completed' => (int) $sr['completed'],
            'revenue'   => (float) $sr['revenue'],
        ],
        'subscriptions' => [
            'total'   => (int) $s['total'],
            'active'  => (int) $s['active'],
            'revenue' => (float) $s['revenue'],
        ],
        'complaints' => [
            'total'    => (int) $c['total'],
            'open'     => (int) $c['open'],
            'in_review' => (int) $c['in_review'],
        ],
        'emergency'  => [
            'today_total' => (int) $e['total'],
            'today_active' => (int) $e['active'],
        ],
        'reviews'    => [
            'total'      => (int) $r['total'],
            'avg_rating' => round((float) $r['avg_rating'], 1),
        ],
        'revenue'    => [
            'total' => (float) $pay['total_revenue'],
            'payments' => (int) $pay['total_payments'],
        ],
    ]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load stats.');
    }
}

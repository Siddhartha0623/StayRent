<?php
/**
 * StayRent API - Provider Dashboard Stats
 *
 * GET /api/providers/dashboard.php
 *
 * Auth: service_provider only
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('service_provider');

try {
    $db = db();

    $provStmt = $db->prepare("SELECT * FROM service_providers WHERE user_id = :uid");
    $provStmt->execute([':uid' => $user['id']]);
    $prov = $provStmt->fetch();

    if (!$prov) {
        sendError('Provider profile not found');
    }

    $pid = $prov['id'];

    // Request stats
    $req = $db->prepare("
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
               SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) AS accepted,
               SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress,
               SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed,
               SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled
        FROM service_requests WHERE provider_id = :pid
    ");
    $req->execute([':pid' => $pid]);
    $reqStats = $req->fetch();

    // Earnings this month
    $monthStart = date('Y-m-01');
    $earn = $db->prepare("
        SELECT COALESCE(SUM(provider_payout), 0) AS month_earnings
        FROM service_requests
        WHERE provider_id = :pid AND status = 'completed' AND completed_at >= :month
    ");
    $earn->execute([':pid' => $pid, ':month' => $monthStart]);
    $monthEarnings = (float) $earn->fetch()['month_earnings'];

    // Pending requests detail
    $pendingStmt = $db->prepare("
        SELECT sr.id, sr.title, sr.scheduled_date, sr.scheduled_time, sr.address,
               sc.name AS category_name, u.full_name AS student_name
        FROM service_requests sr
        JOIN service_categories sc ON sc.id = sr.category_id
        JOIN users u ON u.id = sr.student_id
        WHERE sr.provider_id = :pid AND sr.status = 'pending'
        ORDER BY sr.scheduled_date ASC
        LIMIT 5
    ");
    $pendingStmt->execute([':pid' => $pid]);
    $pendingReqs = $pendingStmt->fetchAll();

    sendSuccess([
        'profile' => [
            'business_name' => $prov['business_name'],
            'rating'        => (float) $prov['rating'],
            'total_reviews' => (int) $prov['total_reviews'],
            'total_completed' => (int) $prov['total_services_completed'],
            'is_verified'   => (bool) $prov['is_verified'],
            'is_available'  => (bool) $prov['is_available'],
        ],
        'requests' => [
            'total'       => (int) $reqStats['total'],
            'pending'     => (int) $reqStats['pending'],
            'accepted'    => (int) $reqStats['accepted'],
            'in_progress' => (int) $reqStats['in_progress'],
            'completed'   => (int) $reqStats['completed'],
            'cancelled'   => (int) $reqStats['cancelled'],
        ],
        'earnings' => [
            'total'          => (float) $prov['total_earnings'],
            'this_month'     => $monthEarnings,
        ],
        'pending_requests' => array_map(function ($r) {
            return [
                'id'            => (int) $r['id'],
                'title'         => $r['title'],
                'student'       => $r['student_name'],
                'scheduled_date' => $r['scheduled_date'],
                'scheduled_time' => $r['scheduled_time'],
                'address'       => $r['address'],
            ];
        }, $pendingReqs),
    ]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load dashboard.');
    }
}

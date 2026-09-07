<?php
/**
 * StayRent Service Provider Portal - Dashboard API
 *
 * GET /services/api/dashboard.php
 */

require_once __DIR__ . '/../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = svc_json_auth();
$prov = svc_provider();
$pid  = (int) $prov['id'];

try {
    $db = db();

    // Earnings: today / this month / all time
    $earnStmt = $db->prepare("
        SELECT
            COALESCE(SUM(provider_payout), 0) AS total_earned,
            COALESCE(SUM(CASE WHEN completed_at::date = CURRENT_DATE THEN provider_payout END), 0) AS today,
            COALESCE(SUM(CASE WHEN completed_at >= :month THEN provider_payout END), 0) AS month
        FROM service_requests
        WHERE provider_id = :pid AND status = 'completed'
    ");
    $earnStmt->execute([':pid' => $pid, ':month' => date('Y-m-01')]);
    $earnings = $earnStmt->fetch();

    // Job stats
    $jobStmt = $db->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END)        AS pending,
            SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END)       AS accepted,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END)    AS in_progress,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END)      AS completed,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END)      AS cancelled,
            SUM(CASE WHEN status IN ('accepted','in_progress') THEN 1 ELSE 0 END) AS active
        FROM service_requests WHERE provider_id = :pid
    ");
    $jobStmt->execute([':pid' => $pid]);
    $jobs = $jobStmt->fetch();

    // Wallet
    $walletStmt = $db->prepare("SELECT balance, total_earned AS wallet_earned, total_withdrawn FROM provider_wallets WHERE provider_id = :pid LIMIT 1");
    $walletStmt->execute([':pid' => $pid]);
    $wallet = $walletStmt->fetch() ?: ['balance' => 0, 'wallet_earned' => 0, 'total_withdrawn' => 0];

    // Pending withdrawal (in flight)
    $pendStmt = $db->prepare("SELECT COALESCE(SUM(amount),0) AS pending FROM provider_withdrawals WHERE provider_id = :pid AND status = 'pending'");
    $pendStmt->execute([':pid' => $pid]);
    $pendingWithdrawal = (float) $pendStmt->fetch()['pending'];

    // Nearby open requests (marketplace feed)
    $nearby = svc_nearby_requests(6);

    // Recent assigned jobs (my activity)
    $recentStmt = $db->prepare("
        SELECT sr.*, sc.name AS category_name, sc.icon AS category_icon,
               u.full_name AS student_name
        FROM service_requests sr
        JOIN service_categories sc ON sc.id = sr.category_id
        JOIN users u ON u.id = sr.student_id
        WHERE sr.provider_id = :pid
        ORDER BY sr.created_at DESC
        LIMIT 6
    ");
    $recentStmt->execute([':pid' => $pid]);
    $recent = $recentStmt->fetchAll();

    $unread = svc_notifications_count((int) $user['id']);

    sendSuccess([
        'profile' => [
            'id'              => $pid,
            'business_name'   => $prov['business_name'],
            'category_name'   => svc_category_name((int) $prov['category_id']),
            'rating'          => (float) $prov['rating'],
            'total_reviews'   => (int) $prov['total_reviews'],
            'total_completed' => (int) $prov['total_services_completed'],
            'is_verified'     => (bool) $prov['is_verified'],
            'is_available'    => (bool) $prov['is_available'],
            'photo'           => $user['profile_photo'] ?? null,
        ],
        'stats' => [
            'today_earnings'   => round((float) $earnings['today'], 2),
            'month_earnings'   => round((float) $earnings['month'], 2),
            'total_earned'     => round((float) $earnings['total_earned'], 2),
            'active_jobs'      => (int) ($jobs['active'] ?? 0),
            'pending_requests' => count($nearby),
            'completed_jobs'   => (int) ($jobs['completed'] ?? 0),
            'cancelled_jobs'   => (int) ($jobs['cancelled'] ?? 0),
            'unread'           => $unread,
        ],
        'wallet' => [
            'balance'          => round((float) $wallet['balance'], 2),
            'total_earned'     => round((float) $wallet['wallet_earned'], 2),
            'total_withdrawn'  => round((float) $wallet['total_withdrawn'], 2),
            'pending'          => $pendingWithdrawal,
        ],
        'nearby'   => svc_format_requests($nearby),
        'recent'   => svc_format_requests($recent),
    ]);

} catch (PDOException $e) {
    sendError('Failed to load dashboard.', 500);
}

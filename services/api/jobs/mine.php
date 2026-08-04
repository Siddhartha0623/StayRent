<?php
/**
 * StayRent Service Provider Portal - My Jobs API
 *
 * GET /services/api/jobs/mine.php?status=accepted|in_progress|completed|cancelled|all
 */

require_once __DIR__ . '/../../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$pid = svc_provider_id();

$allowed = ['pending', 'accepted', 'in_progress', 'completed', 'cancelled'];
$status  = $_GET['status'] ?? 'all';

try {
    $sql = "
        SELECT sr.*, sc.name AS category_name, sc.icon AS category_icon,
               u.full_name AS student_name, u.phone AS student_phone
        FROM service_requests sr
        JOIN service_categories sc ON sc.id = sr.category_id
        JOIN users u ON u.id = sr.student_id
        WHERE sr.provider_id = :pid
    ";
    $params = [':pid' => $pid];
    if (in_array($status, $allowed, true)) {
        $sql .= " AND sr.status = :status";
        $params[':status'] = $status;
    }
    $sql .= " ORDER BY sr.created_at DESC LIMIT 100";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    sendSuccess([
        'status' => $status,
        'requests' => svc_format_requests($rows),
    ]);

} catch (PDOException $e) {
    sendError('Failed to load jobs.', 500);
}

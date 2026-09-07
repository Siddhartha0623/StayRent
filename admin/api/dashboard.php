<?php
session_start();
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['admin_id']) || $_SESSION['admin_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$pdo = db();

switch ($action) {
    case 'monthly_signups':
        $stmt = $pdo->query("
            SELECT TO_CHAR(created_at, 'Mon YYYY') AS month, COUNT(*) AS count
            FROM users
            WHERE created_at >= CURRENT_DATE - INTERVAL '12 months'
            GROUP BY EXTRACT(YEAR FROM created_at), EXTRACT(MONTH FROM created_at), TO_CHAR(created_at, 'Mon YYYY')
            ORDER BY MIN(created_at)
        ");
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
        break;

    case 'properties_by_city':
        $stmt = $pdo->query("
            SELECT COALESCE(city, 'Unknown') AS city, COUNT(*) AS count
            FROM properties
            GROUP BY city
            ORDER BY count DESC
            LIMIT 10
        ");
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
        break;

    case 'users_by_role':
        $stmt = $pdo->query("
            SELECT
                CASE role::text
                    WHEN 'student' THEN 'Students'
                    WHEN 'citizen' THEN 'Citizens'
                    WHEN 'owner' THEN 'Owners'
                    WHEN 'service_provider' THEN 'Service Providers'
                    WHEN 'admin' THEN 'Admins'
                    ELSE role::text
                END AS role,
                COUNT(*) AS count
            FROM users
            GROUP BY role
        ");
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
        break;

    case 'monthly_bookings':
        $stmt = $pdo->query("
            SELECT TO_CHAR(created_at, 'Mon YYYY') AS month, COUNT(*) AS count
            FROM bookings
            WHERE created_at >= CURRENT_DATE - INTERVAL '12 months'
            GROUP BY EXTRACT(YEAR FROM created_at), EXTRACT(MONTH FROM created_at), TO_CHAR(created_at, 'Mon YYYY')
            ORDER BY MIN(created_at)
        ");
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
        break;

    case 'monthly_commissions':
        $stmt = $pdo->query("
            SELECT TO_CHAR(created_at, 'Mon YYYY') AS month, COALESCE(SUM(platform_commission), 0) AS total
            FROM service_requests
            WHERE status = 'completed' AND created_at >= CURRENT_DATE - INTERVAL '12 months'
            GROUP BY EXTRACT(YEAR FROM created_at), EXTRACT(MONTH FROM created_at), TO_CHAR(created_at, 'Mon YYYY')
            ORDER BY MIN(created_at)
        ");
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

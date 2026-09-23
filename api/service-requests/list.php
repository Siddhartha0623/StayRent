<?php
/**
 * StayRent API - List Service Requests
 *
 * GET /api/service-requests/list.php?status=pending&page=1
 *
 * Auth: student (own requests), service_provider (assigned + available in category)
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$status  = $_GET['status'] ?? null;
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 20)));
$offset  = ($page - 1) * $perPage;

try {
    $db = db();

    $where = [];
    $params = [];

    if (in_array($user['role'], ['student', 'citizen', 'owner'], true)) {
        $where[] = 'sr.student_id = :uid';
        $params[':uid'] = $user['id'];
    } elseif ($user['role'] === 'service_provider') {
        // Get provider profile
        $provStmt = $db->prepare("SELECT id FROM service_providers WHERE user_id = :uid");
        $provStmt->execute([':uid' => $user['id']]);
        $prov = $provStmt->fetch();
        if (!$prov) {
            sendError('Provider profile not found');
        }
        // Requests assigned to this provider OR unassigned in one of their
        // service categories (primary OR additional).
        $where[] = '(sr.provider_id = :pid OR (sr.provider_id IS NULL AND sr.status = \'pending\' AND (sr.category_id IN (SELECT category_id FROM service_providers WHERE id = :pid2) OR sr.category_id IN (SELECT service_category_id FROM service_provider_services WHERE provider_id = :pid3))))';
        $params[':pid']  = $prov['id'];
        $params[':pid2'] = $prov['id'];
        $params[':pid3'] = $prov['id'];
    } else {
        sendForbidden('Access denied');
    }

    if ($status && in_array($status, ['pending', 'accepted', 'in_progress', 'completed', 'cancelled'])) {
        $where[] = 'sr.status = :status';
        $params[':status'] = $status;
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM service_requests sr $whereClause");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetch()['total'];

    $stmt = $db->prepare("
        SELECT sr.*,
               sc.name AS category_name, sc.icon AS category_icon,
               u.full_name AS student_name, u.phone AS student_phone,
               COALESCE(pu.full_name, 'Not assigned') AS provider_name,
               COALESCE(pu.phone, '') AS provider_phone,
               sp.business_name AS provider_business
        FROM service_requests sr
        JOIN service_categories sc ON sc.id = sr.category_id
        JOIN users u ON u.id = sr.student_id
        LEFT JOIN service_providers sp ON sp.id = sr.provider_id
        LEFT JOIN users pu ON pu.id = sp.user_id
        $whereClause
        ORDER BY sr.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $requests = $stmt->fetchAll();

    $formatted = array_map(function ($r) {
        return [
            'id'              => (int) $r['id'],
            'title'           => $r['title'],
            'description'     => $r['description'],
            'category'        => ['id' => (int) $r['category_id'], 'name' => $r['category_name'], 'icon' => $r['category_icon']],
            'status'          => $r['status'],
            'scheduled_date'  => $r['scheduled_date'],
            'scheduled_time'  => $r['scheduled_time'],
            'service_amount'  => (float) $r['service_amount'],
            'student_name'    => $r['student_name'],
            'student_phone'   => $r['student_phone'],
            'provider_name'   => $r['provider_name'],
            'provider_phone'  => $r['provider_phone'],
            'provider_business' => $r['provider_business'],
            'address'         => $r['address'],
            'created_at'      => $r['created_at'],
        ];
    }, $requests);

    sendPaginated($formatted, $page, $perPage, $total);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load service requests.');
    }
}

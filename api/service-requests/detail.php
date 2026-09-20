<?php
/**
 * StayRent API - Service Request Detail
 *
 * GET /api/service-requests/detail.php?id=1
 *
 * Auth: student (own), service_provider (assigned/available)
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$requestId = (int) ($_GET['id'] ?? 0);
if ($requestId <= 0) {
    sendValidationErrors(['id' => 'Service request ID is required']);
}

try {
    $db = db();

    $stmt = $db->prepare("
        SELECT sr.*,
               sc.name AS category_name, sc.icon AS category_icon,
               u.full_name AS student_name, u.phone AS student_phone,
               COALESCE(pu.full_name, 'Not assigned') AS provider_name,
               COALESCE(pu.phone, '') AS provider_phone
        FROM service_requests sr
        JOIN service_categories sc ON sc.id = sr.category_id
        JOIN users u ON u.id = sr.student_id
        LEFT JOIN service_providers sp ON sp.id = sr.provider_id
        LEFT JOIN users pu ON pu.id = sp.user_id
        WHERE sr.id = :id
    ");
    $stmt->execute([':id' => $requestId]);
    $r = $stmt->fetch();

    if (!$r) {
        sendNotFound('Service request not found');
    }

    // Authorization
    if (in_array($user['role'], ['student', 'citizen', 'owner'], true) && $r['student_id'] != $user['id']) {
        sendForbidden('Access denied');
    }
    if ($user['role'] === 'service_provider') {
        $provStmt = $db->prepare("SELECT id FROM service_providers WHERE user_id = :uid");
        $provStmt->execute([':uid' => $user['id']]);
        $prov = $provStmt->fetch();
        if (!$prov) {
            sendForbidden('Access denied');
        }
        // Assigned request: only the assigned provider may view it.
        if ($r['provider_id'] !== null) {
            if ((int) $r['provider_id'] !== (int) $prov['id']) {
                sendForbidden('Access denied');
            }
        } else {
            // Unassigned request: provider must cover this category.
            $catStmt = $db->prepare("SELECT 1 FROM service_providers WHERE id = :pid AND category_id = :cid");
            $catStmt->execute([':pid' => (int) $prov['id'], ':cid' => (int) $r['category_id']]);
            if (!$catStmt->fetchColumn()) {
                sendForbidden('Access denied');
            }
        }
    }

    sendSuccess([
        'id'                => (int) $r['id'],
        'title'             => $r['title'],
        'description'       => $r['description'],
        'status'            => $r['status'],
        'category'          => ['id' => (int) $r['category_id'], 'name' => $r['category_name'], 'icon' => $r['category_icon']],
        'student'           => ['id' => (int) $r['student_id'], 'name' => $r['student_name'], 'phone' => $r['student_phone']],        'provider'          => ['id' => $r['provider_id'] ? (int) $r['provider_id'] : null, 'name' => $r['provider_name'], 'phone' => $r['provider_phone']],
        'address'           => $r['address'],
        'latitude'          => $r['latitude'] ? (float) $r['latitude'] : null,
        'longitude'         => $r['longitude'] ? (float) $r['longitude'] : null,
        'scheduled_date'    => $r['scheduled_date'],
        'scheduled_time'    => $r['scheduled_time'],
        'service_amount'    => (float) $r['service_amount'],
        'platform_commission' => (float) $r['platform_commission'],
        'provider_payout'   => (float) $r['provider_payout'],
        'completion_notes'  => $r['completion_notes'],
        'cancellation_reason' => $r['cancellation_reason'],
        'completed_at'      => $r['completed_at'],
        'created_at'        => $r['created_at'],
        'updated_at'        => $r['updated_at'],
    ]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load service request.');
    }
}

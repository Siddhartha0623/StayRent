<?php
/**
 * StayRent Service Provider Portal - Reviews API
 *
 * GET /services/api/reviews/list.php
 */

require_once __DIR__ . '/../../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$pid = svc_provider_id();

try {
    $db = db();

    $prov = $db->prepare("SELECT rating, total_reviews FROM service_providers WHERE id = :pid");
    $prov->execute([':pid' => $pid]);
    $p = $prov->fetch();

    // Star breakdown
    $dist = $db->prepare("
        SELECT rating, COUNT(*) AS c
        FROM service_reviews
        WHERE provider_id = :pid
        GROUP BY rating
    ");
    $dist->execute([':pid' => $pid]);
    $counts = ['5' => 0, '4' => 0, '3' => 0, '2' => 0, '1' => 0];
    $total = 0;
    foreach ($dist->fetchAll() as $d) {
        $counts[(string) $d['rating']] = (int) $d['c'];
        $total += (int) $d['c'];
    }

    // List
    $list = $db->prepare("
        SELECT sr.id, sr.rating, sr.comment, sr.created_at,
               u.full_name AS student_name, u.profile_photo AS student_photo,
               sq.title AS request_title
        FROM service_reviews sr
        JOIN users u ON u.id = sr.student_id
        LEFT JOIN service_requests sq ON sq.id = sr.service_request_id
        WHERE sr.provider_id = :pid
        ORDER BY sr.created_at DESC
        LIMIT 50
    ");
    $list->execute([':pid' => $pid]);

    sendSuccess([
        'rating'    => (float) ($p['rating'] ?? 0),
        'total'     => (int) ($p['total_reviews'] ?? 0),
        'breakdown' => $counts,
        'reviews'   => array_map(function ($r) {
            return [
                'id'             => (int) $r['id'],
                'rating'         => (int) $r['rating'],
                'comment'        => $r['comment'],
                'student'        => $r['student_name'],
                'student_photo'  => $r['student_photo'],
                'request_title'  => $r['request_title'],
                'created_at'     => $r['created_at'],
            ];
        }, $list->fetchAll()),
    ]);

} catch (PDOException $e) {
    sendError('Failed to load reviews.', 500);
}

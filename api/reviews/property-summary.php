<?php
/**
 * StayRent API - Property Review Summary
 *
 * GET /api/reviews/property-summary.php?property_id=1
 *
 * Public - returns average rating, total reviews, and 5-star breakdown
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$propertyId = (int) ($_GET['property_id'] ?? 0);
if ($propertyId <= 0) {
    sendValidationErrors(['property_id' => 'Property ID is required']);
}

try {
    $db = db();

    // Overall stats
    $stmt = $db->prepare("
        SELECT COALESCE(AVG(rating), 0) AS avg_rating,
               COUNT(*) AS total_reviews,
               COALESCE(MIN(rating), 0) AS min_rating,
               COALESCE(MAX(rating), 0) AS max_rating
        FROM reviews WHERE property_id = :pid
    ");
    $stmt->execute([':pid' => $propertyId]);
    $stats = $stmt->fetch();

    // Star breakdown (1-5) — single GROUP BY query (Phase 25 optimization)
    $breakdown = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
    $bdStmt = $db->prepare("
        SELECT rating, COUNT(*) AS cnt
        FROM reviews WHERE property_id = :pid
        GROUP BY rating
    ");
    $bdStmt->execute([':pid' => $propertyId]);
    while ($row = $bdStmt->fetch()) {
        $breakdown[(int) $row['rating']] = (int) $row['cnt'];
    }

    sendSuccess([
        'average_rating' => round((float) $stats['avg_rating'], 1),
        'total_reviews'  => (int) $stats['total_reviews'],
        'min_rating'     => (int) $stats['min_rating'],
        'max_rating'     => (int) $stats['max_rating'],
        'breakdown'      => $breakdown,
    ]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load review summary.');
    }
}

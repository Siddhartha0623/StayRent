<?php
/**
 * StayRent API - City Autocomplete
 *
 * GET /api/locations/cities.php?q=bang
 *
 * Returns cities for the search modal autocomplete.
 * Sources: seeded `cities` table plus any distinct active-property cities.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$q = trim($_GET['q'] ?? '');
$limit = min(12, max(1, (int) ($_GET['limit'] ?? 8)));

try {
    $db = db();

    $like = $q !== '' ? '%' . $q . '%' : '%';

    $stmt = $db->prepare("
        SELECT c.name COLLATE utf8mb4_unicode_ci AS name,
               c.state COLLATE utf8mb4_unicode_ci AS state
        FROM cities c
        WHERE c.is_active = 1 AND (c.name LIKE :q OR c.state LIKE :q2)
        UNION
        SELECT DISTINCT p.city COLLATE utf8mb4_unicode_ci AS name,
               p.state COLLATE utf8mb4_unicode_ci AS state
        FROM properties p
        WHERE p.status = 'active' AND p.city <> '' AND p.city LIKE :q3
        ORDER BY name ASC
        LIMIT :limit
    ");
    $stmt->bindValue(':q', $like);
    $stmt->bindValue(':q2', $like);
    $stmt->bindValue(':q3', $like);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    $cities = $stmt->fetchAll();

    setCacheHeaders(1800);
    sendSuccess($cities);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load cities.');
    }
}

<?php
/**
 * StayRent — Nearby Properties cover-image regression test
 *
 * Regression for api/properties/nearby.php: the cover-image query previously
 * ended with a global `LIMIT 1`, so only ONE property in the result set
 * received an image even when many were returned. This test verifies that:
 *
 *   - every property within radius is returned (total matches DB count),
 *   - each covered property gets its OWN cover image URL (no cross-leak),
 *   - properties without a cover image still appear with primary_image=null,
 *   - no duplicate property records,
 *   - distance filtering/sorting is preserved (sorted by distance_km asc).
 *
 * Usage:  php tests/test_nearby_covers.php        (targets BASE_URL)
 *         BASE_URL=http://127.0.0.1:8600 php tests/test_nearby_covers.php
 */
$base = getenv('BASE_URL');
if ($base === false) {
    $base = 'http://localhost:8000';
}
$base = rtrim($base, '/');

$passed = 0;
$failed = 0;

$pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=stayrent', 'stayrent_app', 'stayrent_app_pw', array(
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
));

/* ── helpers (mirror api/helpers/geo.php so the reference is independent) ── */
function bbox(float $lat, float $lng, float $radiusKm): array
{
    $latDelta = $radiusKm / 111.0;
    $lngDelta = $radiusKm / (111.0 * cos(deg2rad($lat)));
    return array($lat - $latDelta, $lat + $latDelta, $lng - $lngDelta, $lng + $lngDelta);
}

function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earthRadius = 6371;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) * sin($dLat / 2)
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
       * sin($dLng / 2) * sin($dLng / 2);
    return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

function check($label, $ok, $detail = '')
{
    global $passed, $failed;
    if ($ok) { $passed++; echo "OK: $label\n"; }
    else { $failed++; echo "FAIL: $label" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

function api_get($url)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array('Accept: application/json'),
    ));
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return array('http' => $http, 'json' => json_decode($body, true), 'raw' => $body);
}

/* ── pick the densest 50km cluster so the test exercises MANY properties ── */
$props = $pdo->query("
    SELECT id, latitude, longitude
    FROM properties
    WHERE status = 'active' AND is_available = TRUE
      AND latitude IS NOT NULL AND longitude IS NOT NULL
")->fetchAll(PDO::FETCH_ASSOC);
check('active properties with coordinates exist', count($props) >= 3, 'pool: ' . count($props));

$radius = 50.0;
$bestLat = 0; $bestLng = 0; $bestCount = -1;
foreach ($props as $c) {
    list($minLat, $maxLat, $minLng, $maxLng) = bbox((float) $c['latitude'], (float) $c['longitude'], $radius);
    $count = 0;
    foreach ($props as $p) {
        if ($p['latitude'] < $minLat || $p['latitude'] > $maxLat
            || $p['longitude'] < $minLng || $p['longitude'] > $maxLng) { continue; }
        if (haversine((float) $c['latitude'], (float) $c['longitude'],
                      (float) $p['latitude'], (float) $p['longitude']) <= $radius) { $count++; }
    }
    if ($count > $bestCount) { $bestCount = $count; $bestLat = (float) $c['latitude']; $bestLng = (float) $c['longitude']; }
}
check('a cluster of multiple properties was found', $bestCount >= 3, "props in circle: $bestCount");
if ($failed > 0) {
    echo "\n=== Nearby Covers Summary: {$passed} passed, {$failed} failed ===\n";
    exit(1);
}

/* ── build the DB reference (same filter/sort as nearby.php) ── */
list($minLat, $maxLat, $minLng, $maxLng) = bbox($bestLat, $bestLng, $radius);
$stmt = $pdo->prepare("
    SELECT id, latitude, longitude
    FROM properties
    WHERE status = 'active' AND is_available = TRUE
      AND latitude IS NOT NULL AND longitude IS NOT NULL
      AND latitude BETWEEN :min_lat AND :max_lat
      AND longitude BETWEEN :min_lng AND :max_lng
");
$stmt->execute(array(':min_lat' => $minLat, ':max_lat' => $maxLat,
                     ':min_lng' => $minLng, ':max_lng' => $maxLng));
$dist = array();
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
    $d = haversine($bestLat, $bestLng, (float) $p['latitude'], (float) $p['longitude']);
    if ($d <= $radius) {
        $dist[(int) $p['id']] = round($d, 2);
    }
}
$ids = array_keys($dist);
usort($ids, function ($a, $b) use ($dist) { return $dist[$a] <=> $dist[$b]; });

/* Expected cover URL per property (1 cover per property by design). */
$expectedUrls = array();
foreach ($ids as $id) { $expectedUrls[$id] = null; }
if (!empty($ids)) {
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $imgStmt = $pdo->prepare("
        SELECT property_id, image_path
        FROM property_images
        WHERE property_id IN ($ph) AND is_cover = TRUE
        ORDER BY display_order ASC
    ");
    $imgStmt->execute($ids);
    while ($row = $imgStmt->fetch(PDO::FETCH_ASSOC)) {
        $expectedUrls[(int) $row['property_id']] = '/api/uploads/properties/' . $row['image_path'];
    }
}
$coveredCount = count(array_filter($expectedUrls));

/* ── hit the live API ── */
$resp = api_get("$base/api/properties/nearby.php?latitude=$bestLat&longitude=$bestLng&radius=$radius&page=1&per_page=50");
$items = $resp['json']['data']['items'] ?? null;
check('nearby API returns 200 with items', $resp['http'] === 200 && is_array($items), $resp['raw']);
$total = count($items);
check('all in-radius properties are returned', $total === count($ids), "api=$total expected=" . count($ids));

/* no duplicate records */
$returnedIds = array_map(function ($i) { return (int) $i['id']; }, is_array($items) ? $items : array());
check('no duplicate property records', count($returnedIds) === count(array_unique($returnedIds)), json_encode($returnedIds));

/* every covered property gets EXACTLY its own cover image */
$ownImagesOk = true;
$leakDetail = '';
foreach (is_array($items) ? $items : array() as $i) {
    $id = (int) $i['id'];
    $got = isset($i['primary_image']) ? $i['primary_image'] : 'MISSING_KEY';
    $want = $expectedUrls[$id] ?? null;
    if ($want !== null && $got !== $want) {
        $ownImagesOk = false;
        if ($leakDetail === '') $leakDetail = "property id $id: got $got want $want";
        break;
    }
}
check('each covered property gets its own cover image', $ownImagesOk, $leakDetail);

/* count of non-null images must equal the expected covered count */
$nonNull = 0;
foreach (is_array($items) ? $items : array() as $i) {
    if (isset($i['primary_image']) && $i['primary_image'] !== null && $i['primary_image'] !== '') $nonNull++;
}
check('image coverage count matches reference', $nonNull === $coveredCount, "api=$nonNull expected=$coveredCount");

/* properties without a cover still appear with null image */
$hasNoImage = false;
$noImageNull = true;
$noImageDetail = '';
foreach (is_array($items) ? $items : array() as $i) {
    $id = (int) $i['id'];
    if (!isset($expectedUrls[$id]) || $expectedUrls[$id] === null) {
        $hasNoImage = true;
        if (isset($i['primary_image']) && $i['primary_image'] !== null) {
            $noImageNull = false;
            $noImageDetail = "property id $id unexpectedly has an image";
        }
    }
}
check('at least one imageless property in range', $hasNoImage, 'none found in range');
check('imageless properties keep primary_image null', $noImageNull, $noImageDetail);

/* distance sorting preserved */
$sorted = true;
$prev = -1.0;
foreach (is_array($items) ? $items : array() as $i) {
    $d = $i['distance_km'];
    if ((float) $d < $prev) { $sorted = false; break; }
    $prev = (float) $d;
}
check('results sorted by distance ascending', $sorted, json_encode(array_column(is_array($items) ? $items : array(), 'distance_km')));

echo "\n=== Nearby Covers Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
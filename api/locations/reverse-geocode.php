<?php
/**
 * StayRent API - Reverse Geocode
 *
 * GET /api/locations/reverse-geocode.php?lat=22.5726&lng=88.3639
 *
 * Converts GPS coordinates into a city name using OpenStreetMap Nominatim.
 * Used by the search modal's "Use Current Location" feature.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$lat = (float) ($_GET['lat'] ?? 0);
$lng = (float) ($_GET['lng'] ?? 0);

if (!$lat || !$lng || abs($lat) > 90 || abs($lng) > 180) {
    sendError('Valid latitude and longitude are required');
}

$url = 'https://nominatim.openstreetmap.org/reverse'
    . '?format=jsonv2'
    . '&lat=' . rawurlencode((string) $lat)
    . '&lon=' . rawurlencode((string) $lng)
    . '&zoom=14';

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 8,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_USERAGENT      => 'StayRent/1.0 (student housing platform; contact@stayrent.local)',
    CURLOPT_HTTPHEADER     => ['Accept-Language: en'],
    CURLOPT_SSL_VERIFYPEER => true,
]);

$body = curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

// Retry only on transport-level failures (connect/timeout), keeping full TLS
// verification in place. The earlier bypass disabled SSL_VERIFYPEER, which
// opened a MITM window; prefer a missing CA bundle being configured instead.
if ($body === false) {
    $errno = (int) curl_errno($ch);
    $body = null;
    if (in_array($errno, [CURLE_COULDNT_CONNECT, CURLE_OPERATION_TIMEDOUT, CURLE_COULDNT_RESOLVE_HOST], true)) {
        $body = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    }
}
curl_close($ch);

if ($body === false || $httpCode !== 200) {
    sendServerError('Could not determine your location. Please enter your city manually.');
}

$data = json_decode($body, true);
$address = $data['address'] ?? [];

$city = $address['city']
    ?? $address['town']
    ?? $address['village']
    ?? $address['municipality']
    ?? $address['county']
    ?? $address['state_district']
    ?? null;

$state = $address['state'] ?? null;
$area  = $address['suburb']
    ?? $address['neighbourhood']
    ?? $address['quarter']
    ?? $address['residential']
    ?? $address['locality']
    ?? null;
$pincode = $address['postcode'] ?? null;

if (!$city) {
    sendError('Could not determine your city. Please enter it manually.');
}

sendSuccess([
    'lat'     => $lat,
    'lng'     => $lng,
    'city'    => $city,
    'state'   => $state,
    'area'    => $area,
    'pincode' => $pincode,
]);

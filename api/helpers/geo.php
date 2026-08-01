<?php
/**
 * StayRent API - Geographic Helper Functions
 *
 * Shared Haversine distance calculation used by nearby endpoints.
 */

/**
 * Compute bounding box for a given center + radius.
 * Returns [min_lat, max_lat, min_lng, max_lng].
 */
function boundingBox(float $lat, float $lng, float $radiusKm): array
{
    $latDelta = $radiusKm / 111.0;
    $lngDelta = $radiusKm / (111.0 * cos(deg2rad($lat)));
    return [
        $lat - $latDelta,  // min_lat
        $lat + $latDelta,  // max_lat
        $lng - $lngDelta,  // min_lng
        $lng + $lngDelta,  // max_lng
    ];
}

/**
 * Haversine distance between two lat/lng points in km.
 */
function haversineDistance(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earthRadius = 6371;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) * sin($dLat / 2)
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
       * sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earthRadius * $c;
}

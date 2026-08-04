<?php
/**
 * StayRent Service Provider Portal - Map
 */
require_once __DIR__ . '/includes/init.php';
svc_require_auth();

$pageTitle = 'Map';
$pageSub   = 'Nearby service requests at a glance';
include __DIR__ . '/includes/header.php';
?>

<div class="map-wrap fade-up">
    <iframe id="svcMap" src="" title="Service request map" style="border:0; display:none;"></iframe>
    <div class="map-fallback" id="mapFallback">
        <i class="fa-solid fa-map-location-dot"></i>
        <h4>Map unavailable</h4>
        <p id="mapFallbackText">Set your service location on the profile page to see nearby requests on the map.</p>
    </div>
</div>

<div class="map-legend fade-up">
    <span class="badge tone-indigo"><i class="fa-solid fa-house"></i> Your location</span>
    <span class="badge tone-teal"><i class="fa-solid fa-location-dot"></i> Customer request</span>
</div>

<div class="card fade-up fade-up-1" style="margin-top:20px;">
    <div class="card-head">
        <h3><i class="fa-solid fa-location-crosshairs"></i> Requests on Map</h3>
        <span class="badge badge-pending" id="mapCount">--</span>
    </div>
    <div id="mapJobsList" class="loading-row">
        <div class="skeleton"></div>
        <div class="skeleton"></div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

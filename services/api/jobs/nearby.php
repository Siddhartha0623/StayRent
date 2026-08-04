<?php
/**
 * StayRent Service Provider Portal - Nearby Job Requests API
 *
 * GET /services/api/jobs/nearby.php
 */

require_once __DIR__ . '/../../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

svc_json_auth();

sendSuccess([
    'requests' => svc_format_requests(svc_nearby_requests(50)),
    'has_location' => svc_provider()['latitude'] !== null && svc_provider()['longitude'] !== null,
]);

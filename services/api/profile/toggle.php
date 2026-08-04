<?php
/**
 * StayRent Service Provider Portal - Availability Toggle API
 *
 * POST /services/api/profile/toggle.php  { available: bool }
 */

require_once __DIR__ . '/../../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

svc_json_auth();
$pid = svc_provider_id();

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    $raw = $_POST;
}

$available = !empty($raw['available']);

try {
    db()->prepare("UPDATE service_providers SET is_available = :av WHERE id = :pid")
        ->execute([':av' => $available ? 1 : 0, ':pid' => $pid]);

    sendSuccess(['available' => $available], $available ? 'You are now online.' : 'You are now offline.');
} catch (PDOException $e) {
    sendError('Failed to update availability.', 500);
}

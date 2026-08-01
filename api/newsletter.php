<?php
/**
 * StayRent API - Public Newsletter Subscription
 *
 * POST /api/newsletter.php
 *
 * Body: { "email": "..." }
 *
 * Auth: None (public). Rate limited to 5 submissions per IP per hour.
 */

require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

rateLimit('newsletter', 5, 3600);

$input = getJsonInput();
if (empty($input)) {
    sendError('Invalid JSON body');
}

$email = strtolower(trim($input['email'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendValidationErrors(['email' => 'Please enter a valid email address']);
}

try {
    $db = db();
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? null;

    $stmt = $db->prepare("SELECT id FROM newsletter_subscribers WHERE email = :email");
    $stmt->execute([':email' => $email]);

    if ($stmt->fetch()) {
        sendSuccess(['subscribed' => true], 'You are already subscribed', 200);
    }

    $stmt = $db->prepare("INSERT INTO newsletter_subscribers (email, ip_address, created_at) VALUES (:email, :ip, NOW())");
    $stmt->execute([':email' => $email, ':ip' => $ip]);

    sendSuccess(['subscribed' => true], 'Subscribed successfully', 201);
} catch (Exception $e) {
    if (defined('APP_DEBUG') && APP_DEBUG) {
        sendServerError('Failed to save subscription: ' . $e->getMessage());
    }
    sendServerError('Failed to save subscription');
}

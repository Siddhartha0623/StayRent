<?php
/**
 * StayRent API - Cancel Subscription
 *
 * POST /api/subscriptions/cancel.php
 *
 * Auth: Owner only
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

try {
    $db   = db();
    $now  = date('Y-m-d H:i:s');
    $today = date('Y-m-d');

    $stmt = $db->prepare("
        SELECT id, plan_id, start_date, end_date
        FROM owner_subscriptions
        WHERE owner_id = :uid AND status = 'active' AND end_date >= :today
        ORDER BY end_date DESC
        LIMIT 1
    ");
    $stmt->execute([':uid' => $user['id'], ':today' => $today]);
    $subscription = $stmt->fetch();

    if (!$subscription) {
        sendError('No active subscription found.');
    }

    $update = $db->prepare("
        UPDATE owner_subscriptions
        SET status = 'cancelled', updated_at = :now
        WHERE id = :sid
    ");
    $update->execute([':sid' => $subscription['id'], ':now' => $now]);

    sendSuccess(null, 'Subscription cancelled successfully');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to cancel subscription.');
    }
}

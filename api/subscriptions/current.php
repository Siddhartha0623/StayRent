<?php
/**
 * StayRent API - Current Owner Subscription
 *
 * GET /api/subscriptions/current.php
 *
 * Auth: Owner only
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('owner');

try {
    $db = db();

    $stmt = $db->prepare("
        SELECT os.*, sp.name AS plan_name, sp.slug AS plan_slug,
               sp.max_properties, sp.features
        FROM owner_subscriptions os
        JOIN subscription_plans sp ON sp.id = os.plan_id
        WHERE os.owner_id = :uid AND os.status = 'active'
        ORDER BY os.end_date DESC
        LIMIT 1
    ");
    $stmt->execute([':uid' => $user['id']]);
    $sub = $stmt->fetch();

    // Property count
    $propStmt = $db->prepare("SELECT COUNT(*) AS cnt FROM properties WHERE owner_id = :uid AND status != 'inactive'");
    $propStmt->execute([':uid' => $user['id']]);
    $propertyCount = (int) $propStmt->fetch()['cnt'];

    if (!$sub) {
        // No active sub - surface a pending one (paid, awaiting webhook confirm)
        $pendStmt = $db->prepare("
            SELECT os.*, sp.name AS plan_name, sp.slug AS plan_slug,
                   sp.max_properties, sp.features
            FROM owner_subscriptions os
            JOIN subscription_plans sp ON sp.id = os.plan_id
            WHERE os.owner_id = :uid AND os.status = 'pending'
            ORDER BY os.id DESC LIMIT 1
        ");
        $pendStmt->execute([':uid' => $user['id']]);
        $pending = $pendStmt->fetch();

        if ($pending) {
            sendSuccess([
                'has_subscription'  => true,
                'subscription'      => [
                    'id'             => (int) $pending['id'],
                    'status'         => 'pending',
                    'start_date'     => $pending['start_date'],
                    'end_date'       => $pending['end_date'],
                    'days_remaining' => 0,
                    'payment_amount' => (float) $pending['payment_amount'],
                    'payment_method' => $pending['payment_method'],
                ],
                'plan'              => [
                    'id'             => (int) $pending['plan_id'],
                    'name'           => $pending['plan_name'],
                    'slug'           => $pending['plan_slug'],
                    'max_properties' => (int) $pending['max_properties'],
                    'features'       => $pending['features'] ? json_decode($pending['features'], true) : [],
                ],
                'property_count'    => $propertyCount,
            ]);
            return;
        }

        sendSuccess([
            'has_subscription'  => false,
            'property_count'    => $propertyCount,
            'max_properties'    => 1,
            'plan'              => null,
        ]);
        return;
    }

    $daysRemaining = max(0, (int) (new DateTime($sub['end_date']))->diff(new DateTime())->days);
    if ((new DateTime($sub['end_date'])) < new DateTime()) {
        // Expired
        $upd = $db->prepare("UPDATE owner_subscriptions SET status = 'expired' WHERE id = :id");
        $upd->execute([':id' => $sub['id']]);
        $sub['status'] = 'expired';
    }

    sendSuccess([
        'has_subscription'  => true,
        'subscription'      => [
            'id'              => (int) $sub['id'],
            'status'          => $sub['status'],
            'start_date'      => $sub['start_date'],
            'end_date'        => $sub['end_date'],
            'days_remaining'  => $daysRemaining,
            'payment_amount'  => (float) $sub['payment_amount'],
            'payment_method'  => $sub['payment_method'],
        ],
        'plan'              => [
            'id'             => (int) $sub['plan_id'],
            'name'           => $sub['plan_name'],
            'slug'           => $sub['plan_slug'],
            'max_properties' => (int) $sub['max_properties'],
            'features'       => $sub['features'] ? json_decode($sub['features'], true) : [],
        ],
        'property_count'    => $propertyCount,
    ]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load subscription.');
    }
}

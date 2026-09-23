<?php
/**
 * StayRent API - Get Current User Profile
 *
 * GET /api/auth/me.php
 *
 * Headers:
 *   Authorization: Bearer {token}
 *
 * Response (200):
 *   {
 *     "success": true,
 *     "message": "Profile retrieved successfully",
 *     "data": {
 *       "user": { ... },
 *       "profile": { ... },
 *       "subscription": { ... }       // only for owners
 *       "provider_profile": { ... }   // only for service_providers
 *     }
 *   }
 */

require_once __DIR__ . '/../bootstrap.php';

// Only GET allowed
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

// ─── Authenticate ───────────────────────────────────────────
$user = Auth::authenticate();
$userId = $user['id'];
$role = $user['role'];

try {
    $db = db();

    // ─── Load user profile ──────────────────────────────────
    $stmt = $db->prepare("SELECT * FROM user_profiles WHERE user_id = :user_id LIMIT 1");
    $stmt->execute([':user_id' => $userId]);
    $profile = $stmt->fetch();

    $data = [
        'user'    => $user,
        'profile' => $profile,
    ];

    // ─── Owner-specific data ────────────────────────────────
    if ($role === 'owner') {
        // Active subscription (pending = paid, awaiting gateway confirmation)
        $subStmt = $db->prepare("
            SELECT os.*, sp.name AS plan_name, sp.slug AS plan_slug
            FROM owner_subscriptions os
            JOIN subscription_plans sp ON sp.id = os.plan_id
            WHERE os.owner_id = :owner_id AND os.status IN ('active', 'pending')
            ORDER BY (os.status = 'active') DESC, os.end_date DESC
            LIMIT 1
        ");
        $subStmt->execute([':owner_id' => $userId]);
        $data['subscription'] = $subStmt->fetch();

        // Property count
        $countStmt = $db->prepare("SELECT COUNT(*) AS total FROM properties WHERE owner_id = :owner_id");
        $countStmt->execute([':owner_id' => $userId]);
        $data['property_count'] = (int) $countStmt->fetch()['total'];
    }

    // ─── Service provider-specific data ─────────────────────
    if ($role === 'service_provider') {
        $spStmt = $db->prepare("
            SELECT sp.*, sc.name AS category_name
            FROM service_providers sp
            JOIN service_categories sc ON sc.id = sp.category_id
            WHERE sp.user_id = :user_id
            LIMIT 1
        ");
        $spStmt->execute([':user_id' => $userId]);
        $providerProfile = $spStmt->fetch();

        if ($providerProfile) {
            $providerProfile['categories'] = provider_services_categories($db, (int) $providerProfile['id']);
        }
        $data['provider_profile'] = $providerProfile;

        // Pending request count — service_requests.provider_id references
        // service_providers.id, NOT users.id.
        $providerId = $data['provider_profile']
            ? (int) $data['provider_profile']['id']
            : null;

        if ($providerId !== null) {
            $reqStmt = $db->prepare("
                SELECT COUNT(*) AS total FROM service_requests
                WHERE provider_id = :provider_id AND status = 'pending'
            ");
            $reqStmt->execute([':provider_id' => $providerId]);
            $data['pending_requests'] = (int) $reqStmt->fetch()['total'];
        } else {
            $data['pending_requests'] = 0;
        }
    }

    sendSuccess($data, 'Profile retrieved successfully');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to load profile. Please try again.');
    }
}

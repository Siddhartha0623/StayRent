<?php
/**
 * StayRent API - Admin Verify Provider
 *
 * POST /api/admin/providers/verify.php
 *
 * Body: { "id": 1, "action": "verify" } or { "id": 1, "action": "reject" }
 *
 * Auth: Admin only
 */

require_once __DIR__ . '/../../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('admin');

$input = getJsonInput();
if ($input === null || empty($input['id']) || empty($input['action'])) {
    sendValidationErrors(['id' => 'Provider ID is required', 'action' => 'Action is required']);
}

if (!in_array($input['action'], ['verify', 'reject'])) {
    sendValidationErrors(['action' => 'Action must be verify or reject']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $stmt = $db->prepare("
        SELECT sp.*, u.id AS uid, u.full_name
        FROM service_providers sp
        JOIN users u ON u.id = sp.user_id
        WHERE sp.id = :id
    ");
    $stmt->execute([':id' => $input['id']]);
    $prov = $stmt->fetch();

    if (!$prov) {
        sendNotFound('Provider not found');
    }

    $newVerify = $input['action'] === 'verify' ? 1 : 0;
    $policeStatus = $input['action'] === 'verify' ? 'verified' : 'rejected';

    $upd = $db->prepare("
        UPDATE service_providers
        SET is_verified = :verified, police_verification_status = :police, updated_at = :now
        WHERE id = :id
    ");
    $upd->execute([':verified' => $newVerify, ':police' => $policeStatus, ':now' => $now, ':id' => $input['id']]);

    // Notify provider
    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'verification', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $prov['uid'],
        ':title'   => $input['action'] === 'verify' ? 'Provider Verified' : 'Verification Rejected',
        ':message' => $input['action'] === 'verify'
            ? 'Your provider profile has been verified. You can now receive service requests.'
            : 'Your verification has been rejected. Please update your documents and reapply.',
        ':data'    => json_encode(['provider_id' => (int) $input['id'], 'action' => $input['action']]),
        ':now'     => $now,
    ]);

    $msg = $input['action'] === 'verify' ? 'Provider verified successfully.' : 'Provider rejected successfully.';

    sendSuccess([
        'id'         => (int) $input['id'],
        'is_verified' => (bool) $newVerify,
    ], $msg);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to verify provider.');
    }
}

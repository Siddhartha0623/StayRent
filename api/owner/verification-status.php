<?php
/**
 * StayRent API - Owner Verification Status
 *
 * GET /api/owner/verification-status.php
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
        SELECT id, government_id_type, government_id_number,
               government_id_photo, ownership_proof_photo, police_verification_doc,
               police_verification_status, reviewed_by, verified_at, created_at, updated_at
        FROM owner_verifications
        WHERE user_id = :uid
        ORDER BY created_at DESC
        LIMIT 1
    ");
    $stmt->execute([':uid' => $user['id']]);
    $verification = $stmt->fetch();

    if ($verification) {
        $verification['id'] = (int) $verification['id'];
    }

    sendSuccess(['verification' => $verification]);

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to retrieve verification status.');
    }
}

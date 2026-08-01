<?php
/**
 * StayRent API - Admin Approve/Reject Property
 *
 * POST /api/admin/properties/approve.php
 *
 * Body: { "id": 1, "action": "approve" } or { "id": 1, "action": "reject" }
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
    sendValidationErrors(['id' => 'Property ID is required', 'action' => 'Action (approve/reject) is required']);
}

if (!in_array($input['action'], ['approve', 'reject'])) {
    sendValidationErrors(['action' => 'Action must be approve or reject']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $stmt = $db->prepare("SELECT * FROM properties WHERE id = :id");
    $stmt->execute([':id' => $input['id']]);
    $prop = $stmt->fetch();

    if (!$prop) {
        sendNotFound('Property not found');
    }

    $newStatus = $input['action'] === 'approve' ? 'active' : 'inactive';

    $upd = $db->prepare("UPDATE properties SET status = :status, updated_at = :now WHERE id = :id");
    $upd->execute([':status' => $newStatus, ':now' => $now, ':id' => $input['id']]);

    // Notify owner
    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'property', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $prop['owner_id'],
        ':title'   => $input['action'] === 'approve' ? 'Property Approved' : 'Property Rejected',
        ':message' => $input['action'] === 'approve'
            ? "Your property \"{$prop['title']}\" has been approved and is now live."
            : "Your property \"{$prop['title']}\" has been rejected by admin.",
        ':data'    => json_encode(['property_id' => (int) $input['id'], 'action' => $input['action']]),
        ':now'     => $now,
    ]);

    sendSuccess([
        'id'     => (int) $input['id'],
        'status' => $newStatus,
    ], "Property {$input['action']}d successfully.");

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to process property.');
    }
}

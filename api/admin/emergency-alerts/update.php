<?php
/**
 * StayRent API - Admin Update Emergency Alert
 *
 * POST /api/admin/emergency-alerts/update.php
 *
 * Body: { "id": 1, "status": "acknowledged" } or { "id": 1, "status": "resolved" }
 *
 * Auth: Admin only
 */

require_once __DIR__ . '/../../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('admin');

$input = getJsonInput();
if ($input === null || empty($input['id']) || empty($input['status'])) {
    sendValidationErrors(['id' => 'Alert ID is required', 'status' => 'Status is required']);
}

if (!in_array($input['status'], ['acknowledged', 'resolved'])) {
    sendValidationErrors(['status' => 'Status must be acknowledged or resolved']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $stmt = $db->prepare("SELECT * FROM emergency_alerts WHERE id = :id");
    $stmt->execute([':id' => $input['id']]);
    $alert = $stmt->fetch();

    if (!$alert) {
        sendNotFound('Alert not found');
    }

    $updates = ['status = :status'];
    $params = [':status' => $input['status'], ':id' => $input['id']];

    if ($input['status'] === 'resolved') {
        $updates[] = 'resolved_at = :resolved_at';
        $params[':resolved_at'] = $now;
    }

    $sql = "UPDATE emergency_alerts SET " . implode(', ', $updates) . " WHERE id = :id";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    // Notify user
    $notifStmt = $db->prepare("
        INSERT INTO notifications (user_id, title, message, type, data, created_at)
        VALUES (:uid, :title, :message, 'emergency', :data, :now)
    ");
    $notifStmt->execute([
        ':uid'     => $alert['user_id'],
        ':title'   => $input['status'] === 'acknowledged' ? 'Emergency Acknowledged' : 'Emergency Resolved',
        ':message' => $input['status'] === 'acknowledged'
            ? 'Your emergency alert has been acknowledged by authorities.'
            : 'Your emergency alert has been resolved.',
        ':data'    => json_encode(['alert_id' => (int) $input['id'], 'status' => $input['status']]),
        ':now'     => $now,
    ]);

    sendSuccess(['id' => (int) $input['id'], 'status' => $input['status']], "Emergency alert {$input['status']}.");

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to update alert.');
    }
}

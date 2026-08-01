<?php
/**
 * StayRent API - Admin Update Complaint
 *
 * POST /api/admin/complaints/update.php
 *
 * Body: { "id": 1, "status": "resolved", "admin_remarks": "Issue fixed" }
 *
 * Auth: Admin only
 */

require_once __DIR__ . '/../../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::requireRole('admin');

$input = getJsonInput();
if ($input === null || empty($input['id'])) {
    sendValidationErrors(['id' => 'Complaint ID is required']);
}

if (!empty($input['status']) && !in_array($input['status'], ['open', 'in_review', 'resolved', 'closed'])) {
    sendValidationErrors(['status' => 'Invalid status']);
}

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $stmt = $db->prepare("SELECT * FROM complaints WHERE id = :id");
    $stmt->execute([':id' => $input['id']]);
    $comp = $stmt->fetch();

    if (!$comp) {
        sendNotFound('Complaint not found');
    }

    $updates = ['updated_at = :updated_at'];
    $params = [':updated_at' => $now, ':id' => $input['id']];

    if (!empty($input['status'])) {
        $updates[] = 'status = :status';
        $params[':status'] = $input['status'];
    }
    if (array_key_exists('admin_remarks', $input)) {
        $updates[] = 'admin_remarks = :remarks';
        $params[':remarks'] = $input['admin_remarks'];
    }
    if (!empty($input['status']) && in_array($input['status'], ['resolved', 'closed'])) {
        $updates[] = 'resolved_by = :admin_id';
        $updates[] = 'resolved_at = :resolved_at';
        $params[':admin_id'] = $user['id'];
        $params[':resolved_at'] = $now;
    }

    $sql = "UPDATE complaints SET " . implode(', ', $updates) . " WHERE id = :id";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    // Notify user
    if (!empty($input['status'])) {
        $notifStmt = $db->prepare("
            INSERT INTO notifications (user_id, title, message, type, data, created_at)
            VALUES (:uid, :title, :message, 'complaint', :data, :now)
        ");
        $notifStmt->execute([
            ':uid'     => $comp['user_id'],
            ':title'   => 'Complaint Updated',
            ':message' => "Your complaint \"{$comp['subject']}\" has been updated to: {$input['status']}." . ($input['admin_remarks'] ?? ''),
            ':data'    => json_encode(['complaint_id' => (int) $input['id'], 'status' => $input['status']]),
            ':now'     => $now,
        ]);
    }

    sendSuccess(['id' => (int) $input['id'], 'status' => $input['status'] ?? $comp['status']], 'Complaint updated.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to update complaint.');
    }
}

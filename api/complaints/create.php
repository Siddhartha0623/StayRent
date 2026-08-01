<?php
/**
 * StayRent API - Create Complaint
 *
 * POST /api/complaints/create.php
 *
 * Body: { "target_type": "property", "target_id": 1, "subject": "Noise issue", "description": "..." }
 *
 * Auth: Any authenticated user
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$user = Auth::authenticate();

$input = getJsonInput();
if ($input === null) {
    sendError('Invalid JSON body');
}

$errors = [];
if (empty($input['subject'])) $errors['subject'] = 'Subject is required';
if (empty($input['description'])) $errors['description'] = 'Description is required';

if (!empty($errors)) {
    sendValidationErrors($errors);
}

$validTypes = ['property', 'booking', 'service', 'user', 'other'];
$targetType = in_array($input['target_type'] ?? '', $validTypes) ? $input['target_type'] : 'other';

try {
    $db = db();
    $now = date('Y-m-d H:i:s');

    $stmt = $db->prepare("
        INSERT INTO complaints (user_id, target_type, target_id, subject, description, status, created_at, updated_at)
        VALUES (:uid, :target_type, :target_id, :subject, :description, 'open', :created_at, :updated_at)
    ");
    $stmt->execute([
        ':uid'          => $user['id'],
        ':target_type'  => $targetType,
        ':target_id'    => $input['target_id'] ?? null,
        ':subject'      => $input['subject'],
        ':description'  => $input['description'],
        ':created_at'   => $now,
        ':updated_at'   => $now,
    ]);

    $complaintId = (int) $db->lastInsertId();

    sendCreated([
        'id'     => $complaintId,
        'status' => 'open',
    ], 'Complaint submitted successfully. We will review it shortly.');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to submit complaint.');
    }
}

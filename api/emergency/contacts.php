<?php
/**
 * StayRent API - Emergency Contacts
 *
 * GET    /api/emergency/contacts.php          List contacts
 * POST   /api/emergency/contacts.php          Add contact
 * DELETE /api/emergency/contacts.php?id=1     Delete contact
 *
 * Auth: Any authenticated user
 */

require_once __DIR__ . '/../bootstrap.php';

$user = Auth::authenticate();
$method = $_SERVER['REQUEST_METHOD'];

try {
    $db = db();

    if ($method === 'GET') {
        $stmt = $db->prepare("
            SELECT id, user_id, name, phone, relationship, is_primary, created_at
            FROM emergency_contacts
            WHERE user_id = :uid
            ORDER BY is_primary DESC, created_at DESC
        ");
        $stmt->execute([':uid' => $user['id']]);
        $rows = $stmt->fetchAll();

        $items = array_map(function ($c) {
            return [
                'id'           => (int) $c['id'],
                'user_id'      => (int) $c['user_id'],
                'name'         => $c['name'],
                'phone'        => $c['phone'],
                'relationship' => $c['relationship'],
                'is_primary'   => (bool) $c['is_primary'],
                'created_at'   => $c['created_at'],
            ];
        }, $rows);

        sendSuccess(['items' => $items]);

    } elseif ($method === 'POST') {
        $input = getJsonInput();

        $name         = trim((string) ($input['name'] ?? ''));
        $phone        = trim((string) ($input['phone'] ?? ''));
        $relationship = trim((string) ($input['relationship'] ?? ''));

        $errors = [];
        if ($name === '') {
            $errors['name'] = 'Name is required';
        }
        if ($phone === '') {
            $errors['phone'] = 'Phone is required';
        } elseif (!preg_match('/^[0-9+\-\s()]{7,15}$/', $phone)) {
            $errors['phone'] = 'Please enter a valid phone number';
        }
        if ($relationship === '') {
            $errors['relationship'] = 'Relationship is required';
        }

        if (!empty($errors)) {
            sendValidationErrors($errors);
        }

        $now = date('Y-m-d H:i:s');

        $stmt = $db->prepare("
            INSERT INTO emergency_contacts (user_id, name, phone, relationship, is_primary, created_at)
            VALUES (:uid, :name, :phone, :rel, :primary, :now)
        ");
        $stmt->execute([
            ':uid'      => $user['id'],
            ':name'     => sanitize($name),
            ':phone'    => sanitize($phone),
            ':rel'      => sanitize($relationship),
            ':primary'  => !empty($input['is_primary']) ? 1 : 0,
            ':now'      => $now,
        ]);

        $contactId = (int) $db->lastInsertId();

        sendCreated([
            'id' => $contactId,
        ], 'Emergency contact added successfully');

    } elseif ($method === 'DELETE') {
        $input = getJsonInput();
        $id = isset($input['id']) ? (int) $input['id'] : 0;

        if ($id <= 0) {
            sendError('Contact id is required');
        }

        // Verify ownership
        $check = $db->prepare("SELECT id FROM emergency_contacts WHERE id = :id AND user_id = :uid LIMIT 1");
        $check->execute([':id' => $id, ':uid' => $user['id']]);
        if (!$check->fetch()) {
            sendNotFound('Contact not found');
        }

        $del = $db->prepare("DELETE FROM emergency_contacts WHERE id = :id AND user_id = :uid");
        $del->execute([':id' => $id, ':uid' => $user['id']]);

        sendNoContent('Emergency contact deleted successfully');

    } else {
        sendError('Method not allowed', 405);
    }

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Failed to manage emergency contacts.');
    }
}

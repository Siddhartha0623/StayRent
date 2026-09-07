<?php
/**
 * StayRent API - Public Contact Form
 *
 * POST /api/contact.php
 *
 * Body: { "name": "...", "email": "...", "phone": "...", "subject": "...", "message": "..." }
 *
 * Auth: None (public). Rate limited to 5 submissions per IP per hour.
 */

require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

rateLimit('contact', 5, 3600);

$input = getJsonInput();
if (empty($input)) {
    sendError('Invalid JSON body');
}

$name    = trim($input['name'] ?? '');
$email   = strtolower(trim($input['email'] ?? ''));
$phone   = trim($input['phone'] ?? '');
$subject = trim($input['subject'] ?? '');
$message = trim($input['message'] ?? '');

$errors = [];
if ($name === '' || mb_strlen($name) < 2) {
    $errors['name'] = 'Please enter your full name';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Please enter a valid email address';
}
if ($subject === '') {
    $errors['subject'] = 'Subject is required';
}
if ($message === '' || mb_strlen($message) < 10) {
    $errors['message'] = 'Message must be at least 10 characters';
}
if ($phone !== '' && !preg_match('/^[0-9+\-\s]{7,20}$/', $phone)) {
    $errors['phone'] = 'Please enter a valid phone number';
}

if (!empty($errors)) {
    sendValidationErrors($errors);
}

try {
    $db = db();
    $stmt = $db->prepare("
        INSERT INTO contact_messages (name, email, phone, subject, message, status, ip_address, created_at)
        VALUES (:name, :email, :phone, :subject, :message, 'unread', :ip, NOW())
    ");
    $stmt->execute([
        ':name'    => $name,
        ':email'   => $email,
        ':phone'   => $phone !== '' ? $phone : null,
        ':subject' => $subject,
        ':message' => $message,
        ':ip'      => $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? null,
    ]);

    sendSuccess(['id' => (int) $db->lastInsertId()], 'Message sent successfully', 201);
} catch (Exception $e) {
    if (defined('APP_DEBUG') && APP_DEBUG) {
        sendServerError('Failed to save message: ' . $e->getMessage());
    }
    sendServerError('Failed to save message');
}

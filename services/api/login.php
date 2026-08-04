<?php
/**
 * StayRent Service Provider Portal - Login API
 *
 * POST /services/api/login.php
 * Body (JSON or form): { email, password }
 * On success creates a portal session and returns the provider user.
 */

require_once __DIR__ . '/../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    $raw = $_POST;
}

$email    = trim($raw['email'] ?? '');
$password = (string) ($raw['password'] ?? '');

if ($email === '' || $password === '') {
    sendError('Email and password are required', 422);
}

try {
    $stmt = db()->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        sendError('Invalid email or password', 401);
    }

    $role = $user['role'];
    if ($role !== 'service_provider' && $role !== 'service') {
        sendError('This account is not a service provider.', 403);
    }

    if (!(int) $user['is_active']) {
        sendError('Your account has been suspended. Contact support.', 403);
    }

    $provStmt = db()->prepare("SELECT id FROM service_providers WHERE user_id = :uid LIMIT 1");
    $provStmt->execute([':uid' => $user['id']]);
    if (!$provStmt->fetch()) {
        sendError('Provider profile not set up yet. Please contact support.', 403);
    }

    // Establish portal session
    $_SESSION['svc_user'] = [
        'id'            => (int) $user['id'],
        'email'         => $user['email'],
        'full_name'     => $user['full_name'],
        'phone'         => $user['phone'],
        'role'          => $role,
        'profile_photo' => $user['profile_photo'],
        'city'          => $user['city'],
        'state'         => $user['state'],
    ];
    $_SESSION['svc_login_time'] = time();
    session_regenerate_id(true);

    $touch = db()->prepare("UPDATE users SET last_login_at = NOW() WHERE id = :uid");
    $touch->execute([':uid' => $user['id']]);

    sendSuccess([
        'user'          => $_SESSION['svc_user'],
        'redirect'      => '/services/dashboard.php',
    ], 'Login successful');

} catch (PDOException $e) {
    sendError('Login failed. Please try again.', 500);
}

<?php
/**
 * StayRent API - User Login
 *
 * POST /api/auth/login.php
 *
 * Body (JSON):
 *   {
 *     "email": "rahul@gmail.com",
 *     "password": "Secret@123"
 *   }
 *
 * Response (200):
 *   {
 *     "success": true,
 *     "message": "Login successful",
 *     "data": {
 *       "token": "eyJhbGciOi...",
 *       "user": { "id": 2, "full_name": "Rahul Sharma", "role": "student", ... }
 *     }
 *   }
 */

require_once __DIR__ . '/../bootstrap.php';

// Only POST allowed
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

// Rate limit: 5 login attempts per 15 minutes per IP
rateLimit('login', 5, 900);

// ─── Get Input ──────────────────────────────────────────────
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (str_contains($contentType, 'application/json')) {
    $input = getJsonInput();
} else {
    $input = $_POST; // Don't sanitize login credentials
}

$email    = trim($input['email'] ?? '');
$password = $input['password'] ?? '';

// ─── Validate ───────────────────────────────────────────────
$errors = validateLogin($input);
if (!empty($errors)) {
    sendValidationErrors($errors);
}

// ─── Database ───────────────────────────────────────────────
try {
    $db = db();

    // Find user by email
    $stmt = $db->prepare("
        SELECT id, uuid, full_name, email, phone, role, profile_photo,
               is_verified, is_active, password_hash, created_at
        FROM users
        WHERE email = :email
        LIMIT 1
    ");
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    // Verify user exists
    if (!$user) {
        sendError('Invalid email or password', 401);
    }

    // Verify password
    if (!password_verify($password, $user['password_hash'])) {
        sendError('Invalid email or password', 401);
    }

    // Check if account is active
    if (!$user['is_active']) {
        sendError('Your account has been suspended. Please contact support.', 403);
    }

    // ─── Generate JWT Token ─────────────────────────────────
    $token = generateJwtToken((int) $user['id'], $user['role']);

    // ─── Store token in database ────────────────────────────
    $now = date('Y-m-d H:i:s');
    $tokenStmt = $db->prepare("
        INSERT INTO jwt_tokens (user_id, token, device_info, expires_at, created_at)
        VALUES (:user_id, :token, :device, :expires, :now)
    ");
    $tokenStmt->execute([
        ':user_id' => $user['id'],
        ':token'   => $token,
        ':device'  => $input['device_info'] ?? 'unknown',
        ':expires' => date('Y-m-d H:i:s', time() + JWT_EXPIRY),
        ':now'     => $now,
    ]);

    // ─── Update last login time ─────────────────────────────
    $updateStmt = $db->prepare("UPDATE users SET last_login_at = :now WHERE id = :id");
    $updateStmt->execute([':now' => $now, ':id' => $user['id']]);

    // ─── Set HttpOnly auth cookie for same-origin web clients ──
    setcookie('stayrent_token', $token, [
        'expires'  => time() + JWT_EXPIRY,
        'path'     => '/',
        'secure'   => (APP_ENV === 'production'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    // ─── Build response (remove password hash) ──────────────
    unset($user['password_hash']);
    $user['is_verified'] = (bool) $user['is_verified'];
    $user['is_active']   = (bool) $user['is_active'];

    sendSuccess([
        'token' => $token,
        'user'  => $user,
    ], 'Login successful');

} catch (PDOException $e) {
    if (APP_DEBUG) {
        sendServerError('Database error: ' . $e->getMessage());
    } else {
        sendServerError('Login failed. Please try again.');
    }
}

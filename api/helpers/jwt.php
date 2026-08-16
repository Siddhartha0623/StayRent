<?php
/**
 * StayRent API - JWT Token Handler
 *
 * HMAC-SHA256 based JSON Web Tokens.
 * - Generate token on login/register
 * - Validate token on every protected request
 * - Extract user info from token
 *
 * Token payload:
 *   { "user_id": int, "role": string, "iat": int, "exp": int, "iss": string }
 */

/**
 * Generate a JWT token for a user.
 *
 * @param int    $userId
 * @param string $role
 * @return string  The encoded JWT token
 */
function generateJwtToken(int $userId, string $role): string
{
    $header = base64UrlEncode(json_encode([
        'typ' => 'JWT',
        'alg' => 'HS256',
    ]));

    $now = time();
    $payload = base64UrlEncode(json_encode([
        'user_id' => $userId,
        'role'    => $role,
        'iat'     => $now,
        'exp'     => $now + JWT_EXPIRY,
        'iss'     => JWT_ISSUER,
    ]));

    $signature = base64UrlEncode(
        hash_hmac('sha256', "{$header}.{$payload}", JWT_SECRET, true)
    );

    return "{$header}.{$payload}.{$signature}";
}

/**
 * Validate and decode a JWT token.
 *
 * @param string $token
 * @return array|null  Decoded payload or null if invalid
 */
function validateJwtToken(string $token): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }

    [$header, $payload, $signature] = $parts;

    // Verify signature
    $expectedSig = base64UrlEncode(
        hash_hmac('sha256', "{$header}.{$payload}", JWT_SECRET, true)
    );

    if (!hash_equals($expectedSig, $signature)) {
        return null;
    }

    // Decode payload
    $data = json_decode(base64UrlDecode($payload), true);
    if (!$data) {
        return null;
    }

    // Check expiry
    if (isset($data['exp']) && $data['exp'] < time()) {
        return null;
    }

    // Check issuer
    if (isset($data['iss']) && $data['iss'] !== JWT_ISSUER) {
        return null;
    }

    return $data;
}

/**
 * Extract the JWT token from the Authorization header or the HttpOnly
 * stayrent_token cookie (set by login/register for same-origin web clients).
 * Expected header format: "Bearer {token}"
 *
 * @return string|null  The token or null if not present
 */
function getTokenFromHeader(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? '';

    if (!empty($header) && preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
        return trim($matches[1]);
    }

    if (!empty($_COOKIE['stayrent_token'])) {
        return trim($_COOKIE['stayrent_token']);
    }

    return null;
}

/**
 * Get the current authenticated user from the JWT token.
 * Returns the decoded payload with user_id and role.
 *
 * @return array|null  ['user_id' => int, 'role' => string, ...] or null
 */
function getAuthUser(): ?array
{
    $token = getTokenFromHeader();
    if (!$token) {
        return null;
    }
    return validateJwtToken($token);
}

/**
 * Require authentication — send 401 if not authenticated.
 * Returns the decoded user payload on success.
 *
 * @return array  Decoded JWT payload
 */
function requireAuth(): array
{
    $user = getAuthUser();
    if (!$user) {
        sendUnauthorized('Authentication required. Please login.');
    }
    return $user;
}

/**
 * Require specific role(s) — send 403 if wrong role.
 *
 * @param string|array $roles  Allowed role(s)
 * @return array               Decoded JWT payload
 */
function requireRole(string|array $roles): array
{
    $user = requireAuth();

    if (is_string($roles)) {
        $roles = [$roles];
    }

    if (!in_array($user['role'], $roles, true)) {
        sendForbidden('You do not have permission to access this resource');
    }

    return $user;
}

// ─── Helper functions ───────────────────────────────────────

/**
 * Base64 URL encode (RFC 7515).
 */
function base64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * Base64 URL decode (RFC 7515).
 */
function base64UrlDecode(string $data): string
{
    return base64_decode(strtr($data, '-_', '+/'));
}

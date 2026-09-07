<?php
/**
 * StayRent API - Auth Middleware
 *
 * Central authentication and authorization layer.
 * Every protected endpoint uses one of these methods:
 *
 *   $user = Auth::authenticate();           // any logged-in user
 *   $user = Auth::requireRole('student');   // student only
 *   $user = Auth::requireRole(['owner', 'admin']);  // owner or admin
 *   $user = Auth::optionalAuth();           // nullable — null if not logged in
 *
 * After calling any of the above, you can also use:
 *   Auth::getUserId();   // int
 *   Auth::getRole();     // string
 *   Auth::getUser();     // full user array
 */

class Auth
{
    private static ?array $currentUser = null;
    private static bool $fetchedFromDb = false;

    /**
     * Require authentication — any active user.
     * Extracts JWT, validates signature/expiry, checks token not revoked,
     * loads full user record from DB.
     *
     * @return array  Full user row from users table
     */
    public static function authenticate(): array
    {
        $token = getTokenFromHeader();

        if (!$token) {
            sendUnauthorized('Authentication required. Please login.');
        }

        $payload = validateJwtToken($token);
        if (!$payload) {
            sendUnauthorized('Invalid or expired token. Please login again.');
        }

        // Check if token has been revoked in database
        if (self::isTokenRevoked($token)) {
            sendUnauthorized('Token has been revoked. Please login again.');
        }

        $userId = (int) $payload['user_id'];
        $user = self::loadUser($userId);

        if (!$user) {
            sendUnauthorized('User account not found.');
        }

        if (!$user['is_active']) {
            sendForbidden('Your account has been suspended. Please contact support.');
        }

        self::$currentUser = $user;
        self::$fetchedFromDb = true;

        return $user;
    }

    /**
     * Require specific role(s) — sends 403 if user role doesn't match.
     *
     * @param string|array $roles  One or more allowed roles
     * @return array               Full user row
     */
    public static function requireRole(string|array $roles): array
    {
        $user = self::authenticate();

        if (is_string($roles)) {
            $roles = [$roles];
        }

        if (!in_array($user['role'], $roles, true)) {
            sendForbidden('You do not have permission to perform this action.');
        }

        return $user;
    }

    /**
     * Optional authentication — returns null if not logged in.
     * Useful for endpoints that behave differently for guests vs users.
     *
     * @return array|null  Full user row or null
     */
    public static function optionalAuth(): ?array
    {
        $token = getTokenFromHeader();

        if (!$token) {
            return null;
        }

        $payload = validateJwtToken($token);
        if (!$payload) {
            return null;
        }

        // Check if token has been revoked
        if (self::isTokenRevoked($token)) {
            return null;
        }

        $userId = (int) $payload['user_id'];
        $user = self::loadUser($userId);

        if (!$user || !$user['is_active']) {
            return null;
        }

        self::$currentUser = $user;
        self::$fetchedFromDb = true;

        return $user;
    }

    /**
     * Get the current authenticated user (requires prior authenticate/requireRole/optionalAuth call).
     *
     * @return array|null  Full user row or null
     */
    public static function getUser(): ?array
    {
        return self::$currentUser;
    }

    /**
     * Get current user's ID (requires prior auth call).
     *
     * @return int
     */
    public static function getUserId(): int
    {
        if (!self::$currentUser) {
            sendUnauthorized('Authentication required.');
        }
        return (int) self::$currentUser['id'];
    }

    /**
     * Get current user's role (requires prior auth call).
     *
     * @return string
     */
    public static function getRole(): string
    {
        if (!self::$currentUser) {
            sendUnauthorized('Authentication required.');
        }
        return self::$currentUser['role'];
    }

    /**
     * Load full user record from database.
     *
     * @param int $userId
     * @return array|null  User row or null
     */
    private static function loadUser(int $userId): ?array
    {
        try {
            $db = db();
            $stmt = $db->prepare("
                SELECT id, uuid, full_name, email, phone, role, profile_photo,
                       location, city, area, pincode, state, latitude, longitude,
                       is_verified, is_active, last_login_at, created_at
                FROM users
                WHERE id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $userId]);
            $user = $stmt->fetch();

            if ($user) {
                $user['is_verified'] = (bool) $user['is_verified'];
                $user['is_active']   = (bool) $user['is_active'];
            }

            return $user;
        } catch (PDOException $e) {
            return null;
        }
    }

    /**
     * Check if a token has been revoked in the jwt_tokens table.
     *
     * @param string $token
     * @return bool  true if revoked, false if still valid
     */
    private static function isTokenRevoked(string $token): bool
    {
        try {
            $db = db();
            $stmt = $db->prepare("
                SELECT id FROM jwt_tokens
                WHERE token = :token AND is_revoked = TRUE
                LIMIT 1
            ");
            $stmt->execute([':token' => $token]);
            return $stmt->fetch() !== false;
        } catch (PDOException $e) {
            return false;
        }
    }
}

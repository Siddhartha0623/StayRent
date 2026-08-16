<?php
/**
 * StayRent API - Rate Limiting Middleware
 *
 * File-based rate limiter. No external dependencies.
 * Uses temp files for tracking — works on any PHP host.
 *
 * Usage:
 *   rateLimit('login', 5, 900);      // 5 attempts per 15 min
 *   rateLimit('register', 3, 3600);  // 3 per hour
 *   rateLimit('password_change', 3, 3600);
 *   rateLimit('global', 60, 60);     // 60 requests per minute (general)
 */

/**
 * Apply rate limiting. Sends 429 Too Many Requests if exceeded.
 *
 * @param string $key       Unique identifier (e.g., 'login', 'register', 'global')
 * @param int    $maxAttempts  Maximum allowed attempts
 * @param int    $windowSecs   Time window in seconds
 * @param string $scope     Scope: 'ip' (per IP), 'user' (per user+IP), 'key' (per key+IP)
 */
function rateLimit(string $key, int $maxAttempts = 60, int $windowSecs = 60, string $scope = 'ip'): void
{
    // Client-supplied X-Forwarded-For is spoofable, so proxy headers are only
    // trusted when TRUST_PROXY=1 is explicitly set (i.e. we know a reverse
    // proxy strips the header before forwarding). Otherwise use the socket
    // peer address, which cannot be forged by the client.
    if (env('TRUST_PROXY', false)) {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR']
            ?? $_SERVER['HTTP_X_REAL_IP']
            ?? $_SERVER['REMOTE_ADDR']
            ?? '0.0.0.0';
    } else {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    // Normalize IP (take first if comma-separated)
    if (str_contains($ip, ',')) {
        $ip = trim(explode(',', $ip)[0]);
    }

    // ─── Development bypass ───────────────────────────────────
    // Never block localhost during development. Production keeps
    // strict rate limiting (APP_ENV = production).
    $isLocalhost = in_array($ip, ['127.0.0.1', '::1', '::ffff:127.0.0.1', 'localhost'], true);
    if ($isLocalhost && defined('APP_ENV') && APP_ENV === 'development') {
        return;
    }

    $userId = null;
    if ($scope === 'user' && isset($_SESSION['admin_id'])) {
        $userId = $_SESSION['admin_id'];
    }

    // Build unique identifier
    $identifier = $key . '_' . $ip;
    if ($userId !== null) {
        $identifier .= '_u' . $userId;
    }

    // Rate limit directory
    $rlDir = sys_get_temp_dir() . '/stayrent_rl';
    if (!is_dir($rlDir)) {
        mkdir($rlDir, 0700, true);
    }

    $hash = md5($identifier);
    $file = $rlDir . '/' . $hash;
    $now = time();

    $attempts = [];
    if (file_exists($file)) {
        $data = file_get_contents($file);
        $attempts = json_decode($data, true) ?? [];
    }

    // Remove expired entries
    $attempts = array_filter($attempts, fn($ts) => $ts > $now - $windowSecs);
    $attempts = array_values($attempts);

    if (count($attempts) >= $maxAttempts) {
        $retryAfter = $attempts[0] + $windowSecs - $now;
        header("Retry-After: {$retryAfter}");
        header("X-RateLimit-Limit: {$maxAttempts}");
        header("X-RateLimit-Remaining: 0");
        header("X-RateLimit-Reset: " . ($attempts[0] + $windowSecs));
        sendError('Too many requests. Please try again later.', 429);
    }

    // Record this attempt
    $attempts[] = $now;
    file_put_contents($file, json_encode($attempts), LOCK_EX);

    // Set informative headers
    $remaining = $maxAttempts - count($attempts);
    header("X-RateLimit-Limit: {$maxAttempts}");
    header("X-RateLimit-Remaining: {$remaining}");
    header("X-RateLimit-Reset: " . ($now + $windowSecs));
}

/**
 * Clean up expired rate limit files (call periodically or via cron).
 */
function rateLimitCleanup(): void
{
    $rlDir = sys_get_temp_dir() . '/stayrent_rl';
    if (!is_dir($rlDir)) {
        return;
    }
    $files = glob($rlDir . '/*');
    $now = time();
    foreach ($files as $file) {
        $data = file_get_contents($file);
        $attempts = json_decode($data, true) ?? [];
        $valid = array_filter($attempts, fn($ts) => $ts > $now - 3600);
        if (empty($valid)) {
            unlink($file);
        }
    }
}

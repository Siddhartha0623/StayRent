<?php
/**
 * StayRent API - Environment Loader
 *
 * Loads .env file and populates getenv(), $_ENV, $_SERVER.
 * Simple parser — no external dependencies.
 */

if (!function_exists('env')) {
    /**
     * Get an environment variable, with optional default.
     */
    function env(string $key, mixed $default = null): mixed
    {
        $value = getenv($key);
        if ($value === false) {
            return $default;
        }
        // Trim quotes
        $value = trim($value, '"\'');
        // Type coercion
        if ($value === 'true')  return true;
        if ($value === 'false') return false;
        if ($value === 'null')  return null;
        if (is_numeric($value)) {
            return str_contains($value, '.') ? (float) $value : (int) $value;
        }
        return $value;
    }
}

// Load .env file if it exists (don't overwrite existing env vars)
$envFile = dirname(__DIR__, 2) . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        // Skip comments and empty lines
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        // Parse KEY=VALUE
        if (str_contains($line, '=')) {
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            // Only set if not already in environment (allows system env to override)
            if (getenv($key) === false) {
                putenv("{$key}={$value}");
            }
        }
    }
}

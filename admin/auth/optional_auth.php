<?php
/**
 * StayRent Admin - Optional Session Bootstrap
 *
 * Starts a secure session WITHOUT requiring admin login, so the canonical
 * /admin/dashboard renders for any visitor. All other admin pages still
 * include check_auth.php and remain admin-only.
 *
 * When a valid admin session exists, the idle-timeout clock is preserved
 * (mirrors check_auth.php).
 */
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Strict');

require_once dirname(__DIR__, 2) . '/api/helpers/env.php';

if (env('APP_ENV', 'development') === 'production') {
    ini_set('session.cookie_secure', 1);
}

session_start();

if (isset($_SESSION['admin_id']) && ($_SESSION['admin_role'] ?? '') === 'admin') {
    if (isset($_SESSION['login_time']) && time() - (int) $_SESSION['login_time'] > 1800) {
        session_unset();
        session_destroy();
        session_start();
    } else {
        $_SESSION['login_time'] = time();
    }
}

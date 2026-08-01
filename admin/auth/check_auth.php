<?php
// Configure session security before session_start()
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Strict');

require_once dirname(__DIR__, 2) . '/api/helpers/env.php';

if (env('APP_ENV', 'development') === 'production') {
    ini_set('session.cookie_secure', 1);
}

session_start();

// Enforce session idle timeout (30 minutes)
if (isset($_SESSION['login_time']) && time() - $_SESSION['login_time'] > 1800) {
    session_unset();
    session_destroy();
    header('Location: /admin/auth/login.php?timeout=1');
    exit;
}

if (!isset($_SESSION['admin_id']) || !isset($_SESSION['admin_role']) || $_SESSION['admin_role'] !== 'admin') {
    header('Location: /admin/auth/login.php');
    exit;
}

// Refresh login time on each page load
$_SESSION['login_time'] = time();

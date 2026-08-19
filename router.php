<?php
/**
 * StayRent Router - Serves website + API + Admin from one PHP built-in server
 * Usage: php -S 0.0.0.0:8000 D:\StayRent\router.php
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

/**
 * Send a redirect response (legacy URL forwarders use 301).
 */
function sr_redirect(string $url, int $code = 301): void
{
    http_response_code($code);
    header('Location: ' . $url);
    exit;
}

// ─── Canonical role dashboard routes (single source of truth) ───
if ($uri === '/student/dashboard') {
    $_SERVER['SCRIPT_NAME'] = '/student/dashboard.php';
    chdir(__DIR__ . '/website');
    return require __DIR__ . '/website/student/dashboard.php';
}
if ($uri === '/owner/dashboard') {
    $_SERVER['SCRIPT_NAME'] = '/dashboard.php';
    chdir(__DIR__ . '/website');
    return require __DIR__ . '/website/dashboard.php';
}
if ($uri === '/service/dashboard') {
    $_SERVER['SCRIPT_NAME'] = '/services/dashboard.php';
    chdir(__DIR__ . '/services');
    return require __DIR__ . '/services/dashboard.php';
}
if ($uri === '/admin/dashboard') {
    $_SERVER['SCRIPT_NAME'] = '/admin/index.php';
    return require __DIR__ . '/admin/index.php';
}

// ─── Legacy URL redirects (old bookmarks/links keep working) ───
if ($uri === '/dashboard.php') {
    sr_redirect('/owner/dashboard');
}
if ($uri === '/services/dashboard.php') {
    sr_redirect('/service/dashboard');
}
if ($uri === '/services' || $uri === '/services/') {
    sr_redirect('/service/dashboard');
}
if ($uri === '/admin' || $uri === '/admin/') {
    sr_redirect('/admin/dashboard');
}

// ─── Password reset pages ────────────────────────────────
if ($uri === '/forgot-password') {
    chdir(__DIR__ . '/website');
    return require __DIR__ . '/website/forgot-password.php';
}
if ($uri === '/reset-password') {
    chdir(__DIR__ . '/website');
    return require __DIR__ . '/website/reset-password.php';
}

// Path-style property image routes:
//   /api/properties/{id}/images           -> api/properties/images.php?id={id}
//   /api/properties/{id}/images/{imageId} -> api/properties/images.php?id={id}&imageId={imageId}
if (preg_match('#^/api/properties/(\d+)/images(?:/(\d+))?$#', $uri, $m)) {
    $_GET['id'] = $m[1];
    if (isset($m[2]) && $m[2] !== '') {
        $_GET['imageId'] = $m[2];
    }
    $_SERVER['SCRIPT_NAME'] = '/api/properties/images.php';
    return require __DIR__ . '/api/properties/images.php';
}

// API routes — serve from api/ folder
if (preg_match('#^/api(/.*)$#', $uri, $matches)) {
    $file = __DIR__ . '/api' . $matches[1];
    if (is_file($file)) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mimeTypes = [
            'php'  => 'text/html',
            'json' => 'application/json',
            'css'  => 'text/css',
            'js'   => 'application/javascript',
            'png'  => 'image/png',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif'  => 'image/gif',
            'svg'  => 'image/svg+xml',
            'ico'  => 'image/x-icon',
        ];
        if ($ext === 'php') {
            return false;
        }
        header('Content-Type: ' . ($mimeTypes[$ext] ?? 'application/octet-stream'));
        readfile($file);
        return;
    }
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'API endpoint not found']);
    return;
}

// Admin routes — serve from admin/ folder
if (preg_match('#^/admin(/.*)$#', $uri, $matches)) {
    $sub = $matches[1];
    // Extension-less rewrites that the old /admin/.htaccess handled:
    //   /admin/pages/{page}  -> pages/{page}.php
    //   /admin/api/{file}    -> api/{file}.php
    //   /admin/auth/{file}   -> auth/{file}.php
    if (preg_match('#^/pages/([a-z_]+)$#', $sub, $pm)) {
        $sub = '/pages/' . $pm[1] . '.php';
    } elseif (preg_match('#^/api/([a-z_]+)$#', $sub, $am)) {
        $sub = '/api/' . $am[1] . '.php';
    } elseif ($sub === '/auth/check') {
        $sub = '/auth/check_auth.php';
    } elseif (preg_match('#^/auth/([a-z_]+)$#', $sub, $tm)) {
        $sub = '/auth/' . $tm[1] . '.php';
    }
    $file = __DIR__ . '/admin' . $sub;
    if ($sub === '' || $sub === '/') {
        $file = __DIR__ . '/admin/index.php';
    }
    if (is_file($file)) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($ext === 'php') {
            // Run the page directly (the built-in server's static fallback
            // would only handle the *original* URI, which breaks rewrites).
            $_SERVER['SCRIPT_NAME'] = $sub;
            chdir(__DIR__ . '/admin');
            require $file;
            return;
        }
        $mimeTypes = [
            'css'  => 'text/css',
            'js'   => 'application/javascript',
            'png'  => 'image/png',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif'  => 'image/gif',
            'svg'  => 'image/svg+xml',
            'ico'  => 'image/x-icon',
            'woff' => 'font/woff',
            'woff2'=> 'font/woff2',
            'ttf'  => 'font/ttf',
        ];
        header('Content-Type: ' . ($mimeTypes[$ext] ?? 'application/octet-stream'));
        readfile($file);
        return;
    }
    http_response_code(404);
    echo 'Not Found';
    return;
}

// Services routes — serve from services/ folder (Service Provider Portal)
if (preg_match('#^/services(/.*)$#', $uri, $matches)) {
    $sub = $matches[1];
    $file = __DIR__ . '/services' . $sub;
    if ($sub === '' || $sub === '/') {
        $file = __DIR__ . '/services/dashboard.php';
    }
    if (is_file($file)) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($ext === 'php') {
            chdir(__DIR__ . '/services');
            require $file;
            return;
        }
        $mimeTypes = [
            'css'  => 'text/css',
            'js'   => 'application/javascript',
            'png'  => 'image/png',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif'  => 'image/gif',
            'svg'  => 'image/svg+xml',
            'ico'  => 'image/x-icon',
            'woff' => 'font/woff',
            'woff2'=> 'font/woff2',
            'ttf'  => 'font/ttf',
            'webp' => 'image/webp',
        ];
        header('Content-Type: ' . ($mimeTypes[$ext] ?? 'application/octet-stream'));
        header('Cache-Control: no-cache, must-revalidate');
        readfile($file);
        return;
    }
    http_response_code(404);
    echo 'Not Found';
    return;
}

// Website routes — serve from website/ folder
$websiteFile = __DIR__ . '/website' . $uri;
if ($uri === '/' || $uri === '') {
    // Role-aware root: portal sessions (provider/admin) are redirected to
    // their dashboard server-side; web customers (student/citizen/owner) are
    // handled client-side by route.js landingGuard via their JWT in localStorage.
    // Guests always get the public landing. Only KNOWN portal roles redirect —
    // a missing/invalid session role is never assumed to be a provider.
    if (isset($_COOKIE[session_name()])) {
        require_once __DIR__ . '/api/helpers/env.php';
        ini_set('session.cookie_httponly', 1);
        ini_set('session.cookie_samesite', 'Lax');
        if (env('APP_ENV', 'development') === 'production') {
            ini_set('session.cookie_secure', 1);
        }
        ini_set('session.use_strict_mode', 1);
        session_start();
        $srSvcRole = $_SESSION['svc_user']['role'] ?? '';
        $srAdmin   = $_SESSION['admin_id'] ?? null;
        if (($srSvcRole === 'service_provider' || $srSvcRole === 'service') && isset($_SESSION['svc_user'])) {
            sr_redirect('/service/dashboard');
        }
        if ($srAdmin !== null && ($_SESSION['admin_role'] ?? '') === 'admin') {
            sr_redirect('/admin/dashboard');
        }
    }
    $websiteFile = __DIR__ . '/website/index.php';
}

if (is_file($websiteFile)) {
    $ext = strtolower(pathinfo($websiteFile, PATHINFO_EXTENSION));
    if ($ext === 'php') {
        chdir(__DIR__ . '/website');
        require $websiteFile;
        return;
    }
    // Static files (CSS, JS, images, fonts)
    $mimeTypes = [
        'css'  => 'text/css',
        'js'   => 'application/javascript',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'svg'  => 'image/svg+xml',
        'ico'  => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2'=> 'font/woff2',
        'ttf'  => 'font/ttf',
        'webp' => 'image/webp',
    ];
    header('Content-Type: ' . ($mimeTypes[$ext] ?? 'application/octet-stream'));
    header('Cache-Control: no-cache, must-revalidate');
    readfile($websiteFile);
    return;
}

// Fallback to website index
$indexFile = __DIR__ . '/website/index.php';
if (is_file($indexFile)) {
    chdir(__DIR__ . '/website');
    require $indexFile;
    return;
}

http_response_code(404);
echo 'Not Found';

<?php
/**
 * StayRent Router - Serves website + API + Admin from one PHP built-in server
 * Usage: php -S 0.0.0.0:8000 D:\StayRent\router.php
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

/**
 * Safely resolve a request path inside a base directory.
 *
 * Rejects `..` traversal (raw, URL-encoded and multi-encoded), dotfiles
 * (`.env`, `.htaccess`, `.git`, ...), Windows `\` separators and NUL bytes,
 * then confirms the realpath is still inside $baseDir so symlinks cannot
 * escape either.
 *
 * @return string|null Absolute path of an existing regular file, or null.
 *                      $reason is 'forbidden' (malicious path) or 'missing'.
 */
function sr_resolve_within(string $baseDir, string $relative, ?string &$reason = null): ?string
{
    $reason = 'missing';

    if (str_contains($relative, "\0")) {
        $reason = 'forbidden';
        return null;
    }

    // Decode repeatedly so %2f, %252f and deeper nestings are all inspected.
    $decoded = $relative;
    for ($i = 0; $i < 3; $i++) {
        $next = rawurldecode($decoded);
        if ($next === $decoded) {
            break;
        }
        $decoded = $next;
        if (str_contains($decoded, "\0")) {
            $reason = 'forbidden';
            return null;
        }
    }

    // '\' is a path separator on Windows, so normalise before validating.
    $path = ltrim(str_replace('\\', '/', $decoded), '/');
    $path = rtrim($path, '/');
    if ($path === '') {
        return null;
    }

    foreach (explode('/', $path) as $segment) {
        // Rejects '..', '.' and dotfiles in one check (dot-prefixed only, so
        // legitimate names like 'photo.1.jpg' keep working).
        if ($segment === '' || $segment[0] === '.') {
            $reason = 'forbidden';
            return null;
        }
    }

    $base = realpath($baseDir);
    if ($base === false) {
        $reason = 'forbidden';
        return null;
    }

    $real = realpath($base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path));
    if ($real === false || !is_file($real)) {
        return null;
    }

    $prefix = rtrim($base, '\\/') . DIRECTORY_SEPARATOR;
    if (strncmp($real, $prefix, strlen($prefix)) !== 0) {
        $reason = 'forbidden';
        return null;
    }

    return $real;
}

/**
 * Reject a path with a generic response.
 *
 * Never echoes the requested path, the resolved path or the failure reason,
 * so a probe cannot map the filesystem or infer file existence.
 */
function sr_reject_path(string $reason, string $message, string $contentType = 'application/json'): void
{
    http_response_code($reason === 'forbidden' ? 403 : 404);
    header('Content-Type: ' . $contentType);
    if ($contentType === 'application/json') {
        echo json_encode(['success' => false, 'message' => $message]);
    } else {
        echo $message;
    }
}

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
// /services now serves the public website services page (see public routes below)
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

// ─── Public website routes (NEVER redirect to admin) ─────
$publicRoutes = [
    '/services' => '/website/services.php',
    '/about'    => '/website/pages/about.php',
    '/contact'  => '/website/pages/contact.php',
    '/privacy'  => '/website/pages/privacy.php',
    '/terms'    => '/website/pages/terms.php',
];
if (isset($publicRoutes[$uri])) {
    $file = __DIR__ . $publicRoutes[$uri];
    if (is_file($file)) {
        chdir(dirname($file));
        require $file;
        return;
    }
    http_response_code(404);
    echo 'Not Found';
    return;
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

// Static uploads (property / profile / service / food images).
// Resolved strictly inside api/uploads: traversal and dotfiles are rejected
// with 403, anything outside the upload tree is unreachable.
if (preg_match('#^/api/uploads(/.*)$#', $uri, $matches)) {
    $reason = null;
    $file = sr_resolve_within(__DIR__ . '/api/uploads', $matches[1], $reason);
    if ($file === null) {
        sr_reject_path($reason, 'Not found');
        return;
    }
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $mimeTypes = [
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'svg'  => 'image/svg+xml',
        'webp' => 'image/webp',
        'ico'  => 'image/x-icon',
        'pdf'  => 'application/pdf',
    ];
    header('Content-Type: ' . ($mimeTypes[$ext] ?? 'application/octet-stream'));
    readfile($file);
    return;
}

// API routes — serve from api/ folder
if (preg_match('#^/api(/.*)$#', $uri, $matches)) {
    $reason = null;
    $file = sr_resolve_within(__DIR__ . '/api', $matches[1], $reason);
    if ($file === null) {
        // Missing endpoints keep their original message; malicious paths get
        // the same generic body so nothing about the filesystem leaks.
        sr_reject_path($reason, $reason === 'forbidden' ? 'Not found' : 'API endpoint not found');
        return;
    }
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
    $file = null;
    if ($sub === '' || $sub === '/') {
        $file = __DIR__ . '/admin/index.php';
    } else {
        $reason = null;
        $file = sr_resolve_within(__DIR__ . '/admin', $sub, $reason);
        if ($file === null) {
            sr_reject_path($reason, 'Not Found', 'text/plain');
            return;
        }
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
    $file = null;
    if ($sub === '' || $sub === '/') {
        $file = __DIR__ . '/services/dashboard.php';
    } else {
        $reason = null;
        $file = sr_resolve_within(__DIR__ . '/services', $sub, $reason);
        if ($file === null) {
            sr_reject_path($reason, 'Not Found', 'text/plain');
            return;
        }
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

// Redirect direct /website/... file access to clean URLs
if (strpos($uri, '/website/') === 0) {
    $sub = substr($uri, 9); // strip '/website/'
    if ($sub === 'index.php' || $sub === '') {
        sr_redirect('/', 301);
    }
    // Other website files: strip the /website/ prefix and serve from root
    sr_redirect('/' . $sub, 301);
}

// Website routes — serve from website/ folder
$websiteFile = null;
if ($uri === '/' || $uri === '') {
    $websiteFile = __DIR__ . '/website/index.php';
} else {
    $reason = null;
    $websiteFile = sr_resolve_within(__DIR__ . '/website', $uri, $reason);
    if ($websiteFile === null) {
        sr_reject_path($reason, 'Not Found', 'text/plain');
        return;
    }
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

// Fallback: unknown routes return 404 instead of serving the homepage.
// This prevents any future accidental route overlap with admin/API.
http_response_code(404);
echo 'Not Found';

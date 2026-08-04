<?php
/**
 * StayRent Router - Serves website + API + Admin from one PHP built-in server
 * Usage: php -S 0.0.0.0:8000 D:\StayRent\router.php
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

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
    $file = __DIR__ . '/admin' . $sub;
    if ($sub === '' || $sub === '/') {
        $file = __DIR__ . '/admin/index.php';
    }
    if (is_file($file)) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($ext === 'php') {
            return false;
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

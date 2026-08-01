<?php
/**
 * StayRent Router - Serves website + API + Admin from one PHP built-in server
 * Usage: php -S 0.0.0.0:8000 D:\StayRent\router.php
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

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

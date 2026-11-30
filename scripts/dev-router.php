<?php
declare(strict_types=1);

// PHP's local server ignores Apache rewrite/access rules. Mirror .htaccess routing and security rules cleanly.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Block hidden/private directories & direct admin-entry.php probing (root or subpath)
if (preg_match('~^/(?:app|config|database|includes|review|scripts|storage|tests)(?:/|$)|/\.(?!well-known/)|(?:^|/)admin-entry\.php$|\.(?:sql|log|bak|md|lock)$~i', $path)) {
    http_response_code(404);
    return true;
}

// PWA manifest & root service worker
if ($path === '/manifest.webmanifest') {
    header('Content-Type: application/manifest+json; charset=UTF-8');
    header('Cache-Control: public, max-age=86400');
    readfile($root . '/manifest.webmanifest');
    return true;
}

if ($path === '/sw.js') {
    header('Content-Type: application/javascript; charset=UTF-8');
    header('Cache-Control: no-cache, must-revalidate');
    header('Service-Worker-Allowed: /');
    readfile($root . '/sw.js');
    return true;
}

// Clean Admin Routes -> admin-entry.php
if ($path === '/manage' || $path === '/manage/') {
    $_SERVER['SCRIPT_NAME'] = '/admin-entry.php';
    $_GET['page'] = ($_GET['page'] ?? '') === 'category-manage' ? 'category-manage' : 'login';
    require $root . '/admin-entry.php';
    return true;
}

if (preg_match('~^/manage/(login|logout|dashboard|account)/?$~', $path, $m)) {
    $_SERVER['SCRIPT_NAME'] = '/admin-entry.php';
    $_GET['page'] = $m[1];
    require $root . '/admin-entry.php';
    return true;
}

if (preg_match('~^/manage/scholarships/create/?$~', $path)) {
    $_SERVER['SCRIPT_NAME'] = '/admin-entry.php';
    $_GET['page'] = 'scholarship-create';
    require $root . '/admin-entry.php';
    return true;
}

if (preg_match('~^/manage/scholarships/([1-9][0-9]*)/edit/?$~', $path, $m)) {
    $_SERVER['SCRIPT_NAME'] = '/admin-entry.php';
    $_GET['page'] = 'scholarship-edit';
    $_GET['id'] = $m[1];
    require $root . '/admin-entry.php';
    return true;
}

// Clean Public Routes -> index.php / about.php
if ($path === '/' || $path === '/index.php') {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    require $root . '/index.php';
    return true;
}

if (preg_match('~^/scholarships/?$~', $path)) {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_GET['page'] = 'scholarships';
    require $root . '/index.php';
    return true;
}

if (preg_match('~^/scholarships?/([1-9][0-9]*)/?$~', $path, $m)) {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_GET['page'] = 'scholarship';
    $_GET['id'] = $m[1];
    require $root . '/index.php';
    return true;
}

if ($path === '/about' || $path === '/about/' || $path === '/about.php') {
    $_SERVER['SCRIPT_NAME'] = '/about.php';
    require $root . '/about.php';
    return true;
}

if ($path === '/offline' || $path === '/offline/') {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_GET['page'] = 'offline';
    require $root . '/index.php';
    return true;
}

// Static public assets & uploaded images
if (preg_match('~^/(?:assets/(?:fonts/(?:cairo\.css|cairo-(?:400|700|800)\.ttf|tajawal\.css|Tajawal-(?:Regular|Bold|ExtraBold)\.ttf|heritage\.css|amiri-arabic-(?:400|700)\.woff2|el-messiri-arabic-(?:500|600|700)\.woff2)|css/[\w-]+\.css|js/[\w-]+\.js|images/[\w-]+\.(?:png|jpe?g|webp))|uploads/scholarships/[a-f0-9]{32}\.(?:png|jpg|webp))$~D', $path)) {
    return false;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_GET['page'] = '__not_found__';
require $root . '/index.php';
return true;

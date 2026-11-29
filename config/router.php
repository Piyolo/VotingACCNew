<?php
// Router for the deployed runtime (Render runs `php -S ... config/router.php`,
// see the Dockerfile CMD). Real files -- PHP pages, CSS, JS, images --
// are served by the built-in server itself (return false); everything
// else gets the branded 404, which php -S would otherwise answer with
// its own bare error page.
require_once __DIR__ . '/../includes/functions.php';

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = urldecode((string) parse_url($uri, PHP_URL_PATH));
$basePath = appBasePath();
if ($basePath !== '') {
    if ($path === $basePath) {
        $path = '/';
    } elseif (str_starts_with($path, $basePath . '/')) {
        $path = substr($path, strlen($basePath));
    }
}

// Security headers: php -S never reads .htaccess, so the production
// runtime has to set the block itself. Keep in sync with .htaccess
// (Apache side) - the smoke suite pins both copies.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
// 'unsafe-inline' for scripts/styles is deliberate (inline dashboard
// scripts, no build step); cdnjs is the student dashboard's SRI-pinned
// SheetJS + Chart.js host. See .htaccess for the full rationale.
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: blob:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000');
}

// Old root URLs -> new locations (keep in sync with .htaccess).
// Production serves at the domain root, so targets are root-absolute.
$oldMap = [
    '/login.php' => '/student/login.php',
    '/logout.php' => '/student/logout.php',
    '/dashboard.php' => '/student/dashboard.php',
    '/dashboard-data.php' => '/student/dashboard-data.php',
    '/vote.php' => '/student/vote.php',
    '/draft.php' => '/student/draft.php',
    '/update-account.php' => '/student/update-account.php',
    '/change-password.php' => '/student/change-password.php',
    '/photo.php' => '/student/photo.php',
    '/icon.php' => '/student/icon.php',
    '/index.php' => '/public/index.php',
    '/landingpage.php' => '/public/landingpage.php',
    '/results.php' => '/public/results.php',
    '/404.php' => '/public/404.php',
    '/health.php' => '/public/health.php',
];
$query = (string) (parse_url($uri, PHP_URL_QUERY) ?? '');
if (isset($oldMap[$path])) {
    header('Location: ' . appUrl($oldMap[$path]) . ($query !== '' ? '?' . $query : ''), true, 302);
    return true;
}

// The app root serves index.php.
if ($path === '' || $path === '/') {
    require __DIR__ . '/../public/index.php';
    return true;
}

// The built-in server has no .htaccess, so only delegate known runtime
// files. Canonical paths keep traversal and Windows separators inside the
// same allowlist as normal URLs.
$appRoot = dirname(__DIR__);
$root = realpath($appRoot);
$file = $root && !str_contains($path, "\0") ? realpath($appRoot . $path) : false;
$relative = '';
if ($file && $root && str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
    $relative = str_replace('\\', '/', substr($file, strlen($root) + 1));
}

$segments = $relative === '' ? [] : explode('/', $relative);
$hiddenSegment = false;
foreach ($segments as $segment) {
    if (str_starts_with($segment, '.')) {
        $hiddenSegment = true;
        break;
    }
}

$extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
$staticExtensions = ['css', 'js', 'png', 'jpg', 'jpeg', 'svg', 'webp', 'gif', 'ico', 'woff', 'woff2', 'ttf', 'otf'];
$imageExtensions = ['png', 'jpg', 'jpeg', 'svg', 'webp', 'gif', 'ico'];
$runtimeRoot = $segments[0] ?? '';
$runtimeFile = false;
if ($file && is_file($file) && !$hiddenSegment) {
    if (in_array($runtimeRoot, ['public', 'student', 'admin'], true) && $extension === 'php') {
        $runtimeFile = true;
    } elseif ($runtimeRoot === 'assets' && in_array($extension, $staticExtensions, true)) {
        $runtimeFile = true;
    } elseif ($runtimeRoot === 'guide') {
        $runtimeFile = $relative === 'guide/index.php'
            || (str_starts_with($relative, 'guide/api/') && $extension === 'php')
            || (str_starts_with($relative, 'guide/assets/') && in_array($extension, $staticExtensions, true))
            || (str_starts_with($relative, 'guide/screens/') && in_array($extension, $imageExtensions, true));
    }
}
if ($runtimeFile) {
    return false;
}

// Directory URLs resolve only inside runtime roots; other directories
// still receive the branded 404 instead of a listing or source download.
if ($file && is_dir($file) && !$hiddenSegment && in_array($runtimeRoot, ['public', 'student', 'admin', 'guide'], true)) {
    if (!str_ends_with($path, '/')) {
        header('Location: ' . appUrl($relative . '/') . ($query !== '' ? '?' . $query : ''), true, 301);
        return true;
    }
    $index = $file . DIRECTORY_SEPARATOR . 'index.php';
    if (in_array($runtimeRoot, ['public', 'admin', 'guide'], true) && is_file($index)) {
        require $index;
        return true;
    }
}

http_response_code(404);
require __DIR__ . '/../public/404.php';
return true;

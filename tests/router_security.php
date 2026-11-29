<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$router = $root . '/config/router.php';
$failures = 0;
$results = [];

function checkRoute(string $name, bool $ok, string $detail = ''): void
{
    global $failures, $results;
    if ($ok) {
        $results[] = "PASS: {$name}";
        return;
    }
    $failures++;
    $results[] = "FAIL: {$name}" . ($detail !== '' ? " — {$detail}" : '');
}

function routeResult(string $uri, string $router): array
{
    $_SERVER['REQUEST_URI'] = $uri;
    $_SERVER['SCRIPT_NAME'] = '/router.php';
    http_response_code(200);
    ob_start();
    $served = (static function () use ($router) {
        return include $router;
    })();
    $html = ob_get_clean();
    return [$served, $html, http_response_code()];
}

$denied = [
    '/.env',
    '/.git/config',
    '/Dockerfile',
    '/render.yaml',
    '/README.md',
    '/database/schema.mysql.sql',
    '/database/schema.sql',
    '/tests/http_smoke.ps1',
    '/config/db.php',
    '/includes/functions.php',
    '/guide/config.php',
    '/guide/data/system.php',
    '/guide/README.md',
    '/guide/tools/qa.mjs',
    '/assets/../database/schema.mysql.sql',
    '/public/../config/db.php',
    '/%2e%2e/Dockerfile',
];

foreach ($denied as $uri) {
    [$served, $html, $status] = routeResult($uri, $router);
    checkRoute(
        "router denies {$uri}",
        $served !== false && $status === 404 && str_contains($html, "This page isn't on the ballot."),
        "served=" . var_export($served, true) . " status={$status}"
    );
}

$allowed = [
    '/public/landingpage.php',
    '/student/login.php',
    '/admin/login.php',
    '/assets/style.css',
    '/assets/logo.png',
    '/guide/index.php',
    '/guide/api/roles.php',
    '/guide/assets/tour.js',
    '/guide/screens/landingpage.webp',
];

foreach ($allowed as $uri) {
    [$served, $html] = routeResult($uri, $router);
    checkRoute("router delegates runtime file {$uri}", $served === false && $html === '');
}

echo implode("\n", $results), "\n";

if ($failures > 0) {
    fwrite(STDERR, "{$failures} router security assertion(s) failed\n");
    exit(1);
}

echo "PASS: production router exposes only runtime files\n";

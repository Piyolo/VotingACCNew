<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once dirname(__DIR__) . '/includes/functions.php';

$root = dirname(__DIR__);
$failures = 0;

function checkProjectRoute(string $name, bool $ok, string $detail = ''): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    $failures++;
    echo "FAIL: {$name}" . ($detail !== '' ? " - {$detail}" : '') . "\n";
}

$originalScript = $_SERVER['SCRIPT_NAME'] ?? null;

checkProjectRoute('shared project URL helpers exist', function_exists('appBasePath') && function_exists('appUrl'));

if (function_exists('appBasePath') && function_exists('appUrl')) {
    $cases = [
        ['/voting-app3-qoder/public/landingpage.php', '/voting-app3-qoder'],
        ['/voting-app3-qoder/student/register.php', '/voting-app3-qoder'],
        ['/voting-app3-qoder/admin/api/students.php', '/voting-app3-qoder'],
        ['/voting-app3-qoder/guide/index.php', '/voting-app3-qoder'],
        ['/voting-app3-qoder/config/router.php', '/voting-app3-qoder'],
        ['/public/index.php', ''],
        ['/router.php', ''],
    ];
    foreach ($cases as [$script, $expected]) {
        $_SERVER['SCRIPT_NAME'] = $script;
        checkProjectRoute("base path resolves {$script}", appBasePath() === $expected, var_export(appBasePath(), true));
    }
    $_SERVER['SCRIPT_NAME'] = '/voting-app3-qoder/student/register.php';
    checkProjectRoute('project URL stays inside current folder', appUrl('public/landingpage.php') === '/voting-app3-qoder/public/landingpage.php');
}

$htaccess = file_get_contents($root . '/.htaccess');
checkProjectRoute('Apache 404 points to current project', str_contains($htaccess, '/voting-app3-qoder/public/404.php'));
checkProjectRoute('Apache legacy redirects point to current project', str_contains($htaccess, '/voting-app3-qoder/student/$1.php') && str_contains($htaccess, '/voting-app3-qoder/public/$1.php'));
checkProjectRoute('Apache config has no stale app folder', !str_contains($htaccess, '/voting-app3/'));

$tour = file_get_contents($root . '/guide/assets/tour.js');
checkProjectRoute('guide defaults to project-relative root', !str_contains($tour, "'/voting-app3/'"));
$guideIndex = file_get_contents($root . '/guide/index.php');
checkProjectRoute('guide address display uses current folder', !str_contains($guideIndex, 'localhost/voting-app3/'));

if ($originalScript === null) {
    unset($_SERVER['SCRIPT_NAME']);
} else {
    $_SERVER['SCRIPT_NAME'] = $originalScript;
}

if ($failures > 0) {
    fwrite(STDERR, "{$failures} project route assertion(s) failed\n");
    exit(1);
}

echo "All project route assertions passed\n";

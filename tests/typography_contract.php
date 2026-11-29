<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$failures = 0;

function assertTypography(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

$theme = file_get_contents($root . '/assets/theme.css');
$referenceImport = 'family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@500;600&display=swap';

assertTypography('shared body font matches the reference Inter stack', str_contains($theme, "--font-body: 'Inter', system-ui, -apple-system, sans-serif;"));
assertTypography('shared display font remains Sora', str_contains($theme, "--font-display: 'Sora', 'Segoe UI', sans-serif;"));
assertTypography('shared mono font remains IBM Plex Mono', str_contains($theme, "--font-mono: 'IBM Plex Mono', ui-monospace, monospace;"));
assertTypography('shared theme no longer selects Public Sans', !str_contains($theme, 'Public Sans'));

$pages = [
    'admin login' => 'admin/login.php',
    'admin dashboard' => 'admin/dashboard.php',
    'student login' => 'student/login.php',
    'student registration' => 'student/register.php',
    'student password' => 'student/change-password.php',
    'student enrollment' => 'student/update-account.php',
    'student dashboard' => 'student/dashboard.php',
    'public landing' => 'public/landingpage.php',
    'public results' => 'public/results.php',
    'public 404' => 'public/404.php',
    'design gallery' => 'public/designs/index.php',
    'design viewer' => 'public/designs/view.php',
];

foreach ($pages as $name => $path) {
    $source = file_get_contents($root . '/' . $path);
    $expectedImports = in_array($path, ['student/dashboard.php', 'public/designs/view.php'], true) ? 2 : 1;
    assertTypography("{$name} loads the reference font families", substr_count($source, $referenceImport) === $expectedImports);
    assertTypography("{$name} does not load Public Sans", !str_contains($source, 'Public+Sans') && !str_contains($source, 'Public Sans'));
}

$fixedThemePages = [
    'admin login' => 'admin/login.php',
    'student login' => 'student/login.php',
    'student registration' => 'student/register.php',
    'student password' => 'student/change-password.php',
    'student enrollment' => 'student/update-account.php',
    'public landing' => 'public/landingpage.php',
    'public results' => 'public/results.php',
    'public 404' => 'public/404.php',
];
foreach ($fixedThemePages as $name => $path) {
    $source = file_get_contents($root . '/' . $path);
    assertTypography("{$name} cache-busts the Inter theme", str_contains($source, 'theme.css?v=20261129'));
}

$landing = file_get_contents($root . '/public/landingpage.php');
assertTypography('landing body uses the shared font token', str_contains($landing, 'font-family: var(--font-body);') && !str_contains($landing, 'font-family: "Segoe UI"'));
$notFound = file_get_contents($root . '/public/404.php');
assertTypography('404 resolves its theme and logo from the application base', str_contains($notFound, "appUrl('assets/theme.css?v=20261129')") && substr_count($notFound, "appUrl('assets/logo.png')") === 2 && !str_contains($notFound, '../assets/'));
$legacyStyles = file_get_contents($root . '/assets/style.css');
assertTypography('legacy shared body rule follows the Inter theme token', str_contains($legacyStyles, 'font-family: var(--font-body);') && !str_contains($legacyStyles, "font-family: 'Segoe UI'"));

foreach (['base.css', 'gallery.css'] as $stylesheet) {
    $css = file_get_contents($root . '/assets/design-variants/' . $stylesheet);
    assertTypography("design {$stylesheet} uses the reference body stack", str_contains($css, 'font-family: Inter, system-ui, -apple-system, sans-serif;') && !str_contains($css, '"Segoe UI"'));
}

if ($failures > 0) {
    fwrite(STDERR, "{$failures} typography contract assertion(s) failed\n");
    exit(1);
}

echo "PASS: reference typography is applied across every online surface\n";

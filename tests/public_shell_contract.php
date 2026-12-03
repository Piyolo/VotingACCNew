<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$failures = 0;

function checkPublicShell(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    $failures++;
    echo "FAIL: {$name}\n";
}

$landing = file_get_contents($root . '/public/landingpage.php');
$theme = file_get_contents($root . '/assets/theme.css');
checkPublicShell('landing names Aklan Catholic College', str_contains($landing, 'Aklan Catholic College'));
checkPublicShell('landing uses the school logo', str_contains($landing, 'assets/logo.png'));
checkPublicShell('landing has Login action', preg_match('/>\s*Login\s*</', $landing) === 1);
checkPublicShell('landing has Register action', preg_match('/>\s*Register\s*</', $landing) === 1);
checkPublicShell('landing has Live Results action', preg_match('/>\s*Live Results\s*</', $landing) === 1);
checkPublicShell('landing actions use project-local URLs', str_contains($landing, "appUrl('student/login.php')") && str_contains($landing, "appUrl('student/register.php')") && str_contains($landing, "appUrl('public/results.php')"));
checkPublicShell('landing queries ongoing elections only', str_contains($landing, "WHERE e.status = 'ongoing'"));
checkPublicShell('landing shows only current-school-year elections', str_contains($landing, 'sy.start_year AS target_school_year_start') && str_contains($landing, 'currentSchoolYearStartYear()'));
checkPublicShell('landing does not query or showcase candidates', !str_contains($landing, 'FROM candidates') && !str_contains($landing, 'Sample Ballot') && !str_contains($landing, 'candidate marquee'));
checkPublicShell('landing includes a voting guide', str_contains($landing, 'How voting works'));
checkPublicShell('landing is a fixed viewport composition', str_contains($landing, 'landing-shell') && str_contains($landing, 'height:100dvh') && str_contains($landing, 'overflow:hidden'));
checkPublicShell('landing page and live panel do not scroll', preg_match('/\.landing-live\s*\{[^}]*overflow:\s*hidden/s', $landing) === 1 && preg_match('/\.landing-live\s*\{[^}]*overflow-y:\s*auto/s', $landing) !== 1);
checkPublicShell('short landing viewports compact elections and guide copy', str_contains($landing, '@media (max-width: 900px) and (max-height: 720px)') && preg_match('/\.election-list\.is-rotating \.election-row\s*\{\s*display:\s*none/s', $landing) === 1 && preg_match('/\.guide-step p\s*\{\s*display:\s*none/s', $landing) === 1);
checkPublicShell('landing renders every ongoing election and rotates the reveal window', str_contains($landing, "array_slice") === false && preg_match('/foreach \(\$elections as \$election\)/s', $landing) === 1 && str_contains($landing, "list.classList.add('is-rotating')") && str_contains($landing, "classList.toggle('is-visible'"));
checkPublicShell('short landscape landing uses both columns without clipping', str_contains($landing, '@media (max-height: 600px) and (min-width: 600px) and (max-width: 900px)') && preg_match('/grid-template-columns:\s*minmax\(0,\s*\.9fr\)\s*minmax\(0,\s*1\.1fr\)/s', $landing) === 1);
checkPublicShell('short desktop landing limits optional election and guide detail', preg_match('/@media \(max-height: 720px\) and \(min-width: 901px\)\s*\{[\s\S]*?\.election-row:nth-child\(n\+3\)\s*\{\s*display:\s*none;?\s*\}[\s\S]*?\.guide-step p\s*\{\s*display:\s*none;?\s*\}[\s\S]*?\n    \}/', $landing) === 1);
checkPublicShell('landing mobile grid cannot force a wider layout viewport', preg_match('/html\s*\{[^}]*min-width:\s*0/s', $theme) === 1 && preg_match('/html, body\s*\{[^}]*width:\s*100%/s', $landing) === 1 && preg_match('/@media \(max-width: 900px\)\s*\{\s*\.landing-shell\s*\{[^}]*grid-template-columns:\s*minmax\(0,\s*1fr\)/s', $landing) === 1);

$authCss = file_get_contents($root . '/assets/auth.css');
$publicCss = file_get_contents($root . '/assets/public.css');
$legacyCss = file_get_contents($root . '/assets/style.css');
$guideCss = file_get_contents($root . '/guide/assets/tour.css');
checkPublicShell('auth cards have no drop shadow', str_contains($authCss, 'box-shadow:none'));
checkPublicShell('public and auth logos use circular frames', preg_match('/\.brand-logo\s*\{[^}]*border-radius:\s*50%/s', $publicCss) === 1 && preg_match('/\.elec-logo\s*\{[^}]*border-radius:\s*50%/s', $publicCss) === 1 && preg_match('/\.logo-frame\s*\{[^}]*border-radius:\s*50%/s', $authCss) === 1);
checkPublicShell('legacy and guide brand marks use circular frames', preg_match('/\.logo-small\s*\{[^}]*border-radius:\s*50%/s', $legacyCss) === 1 && preg_match('/\.brand-mark\s*\{[^}]*border-radius:\s*50%/s', $guideCss) === 1);
$studentLogin = file_get_contents($root . '/student/login.php');
checkPublicShell('student login centers its card over the school photo', str_contains($studentLogin, 'auth-shell auth-solo') && str_contains($authCss, "url('../assets/school-bg.jpg')"));
$adminLogin = file_get_contents($root . '/admin/login.php');
checkPublicShell('admin login centers its card without a logo lockup', str_contains($adminLogin, 'auth-shell auth-solo') && !str_contains($adminLogin, 'admin-badge') && !str_contains($adminLogin, 'class="logo-frame"'));
$register = file_get_contents($root . '/student/register.php');
checkPublicShell('registration links directly to student login', !str_contains($register, '../login.php'));
$notFound = file_get_contents($root . '/public/404.php');
checkPublicShell('404 uses accvote and school branding', str_contains($notFound, 'accvote') && str_contains($notFound, 'Aklan Catholic College'));
checkPublicShell('404 has no drop shadow', !str_contains($notFound, 'box-shadow:'));
checkPublicShell('404 keeps one explicit home action', str_contains($notFound, '<div class="brand-lockup"') && !str_contains($notFound, '<a class="brand-lockup"') && str_contains($notFound, '>Back to home</a>'));

$pageTitles = [
    'admin dashboard' => ['admin/dashboard.php', 'accvote | Election office'],
    'admin login' => ['admin/login.php', 'accvote | Admin sign in'],
    'student login' => ['student/login.php', 'accvote | Student sign in'],
    'student activation' => ['student/register.php', 'accvote | Activate account'],
    'student dashboard' => ['student/dashboard.php', 'accvote | Your voting desk'],
    'student ballot' => ['student/dashboard.php', 'accvote | Vote'],
    'student password' => ['student/change-password.php', 'accvote | Set a new password'],
    'student enrollment' => ['student/update-account.php', 'accvote | Enrollment details'],
    'public results' => ['public/results.php', 'accvote | Live results'],
    'not found' => ['public/404.php', 'accvote | Page not found'],
];
foreach ($pageTitles as $name => [$path, $title]) {
    $page = file_get_contents($root . '/' . $path);
    checkPublicShell("{$name} uses connected accvote branding", str_contains($page, "<title>{$title}</title>"));
}

if ($failures > 0) {
    fwrite(STDERR, "{$failures} public shell assertion(s) failed\n");
    exit(1);
}

echo "All public shell assertions passed\n";

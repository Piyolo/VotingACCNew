<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$failures = 0;

function assertAuthDesign(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    $failures++;
    fwrite(STDERR, "FAIL: {$name}\n");
}

function authRule(string $css, string $selector): string
{
    $css = preg_replace('/\s+/', ' ', $css);
    $pattern = '/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/s';
    return preg_match($pattern, $css, $matches) ? trim($matches[1] ?? '') : '';
}

$authCss = file_get_contents($root . '/assets/auth.css');
$pages = [
    'student login' => ['student/login.php', 'auth-student', 'Student sign in', 'loginTitle', 'loginForm', 'solo'],
    'admin login' => ['admin/login.php', 'auth-admin', 'Admin sign in', 'adminLoginTitle', 'adminLoginForm', 'solo'],
    'registration' => ['student/register.php', 'auth-register', 'Activate your account', 'activationTitle', 'lookupForm', 'solo'],
];

foreach ($pages as $name => [$path, $bodyClass, $heading, $headingId, $formId, $shell]) {
    $page = file_get_contents($root . '/' . $path);
    if ($shell === 'solo') {
        assertAuthDesign("{$name} keeps only a centered card without side panels", str_contains($page, '<body class="auth-page ' . $bodyClass . '">')
            && str_contains($page, '<main class="page-center auth-shell auth-solo" id="main-content">')
            && str_contains($page, '<section class="auth-form-panel"')
            && !str_contains($page, '<aside')
            && !str_contains($page, 'auth-brand-panel')
            && !str_contains($page, 'auth-panel-bar')
            && !str_contains($page, 'Back to Home'));
    } else {
        assertAuthDesign("{$name} uses the shared authentication shell", str_contains($page, '<body class="auth-page ' . $bodyClass . '">')
            && str_contains($page, '<main class="page-center auth-shell" id="main-content">')
            && str_contains($page, '<aside class="auth-brand-panel"')
            && str_contains($page, '<section class="auth-form-panel"'));
        assertAuthDesign("{$name} keeps school identity and purposeful access guidance", str_contains($page, 'auth-brand-lockup')
            && str_contains($page, 'alt="Aklan Catholic College logo"')
            && str_contains($page, 'accvote.')
            && str_contains($page, 'Aklan Catholic College')
            && str_contains($page, 'auth-brand-title')
            && str_contains($page, '<ol class="auth-brand-points">')
            && preg_match('/<ol class="auth-brand-points">[\s\S]*?<li>[\s\S]*?<li>[\s\S]*?<li>[\s\S]*?<\/ol>/', $page) === 1);
        assertAuthDesign("{$name} keeps a project-local home action above the form", str_contains($page, 'class="auth-panel-bar"')
            && str_contains($page, "appUrl('public/landingpage.php')")
            && str_contains($page, 'Back to Home'));
    }
    assertAuthDesign("{$name} loads only the current shared auth styles", str_contains($page, '../assets/theme.css?v=20261129')
        && str_contains($page, '../assets/auth.css?v=20261202')
        && !str_contains($page, '<style>')
        && !str_contains($page, '../assets/style.css'));
    assertAuthDesign("{$name} keeps its primary form and heading", str_contains($page, '<h1 class="card-title" id="' . $headingId . '">' . $heading . '</h1>')
        && str_contains($page, 'id="' . $formId . '"'));
    assertAuthDesign("{$name} removes legacy photo layers and decorative effects", !str_contains($page, 'bg-photo')
        && !str_contains($page, 'bg-overlay')
        && !str_contains($page, 'spawnRipple')
        && !str_contains($page, 'shake'));
}

$studentLogin = file_get_contents($root . '/student/login.php');
assertAuthDesign('student login keeps credentials, activation link, and password reveal', str_contains($studentLogin, 'name="student_id"')
    && str_contains($studentLogin, 'name="password"')
    && str_contains($studentLogin, 'action="login.php"')
    && str_contains($studentLogin, '<label for="student_id">Student ID</label>')
    && str_contains($studentLogin, 'href="register.php"')
    && str_contains($studentLogin, 'id="togglePasswordBtn"'));
assertAuthDesign('student login preserves CSRF, throttling, and session regeneration', str_contains($studentLogin, 'verifyCsrfToken')
    && str_contains($studentLogin, "isRateLimited(\$pdo, 'student_login')")
    && str_contains($studentLogin, 'session_regenerate_id(true)'));
assertAuthDesign('student login uses a plain activation confirmation', str_contains($studentLogin, 'Account activated! Please log in with your new password.')
    && !str_contains($studentLogin, '✅'));

$adminLogin = file_get_contents($root . '/admin/login.php');
assertAuthDesign('admin login keeps its credential fields and student route', str_contains($adminLogin, 'name="username"')
    && str_contains($adminLogin, 'name="password"')
    && str_contains($adminLogin, 'action="login.php"')
    && str_contains($adminLogin, 'href="../student/login.php"'));
assertAuthDesign('admin login preserves CSRF, throttling, and privileged session isolation', str_contains($adminLogin, 'verifyCsrfToken')
    && str_contains($adminLogin, "isRateLimited(\$pdo, 'admin_login')")
    && str_contains($adminLogin, 'session_regenerate_id(true)')
    && str_contains($adminLogin, "unset(\$_SESSION['csrf_token'])")
    && str_contains($adminLogin, "unset(\$_SESSION['user_id'], \$_SESSION['name'])"));

$register = file_get_contents($root . '/student/register.php');
assertAuthDesign('registration preserves both activation steps and official record', str_contains($register, 'name="action" value="lookup"')
    && str_contains($register, 'name="action" value="activate"')
    && str_contains($register, 'class="official-record"')
    && str_contains($register, 'name="confirm_year_level"')
    && str_contains($register, 'id="yearLevelConfirm"'));
assertAuthDesign('registration preserves password tools and accessible level confirmation', str_contains($register, 'class="toggle-password-btn"')
    && str_contains($register, 'id="pwMeterFill"')
    && str_contains($register, 'role="alertdialog"')
    && str_contains($register, "e.key === 'Escape'")
    && str_contains($register, "e.key !== 'Tab'"));
assertAuthDesign('registration keeps CSRF, throttling, and roster-only activation', str_contains($register, 'verifyCsrfToken')
    && str_contains($register, "isRateLimited(\$pdo, 'register', 5, 600)")
    && str_contains($register, 'loadStudentActivationRecord')
    && str_contains($register, 'activateStudentRecord')
    && !str_contains($register, 'INSERT INTO users'));

$shell = authRule($authCss, '.auth-shell');
assertAuthDesign('shared shell uses a two-column desktop composition', str_contains($shell, 'display: grid')
    && str_contains($shell, 'grid-template-columns: minmax(340px, 0.9fr) minmax(480px, 1.1fr)')
    && str_contains($shell, 'min-height: 100dvh')
    && str_contains($shell, 'max-width: 1440px'));
$soloShell = authRule($authCss, '.auth-shell.auth-solo');
assertAuthDesign('student auth pages center a single card on the full viewport', str_contains($soloShell, 'display: flex')
    && str_contains($soloShell, 'align-items: center')
    && str_contains($soloShell, 'justify-content: center')
    && str_contains($soloShell, 'background: transparent')
    && str_contains($soloShell, 'max-width: none'));
$soloPanel = authRule($authCss, '.auth-shell.auth-solo .auth-form-panel');
assertAuthDesign('solo shell drops the old form-panel chrome', str_contains($soloPanel, 'width: 100%')
    && str_contains($soloPanel, 'min-height: 0')
    && str_contains($soloPanel, 'padding: 0')
    && str_contains($soloPanel, 'background: transparent'));
$photoBackdrop = authRule($authCss, 'body.auth-student::before, body.auth-register::before');
assertAuthDesign('student auth pages blur the school photo behind the cards', str_contains($photoBackdrop, "background-image: url('../assets/school-bg.jpg')")
    && str_contains($photoBackdrop, 'background-size: cover')
    && str_contains($photoBackdrop, 'position: fixed')
    && str_contains($photoBackdrop, 'filter: blur(5px)'));
assertAuthDesign('photo backdrop sits under a plain readable scrim', str_contains(authRule($authCss, 'body.auth-student::after, body.auth-register::after'), 'background: rgba(12, 24, 19, 0.32)'));
$brandPanel = authRule($authCss, '.auth-shell .auth-brand-panel');
assertAuthDesign('brand panel uses the school photo with a solid readable scrim', str_contains($brandPanel, "background-image: url('../assets/school-bg.jpg')")
    && str_contains($brandPanel, 'background-color: var(--navy-900)')
    && str_contains($brandPanel, 'min-height: 100dvh')
    && str_contains(authRule($authCss, '.auth-shell .auth-brand-panel::before'), 'background: rgba(12, 24, 19, 0.84)'));
$formPanel = authRule($authCss, '.auth-shell .auth-form-panel');
assertAuthDesign('form panel is a calm neutral workspace', str_contains($formPanel, 'display: flex')
    && str_contains($formPanel, 'flex-direction: column')
    && str_contains($formPanel, 'background: var(--bg)')
    && str_contains($formPanel, 'min-height: 100dvh'));
$card = authRule($authCss, '.auth-shell .card');
assertAuthDesign('auth form card keeps the neutral no-shadow surface', str_contains($card, 'width: min(100%, var(--auth-form-width))')
    && str_contains($card, 'max-width: var(--auth-form-width)')
    && str_contains($card, 'border: 1px solid var(--line)')
    && str_contains($card, 'background: var(--surface)')
    && str_contains($card, 'box-shadow: none')
    && str_contains($card, 'animation: none'));
assertAuthDesign('registration gets a wider practical form column', preg_match('/\n\.auth-register\s*\{\s*--auth-form-width:\s*600px/s', $authCss) === 1);
assertAuthDesign('shared auth styles avoid glass, gradients, and ambient motion', !str_contains($authCss, 'backdrop-filter')
    && !str_contains($authCss, 'gradient')
    && !str_contains($authCss, 'bgDrift')
    && !str_contains($authCss, 'rippleOut')
    && !str_contains($authCss, 'authRipple')
    && !str_contains($authCss, '@keyframes shake'));
assertAuthDesign('shared loading state keeps visible submit feedback', str_contains(authRule($authCss, '.btn-primary.is-loading .btn-spinner'), 'display: inline-block')
    && str_contains(authRule($authCss, '.btn-primary.is-loading .btn-label > span'), 'display: none')
    && str_contains(authRule($authCss, '.btn-primary.is-loading .btn-label::after'), "content: 'Signing in…'"));
assertAuthDesign('desktop brand panel remains fixed as a full-height identity column', str_contains($brandPanel, 'position: sticky')
    && str_contains($brandPanel, 'top: 0')
    && str_contains($brandPanel, 'height: 100dvh'));
assertAuthDesign('mobile shell explicitly collapses to one column', str_contains($authCss, '@media (max-width: 900px)')
    && preg_match('/\.auth-shell\s*\{[^}]*grid-template-columns:\s*minmax\(0,\s*1fr\)/s', $authCss) === 1
    && preg_match('/\.auth-brand-copy,\s*\.auth-brand-points\s*\{[^}]*display:\s*none/s', $authCss) === 1);
assertAuthDesign('mobile brand panel becomes a compact school header', preg_match('/@media \(max-width: 900px\)[\s\S]*?\.auth-shell \.auth-brand-panel\s*\{[^}]*min-height:\s*0[^}]*height:\s*auto[^}]*position:\s*static/s', $authCss) === 1);
assertAuthDesign('small phones keep form padding and controls within the viewport', str_contains($authCss, '@media (max-width: 520px)')
    && preg_match('/@media \(max-width: 520px\)[\s\S]*?\.auth-shell \.card\s*\{[^}]*padding:\s*24px 18px/s', $authCss) === 1
    && str_contains(authRule($authCss, '.auth-shell input[type="text"], .auth-shell input[type="password"], .auth-shell select'), 'min-height: 48px')
    && str_contains(authRule($authCss, '.auth-shell input[type="text"], .auth-shell input[type="password"], .auth-shell select'), 'font-size: 16px'));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} authentication design assertion(s) failed\n");
    exit(1);
}

echo "All authentication design assertions passed\n";

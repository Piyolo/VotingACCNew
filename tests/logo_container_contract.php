<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$failures = 0;

function assertLogoContainer(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

function logoRule(string $css, string $selector, int $occurrence = 0): string
{
    $css = preg_replace('/\/\*.*?\*\//s', '', $css) ?? '';
    preg_match_all('/([^{}]+)\{([^{}]*)\}/s', $css, $matches, PREG_SET_ORDER);
    $rules = [];
    foreach ($matches as $match) {
        $selectors = array_map('trim', explode(',', $match[1]));
        if (in_array($selector, $selectors, true)) {
            $rules[] = $match[2];
        }
    }
    return $rules[$occurrence] ?? '';
}

function logoDeclaration(string $rule, string $property): string
{
    $pattern = '/(?:^|;)\s*' . preg_quote($property, '/') . '\s*:\s*([^;]+)/i';
    return preg_match($pattern, $rule, $matches) === 1 ? trim($matches[1]) : '';
}

function logoHasWhiteBackground(string $rule): bool
{
    $background = strtolower(logoDeclaration($rule, 'background'));
    $backgroundColor = strtolower(logoDeclaration($rule, 'background-color'));
    return in_array($background, ['#fff', '#ffffff', 'white'], true)
        || str_starts_with($backgroundColor, 'rgb(255, 255, 255)');
}

function logoCircleIsFlush(string $rule): bool
{
    return logoDeclaration($rule, 'padding') === '0'
        && logoDeclaration($rule, 'overflow') === 'hidden'
        && logoDeclaration($rule, 'border-radius') === '50%';
}

function logoImageFillsCircle(string $rule): bool
{
    return logoDeclaration($rule, 'display') === 'block'
        && logoDeclaration($rule, 'width') === '100%'
        && logoDeclaration($rule, 'height') === '100%'
        && logoDeclaration($rule, 'padding') === '0'
        && logoDeclaration($rule, 'border-radius') === '50%'
        && logoDeclaration($rule, 'object-fit') === 'cover'
        && !logoHasWhiteBackground($rule);
}

function schoolSealCropsAssetMargin(string $rule): bool
{
    $transform = logoDeclaration($rule, 'transform');
    return logoImageFillsCircle($rule)
        && preg_match('/scale\(\s*([0-9.]+)\s*\)/', $transform, $matches) === 1
        && (float) $matches[1] >= 1.13;
}

function logoInlineCss(string $source): string
{
    return preg_match('/<style>([\s\S]*?)<\/style>/', $source, $matches) === 1 ? $matches[1] : '';
}

$adminSource = file_get_contents($root . '/admin/dashboard.php');
$adminCss = file_get_contents($root . '/assets/admin-overrides.css');
$studentSource = file_get_contents($root . '/student/dashboard.php');
$studentCss = file_get_contents($root . '/assets/student.css');
$dashboardCss = file_get_contents($root . '/assets/dashboard-app.css');
$authCss = file_get_contents($root . '/assets/auth.css');
$legacyCss = file_get_contents($root . '/assets/style.css');
$designCss = file_get_contents($root . '/assets/design-variants/base.css');
$galleryCss = file_get_contents($root . '/assets/design-variants/gallery.css');
$publicCss = file_get_contents($root . '/assets/public.css');
$landingSource = file_get_contents($root . '/public/landingpage.php');
$notFoundSource = file_get_contents($root . '/public/404.php');
$resultsSource = file_get_contents($root . '/public/results.php');
$gallerySource = file_get_contents($root . '/public/designs/index.php');
$designHelpers = file_get_contents($root . '/includes/design-variants/helpers.php');

$adminInlineCss = logoInlineCss($adminSource);
$landingInlineCss = logoInlineCss($landingSource);
$notFoundInlineCss = logoInlineCss($notFoundSource);
$resultsInlineCss = logoInlineCss($resultsSource);

assertLogoContainer('admin inline and shared election badges clip white space', logoCircleIsFlush(logoRule($adminInlineCss, '.election-logo-badge'))
    && logoCircleIsFlush(logoRule($adminCss, '#appShell .election-logo-badge')));
assertLogoContainer('admin election images fill their circular badges', logoImageFillsCircle(logoRule($adminInlineCss, '.election-logo-badge .elogo-img'))
    && logoImageFillsCircle(logoRule($adminCss, '#appShell .election-logo-badge .elogo-img')));
assertLogoContainer('election day organization rows reuse the shared badge', str_contains($adminSource, 'class="election-logo-badge setup-organization-logo"'));
assertLogoContainer('election day organization frames have no inner padding', logoCircleIsFlush(logoRule($adminCss, '#appShell .setup-organization-logo'))
    && !preg_match('/padding\s*:/i', logoRule($adminCss, '#appShell .setup-organization-logo img, #appShell .setup-organization-logo svg')));
assertLogoContainer('shared student organization frames clip white space', logoCircleIsFlush(logoRule($studentCss, '.ec-icon'))
    && logoCircleIsFlush(logoRule($studentCss, '.cand-election-icon'))
    && logoCircleIsFlush(logoRule($studentCss, '.ballot-election-icon')));
foreach (['.ec-icon', '.cand-election-icon', '.ballot-election-icon'] as $container) {
    assertLogoContainer("student {$container} frame is a padded-free clipped circle", logoCircleIsFlush(logoRule($dashboardCss, $container)));
    assertLogoContainer("student {$container} image fills its frame", logoImageFillsCircle(logoRule($dashboardCss, $container . ' .elogo-img')));
}

$schoolSealCases = [
    ['admin navbar', $adminCss, '#sidebar .brand-mark', '#sidebar .brand-mark img'],
    ['student sidebar', $studentCss, '.sidebar .logo-area .school-logo-frame', '.sidebar .logo-area .school-logo-frame img'],
    ['authentication panel', $authCss, '.auth-shell .auth-brand-panel .logo-frame', '.auth-shell .auth-brand-panel .logo-frame .logo'],
    ['shared authentication fallback', $authCss, '.logo-frame', '.logo-frame .logo'],
    ['legacy large logo', $legacyCss, '.logo-frame', '.logo-frame .logo'],
    ['legacy compact logo', $legacyCss, '.logo-frame', '.logo-frame .logo-small'],
    ['landing page', $landingInlineCss, '.school-seal-frame', '.school-seal'],
    ['404 page', $notFoundInlineCss, '.brand-lockup-logo', '.brand-lockup-logo img'],
    ['results inline navigation', $resultsInlineCss, '.brand-logo', '.brand-logo img'],
    ['results shared navigation', $publicCss, '.brand-logo', '.brand-logo img'],
    ['design variants', $designCss, '.dv-brand-logo', '.dv-brand-logo img'],
    ['design gallery', $galleryCss, '.gallery-brand-logo', '.gallery-brand-logo img'],
];
foreach ($schoolSealCases as [$name, $css, $frameSelector, $imageSelector]) {
    assertLogoContainer("{$name} uses a padded-free clipping frame", logoCircleIsFlush(logoRule($css, $frameSelector)));
    assertLogoContainer("{$name} image fills the frame and crops the asset margin", schoolSealCropsAssetMargin(logoRule($css, $imageSelector)));
}

assertLogoContainer('authentication mobile frames do not restore inner padding', !preg_match('/padding\s*:/i', logoRule($authCss, '.auth-shell .auth-brand-panel .logo-frame', 1))
    && !preg_match('/padding\s*:/i', logoRule($authCss, '.auth-shell .auth-brand-panel .logo-frame', 2)));
assertLogoContainer('public election emblem frames have no inner padding', logoCircleIsFlush(logoRule($resultsInlineCss, '.elec-logo'))
    && logoCircleIsFlush(logoRule($publicCss, '.elec-logo'))
    && !str_contains(logoRule($resultsInlineCss, '.elec-logo'), 'box-shadow'));
assertLogoContainer('public election emblem images fill their frames', logoImageFillsCircle(logoRule($resultsInlineCss, '.elec-logo img'))
    && logoImageFillsCircle(logoRule($publicCss, '.elec-logo img')));
$footerSealRule = logoRule($publicCss, '.foot-brand img');
assertLogoContainer('dormant public footer seal avoids a white ring', logoDeclaration($footerSealRule, 'padding') === '0'
    && logoDeclaration($footerSealRule, 'overflow') === 'hidden'
    && logoDeclaration($footerSealRule, 'border-radius') === '50%'
    && logoDeclaration($footerSealRule, 'object-fit') === 'cover'
    && !logoHasWhiteBackground($footerSealRule));

assertLogoContainer('admin navbar wraps the school image in its circular frame', str_contains($adminSource, '<span class="brand-mark">'));
assertLogoContainer('both student sidebar branches wrap the school image', substr_count($studentSource, 'class="school-logo-frame"') === 2);
foreach (['admin/login.php', 'student/login.php', 'student/register.php'] as $page) {
    $source = file_get_contents($root . '/' . $page);
    assertLogoContainer("{$page} centers its card without a logo lockup", !str_contains($source, 'class="logo-frame"') && !str_contains($source, '<img'));
}
assertLogoContainer('landing page keeps the accessible image inside its clipping frame', str_contains($landingSource, 'class="school-seal-frame"')
    && str_contains($landingSource, 'class="school-seal"'));
assertLogoContainer('404 page wraps the school image in its circular frame', str_contains($notFoundSource, 'class="brand-lockup-logo"'));
assertLogoContainer('results navigation wraps the school image in its circular frame', str_contains($resultsSource, 'class="brand-logo"'));
assertLogoContainer('results cache-busts the updated public logo styles', str_contains($resultsSource, 'public.css?v=20261129'));
assertLogoContainer('shared design variants wrap the school image in their circular frame', str_contains($designHelpers, 'class="dv-brand-logo"'));
assertLogoContainer('design gallery wraps the school image in its circular frame', str_contains($gallerySource, 'class="gallery-brand-logo"'));

require_once $root . '/includes/functions.php';
$logo = 'data:image/png;base64,AAAA';
$renderedLogo = electionLogoHtml('SSG', null, $logo, []);
assertLogoContainer('shared election renderer returns a direct full-bleed image', str_contains($renderedLogo, 'class="elogo-img"')
    && !str_contains($renderedLogo, '<div') && !str_contains($renderedLogo, '<span'));
$renderedPlaceholder = electionLogoHtml('SSG', null, null, []);
assertLogoContainer('shared election renderer keeps the placeholder inside the same badge', str_contains($renderedPlaceholder, 'class="elogo-placeholder"')
    && !str_contains($renderedPlaceholder, '<img'));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} logo container assertion(s) failed\n");
    exit(1);
}

echo "PASS: all logo and organization emblem containers are edge-to-edge\n";

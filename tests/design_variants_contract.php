<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$failures = 0;

function checkDesignVariant(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    $failures++;
    echo "FAIL: {$name}\n";
}

$galleryPath = $root . '/public/designs/index.php';
$viewPath = $root . '/public/designs/view.php';
checkDesignVariant('design gallery exists inside the public runtime', is_file($galleryPath));
checkDesignVariant('variant viewer exists inside the public runtime', is_file($viewPath));

$gallery = is_file($galleryPath) ? file_get_contents($galleryPath) : '';
$view = is_file($viewPath) ? file_get_contents($viewPath) : '';
$helpers = file_get_contents($root . '/includes/design-variants/helpers.php');

$expectedVariants = [
    'noticeboard', 'forum', 'desk', 'union', 'signal',
    'assembly', 'campus', 'night', 'field', 'commons',
];

require_once $root . '/includes/design-variants/catalog.php';
$catalogVariants = designVariantCatalog();
checkDesignVariant('gallery exposes ten named concepts', count($catalogVariants) === 10 && substr_count($gallery, 'Open design') === 1 && str_contains($gallery, 'foreach ($variants as $slug => $variant)'));
foreach ($expectedVariants as $variant) {
    checkDesignVariant("catalog includes {$variant}", isset($catalogVariants[$variant]));
}
checkDesignVariant('gallery links back to the working application', str_contains($gallery, "appUrl('public/landingpage.php')"));
checkDesignVariant('gallery uses the school identity', str_contains($gallery, 'Aklan Catholic College') && str_contains($gallery, 'assets/logo.png'));
checkDesignVariant('gallery normalizes its asset prefix', str_contains($gallery, "\$assetPrefix = rtrim(appUrl(''), '/') . '/';") && !str_contains($gallery, "appUrl('') . '/'"));
checkDesignVariant('viewer has a bounded allowlist', str_contains($view, 'designVariantCatalog()') && str_contains($view, "isset(\$variants[\$design])"));
checkDesignVariant('viewer rejects unknown concepts', str_contains($view, 'http_response_code(404)'));
checkDesignVariant('viewer loads only ongoing elections', str_contains($view, "WHERE e.status = 'ongoing'"));
checkDesignVariant('viewer never queries candidates', !str_contains($view, 'FROM candidates') && !str_contains($view, 'Sample Ballot'));
checkDesignVariant('viewer uses project-local primary actions', str_contains($helpers, "appUrl('student/login.php')") && str_contains($helpers, "appUrl('student/register.php')") && str_contains($helpers, "appUrl('public/results.php')"));
checkDesignVariant('viewer includes the guide destination', str_contains($helpers, "appUrl('guide/index.php')"));
checkDesignVariant('viewer includes an accessibility skip link', str_contains($view, 'class="skip-link"') && str_contains($view, 'href="#main-content"'));
checkDesignVariant('viewer includes a main landmark', str_contains($view, '<main') && str_contains($view, 'id="main-content"'));

foreach ($expectedVariants as $variant) {
    $cssPath = $root . '/assets/design-variants/' . $variant . '.css';
    $css = is_file($cssPath) ? file_get_contents($cssPath) : '';
    checkDesignVariant("{$variant} has a dedicated stylesheet", is_file($cssPath));
    checkDesignVariant("{$variant} stylesheet has responsive rules", str_contains($css, '@media'));
    checkDesignVariant("{$variant} stylesheet prevents page overflow", str_contains($css, 'overflow-x:hidden') || str_contains($css, 'overflow-x: hidden'));
}

$noticeboardCss = file_get_contents($root . '/assets/design-variants/noticeboard.css');
$nightCss = file_get_contents($root . '/assets/design-variants/night.css');
$signalCss = file_get_contents($root . '/assets/design-variants/signal.css');
$noticeboardMobile = strstr($noticeboardCss, '@media (max-width:900px)') ?: '';
$nightDesktop = strstr($nightCss, '@media', true) ?: $nightCss;
$nightMobile = strstr($nightCss, '@media (max-width:900px)') ?: '';
$signalMobile = strstr($signalCss, '@media (max-width:520px)') ?: '';
checkDesignVariant('noticeboard mobile live count does not overlap its heading', preg_match('/\.nb-live-head\s*>\s*span\s*\{[^}]*position\s*:\s*static/s', $noticeboardMobile) === 1);
checkDesignVariant('night polls desktop live count does not overlap its heading', preg_match('/\.nt-live-head\s+b\s*\{[^}]*position\s*:\s*static/s', $nightDesktop) === 1);
checkDesignVariant('night polls mobile live count does not overlap its heading', preg_match('/\.nt-live-head\s+b\s*\{[^}]*position\s*:\s*static/s', $nightMobile) === 1);
checkDesignVariant('civic signal mobile primary actions keep 44px touch targets', preg_match('/\.sg-top-links\s+a\s*\{[^}]*min-height\s*:\s*44px/s', $signalMobile) === 1);

checkDesignVariant('router security allows public nested PHP concepts', str_contains(file_get_contents($root . '/config/router.php'), "in_array(\$runtimeRoot, ['public', 'student', 'admin'], true)"));
checkDesignVariant('gallery is not an image mockup', !str_contains($gallery, '<canvas') && !str_contains($gallery, '<img src="../assets/design-variants/'));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} design variant assertion(s) failed\n");
    exit(1);
}

echo "All design variant assertions passed\n";

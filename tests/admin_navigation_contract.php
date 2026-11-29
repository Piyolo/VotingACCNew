<?php

$root = dirname(__DIR__);
$source = file_get_contents($root . '/admin/dashboard.php');
$styles = file_get_contents($root . '/assets/admin-overrides.css');
$failures = 0;

function assertNavigation(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

function cssRule(string $css, string $selector, bool $last = false): string
{
    $pattern = '/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/s';
    preg_match_all($pattern, $css, $matches, PREG_SET_ORDER);
    if (!$matches) {
        return '';
    }
    return $matches[$last ? count($matches) - 1 : 0][1];
}

assertNavigation('admin uses a semantic top navigation bar', str_contains($source, '<header class="admin-topbar" id="sidebar">') && str_contains($source, '</header>'));
assertNavigation('navigation toggle is part of the top bar', strpos($source, 'id="hamburgerBtn"') < strpos($source, '<nav aria-label="Administration"'));
assertNavigation('all six workflow destinations remain in the top bar', preg_match_all('/class="nav-link(?: active)?" data-panel=|data-panel="[^"]+" class="nav-link/', $source) >= 6);
assertNavigation('top bar spans the viewport', str_contains(cssRule($styles, '#sidebar'), 'inset: 0 0 auto') && str_contains(cssRule($styles, '#sidebar'), 'width: 100%'));
assertNavigation('workspace no longer reserves sidebar width', str_contains(cssRule($styles, '#main-content'), 'margin-left: 0'));
$mainPadding = cssRule($styles, '#main-content');
assertNavigation('workspace reserves bottom clearance below panels', (bool) preg_match('/padding:\s*28px\s+clamp\(20px,\s*2\.5vw,\s*36px\)\s+28px\s*;/', $mainPadding));
assertNavigation('panel content does not keep a trailing bottom margin', str_contains(cssRule($styles, '#appShell .panel > :last-child'), 'margin-bottom: 0'));
assertNavigation('workspace height clears the fixed top bar', str_contains($mainPadding, 'height: calc(100dvh - var(--admin-topbar-height))'));
assertNavigation('workspace starts below the fixed top bar', str_contains($mainPadding, 'margin-top: var(--admin-topbar-height)'));
assertNavigation('top bar offset covers its compact rendered height', str_contains($styles, '--admin-topbar-height: 68px'));
$mobileStyles = '';
if (preg_match('/@media\s*\(max-width:\s*768px\)\s*\{(.*)\}\s*$/s', $styles, $mobileMatch)) {
    $mobileStyles = $mobileMatch[1];
}
assertNavigation('mobile brand title stays on one line', (bool) preg_match('/#sidebar\s+\.logo-area\s+h2\s*\{[^}]*white-space:\s*nowrap/s', $mobileStyles));
assertNavigation('mobile workspace clears the fixed top bar once and keeps bottom clearance', (bool) preg_match('/#main-content\s*\{[^}]*padding:\s*18px 16px 18px/s', $mobileStyles));
$navLink = cssRule($styles, '#sidebar .nav-link[data-panel]');
assertNavigation('desktop navigation uses readable type', str_contains($navLink, 'font-size: 15px'));
assertNavigation('navigation items use square edges for a plain underline', str_contains($navLink, 'border-radius: 0'));
assertNavigation('navigation items use a pointing cursor', str_contains($navLink, 'cursor: pointer'));
assertNavigation('selected navigation uses a straight two-pixel underline', str_contains(cssRule($styles, '#sidebar .nav-link.active'), 'border-bottom: 2px solid var(--highlight)'));
assertNavigation('unselected navigation turns yellow on hover', str_contains(cssRule($styles, '#sidebar .nav-link[data-panel]:hover'), 'color: var(--highlight)'));
assertNavigation('admin body text uses the shared 16px scale', str_contains(cssRule($styles, 'body'), 'font-size: 16px'));
assertNavigation('the document does not create a competing scroll container', str_contains(cssRule($styles, 'body'), 'overflow: hidden'));
assertNavigation('small admin controls use at least 13px text', str_contains(cssRule($styles, '#appShell .btn-sm'), 'font-size: 13px'));
assertNavigation('mobile navigation is hidden until opened', str_contains(cssRule($styles, '#sidebar nav', true), 'display: none'));
assertNavigation('mobile navigation opens as a dropdown', str_contains($styles, '#sidebar.open nav'));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} admin navigation contract assertion(s) failed\n");
    exit(1);
}

echo "PASS: admin top navigation and typography contracts are intact\n";

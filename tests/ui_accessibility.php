<?php

$base = rtrim(getenv('VOTING_APP_BASE_URL') ?: 'http://localhost/voting-app3-qoder', '/');
$pages = [
    '/public/landingpage.php',
    '/public/results.php',
    '/public/404.php',
    '/student/login.php',
    '/student/register.php',
    '/admin/login.php',
];

$failures = 0;

function fetchPage(string $url): string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 15,
    ]);
    $body = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException("Request failed for {$url}: {$error}");
    }

    return $body;
}

function assertPageHasKeyboardEntryPoint(string $path, string $html, int &$failures): void
{
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($document);

    $skipLinks = $xpath->query('//a[contains(concat(" ", normalize-space(@class), " "), " skip-link ") and @href="#main-content"]');
    $mainLandmarks = $xpath->query('//main[@id="main-content"]');

    if ($skipLinks->length !== 1) {
        fwrite(STDERR, "FAIL {$path}: expected one skip link to #main-content, got {$skipLinks->length}\n");
        $failures++;
    }

    if ($mainLandmarks->length !== 1) {
        fwrite(STDERR, "FAIL {$path}: expected one main#main-content landmark, got {$mainLandmarks->length}\n");
        $failures++;
    }
}

function assertLandingHeader(string $html, int &$failures): void
{
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($document);

    $checks = [
        'one landing header' => $xpath->query('//header[contains(concat(" ", normalize-space(@class), " "), " landing-header ")]')->length === 1,
        'large-seal image slot' => $xpath->query('//img[contains(concat(" ", normalize-space(@class), " "), " school-seal ") and @alt="Aklan Catholic College logo"]')->length === 1,
        'official college wordmark' => $xpath->query('//img[contains(concat(" ", normalize-space(@class), " "), " college-wordmark ") and @alt="Aklan Catholic College" and contains(@src, "assets/acc-wordmark-white.png")]')->length === 1,
        'accvote home link' => $xpath->query('//a[contains(concat(" ", normalize-space(@class), " "), " wordmark ") and normalize-space(.)="accvote"]')->length === 1,
        'student guide link removed' => $xpath->query('//a[contains(translate(normalize-space(.), "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "read the student guide") or contains(@href, "guide/index.php")]')->length === 0,
        'voting steps retained' => $xpath->query('//section[contains(concat(" ", normalize-space(@class), " "), " guide ")]//h2[normalize-space(.)="How voting works"]')->length === 1 && $xpath->query('//section[contains(concat(" ", normalize-space(@class), " "), " guide ")]//*[contains(concat(" ", normalize-space(@class), " "), " guide-step ")]')->length === 3,
    ];

    foreach ($checks as $name => $ok) {
        if (!$ok) {
            fwrite(STDERR, "FAIL /public/landingpage.php: {$name}\n");
            $failures++;
        }
    }

    $wordmarkPath = dirname(__DIR__) . '/assets/acc-wordmark-white.png';
    $wordmarkSize = is_file($wordmarkPath) ? getimagesize($wordmarkPath) : false;
    if (!$wordmarkSize || $wordmarkSize[2] !== IMAGETYPE_PNG || $wordmarkSize[0] < $wordmarkSize[1] * 4) {
        fwrite(STDERR, "FAIL /public/landingpage.php: official wordmark asset is missing or invalid\n");
        $failures++;
    }
}

foreach ($pages as $path) {
    try {
        $html = fetchPage($base . $path);
        assertPageHasKeyboardEntryPoint($path, $html, $failures);
        if ($path === '/public/landingpage.php') {
            assertLandingHeader($html, $failures);
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'FAIL ' . $e->getMessage() . "\n");
        $failures++;
    }
}

if ($failures > 0) {
    fwrite(STDERR, "{$failures} accessibility contract assertion(s) failed\n");
    exit(1);
}

echo "PASS: every public/auth page exposes a skip link and main landmark\n";

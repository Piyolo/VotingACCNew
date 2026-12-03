<?php

$root = dirname(__DIR__);
require_once $root . '/includes/functions.php';
$landing = file_get_contents($root . '/public/landingpage.php');
$failures = 0;

function assertTypeContract(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

// Extract the badge expressions from the landing page's .election-type line and
// evaluate them exactly as PHP would, so the rendered text itself is under test
// rather than a copy of the logic.
$badgeFound = (bool) preg_match('/<p class="election-type">(.*?)<\/p>/s', $landing, $badgeMatch);
assertTypeContract('landing page renders an election type badge', $badgeFound);

if ($badgeFound) {
    preg_match_all('/<\?=(.*?)\?>/s', $badgeMatch[1], $exprMatches);
    $code = '';
    foreach ($exprMatches[1] as $expr) {
        $code .= '$__out .= (' . $expr . ');';
    }
    $renderBadge = function (array $election) use ($code): string {
        $__out = '';
        eval($code);
        return $__out;
    };

    assertTypeContract(
        'DSG election badge reads DSG with its faculty',
        $renderBadge(['type' => 'DSG', 'department_name' => 'Faculty of Criminology']) === 'DSG / Faculty of Criminology'
    );
    assertTypeContract(
        'DSG election badge without a joined department still reads DSG',
        $renderBadge(['type' => 'DSG', 'department_name' => null]) === 'DSG'
    );
    assertTypeContract(
        'SSG election badge reads SSG without a department suffix',
        $renderBadge(['type' => 'SSG', 'department_name' => null]) === 'SSG'
    );
    assertTypeContract(
        'badge compares against the stored uppercase type value',
        !str_contains($badgeMatch[1], "'dsg'") && !str_contains($badgeMatch[1], '"dsg"')
    );
}

if ($failures > 0) {
    fwrite(STDERR, "{$failures} landing type assertion(s) failed\n");
    exit(1);
}

echo "PASS: landing page election badges match the stored type\n";

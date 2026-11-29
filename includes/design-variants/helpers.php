<?php

function designVariantSteps(): array
{
    return [
        ['Sign in', 'Use your student ID and activated account.'],
        ['Choose', 'Select candidates for each available position.'],
        ['Confirm', 'Review your ballot, then lock it in.'],
    ];
}

function designVariantElectionType(array $election): string
{
    $type = strtoupper((string) ($election['type'] ?? 'SSG'));
    if ($type === 'DSG' && !empty($election['department_name'])) {
        return 'DSG / ' . $election['department_name'];
    }
    return $type;
}

function designVariantCloseLabel(array $election): string
{
    $date = formatDisplayDate($election['end_date'] ?? null);
    try {
        $time = (new DateTimeImmutable((string) ($election['end_date'] ?? '')))->format('g:i A');
    } catch (Throwable $e) {
        $time = '';
    }
    return $date . ($time !== '' ? ' at ' . $time : '');
}

function designVariantBrand(string $context = 'accvote'): string
{
    return '<a class="dv-brand" href="' . appUrl('public/landingpage.php') . '" aria-label="accvote home">'
        . '<span class="dv-brand-logo"><img src="' . appUrl('assets/logo.png') . '" alt="Aklan Catholic College logo" width="44" height="44"></span>'
        . '<span><strong>' . h($context) . '</strong><small>Aklan Catholic College</small></span>'
        . '</a>';
}

function designVariantActions(): string
{
    return '<nav class="dv-actions" aria-label="Primary actions">'
        . '<a class="dv-primary" href="' . appUrl('student/login.php') . '">Login</a>'
        . '<a class="dv-secondary" href="' . appUrl('student/register.php') . '">Register</a>'
        . '<a class="dv-text-link" href="' . appUrl('public/results.php') . '">Live Results</a>'
        . '</nav>';
}

function designVariantGuideLink(): string
{
    return '<a class="dv-guide-link" href="' . appUrl('guide/index.php') . '">Read the student guide</a>';
}

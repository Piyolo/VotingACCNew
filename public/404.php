<?php
require_once __DIR__ . '/../includes/functions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>accvote | Page not found</title>
<link rel="icon" href="<?= appUrl('assets/logo.png') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= appUrl('assets/theme.css?v=20261129') ?>">
<style>
    :root { --green: #174c3b; --green-deep: #103c2f; --yellow: #f4c542; --paper: #f7f8f4; --ink: #17231d; --muted: #637168; --line: #dfe5dd; }
    * { box-sizing: border-box; }
    html, body { min-height: 100%; margin: 0; }
    body { background: var(--paper); color: var(--ink); font-family: var(--font-body); }
    a { color: inherit; }
    .skip-link { position: fixed; top: -60px; left: 16px; z-index: 5; padding: 10px 14px; background: var(--yellow); }
    .skip-link:focus { top: 12px; }
    .not-found-shell { min-height: 100dvh; display: grid; grid-template-columns: minmax(280px, .85fr) minmax(0, 1.15fr); }
    .not-found-signal { display: flex; flex-direction: column; justify-content: space-between; padding: clamp(28px, 5vw, 72px); background: var(--green); color: #fff; }
    .brand-lockup { display: flex; align-items: center; gap: 14px; }
    .brand-lockup-logo { display: block; flex: none; width: 46px; height: 46px; padding: 0; overflow: hidden; border-radius: 50%; background: transparent; }
    .brand-lockup-logo img { display: block; width: 100%; height: 100%; padding: 0; border-radius: 50%; background: transparent; object-fit: cover; transform: scale(1.14); }
    .wordmark { color: var(--yellow); font-size: 1.55rem; font-weight: 800; letter-spacing: -.055em; }
    .brand-lockup small { display: block; margin-top: 4px; color: rgba(255,255,255,.68); font-size: .72rem; }
    .error-code { margin: 50px 0; color: var(--yellow); font-size: clamp(6rem, 14vw, 13rem); font-weight: 800; line-height: .75; letter-spacing: -.08em; }
    .signal-foot { color: rgba(255,255,255,.64); font-size: .75rem; line-height: 1.6; }
    .not-found-content { display: flex; flex-direction: column; justify-content: center; padding: clamp(32px, 7vw, 110px); }
    .not-found-content h1 { max-width: 12ch; margin: 0; font-family: var(--font-display); font-size: clamp(2.5rem, 5vw, 4.8rem); line-height: .98; letter-spacing: -.06em; }
    .not-found-content p { max-width: 46ch; margin: 24px 0 0; color: var(--muted); font-size: 1rem; line-height: 1.65; }
    .not-found-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 32px; }
    .not-found-actions a { min-height: 46px; display: inline-flex; align-items: center; justify-content: center; padding: 0 20px; border: 1px solid var(--line); border-radius: 6px; background: #fff; font-size: .88rem; font-weight: 700; text-decoration: none; }
    .not-found-actions .primary { border-color: var(--green); background: var(--green); color: #fff; }
    .not-found-actions a:focus-visible, .brand-lockup:focus-visible { outline: 3px solid var(--yellow); outline-offset: 4px; }
    .help-links { display: flex; flex-wrap: wrap; gap: 18px; margin-top: 42px; padding-top: 22px; border-top: 1px solid var(--line); color: var(--muted); font-size: .8rem; }
    .help-links a { text-underline-offset: 3px; }
    @media (max-width: 760px) {
        .not-found-shell { grid-template-columns: 1fr; grid-template-rows: auto 1fr; }
        .not-found-signal { min-height: 180px; padding: 24px; }
        .brand-lockup-logo { width: 38px; height: 38px; }
        .wordmark { font-size: 1.3rem; }
        .error-code { position: absolute; top: 72px; right: 24px; margin: 0; font-size: 5.5rem; opacity: .22; }
        .signal-foot { display: none; }
        .not-found-content { padding: 40px 24px; }
        .not-found-content h1 { font-size: clamp(2.25rem, 10vw, 3.4rem); }
        .help-links { margin-top: 30px; }
    }
</style>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<main class="not-found-shell" id="main-content">
    <section class="not-found-signal" aria-label="Page error">
        <div class="brand-lockup">
            <span class="brand-lockup-logo"><img src="<?= appUrl('assets/logo.png') ?>" alt="Aklan Catholic College logo" width="46" height="46"></span>
            <span><span class="wordmark">accvote</span><small>Aklan Catholic College</small></span>
        </div>
        <div class="error-code" aria-hidden="true">404</div>
        <p class="signal-foot">Aklan Catholic College<br>student elections</p>
    </section>
    <section class="not-found-content" aria-labelledby="not-found-title">
        <h1 id="not-found-title">This page isn't on the ballot.</h1>
        <p>The link may be outdated, or the page may have moved. Return to accvote and continue from there.</p>
        <div class="not-found-actions">
            <a class="primary" href="<?= appUrl('public/landingpage.php') ?>">Back to home</a>
            <a href="<?= appUrl('student/login.php') ?>">Student login</a>
        </div>
        <nav class="help-links" aria-label="Helpful links">
            <a href="<?= appUrl('guide/index.php') ?>">Voting guide</a>
            <a href="<?= appUrl('public/results.php') ?>">Live results</a>
        </nav>
    </section>
</main>
</body>
</html>

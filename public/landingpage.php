<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/db.php';

startSecureSession();
syncElectionStatuses(getDbConnection());

$elections = [];
try {
    $elections = getDbConnection()->query("
        SELECT e.name, e.type, e.department, e.status, e.end_date,
               sy.label AS school_year,
               sy.start_year AS target_school_year_start,
               d.name AS department_name
        FROM elections e
        LEFT JOIN school_years sy ON sy.id = e.target_school_year_id
        LEFT JOIN departments d ON d.code = e.department
        WHERE e.status = 'ongoing'
        ORDER BY e.end_date ASC
    ")->fetchAll();
} catch (Throwable $e) {
    error_log('Landing page election load failed: ' . $e->getMessage());
}

$currentSchoolYearStart = currentSchoolYearStartYear();
$elections = array_values(array_filter($elections, function ($e) use ($currentSchoolYearStart) {
    return (int) ($e['target_school_year_start'] ?? 0) === $currentSchoolYearStart;
}));
// Every ongoing election is rendered; the carousel below reveals a moving
// window of them (3 on desktop, 2 on most phones, 1 on short phones).
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>accvote | Aklan Catholic College</title>
<meta name="description" content="Aklan Catholic College student elections. Sign in to vote and view published results.">
<link rel="icon" href="../assets/logo.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/theme.css?v=20261129">
<style>
    :root {
        --green: #174c3b;
        --green-deep: #103c2f;
        --yellow: #f4c542;
        --paper: #f7f8f4;
        --white: #ffffff;
        --ink: #17231d;
        --muted: #637168;
        --line: #dfe5dd;
    }
    * { box-sizing: border-box; }
    html, body { width: 100%; height: 100%; overflow: hidden; }
    body {
        margin: 0;
        background: var(--paper);
        color: var(--ink);
        font-family: var(--font-body);
        -webkit-font-smoothing: antialiased;
    }
    a { color: inherit; }
    button, a { -webkit-tap-highlight-color: transparent; }
    .skip-link { position: fixed; top: -60px; left: 16px; z-index: 10; background: var(--yellow); color: var(--ink); padding: 10px 14px; }
    .skip-link:focus { top: 12px; }
    .landing-shell {
        height:100dvh;
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(430px, .92fr);
        overflow:hidden;
    }
    .landing-intro {
        position: relative;
        display: flex;
        flex-direction: column;
        min-width: 0;
        padding: clamp(28px, 4.2vw, 64px);
        background: var(--green);
        color: var(--white);
    }
    .landing-header { display: grid; grid-template-columns: auto minmax(0,1fr) auto; align-items: center; gap: clamp(14px,1.6vw,22px); min-width: 0; }
    .school-seal-frame { display: block; flex: none; width: clamp(96px,10vw,150px); height: auto; aspect-ratio: 1; padding: 0; overflow: hidden; border-radius: 50%; background: transparent; }
    .school-seal { display: block; width: 100%; height: 100%; padding: 0; border-radius: 50%; background: transparent; object-fit: cover; transform: scale(1.14); }
    .college-wordmark { display: block; width: 100%; max-width: 350px; height: auto; min-width: 0; }
    .wordmark { align-self: start; justify-self: end; padding: 4px 0; font-size: clamp(1.4rem,2vw,2rem); font-weight: 800; letter-spacing: -.055em; line-height: 1; color: var(--yellow); text-decoration: none; transition: color .18s ease; }
    .wordmark:hover { color: #ffda6a; }
    .hero { margin: auto 0; padding: 28px 0; }
    .hero h1 { margin: 0; max-width: 8ch; font-size: clamp(52px, 6.2vw, 92px); font-weight: 800; line-height: .96; letter-spacing: -.065em; }
    .hero h1 span { position: relative; display: inline-block; }
    .hero h1 span::after { content: ""; position: absolute; left: 0; right: 0; bottom: -7px; height: 7px; background: var(--yellow); }
    .hero p { max-width: 35ch; margin: 26px 0 0; color: rgba(255,255,255,.76); font-size: clamp(.94rem, 1.25vw, 1.08rem); line-height: 1.55; }
    .landing-actions { display: flex; flex-wrap: wrap; gap: 10px; }
    .landing-actions a { min-height: 46px; display: inline-flex; align-items: center; gap: 10px; padding: 0 22px; border: 1px solid transparent; border-radius: 999px; font-size: .9rem; font-weight: 700; text-decoration: none; transition: transform .32s cubic-bezier(.32,.72,0,1), background-color .32s cubic-bezier(.32,.72,0,1), border-color .32s cubic-bezier(.32,.72,0,1), color .32s cubic-bezier(.32,.72,0,1); }
    .landing-actions a:hover { transform: translateY(-1px); }
    .landing-actions a:active { transform: translateY(0) scale(.97); transition-duration: .12s; }
    .landing-actions a:focus-visible, .wordmark:focus-visible { outline: 3px solid var(--yellow); outline-offset: 3px; }
    .action-login { background: var(--yellow); color: var(--ink); }
    .action-login:hover { background: #ffda6a; }
    /* Register uses the same filled-pill design as Login (already applied
       through its .action-login class); no separate visual rule needed. */
    .action-orb { display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; margin-right: -8px; border-radius: 50%; background: rgba(16,60,47,.14); font-size: .8rem; line-height: 1; transition: transform .32s cubic-bezier(.32,.72,0,1), background-color .32s cubic-bezier(.32,.72,0,1); }
    a:hover .action-orb { transform: translateX(2px); background: rgba(16,60,47,.22); }
    .action-results { color: var(--white); text-decoration: underline; text-underline-offset: 4px; gap: 6px; }
    .action-results .action-orb { background: transparent; border: 1px solid rgba(255,255,255,.45); }
    .action-results:hover { color: #ffda6a; }
    .action-results:hover .action-orb { border-color: #ffda6a; background: rgba(16,60,47,.1); }
    .privacy-note { margin: 26px 0 0; color: rgba(255,255,255,.58); font-size: .74rem; line-height: 1.5; }
    .landing-live { min-width: 0; min-height: 0; display: flex; flex-direction: column; overflow: hidden; padding: clamp(28px, 4vw, 58px); background: var(--paper); }
    .live-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 20px; padding-bottom: 22px; border-bottom: 1px solid var(--line); }
    .live-heading h2 { margin: 0; font-size: clamp(1.8rem, 2.7vw, 2.65rem); line-height: 1.05; letter-spacing: -.05em; }
    .live-count { flex: none; color: var(--green); font-size: .78rem; font-weight: 700; }
    .election-list { flex: none; min-height: 0; display: flex; flex-direction: column; justify-content: center; transition: opacity .3s cubic-bezier(.32,.72,0,1); }
    /* Static reveal fallback (first rows only) used when the rotation
       script is not running; the script swaps these for a moving window
       (3 rows desktop, 2 phones, 1 short phone) with a cross-fade. */
    .election-row:nth-child(n+4) { display: none; }
    .election-list.is-rotating .election-row { display: none; }
    .election-list.is-rotating .election-row.is-visible { display: grid; }
    .election-list.is-fading { opacity: 0; }
    .election-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 16px; align-items: center; padding: 22px 0; border-bottom: 1px solid var(--line); }
    .election-row:last-child { border-bottom: 0; }
    .election-type { margin: 0 0 7px; color: var(--green); font-size: .69rem; font-weight: 800; letter-spacing: .09em; }
    .election-row h3 { margin: 0; font-size: clamp(1rem, 1.45vw, 1.25rem); line-height: 1.25; letter-spacing: -.02em; }
    .election-meta { margin: 7px 0 0; color: var(--muted); font-size: .8rem; line-height: 1.4; }
    .ongoing-label { align-self: start; margin-top: 2px; color: var(--green); font-size: .72rem; font-weight: 800; }
    .ongoing-label::before { content: ""; display: inline-block; width: 6px; height: 6px; margin-right: 7px; border-radius: 50%; background: var(--green); vertical-align: 1px; }
    .empty-elections { max-width: 36ch; margin: auto; padding: 30px 0; }
    .empty-elections h3 { margin: 0 0 10px; font-size: 1.3rem; letter-spacing: -.03em; }
    .empty-elections p { margin: 0; color: var(--muted); line-height: 1.6; }
    .guide { padding-top: 22px; border-top: 1px solid var(--line); }
    .guide h2 { margin: 0 0 18px; font-size: 1.05rem; letter-spacing: -.02em; }
    .guide-steps { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 22px; }
    .guide-step strong { display: block; margin-bottom: 6px; color: var(--green); font-size: .86rem; }
    .guide-step p { margin: 0; color: var(--muted); font-size: .74rem; line-height: 1.45; }
    .landing-foot { margin: 22px 0 0; color: var(--muted); font-size: .68rem; }
    @media (max-width: 900px) {
        .landing-shell { grid-template-columns: minmax(0, 1fr); grid-template-rows: minmax(250px, .82fr) minmax(0, 1.18fr); }
        .landing-intro { padding: 22px 26px; }
        .landing-header { grid-template-columns: auto minmax(0,1fr); grid-template-areas: "accvote accvote" "seal wordmark"; gap: 10px 14px; }
        .school-seal-frame { grid-area: seal; width: clamp(96px,16vw,118px); }
        .college-wordmark { grid-area: wordmark; max-width: 340px; }
        .wordmark { grid-area: accvote; font-size: 1.55rem; }
        .hero { padding: 18px 0; }
        .hero h1 { max-width: none; font-size: clamp(40px, 9vw, 58px); line-height: 1; }
        .hero h1 br { display: none; }
        .hero h1 span::after { bottom: -4px; height: 5px; }
        .hero p { display: none; }
        .landing-actions a { min-height: 42px; padding: 0 16px; font-size: .82rem; }
        .privacy-note { display: none; }
        .landing-live { padding: 22px 26px; }
        .live-heading { padding-bottom: 14px; }
        .live-heading h2 { font-size: 1.7rem; }
        .election-list { justify-content: flex-start; }
        .election-row { padding: 14px 0; }
        .election-row:nth-child(n+3) { display: none; }
        .election-list.is-rotating .election-row { display: none; }
        .election-list.is-rotating .election-row.is-visible { display: grid; }
        .guide { padding-top: 14px; }
        .guide h2 { margin-bottom: 12px; }
        .guide-steps { gap: 14px; }
        .landing-foot { display: none; }
    }
    @media (max-width: 520px) {
        .landing-shell { grid-template-rows: minmax(300px, .82fr) minmax(0, 1.18fr); }
        .landing-intro, .landing-live { padding-left: 20px; padding-right: 20px; }
        .landing-header { gap: 8px 12px; }
        .school-seal-frame { width: clamp(84px,21vw,96px); }
        .wordmark { font-size: 1.45rem; }
        .hero { padding: 12px 0; }
        .hero h1 { font-size: clamp(36px,8vw,44px); }
        .landing-actions { gap: 8px; }
        .action-results { padding-left: 8px; }
        .election-row { gap: 10px; }
        .election-row h3 { font-size: .95rem; }
        .ongoing-label { font-size: .66rem; }
        .guide-step p { font-size: .68rem; }
    }
    @media (max-width: 900px) and (max-height: 720px) {
        .landing-shell { grid-template-rows: minmax(250px, .8fr) minmax(0, 1.2fr); }
        .landing-intro, .landing-live { padding-top: 16px; padding-bottom: 16px; }
        .landing-header { gap: 6px 12px; }
        .school-seal-frame { width: 76px; }
        .college-wordmark { max-width: 280px; }
        .wordmark { font-size: 1.35rem; }
        .hero { padding: 8px 0; }
        .hero h1 { font-size: clamp(30px,7vw,40px); }
        .landing-actions a { min-height: 40px; }
        .live-heading { padding-bottom: 10px; }
        .election-row { padding: 10px 0; }
        .election-row:nth-child(n+2) { display: none; }
        .election-list.is-rotating .election-row { display: none; }
        .election-list.is-rotating .election-row.is-visible { display: grid; }
        .election-meta { font-size: .72rem; }
        .guide { padding-top: 10px; }
        .guide h2 { margin-bottom: 8px; }
        .guide-step p { display: none; }
    }
    @media (max-width: 520px) and (max-height: 600px) {
        .live-heading { gap: 10px; }
        .live-heading h2 { font-size: 1.35rem; }
        .empty-elections { margin: 0; padding: 8px 0; }
        .empty-elections h3 { margin-bottom: 4px; font-size: 1rem; }
        .empty-elections p { display: none; }
    }
    @media (max-height: 600px) and (min-width: 600px) and (max-width: 900px) {
        .landing-shell { grid-template-columns: minmax(0, .9fr) minmax(0, 1.1fr); grid-template-rows: minmax(0, 1fr); }
        .landing-intro { border-right: 1px solid rgba(255,255,255,.18); }
    }
    @media (max-height: 720px) and (min-width: 901px) {
        .landing-intro, .landing-live { padding-top: 26px; padding-bottom: 26px; }
        .hero h1 { font-size: clamp(48px, 5.4vw, 72px); }
        .hero p { margin-top: 20px; }
        .election-row { padding: 16px 0; }
        .election-row:nth-child(n+3) { display: none; }
        .guide-step p { display: none; }
        .privacy-note, .landing-foot { display: none; }
    }
    @media (prefers-reduced-motion: reduce) {
        *, *::before, *::after { transition: none !important; }
    }
</style>
<script src="../assets/date-format.js?v=20261125" defer></script>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<main class="landing-shell" id="main-content">
    <section class="landing-intro" aria-labelledby="landing-title">
        <header class="landing-header">
            <span class="school-seal-frame"><img class="school-seal" src="../assets/logo.png" alt="Aklan Catholic College logo" width="150" height="150"></span>
            <img class="college-wordmark" src="../assets/acc-wordmark-white.png" alt="Aklan Catholic College" width="1492" height="250">
            <a class="wordmark" href="<?= appUrl('public/index.php') ?>" aria-label="accvote home">accvote</a>
        </header>
        <div class="hero">
            <h1 id="landing-title">Your campus.<br><span>Your call.</span></h1>
            <p>SSG and DSG elections for ACC students. Sign in with your student ID, choose your candidates, and confirm your vote.</p>
        </div>
        <nav class="landing-actions" aria-label="Primary actions">
            <a class="action-login" href="<?= appUrl('student/login.php') ?>">Login</a>
            <a class="action-login action-register" href="<?= appUrl('student/register.php') ?>">Register</a>
            <a class="action-results" href="<?= appUrl('public/results.php') ?>">Live Results <span class="action-orb" aria-hidden="true">&rarr;</span></a>
        </nav>
        <p class="privacy-note">Ballots are anonymous. Administrators can see who voted, never what they chose.</p>
    </section>

    <section class="landing-live" aria-labelledby="elections-title">
        <header class="live-heading">
            <h2 id="elections-title">Elections right now</h2>
            <span class="live-count"><?= count($elections) ?> ongoing</span>
        </header>

        <div class="election-list">
            <?php if ($elections): ?>
                <?php foreach ($elections as $election): ?>
                    <article class="election-row">
                        <div>
                            <p class="election-type"><?= $election['type'] === 'DSG' ? 'DSG' : 'SSG' ?><?= $election['type'] === 'DSG' && !empty($election['department_name']) ? ' / ' . h($election['department_name']) : '' ?></p>
                            <h3><?= h($election['name']) ?></h3>
                            <p class="election-meta">Closes <?= h(formatDisplayDate($election['end_date'])) ?> at <?= h((new DateTimeImmutable($election['end_date']))->format('g:i A')) ?></p>
                        </div>
                        <span class="ongoing-label">Ongoing</span>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-elections">
                    <h3>No election is live right now</h3>
                    <p>Upcoming elections will appear here when voting opens. You can still browse published results.</p>
                </div>
            <?php endif; ?>
        </div>

        <section class="guide" aria-labelledby="guide-title">
            <h2 id="guide-title">How voting works</h2>
            <div class="guide-steps">
                <div class="guide-step"><strong>Sign in</strong><p>Use your student ID and activated account.</p></div>
                <div class="guide-step"><strong>Choose</strong><p>Select candidates for each available position.</p></div>
                <div class="guide-step"><strong>Confirm</strong><p>Review your ballot, then lock it in.</p></div>
            </div>
        </section>
        <p class="landing-foot">Aklan Catholic College student elections</p>
    </section>
</main>
<script>
(function () {
    var list = document.querySelector('.election-list');
    var rows = list ? Array.prototype.slice.call(list.querySelectorAll('.election-row')) : [];
    var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var ROTATE_MS = 5000;
    var FADE_MS = 300;
    var start = 0;
    var slots = slotsVisible();
    var paused = false;
    var timer = null;

    function slotsVisible() {
        if (window.matchMedia('(min-width: 901px)').matches) {
            return window.matchMedia('(max-height: 720px)').matches ? 2 : 3;
        }
        if (window.matchMedia('(min-width: 600px) and (max-height: 600px)').matches) {
            return 2;
        }
        return window.matchMedia('(max-height: 720px)').matches ? 1 : 2;
    }

    function paint() {
        slots = Math.min(slots, rows.length);
        start = Math.min(start, Math.max(0, rows.length - slots));
        for (var i = 0; i < rows.length; i++) {
            rows[i].classList.toggle('is-visible', i >= start && i < start + slots);
        }
    }

    function advance() {
        start = (start + 1) % rows.length;
        if (reducedMotion) {
            paint();
            return;
        }
        list.classList.add('is-fading');
        window.setTimeout(function () {
            paint();
            list.classList.remove('is-fading');
        }, FADE_MS);
    }

    function schedule() {
        window.clearInterval(timer);
        if (rows.length > slots) {
            timer = window.setInterval(function () {
                if (!paused && !document.hidden) {
                    advance();
                }
            }, ROTATE_MS);
        }
    }

    if (rows.length > slots) {
        list.classList.add('is-rotating');
        var panel = list.closest('.landing-live');
        panel.addEventListener('mouseenter', function () { paused = true; });
        panel.addEventListener('mouseleave', function () { paused = false; });
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) { paused = true; } else { paused = false; }
        });
        window.addEventListener('resize', function () {
            var next = slotsVisible();
            if (next !== slots) {
                slots = next;
                paint();
                schedule();
            }
        });
        paint();
        schedule();
    }
})();
</script>
</body>
</html>

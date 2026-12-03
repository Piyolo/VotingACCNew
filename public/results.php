<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/db.php';

startSecureSession(); // only needed so we can show a dashboard link if logged in

$pdo = getDbConnection();
syncElectionStatuses($pdo);

$ssgLogo = getSiteSetting($pdo, 'ssg_logo');
$departmentLogos = getDepartmentLogos($pdo);

// Inline SVG shown when a candidate has no photo on file.
const AVATAR_FALLBACK = 'data:image/svg+xml;base64,'
    . 'PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA2NCA2NCI+PHJlY3Qgd2lkdGg9IjY0IiBoZWlnaHQ9IjY0IiBmaWxsPSIjZWZlY2UzIi8+PGNpcmNsZSBjeD0iMzIiIGN5PSIyNCIgcj0iMTAiIGZpbGw9IiNiNmMwY2UiLz48cGF0aCBkPSJNMTIgNTZhMjAgMjAgMCAwIDEgNDAgMCIgZmlsbD0iI2I2YzBjZSIvPjwvc3ZnPg==';

function statusMeta(string $status): array
{
    switch ($status) {
        case 'ongoing':  return ['Ongoing', 'ongoing'];
        case 'paused':   return ['Paused', 'paused'];
        case 'scheduled':return ['Upcoming', 'scheduled'];
        case 'upcoming': return ['Upcoming', 'scheduled'];
        case 'draft':    return ['Upcoming', 'scheduled'];
        default:         return ['Ended', 'closed'];
    }
}

function publicResultsRowsHtml(array $position, string $status): string
{
    $candidates = $position['candidates'] ?? [];
    if (!$candidates) {
        return '<div class="empty-card">No candidates registered for this position.</div>';
    }

    $winnerCount = max(1, (int) ($position['winner_count'] ?? 1));
    $outcome = electionTieOutcome([['winner_count' => $winnerCount, 'candidates' => $candidates]], $status);
    $result = $outcome['positions'][0];
    $ranked = $result['candidates'];
    $totalVotes = array_sum(array_column($ranked, 'vote_count'));
    $hasVotes = $totalVotes > 0;
    $cutoffTie = $result['has_tie'];
    $resultsFinal = in_array($status, ['closed', 'archived', 'ended'], true);
    $out = '<ul class="cand-list">';

    foreach ($ranked as $candidate) {
        $voteCount = (int) $candidate['vote_count'];
        $percentage = $totalVotes > 0 ? round(($voteCount / $totalVotes) * 100, 1) : 0;
        $isWinner = $candidate['is_winner'];
        $isCutoffTie = $hasVotes && $cutoffTie && $voteCount === $result['cutoff_votes'];
        $rowClass = 'cand-row' . ($isWinner ? ' is-winner' : '') . ($isCutoffTie ? ' is-cutoff-tie' : '');
        $badge = $isWinner
            ? '<span class="lead-badge">' . ($resultsFinal ? 'Winner' : 'Leading') . '</span>'
            : ($isCutoffTie ? '<span class="lead-badge">Cutoff tie</span>' : '');
        $photo = !empty($candidate['photo']) ? $candidate['photo'] : AVATAR_FALLBACK;

        $out .= '<li class="' . $rowClass . '">';
        $out .= '<span class="rank">' . $candidate['rank'] . '</span>';
        $out .= '<img class="avatar" src="' . h($photo) . '" alt="" loading="lazy" onerror="this.onerror=null;this.src=\'' . AVATAR_FALLBACK . '\'">';
        $out .= '<div class="cand-main">';
        $out .= '<div class="line1"><span class="name">' . h($candidate['name']) . ' ' . $badge . '</span><span class="count">' . $voteCount . ' &middot; ' . $percentage . '%</span></div>';
        if (!empty($candidate['party'])) {
            $out .= '<div class="line2">' . h($candidate['party']) . '</div>';
        }
        $out .= '<div class="bar-track"><div class="bar-fill" data-w="' . $percentage . '" style="width:' . $percentage . '%"></div></div>';
        $out .= '</div></li>';
    }

    return $out . '</ul>';
}

/**
 * Builds everything that lives inside the #resultsRoot container:
 * every visible election's cards. Rendered once server-side for the
 * initial page, then re-fetched every 15s via ?partial=1 so results
 * update without a full page reload (and without losing scroll position).
 */
function renderResultsMarkup(PDO $pdo): string
{
    $ssgLogo = getSiteSetting($pdo, 'ssg_logo');
    $departmentLogos = getDepartmentLogos($pdo);

    $elections = $pdo->query(
        "SELECT e.*, sy.label AS target_school_year_label,
                sy.start_year AS target_school_year_start
         FROM elections e
         LEFT JOIN school_years sy ON sy.id = e.target_school_year_id
         WHERE e.status != 'draft'
         ORDER BY e.start_date ASC"
    )->fetchAll();

    // Visibility filter first, so the batched queries below only touch
    // elections that will actually render.
    $elections = array_values(array_filter($elections, function ($e) {
        return electionResultsVisible($e['results_visibility'], $e['status'], $e['end_date'], $e['target_school_year_start']);
    }));

    // Batch 1 — every visible election's positions in one query (was: one
    // prepared statement per election inside the render loop). Global
    // ORDER BY ep.id keeps each election's rows contiguous and in the same
    // relative order the per-election query produced.
    $positionsByElection = [];
    $candidatesByPosition = [];
    $turnoutByElection = [];
    $visibleIds = array_map(function ($e) { return (int) $e['id']; }, $elections);
    if ($visibleIds) {
        $eidList = implode(',', $visibleIds); // ints — safe to inline
        foreach ($pdo->query("
            SELECT ep.election_id, ep.position_id, ep.winner_count, p.title
            FROM election_positions ep
            JOIN positions p ON p.id = ep.position_id
            WHERE ep.election_id IN ($eidList)
            ORDER BY ep.id ASC
        ")->fetchAll() as $row) {
            $positionsByElection[(int) $row['election_id']][] = $row;
        }

        // Batch 2 — turnout for all visible elections at once. Counted from
        // ballot_submissions, the same lock the student dashboard reads:
        // a submitted ballot can be empty, in which case votes holds
        // nothing to count but the student still voted.
        foreach ($pdo->query("
            SELECT election_id, COUNT(DISTINCT user_id) AS ballots
            FROM ballot_submissions
            WHERE election_id IN ($eidList)
            GROUP BY election_id
        ")->fetchAll(PDO::FETCH_KEY_PAIR) as $eid => $ballots) {
            $turnoutByElection[(int) $eid] = (int) $ballots;
        }

        // Batch 3 — every position's candidates in one query (was: one
        // grouped COUNT per position). Leading position_id keeps each
        // position's rows contiguous; the remaining ORDER BY matches the
        // old per-position ordering exactly.
        $positionIds = [];
        foreach ($positionsByElection as $rows) {
            foreach ($rows as $row) {
                $positionIds[] = (int) $row['position_id'];
            }
        }
        if ($positionIds) {
            $pidList = implode(',', $positionIds); // ints — safe to inline
            foreach ($pdo->query("
                SELECT c.position_id, c.id, c.name, c.photo, c.party,
                       COUNT(v.id) AS vote_count
                FROM candidates c
                LEFT JOIN votes v ON v.candidate_id = c.id
                WHERE c.position_id IN ($pidList)
                GROUP BY c.position_id, c.id, c.name, c.photo, c.party
                ORDER BY c.position_id ASC, vote_count DESC, c.name ASC
            ")->fetchAll() as $row) {
                $candidatesByPosition[(int) $row['position_id']][] = $row;
            }
        }
    }

    // Batch 4 — eligible-voter counts in one grouped pass. Same definition
    // as admin/api/elections.php's electionTurnout(): active accounts that
    // aren't dropped or graduated. SSG uses the total; each DSG uses its
    // faculty's count.
    $eligibleAll = 0;
    $eligibleByDept = [];
    foreach ($pdo->query("
        SELECT department, COUNT(*) AS n
        FROM users
        WHERE registration_status = 'active'
          AND account_status NOT IN ('dropped','graduated')
        GROUP BY department
    ")->fetchAll() as $row) {
        $n = (int) $row['n'];
        $eligibleAll += $n;
        if ($row['department'] !== null) {
            $eligibleByDept[$row['department']] = $n;
        }
    }

    $out = '';

    foreach ($elections as $e) {
        $eid = (int) $e['id'];
        $positions = $positionsByElection[$eid] ?? [];
        // Turnout: distinct voters whose votes land on this election's positions,
        // against the number of students actually eligible for this scope.
        $ballotsCast = $turnoutByElection[$eid] ?? 0;
        $eligible = ($e['type'] === 'DSG' && !empty($e['department']))
            ? (int) ($eligibleByDept[$e['department']] ?? 0)
            : $eligibleAll;

        [$statusText, $statusClass] = statusMeta($e['status']);

        $out .= '<section class="elec">';
        $out .= '<header class="elec-head reveal">';
        $out .= '<div class="elec-logo">' . electionLogoHtml($e['type'], $e['department'], $ssgLogo, $departmentLogos) . '</div>';
        $out .= '<div class="elec-title"><h2>' . h($e['name']) . '</h2><div class="elec-sub">'
            . ($e['type'] === 'SSG'
                ? 'Supreme Student Government'
                : 'Department Student Government' . ($e['department'] ? ' &mdash; ' . h($e['department']) : ''));
        $out .= ' <span class="elec-dates">&middot; ' . formatDisplayDate($e['start_date']) . '&ndash;' . formatDisplayDate($e['end_date']) . '</span>';
        $out .= '</div></div>';
        $out .= '<div class="status-stack">';
        $out .= '<span class="status ' . $statusClass . '"><span class="dot"></span>' . $statusText . '</span>';
        if (!empty($e['target_school_year_label'])) {
            $out .= '<span class="sy-tag">SY ' . h($e['target_school_year_label']) . '</span>';
        }
        $out .= '</div>';
        $out .= '</header>';

        $out .= '<div class="turnout reveal"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="t-icon"><rect x="4" y="4" width="16" height="17" rx="2"/><path d="M8 4V2h8v2"/><path d="m9 12 2 2 4-4"/></svg>'
            . '<b>' . $ballotsCast . '</b>&nbsp;ballot' . ($ballotsCast === 1 ? '' : 's') . ' cast'
            . ($eligible > 0 ? ' <span class="t-pct">(' . round($ballotsCast / $eligible * 100) . '% of ' . $eligible . ' eligible voters)</span>' : '')
            . '</div>';

        if (empty($positions)) {
            $out .= '<div class="empty-card reveal">No positions were configured for this election.</div>';
        }

        foreach ($positions as $position) {
            $candidates = $candidatesByPosition[(int) $position['position_id']] ?? [];
            $totalVotes = array_sum(array_column($candidates, 'vote_count'));

            $out .= '<section class="pos-block reveal">';
            $out .= '<h3>' . h($position['title']) . '</h3>';
            $out .= '<p class="pos-total">' . (int) $totalVotes . ' vote' . ((int) $totalVotes === 1 ? '' : 's') . ' cast for this position</p>';
            $out .= publicResultsRowsHtml(['winner_count' => $position['winner_count'], 'candidates' => $candidates], $e['status']);
            $out .= '</section>';
        }

        $out .= '</section>';
    }

    if ($out === '') {
        $out = '<div class="empty-card big reveal">'
            . '<div class="empty-seal">?</div><h2>No results are available yet</h2>'
            . '<p>Results appear here once an election&rsquo;s visibility window opens &mdash; check back soon.</p></div>';
    }

    return $out;
}

// Partial mode: the client-side poller replaces only this fragment every
// cycle, so the page itself never reloads (scroll position, theme, and the
// "updated Ns ago" ticker all survive).
if (isset($_GET['partial'])) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<div id="resultsRoot" data-root>' . renderResultsMarkup($pdo) . '</div>';
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>accvote | Live results</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/theme.css?v=20261129">
<link rel="stylesheet" href="../assets/public.css?v=20261129">
<style>
/* Civic editorial identity shared with landingpage.php: paper field,
   deep-green chrome, yellow accents, hairline borders, no glass. */
:root{
    --green:#174c3b; --green-deep:#103c2f; --green-soft:#0e642e;
    --yellow:#f4c542; --yellow-light:#ffda6a;
    --paper:#f7f8f4; --paper-dim:#eef1ee;
    --ink:#17231d; --muted:#637168; --line:#dfe5dd;
    --display:'Sora',system-ui,sans-serif;
    --body:'Inter',system-ui,-apple-system,sans-serif;
    --mono:'IBM Plex Mono',ui-monospace,monospace;
    --ease-flip:cubic-bezier(.32,.72,0,1);
}
*{box-sizing:border-box;}
body{margin:0;font-family:var(--body);background:var(--paper);color:var(--ink);-webkit-font-smoothing:antialiased;}
img{max-width:100%;}
a{color:inherit;}
.wrap{max-width:900px;margin:0 auto;padding:0 1.5rem;}
@media(max-width:640px){.wrap{padding:0 1rem;}}

.reveal{opacity:0;transform:translateY(14px);transition:opacity .6s var(--ease-flip),transform .6s var(--ease-flip);}
.reveal.in-view{opacity:1;transform:none;}
@media(prefers-reduced-motion:reduce){.reveal{opacity:1;transform:none;transition:none;}}

/* ---- Nav: the same solid green chrome as the landing intro ---- */
.nav{position:sticky;top:0;z-index:100;background:var(--green);border-bottom:1px solid rgba(255,255,255,.14);}
.nav-inner{display:flex;align-items:center;justify-content:space-between;padding:.85rem 0;gap:1rem;}
.brand{display:flex;align-items:center;gap:.7rem;text-decoration:none;min-width:0;}
.brand-logo{display:block;flex:0 0 auto;width:36px;height:36px;padding:0;overflow:hidden;border-radius:50%;background:transparent;}
.brand-logo img{display:block;width:100%;height:100%;padding:0;border-radius:50%;background:transparent;object-fit:cover;transform:scale(1.14);}
.brand .name{color:#fff;font-weight:700;font-size:.92rem;line-height:1.2;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.brand .name small{display:block;color:var(--yellow);font-weight:500;font-size:.64rem;letter-spacing:.08em;text-transform:uppercase;}
.nav-actions{display:flex;align-items:center;gap:.5rem;flex-shrink:0;}
.nav-actions a{display:inline-flex;align-items:center;min-height:40px;padding:0 20px;border-radius:999px;font-weight:700;font-size:.82rem;text-decoration:none;color:#fff;transition:transform .32s var(--ease-flip),background-color .32s var(--ease-flip);}
.nav-actions a:hover{transform:translateY(-1px);color:var(--yellow);}
.nav-actions a:active{transform:translateY(0) scale(.97);transition-duration:.12s;}
.nav-actions a.solid{background:var(--yellow);color:var(--ink);}
.nav-actions a.solid:hover{background:var(--yellow-light);transform:translateY(-1px);color:var(--ink);}

/* ---- Page head / live strip ---- */
.page-head{padding:2.75rem 0 1.25rem;display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:1rem;}
.page-head h1{font-family:var(--display);font-weight:800;font-size:clamp(1.8rem,4vw,2.6rem);margin:0;color:var(--green-deep);letter-spacing:-.02em;}
.page-head p{margin:.35rem 0 0;color:var(--muted);font-size:.95rem;}
.live-chip{display:inline-flex;align-items:center;gap:.55rem;font-family:var(--mono);font-size:.74rem;font-weight:500;letter-spacing:0;white-space:nowrap;color:var(--green);}
.live-chip .live-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--green-soft);animation:pulseDot 2s var(--ease-flip) infinite;}
@keyframes pulseDot{0%,100%{box-shadow:0 0 0 0 rgba(14,100,46,.35);}50%{box-shadow:0 0 0 6px rgba(14,100,46,0);}}
@media(prefers-reduced-motion:reduce){.live-dot{animation:none;}}

/* ---- Election sections: flat white surfaces on hairline frames ---- */
#resultsRoot{display:flex;flex-direction:column;gap:2.25rem;padding-bottom:3.5rem;}
.elec{background:#fff;border:1px solid var(--line);border-radius:18px;padding:1.75rem 1.75rem 1.5rem;}
.elec-head{display:flex;align-items:center;gap:1rem;margin-bottom:1rem;flex-wrap:wrap;}
.elec-logo{width:52px;height:52px;padding:0;border-radius:50%;background:var(--paper-dim);overflow:hidden;flex-shrink:0;display:flex;align-items:center;justify-content:center;}
.elec-logo img{display:block;width:100%;height:100%;padding:0;border-radius:50%;object-fit:cover;background:transparent;}
.elec-logo svg{width:55%;height:55%;color:var(--muted);}
.elec-title{flex:1;min-width:200px;}
.elec-title h2{font-family:var(--display);font-weight:700;font-size:1.3rem;margin:0 0 .15rem;color:var(--ink);line-height:1.2;}
.elec-sub{color:var(--muted);font-size:.82rem;}
.elec-dates{font-family:var(--mono);font-size:.72rem;color:#94a3b8;}
.status-stack{display:flex;flex-direction:column;align-items:flex-end;gap:.35rem;flex-shrink:0;}
.status{display:inline-flex;align-items:center;gap:.4rem;font-family:var(--mono);font-size:.66rem;font-weight:500;letter-spacing:0;flex-shrink:0;}
.status .dot{width:6px;height:6px;border-radius:50%;background:currentColor;}
.status.ongoing{color:var(--green-soft);}
.status.scheduled{color:#3730a3;}
.status.paused{color:#92400e;}
.status.closed{color:#b91c1c;}
.sy-tag{display:inline-flex;align-items:center;font-family:var(--mono);font-size:.62rem;font-weight:500;color:var(--muted);white-space:nowrap;border:1px solid var(--line);border-radius:999px;padding:.2rem .6rem;}

.turnout{display:flex;align-items:center;gap:.55rem;font-size:.86rem;color:var(--muted);background:var(--paper);border:1px solid var(--line);border-radius:10px;padding:.6rem .9rem;margin-bottom:1.25rem;}
.turnout b{color:var(--ink);font-weight:700;}
.t-icon{width:16px;height:16px;color:var(--green);flex-shrink:0;}
.t-pct{font-family:var(--mono);font-size:.74rem;}

.pos-block{margin:1.4rem 0 0;}
.pos-block h3{font-family:var(--mono);font-size:.78rem;letter-spacing:.1em;text-transform:uppercase;color:var(--green-deep);margin:0 0 .1rem;padding-top:1.1rem;border-top:1px solid var(--paper-dim);}
.pos-block:first-of-type h3{border-top:none;}
.pos-total{margin:0 0 .8rem;font-size:.76rem;color:var(--muted);}

.cand-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:.65rem;}
.cand-row{display:flex;gap:.85rem;align-items:flex-start;background:var(--paper);border:1px solid var(--line);border-radius:12px;padding:.75rem .9rem;}
.rank{width:24px;height:24px;border-radius:50%;background:var(--paper-dim);color:var(--muted);font-family:var(--mono);font-size:.7rem;font-weight:600;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:.35rem;}
.cand-row.is-winner>.rank{background:var(--yellow);color:var(--ink);}
.avatar{width:44px;height:44px;border-radius:50%;object-fit:cover;background:var(--paper-dim);flex-shrink:0;}
.cand-main{flex:1;min-width:0;}
.line1{display:flex;justify-content:space-between;align-items:center;gap:.75rem;}
.name{font-weight:700;font-size:.92rem;color:var(--ink);}
.count{font-family:var(--mono);font-size:.78rem;color:var(--muted);white-space:nowrap;font-weight:600;}
.cand-row.is-winner .name{font-size:1.12rem;}
.cand-row.is-winner .count{font-size:.95rem;}
.lead-badge{font-family:var(--mono);font-size:.6rem;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--green-deep);background:var(--paper-dim);border-radius:999px;padding:.18rem .5rem;vertical-align:2px;}
.line2{font-size:.72rem;color:var(--muted);margin-top:.1rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.bar-track{height:8px;border-radius:99px;background:var(--line);margin-top:.55rem;overflow:hidden;}
.bar-fill{height:100%;border-radius:99px;background:var(--green);transform-origin:left;animation:growBar .9s var(--ease-flip) both;}
.cand-row.is-winner .bar-fill{background:var(--yellow);}
@keyframes growBar{from{transform:scaleX(0);}to{transform:scaleX(1);}}
@media(prefers-reduced-motion:reduce){.bar-fill{animation:none;}}

.empty-card{background:#fff;border:1px dashed var(--line);border-radius:12px;padding:1.4rem;text-align:center;color:var(--muted);font-size:.9rem;}
.empty-card.big{padding:4rem 2rem;margin-top:2rem;}
.empty-card.big h2{font-family:var(--display);color:var(--green-deep);margin:.9rem 0 .3rem;}
.empty-card.big p{margin:0;}
.empty-seal{width:64px;height:64px;margin:0 auto;border-radius:50%;border:2px solid var(--green);color:var(--green);font-family:var(--display);font-weight:800;font-size:1.6rem;display:flex;align-items:center;justify-content:center;}

/* ---- Mobile: tighten the composition so cards read as rows, not scatter ---- */
@media(max-width:640px){
    .page-head{padding:1.9rem 0 1rem;gap:.75rem;}
    .page-head h1{font-size:clamp(1.55rem,7vw,1.9rem);}
    .live-chip{font-size:.68rem;}
    #resultsRoot{gap:1.4rem;padding-bottom:2.5rem;}
    .elec{padding:1.15rem 1rem 1.05rem;border-radius:14px;}
    .elec-head{gap:.7rem;align-items:center;margin-bottom:.7rem;}
    .elec-logo{width:42px;height:42px;}
    .elec-title{min-width:0;flex:1;}
    .elec-title h2{font-size:1.05rem;}
    .elec-sub{font-size:.74rem;}
    .status-stack{align-items:flex-end;gap:.3rem;}
    .status{font-size:.6rem;}
    .sy-tag{font-size:.58rem;padding:.15rem .5rem;}
    .turnout{flex-wrap:wrap;font-size:.8rem;padding:.55rem .7rem;gap:.4rem;}
    .turnout .t-pct{flex-basis:100%;padding-left:1.55rem;}
    .pos-block{margin-top:1rem;}
    .pos-block h3{padding-top:.9rem;font-size:.72rem;}
    .cand-list{gap:.5rem;}
    .cand-row{gap:.65rem;padding:.6rem .7rem;border-radius:10px;}
    .rank{width:22px;height:22px;margin-top:.55rem;font-size:.66rem;}
    .avatar{width:38px;height:38px;margin-top:.1rem;}
    .name{font-size:.88rem;}
    .count{font-size:.72rem;}
    .cand-row.is-winner .name{font-size:1rem;}
    .cand-row.is-winner .count{font-size:.85rem;}
    .lead-badge{font-size:.56rem;vertical-align:1px;}
    .bar-track{height:6px;}
    .empty-card{padding:1.1rem .9rem;}
    .empty-card.big{padding:3rem 1.5rem;}
    footer{padding:1.3rem .8rem;font-size:.74rem;}
}

footer{background:var(--green-deep);color:rgba(255,255,255,.66);text-align:center;padding:1.6rem 1rem;font-size:.8rem;}
footer b{color:#fff;}
a:focus-visible,button:focus-visible{outline:2px solid var(--yellow);outline-offset:2px;}
</style>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<nav class="nav">
    <div class="wrap nav-inner">
        <a href="landingpage.php" class="brand">
            <span class="brand-logo"><img src="../assets/logo.png" alt="School seal"></span>
            <span class="name">Aklan Catholic College<small>Live Election Results</small></span>
        </a>
        <div class="nav-actions">
            <?php if (!empty($_SESSION['user_id'])): ?>
                <a href="../student/dashboard.php" class="solid">Dashboard</a>
            <?php else: ?>
                <a href="../student/login.php" class="solid">Student Login</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<main class="wrap" id="main-content">
    <div class="page-head">
        <div>
            <h1>Vote Wisely!</h1>
            <p>Official tallies, updated automatically.</p>
        </div>
        <span class="live-chip" title="Results refresh automatically every 15 seconds">
            <span class="live-dot"></span> Live &middot; updated <span id="lastUpdated">just now</span>
        </span>
    </div>

    <div id="resultsRoot"><?= renderResultsMarkup($pdo) ?></div>
</main>

<footer>
    <b>Aklan Catholic College</b> &middot; Student Elections &middot; <?= date('Y') ?> &middot; One vote per position, fully confidential
</footer>

<script>
(function () {
    const root = document.getElementById('resultsRoot');
    const updatedEl = document.getElementById('lastUpdated');
    let lastRefresh = Date.now();

    function refresh() {
        return fetch(location.pathname + '?partial=1', { headers: { 'X-Requested-With': 'fetch' } })
            .then(res => res.ok ? res.text() : Promise.reject(res.status))
            .then(html => {
                const tmp = document.createElement('div');
                tmp.innerHTML = html;
                const fresh = tmp.querySelector('[data-root]');
                if (fresh) root.innerHTML = fresh.innerHTML;
                lastRefresh = Date.now();
                observeReveals();
            })
            .catch(() => { /* keep showing the last good data on transient errors */ });
    }

    setInterval(() => {
        // Skip polling while the tab is hidden to be polite to the server.
        if (!document.hidden) refresh();
    }, 15000);

    // "Updated Xs ago" ticker.
    setInterval(() => {
        const secs = Math.round((Date.now() - lastRefresh) / 1000);
        updatedEl.textContent = secs < 3 ? 'just now' : secs + 's ago';
    }, 1000);

    // Reveal-on-scroll for freshly rendered blocks.
    let io = null;
    function observeReveals() {
        const els = root.querySelectorAll('.reveal:not(.in-view)');
        if (!('IntersectionObserver' in window)) {
            els.forEach(el => el.classList.add('in-view'));
            return;
        }
        if (!io) {
            io = new IntersectionObserver(entries => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('in-view');
                        io.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.1 });
        }
        els.forEach(el => io.observe(el));
    }
    observeReveals();
})();
</script>
</body>
</html>

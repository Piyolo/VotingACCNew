# HANDOFF — Election Results Report redesign (for Claude)

## 1. Mission

Redesign the **admin Election Results Report** so the **on-screen preview** and the **print/PDF output** are a **1-to-1 match** of the four official `.docx` templates in `templates/`. The current implementation is close (typography, margins, table geometry all match) but has **one known gap** (see §5.1 — the logo images are missing) and any redesign must keep the contract tests in §7 green.

**Success criteria**

1. Preview HTML/CSS and print HTML/CSS render the same document, matching the `.docx` spec in §4.
2. All gates in §7 pass (the primary gate, `node tests/report_rendering.cjs`, is fully runnable inside this folder).
3. No behavior regressions from §6.

This folder is a **self-contained copy** of the relevant project files. Originals live at `C:\xampp\htdocs\voting-app3-qoder\` and must not be modified by work done here — apply the final redesign back to the originals deliberately, file by file.

---

## 2. Folder contents

```
report-export-for-claude/
├── HANDOFF_INSTRUCTIONS.md        ← this file
├── admin/
│   └── dashboard.php              ← ALL report logic: preview, print, data building, embedded print CSS
├── assets/
│   ├── admin-overrides.css        ← ALL on-screen preview CSS (#appShell .report-*)
│   ├── theme.css                  ← design tokens the report CSS references (--ink, --line, …)
│   └── date-format.js             ← needed by tests/admin_rendering.cjs
├── tests/
│   ├── report_rendering.cjs       ← ★ PRIMARY GATE / target-state spec (runs standalone here)
│   ├── election_results_contract.php  ← reference: print/preview contracts (needs full project)
│   ├── admin_ui_contract.php      ← reference: mostly non-report; report pins at lines 367–369
│   ├── admin_rendering.cjs        ← runnable here; 2 known pre-existing non-report failures
│   ├── ui_simplification_contract.php ← reference: .report-preview must stay a neutral card (line 146)
│   ├── http_smoke.ps1             ← reference: report string pins at lines 738, 2222–2227
│   └── extract_admin_js.php       ← utility: prints extracted JS path for `node --check`
├── templates/
│   ├── General Report Example.docx / General Report Template.docx
│   ├── Winners Example.docx / Winners Template.docx
│   ├── acc-seal-1.08in.png        ← extracted: ACC school seal (from word/media/image1.png)
│   └── acc-wordmark-2.17x0.36in.jpeg ← extracted: script wordmark (word/media/image2.jpeg)
└── tools/
    └── docx_*.ps1                 ← PowerShell extractors that produced the spec in §4 (re-runnable)
```

Tests resolve files as `path.join(__dirname, '..', 'admin', ...)` — the `admin/`, `assets/`, `tests/` structure is required and already correct.

---

## 3. Architecture — how the report feature works

All logic is in `admin/dashboard.php` (JavaScript embedded in the PHP page). Key locations **as copied**:

| Line | Symbol | Role |
|---|---|---|
| 175–185 | (inline `<style>`) | legacy `.report-preview h4`, `.report-row`, `.report-section-row` CSS |
| 3934 | `filterResultsElections(elections, schoolYearId)` | scopes elections to the selected school year |
| 4522 | `adminResultRowsHtml(position, status)` | results-table winner rows (shares `computeWinners`) |
| 4699 | `let lastReportData = null` | single state: `{type, schoolYearLabel, sections, selected, anyUnfinished}` |
| 4705 | `reportOrdinal(rank)` | `1 → "1st"` etc. |
| 4710 | `reportCandidateClass(candidate)` | `rank-{n} is-winner` |
| 4714 | `computeWinners(position)` | winner/tie/zero-vote computation (see §6) |
| 4731 | `buildReportSections(details)` | election details → report sections (positions + computed winners) |
| 4762 | `reportYearLabel(label)` | `2026-2027 → "2026 - 2027"` |
| 4768 | `reportOrganizationName(section)` | SSG → `SUPREME STUDENT GOVERNMENT (SSG)`; DSG → faculty name uppercased |
| 4775 | `reportPaperHeader(section, type, schoolYearLabel)` | **SHARED header markup — single source of truth for preview AND print** |
| 4785 | `renderReportsView()` | Reports view: scope toggle (General / School-wide SSG / Faculty DSG), controls, preview area |
| 4837 | `reportSectionsForPrint()` | returns only checkbox-selected sections |
| 4855 | `setResultsStatus(message)` | writes `#resultsStatus` (`role="status" aria-live="polite"`) |
| 4860 | `generateReport()` | gathers details → `buildReportSections` → `lastReportData` → `renderReportPreview()`; toggles `aria-busy` |
| 4901 | `renderReportPreview()` | on-screen preview HTML into `#reportPreviewArea` |
| 4955 | `reportPrintableHTML()` | **standalone HTML document string with the embedded print `<style>` (lines ~4978–5008)** |
| 5011 | `openReportPrintPreview(autoPrint)` | `window.open` + `document.write(docHtml)` + optional `win.print()` |

**Data flow:** `renderReportsView` → user picks scope/school year → `generateReport()` → `buildReportSections()` (per position: `computeWinners()`) → `lastReportData` → **`renderReportPreview()`** (screen) and later **`reportPrintableHTML()`** (print window). Both call **`reportPaperHeader()`**, so header changes made there propagate to both outputs automatically.

**Styles split:**

- **Screen preview:** `assets/admin-overrides.css` — layout `#appShell .report-workspace/preview/section-picker` (3843–3935), controls (5905–6015), document heading + dark-theme `.report-preview-label` (6017–6045), **the paper styles** (6093–6250: `.report-section` page-margin padding, `.report-paper-*` pt header scale, `.general-position-table`, `.report-winners-table`, `.report-position > h5`), responsive blocks (4770, 5221–5255, 5490, 6653–6886).
- **Print:** embedded inside `reportPrintableHTML()` in `admin/dashboard.php` (~4978–5008): `@page{margin:10mm 25.4mm 25.4mm}`, Aptos stack, pt sizes, equal-thirds columns, caps rules, per-election `break-before: page`.
- Design tokens (`--ink`, `--line`, `--muted`, `--surface-2`, `--font-display`) come from `assets/theme.css` (light + dark values).

---

## 4. Target state — extracted from the official `.docx` templates

Originals: `C:\Users\Piolo Mangilog\OneDrive\Documents\Work\ACC Capstone\{General Report,Winners} {Example,Template}.docx` (copies in `templates/`). The spec below was machine-extracted; re-run `tools/docx_body.ps1`, `tools/docx_structure.ps1`, `tools/docx_detail.ps1`, `tools/docx_font.ps1` against `templates/*.docx` to verify anything.

### Page geometry
- Letter page (12240 × 15840 twips).
- **Margins: top 567 twips = 10 mm; left/right/bottom 1440 twips = 25.4 mm**; header/footer distance 708.
- Current app matches this: print `@page{margin:10mm 25.4mm 25.4mm}`, preview `.report-section{padding: 10mm 25.4mm 25.4mm}`.

### Font
- **Aptos** (Office theme `minorHAnsi`), document default **12 pt**. No explicit paragraph spacing anywhere (`before=0 after=0 line=auto`) — spacing comes from **blank paragraphs** and font line-height, not margins.

### Header block — centered, repeats at the top of every election page
| # | Element | Spec | In app today? |
|---|---|---|---|
| 1 | ACC seal (`acc-seal-1.08in.png`) | **1.08 in × 1.08 in** (991772 EMU), centered | ❌ **MISSING — see §5.1** |
| 2 | Script wordmark (`acc-wordmark-2.17x0.36in.jpeg`) | **2.17 in × 0.36 in** (1983545 × 332710 EMU), centered | ❌ **MISSING — see §5.1** |
| 3 | `Official Elections` | 14 pt, centered | ✅ `.report-paper-kicker` |
| 4 | School year, e.g. `2024 - 2025` | 14 pt, centered (`reportYearLabel` formats) | ✅ `.report-paper-year` |
| 5 | `GENERAL RESULTS` / `WINNERS RESULTS` | **bold 18 pt**, centered (the paragraph-mark rPr reads 9 pt; the text runs are 18 pt — use 18) | ✅ `.report-paper-title` |
| 6 | Organization | **bold 16 pt**, centered, e.g. `SUPREME STUDENT GOVERNMENT (SSG)` | ✅ `.report-paper-org` |
| 7 | Election name | bold, uppercase text, centered, inherits 12 pt | ✅ `.report-paper-election` |

### General report body
- Position heading: **bold 14 pt, LEFT-aligned** (e.g. `GOVERNOR`) → `.report-position > h5` / print `.general-position h4`.
- Table: **all borders `none`**, width 100%, **equal thirds** (docx grid `3116 / 3117 / 3117` twips ≈ 33/34/33 %).
- **Header row exists in the Template** (`[Rank] | [Name] | [Vote Count]`) — keep it; the filled Example file drops it, but tests pin the header markup.
- **All cells left-aligned — including vote counts** (votes are NOT right-aligned in the template).
- Cell padding: Word default cell margins (L/R 108 twips = 0.075 in ≈ 5.4 pt, T/B 0). App currently uses `4pt 6pt` — close; tighten if chasing pixel-parity.
- Winner rows: rank **underlined** (contract-pinned), name rendered **ALL CAPS** (as in the examples).
- One blank 14 pt paragraph between position blocks → app approximates with `margin: 0 0 12pt` on `.report-position`.

### Winners report body
- Table: **all borders none**, **50/50 columns** (docx grid `4675 / 4675` twips) → `td:first-child{width:50%}`.
- Columns `POSITION | NAME`; **no visible header row** (`thead` hidden in print, sr-only clipped on screen — markup must keep the `<th>` pair, see §7 pins).
- Body cells **ALL CAPS** (`JOHN LLOYD CRUZ`), except `.tie-cell` / `.who-none` rows which stay normal case.
- Winner rank underlined (same contract as General).

### Page breaks
- One election per printed page: `.general-section + .general-section {break-before: page}` (and same for `.winners-section`).
- Header elements get `break-after: avoid`.

### "The line" — resolved
There are **no** paragraph borders, page borders, or table borders anywhere in the templates. The only horizontal graphic elements are the **two images** (seal + script wordmark). Do not invent a divider line; the template has none.

---

## 5. Known gap & explicit task list

### 5.1 Missing logo images (the known 1:1 difference)
The templates open every page with the **ACC seal (1.08 in square)** followed by the **script wordmark (2.17 × 0.36 in)**, both centered, *above* `Official Elections`. The app renders neither. Assets are provided:
- `templates/acc-seal-1.08in.png`
- `templates/acc-wordmark-2.17x0.36in.jpeg`

**To close the gap:** copy them into the app's asset pipeline (e.g. `assets/images/…` in the original project), emit them from `reportPaperHeader()` (so preview + print both get them), size them exactly (1.08 in ≈ 103.7 px; 2.17 in ≈ 208.3 px × 0.36 in ≈ 34.6 px), centered, and mirror the sizes in the embedded print CSS. `reportPaperHeader` currently returns a template literal — extend it, don't fork it.

### 5.2 Everything else in §4 is already implemented
Treat the existing preview/print CSS as a faithful base; the redesign should focus on the logo step plus any visual refinements you identify while comparing against `templates/*.docx` (best viewed side-by-side in Word).

---

## 6. Behavior invariants that must survive any redesign

1. **Zero-vote positions produce NO winners.** `computeWinners` returns `winners: []` when every `vote_count` is 0 (`noVotes` flag); the report shows `No votes cast for this position`, never an invented name. Your10196/10197/10198-style fixtures depend on this.
2. **Tie cutoff uses `boundaryRank`** = rank of the candidate occupying the last seat (not `winnerCount` itself). Cutoff-tied candidates go to `tiedCandidates`; winners report shows `Tie — seat unfilled` (+ `Cutoff: …`); tie rows use class `tie-cell`.
3. **Finished statuses:** `['closed', 'archived', 'ended']` (contract-pinned string — do not reword).
4. **Provisional notice:** unfinished selections show `this document reflects current vote counts, not final results` in the preview only.
5. **Section selection:** checkboxes `id="reportSection${index}"` with `<label for>`, select-all, and print blocked with toast `Select at least one election to print.` when nothing is selected.
6. **Status region:** `#resultsStatus` (`role="status" aria-live="polite"`) + `aria-busy` toggling on `#reportPreviewArea`; success message `Report ready — N elections included.`
7. **Shared header:** preview and print must keep calling `reportPaperHeader()` — do not duplicate header markup.
8. **Winner emphasis:** print `.general-position-table .is-winner .candidate-rank` keeps `text-decoration:underline` (contract).

---

## 7. Gates — what to run and what the tests pin

### Runnable inside this folder (verified passing at handoff)
```powershell
# primary gate / target-state spec — 30+ checks, PASS at handoff
node tests/report_rendering.cjs

# syntax gates (PHP at C:\xampp\php\php.exe on this machine)
C:\xampp\php\php.exe -l admin\dashboard.php
$p = C:\xampp\php\php.exe tests\extract_admin_js.php admin/dashboard.php
node --check $p

# runnable but has 2 KNOWN pre-existing non-report failures (administrator view label,
# results metric cards) — do not chase them; everything else passes
node tests/admin_rendering.cjs
```

**`tests/report_rendering.cjs` is the spec.** Read it fully before editing. It asserts: exact header strings, pt font sizes in both CSS layers, page-margin padding, equal-thirds widths, left-aligned votes, caps rules, winners-table markup, tie/zero-vote behavior, section selection, provisional notice, and the shared `reportPaperHeader` output.

### Reference-only (need the full original project / live server)
Run these in `C:\xampp\htdocs\voting-app3-qoder\`, not here:
- `php tests/election_results_contract.php` — reads `admin/api/elections.php`, `student/dashboard.php`, the public results page. **Report pins (lines 154–158):** finished-status string; winners `<th>Position</th><th>Candidate Name</th>` present and `<th>Election</th>` absent; `<h4>${escapeHtml(position.title)}</h4>` above tables; `.general-position-table .is-winner .candidate-rank` + `text-decoration:underline` (in `dashboard.php`); `#appShell .general-section .ranked-candidate .candidate-votes { … grid-column: auto; }` (in `admin-overrides.css`).
- `php tests/admin_ui_contract.php` — **report pins at 367–369:** `renderReportPreview` contains `id="reportSection${index}"`; rule `html[data-theme="dark"] #appShell .report-preview-label` contains `color: var(--brand-green-accent);`.
- `php tests/ui_simplification_contract.php` — `#appShell .report-preview` must remain a neutral read-only card (line 146 list: no pill radius / decorative fluff).
- `tests/http_smoke.ps1` — **string pins:** line 738 `function reportPrintableHTML(){` must reach `reportSectionsForPrint()` within 600 chars; lines 2226–2227 `const noVotes = candidates.length > 0 && candidates.every`, a standalone `noVotes,` line, and `winnerCount: position.winner_count || 1, ...result`.

### Known pre-existing failures (in the original project — unrelated to reports, leave alone)
`admin_ui_contract.php` 8 failures (participation timestamp, preview limits, faculty turnout ledger, four metric cards, status-table region, tab-bar IDs, reduced-motion, register columns) · `admin_rendering.cjs` 2 · `admin_redesign_contract.php` 2 (faculty turnout logo column).

### Function-name pins
`report_rendering.cjs` line 27 requires all of: `reportOrdinal, computeWinners, buildReportSections, reportCandidateClass, reportSectionsForPrint, reportYearLabel, reportOrganizationName, reportPaperHeader, renderReportPreview, reportPrintableHTML`. Also, the original project's in-app guide (`guide/data/annotations.php`, ~lines 4523–4610) anchors on `async function generateReport(){` and `function computeWinners(position){` — renaming those breaks the guide annotations.

---

## 8. Design system (app chrome — not the paper)

Palette: green `#15803d` / `#166534`, yellow `#facc15`, off-white `#f6f7f1`, dark-green rail `#123c2c`; **flat corners, no shadows**. The report paper itself is a plain black-on-white document inside that chrome — keep the paper neutral; the chrome green belongs to controls/labels only. Dark theme is supported (`html[data-theme="dark"]`) — any new preview elements need dark-mode rules (see the `.report-preview-label` emerald rule as the pattern).

---

## 9. Verifying beyond tests

**Live app (original project):** XAMPP at `http://localhost/voting-app3-qoder/` (start `C:\xampp\apache\bin\httpd.exe` + `C:\xampp\mysql\bin\mysqld.exe` if down), log in `admin` / `admin123`, then in the browser console:
```js
showPanel('results'); resultsView = 'reports';
await renderResults(); await generateReport();
```
Measure with `getComputedStyle` (font family must resolve to `Aptos`, sizes 18.67/18.67/24/21.33/16 px for kicker/year/title/org/election, `.report-section` padding `37.8px 96px 96px` = 10 mm/25.4 mm, equal thirds ≈ 178/184/178 px). Check the console for errors (`browser.console` level `error` → must be 0). Screenshots require the desktop window to be visible; otherwise verify via computed styles/rects. Note: `generateReport()` needs the results panel visible (hidden panel → zero rects).

**Template side-by-side:** open `templates/*.docx` in Word next to the print preview (`Print preview` button opens the generated HTML in a new window).

---

## 10. Scope rules

- Only files inside `C:\xampp\htdocs\voting-app3-qoder\` may be changed when applying the redesign back; **nothing in the original project has been modified by creating this export.**
- When the redesign is done here, port the diffs back to `admin/dashboard.php` and `assets/admin-overrides.css` (and add the logo assets), then re-run §7 in the original project.
- Concurrent writers have been observed on the original repo — re-grep after editing there.

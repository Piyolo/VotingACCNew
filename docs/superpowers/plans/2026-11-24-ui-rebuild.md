# Accvote UI Rebuild Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the visual layer of every public, student, and admin screen with the approved accvote design system while leaving all voting behaviour, APIs, and security code unchanged.

**Architecture:** A single shared stylesheet (`assets/accvote.css`) owns tokens, base elements, and components. Each PHP page drops its inline palette and old stylesheet links, adopts the new markup/classes, and keeps every existing ID, form name, and JS-dependent class. Old stylesheets are deleted only after all references are gone. Inline JS is never extracted; only its visual constants may change.

**Tech Stack:** PHP 8.3 templates, vanilla CSS, DM Sans via Google Fonts, Chart.js 4.4.1 + SheetJS 0.18.5 (existing pinned CDN tags), existing PowerShell/PHP test scripts.

**Spec:** `docs/superpowers/specs/2026-11-24-ui-rebuild-design.md`

## Global Constraints

- Palette is exact: forest `#103B2C`, forest-deep `#0B2C21`, cream `#F7F5ED`, cream-selected `#F1ECDD`, amber `#E8A816`, amber-deep `#B07D10`, ink `#1F2420`, muted `#6B7269`, hairline `#DCD7C7`, surface `#FFFFFF`, danger `#B4472E`.
- Typography is DM Sans only (400/500/600/700/800); no Sora, Inter, IBM Plex Mono, or serif display face.
- No gradients, no elevation shadows, no dark-mode toggle, no sidebar on authenticated screens, no card-heavy layouts, no step-by-step ballot wizard.
- Corners 2px (panels/buttons/nav); circles only for avatars and radios. Pills only for election status.
- Ballot stays one page: keep `voteForm`, `ballotProgressFill`, `ballotProgressLabel`, `ballotConfirmModal`, `ballotSuccessModal`, `submitBtn`, `data-max-select`, and `data-step` attributes.
- Every existing element `id`, form field `name`, API URL, `data-*` hook, and class name referenced by inline JS must be preserved. Restyle those classes; do not rename them.
- Chart.js and SheetJS CDN tags keep their current SRI hashes and `defer` attributes.
- `guide/` tour content and `docs/design-examples/` are untouched.
- Commit after every task.

## Review Focus

These conditions are implied by the spec but not exercised by the static contract tests; each is pinned by the test named in its owning task.

| Input / condition | Expected behaviour | Owning task / test |
|---|---|---|
| Admin ballot preview (`?preview=1` + admin session) | Preview banner renders and submit remains disabled; no vote can be cast | Task 5, preview-mode assertions |
| Student with `password_reset_pending` | Redirect to `change-password.php` before any dashboard markup | Task 4, redirect assertion |
| Combined ballot spanning SSG + DSG | Election blocks remain ordered SSG then DSG, with `data-combined="1"` and per-election hidden inputs intact | Task 5, combined-ballot assertions |
| Multi-select position capped at 3 senators | `data-max-select="3"` and the live count element survive restyling | Task 5, multi-select assertions |
| Results visibility `always` / `after close` / `never` | Server-side gating untouched; new markup never exposes hidden tallies | Task 6, visibility assertion |

---

### Task 1: Shared design system and contract test

**Files:**
- Create: `assets/accvote.css`
- Create: `tests/ui_contract.php`

**Interfaces:**
- Consumes: nothing.
- Produces: token names `--forest`, `--forest-deep`, `--cream`, `--cream-selected`, `--amber`, `--amber-deep`, `--ink`, `--muted`, `--hairline`, `--surface`, `--danger`; class vocabulary `.topnav`, `.topnav-brand`, `.topnav-links`, `.topnav-user`, `.page-shell`, `.page-head`, `.page-title`, `.page-meta`, `.section-head`, `.section-num`, `.section-title`, `.section-aside`, `.panel`, `.panel-head`, `.panel-body`, `.feature`, `.feature-title`, `.feature-copy`, `.feature-actions`, `.btn`, `.btn-forest`, `.btn-outline`, `.btn-amber`, `.chip`, `.chip-ongoing`, `.chip-scheduled`, `.chip-closed`, `.progress`, `.progress-fill`, `.progress-count`, `.ballot-row`, `.ballot-radio`, `.ballot-avatar`, `.ballot-name`, `.ballot-meta`, `.ballot-platform`, `.result-row`, `.result-name`, `.result-pct`, `.result-track`, `.result-fill`, `.result-lead`, `.table`, `.table-head`, `.table-row`, `.split-hero`, `.hero-left`, `.hero-right`, `.auth-split`, `.auth-panel`, `.auth-form`, `.muted`. Later tasks consume these exact names.

- [ ] **Step 1: Write the failing contract test**

Create `tests/ui_contract.php`, a PHP CLI script that reads each target file as text, records pass/fail per assertion, prints `PASS <name>` / `FAIL <name>`, and exits `1` if any check fails. A missing target file is a FAIL, not a PHP warning — use `is_file()` before `file_get_contents()`. Its initial assertions: `assets/accvote.css` exists and contains each of the 11 exact token values and each of the class names listed in Interfaces above.

- [ ] **Step 2: Run the test to verify it fails**

Run: `php tests/ui_contract.php`
Expected: FAIL for the missing `assets/accvote.css` and every token/class assertion.

- [ ] **Step 3: Implement `assets/accvote.css`**

Write the stylesheet with, in order: `:root` tokens; reset and body defaults; DM Sans `@import`-free font stack (the font is loaded by `<link>` on each page); base typography; layout primitives (`.page-shell`, `.split-hero`, `.auth-split`, `.topnav`); components from the Interfaces list; `@media (max-width: 768px)` single-column rules and `@media (max-width: 480px)` spacing tightening; `:focus-visible` outlines in forest/amber. Candidate rows are flat hairline rows, selected state = cream fill + 3px amber left rule + filled radio. No shadows, gradients, or theme variants.

- [ ] **Step 4: Run the test to verify it passes**

Run: `php tests/ui_contract.php`
Expected: PASS for all token and class assertions.

- [ ] **Step 5: Commit**

```bash
git add assets/accvote.css tests/ui_contract.php
git commit -m "feat(ui): add shared accvote design system and contract test"
```

---

### Task 2: Public surfaces — landing, results, 404

**Files:**
- Modify: `public/landingpage.php`, `public/results.php`, `public/404.php`
- Test: `tests/ui_contract.php`

**Interfaces:**
- Consumes: all tokens and classes from Task 1.
- Produces: nothing consumed by later tasks.

- [ ] **Step 1: Add failing assertions to the contract test**

For each of the three files assert: contains `accvote.css`, contains `DM+Sans`, does not contain `Sora`, `IBM+Plex+Mono`, `--navy`, `--lime`, or `#84cc16`; `landingpage.php` contains `.split-hero`, `.hero-left`, `.hero-right`, `.btn-amber`, `.btn-outline`; `results.php` contains `.result-row`, `.result-fill`, `.result-lead`, and an explicit abstention label; `404.php` has no stylesheet link and contains a small inlined token block with `#103B2C` and `#F7F5ED`.

- [ ] **Step 2: Run the test to verify it fails**

Run: `php tests/ui_contract.php`
Expected: FAIL for the newly added public-page assertions; Task 1 assertions still PASS.

- [ ] **Step 3: Restyle the three pages**

Replace the Sora/Inter/IBM Plex Mono `<link>` with the single DM Sans `<link>` (same `preconnect` pattern). Remove the inline `:root` blocks from `landingpage.php` and `results.php`; add `accvote.css` links. Rebuild landing markup as the two-panel split from spec §4.1; rebuild results panels from spec §4.4 with bar rows and abstention. Keep `404.php` self-contained with only a small token block. Preserve all existing IDs, form names, and inline JS.

- [ ] **Step 4: Run the test to verify it passes**

Run: `php tests/ui_contract.php`
Expected: all PASS.

- [ ] **Step 5: Commit**

```bash
git add public/landingpage.php public/results.php public/404.php tests/ui_contract.php
git commit -m "feat(ui): rebuild public landing, results, and 404"
```

---

### Task 3: Auth surfaces — student login, register, admin login

**Files:**
- Modify: `student/login.php`, `student/register.php`, `admin/login.php`
- Test: `tests/ui_contract.php`

**Interfaces:**
- Consumes: `.auth-split`, `.auth-panel`, `.auth-form`, `.btn-forest`, `.btn-outline`, `.muted` from Task 1.
- Produces: nothing consumed by later tasks.

- [ ] **Step 1: Add failing assertions to the contract test**

For all three files assert: contains `accvote.css` and `DM+Sans`; does not contain `Sora`, `--navy`, `--gold`, or `#84cc16`; contains `.auth-split`, `.auth-panel`, `.auth-form`. Additionally assert each original form field `name` and the existing submit button `id` are still present (copy the exact names from the current source into the assertions before editing).

- [ ] **Step 2: Run the test to verify it fails**

Run: `php tests/ui_contract.php`
Expected: FAIL for the new auth-page assertions.

- [ ] **Step 3: Restyle the auth pages**

Replace stylesheet/font links with `accvote.css` + DM Sans. Replace the centred white card / navy sidebar layout with the forest-and-cream split from spec §4.2. Keep every form control, label, validation message, inline script, field name, and button ID untouched; change only wrappers, classes, and CSS. `admin/login.php` currently inlines its CSS — remove that block.

- [ ] **Step 4: Run the test to verify it passes**

Run: `php tests/ui_contract.php`
Expected: all PASS.

- [ ] **Step 5: Commit**

```bash
git add student/login.php student/register.php admin/login.php tests/ui_contract.php
git commit -m "feat(ui): rebuild student and admin auth screens"
```

---

### Task 4: Student dashboard shell and home

**Files:**
- Modify: `student/dashboard.php` (branch B shell + home panel region, roughly lines 880–1200)
- Test: `tests/ui_contract.php`, `tests/extract_admin_js.php`

**Interfaces:**
- Consumes: `.topnav`, `.topnav-brand`, `.topnav-links`, `.topnav-user`, `.page-shell`, `.page-head`, `.page-title`, `.page-meta`, `.panel`, `.feature` from Task 1.
- Produces: the top-nav markup pattern reused by Task 5, 6, and 7.

- [ ] **Step 1: Add failing assertions to the contract test**

Assert `student/dashboard.php` contains `accvote.css`, `DM+Sans`, `.topnav`, `.page-shell`; does not contain `Sora`, `IBM+Plex+Mono`, `data-theme`, or `sidebar`; still contains `id="hamburgerBtn"` only if the inline JS still references it (verify first — if JS references it, keep the element hidden or restyled as the mobile nav toggle). Add the Review Focus test: assert the string `change-password.php` redirect remains present.

- [ ] **Step 2: Run the test to verify it fails**

Run: `php tests/ui_contract.php`
Expected: FAIL for the new student-shell assertions.

- [ ] **Step 3: Restyle the shell and home branch**

Replace the sidebar with the forest top navigation; keep the hamburger element if JS uses it, repurposed as the mobile menu toggle. Replace the two old stylesheet links and Sora font link with `accvote.css` + DM Sans. Remove both inline `:root`/theme blocks. Rebuild the home panel per spec §4.3 using `.feature` and `.panel`. Do not touch PHP queries, `electionUiStatus`, `formatCountdown`, or any branch conditions.

- [ ] **Step 4: Run contract and JS parse checks**

Run:
```bash
php tests/ui_contract.php
php tests/extract_admin_js.php student/dashboard.php | ForEach-Object { node --check $_ }
```
Expected: contract all PASS; `node --check` exits 0 with no output.

- [ ] **Step 5: Commit**

```bash
git add student/dashboard.php tests/ui_contract.php
git commit -m "feat(ui): rebuild student dashboard shell and home"
```

---

### Task 5: Student dashboard — all-in-one ballot

**Files:**
- Modify: `student/dashboard.php` (branch A, roughly lines 338–560)
- Test: `tests/ui_contract.php`, `tests/extract_admin_js.php`

**Interfaces:**
- Consumes: `.section-head`, `.section-num`, `.section-title`, `.ballot-row`, `.ballot-radio`, `.ballot-avatar`, `.ballot-name`, `.ballot-meta`, `.ballot-platform`, `.progress`, `.progress-fill`, `.progress-count`, `.btn-amber` from Task 1; top-nav pattern from Task 4.
- Produces: nothing consumed by later tasks.

- [ ] **Step 1: Add failing assertions to the contract test**

Assert the ballot branch still contains `id="voteForm"`, `id="ballotProgressFill"`, `id="ballotProgressLabel"`, `id="ballotConfirmModal"`, `id="ballotSuccessModal"`, `id="submitBtn"`, `data-combined`, `data-max-select`, `data-step`, `data-candidate-name`; contains `.ballot-row` and `.section-num`; and does **not** contain `Next:`, `Skip this position`, or `data-wizard`. Add the Review Focus assertions: (a) `isPreview` and the disabled `submitBtn` expression remain; (b) combined-election hidden inputs `combined_elections[]` remain; (c) `data-max-select="3"` support remains; (d) the SSG-before-DSG `usort` block remains.

- [ ] **Step 2: Run the test to verify it fails**

Run: `php tests/ui_contract.php`
Expected: FAIL for the new ballot assertions.

- [ ] **Step 3: Restyle the ballot markup**

Keep the exact DOM structure, all form inputs, all IDs, and all `data-*` attributes. Change wrappers/classes only: flat `.ballot-row` candidate rows with avatar, radio, name, metadata, platform; numbered `.section-head` position headings; one thin progress rail. Selected styling comes from `.ballot-row.is-selected` in `assets/accvote.css` and must match the existing JS class toggles — read the inline JS first and keep whichever class it currently toggles, adding `.is-selected` alongside it if needed. No wizard, no per-position Next buttons, no change to `vote.php`.

- [ ] **Step 4: Run contract and JS parse checks**

Run:
```bash
php tests/ui_contract.php
php tests/extract_admin_js.php student/dashboard.php | ForEach-Object { node --check $_ }
```
Expected: contract all PASS; `node --check` exits 0.

- [ ] **Step 5: Commit**

```bash
git add student/dashboard.php tests/ui_contract.php
git commit -m "feat(ui): restyle all-in-one ballot without changing its flow"
```

---

### Task 6: Student dashboard — results and account branches

**Files:**
- Modify: `student/dashboard.php` (remaining branches), `student/change-password.php`, `student/update-account.php`
- Test: `tests/ui_contract.php`

**Interfaces:**
- Consumes: `.result-row`, `.result-fill`, `.result-lead`, `.panel`, `.btn-forest`, `.auth-form` from Task 1.
- Produces: nothing consumed by later tasks.

- [ ] **Step 1: Add failing assertions to the contract test**

Assert `student/dashboard.php` results branch contains `.result-row`, `.result-fill`, `.result-lead`; assert `change-password.php` and `update-account.php` contain `accvote.css` and `DM+Sans` and no `Sora`/`--navy`; assert all three files retain their existing form field names and IDs (copy exact values from current source). Add the Review Focus assertion: the server-side results-visibility branch in `student/dashboard.php` still contains the `visibility` / `after_close` condition strings — no client-side tally data was added.

- [ ] **Step 2: Run the test to verify it fails**

Run: `php tests/ui_contract.php`
Expected: FAIL for the new assertions.

- [ ] **Step 3: Restyle results and account panels**

Apply spec §4.3 and §4.4 component classes. For `change-password.php` and `update-account.php`, replace font links with DM Sans and link `accvote.css`; convert their centred cards to `.panel` / `.auth-form` shapes. Keep all validation and redirect logic untouched.

- [ ] **Step 4: Run the test to verify it passes**

Run: `php tests/ui_contract.php`
Expected: all PASS.

- [ ] **Step 5: Commit**

```bash
git add student/dashboard.php student/change-password.php student/update-account.php tests/ui_contract.php
git commit -m "feat(ui): rebuild student results and account screens"
```

---

### Task 7: Admin dashboard — stylesheet extraction and shell

**Files:**
- Modify: `admin/dashboard.php` (head, inline `<style>`, shell markup)
- Test: `tests/ui_contract.php`, `tests/extract_admin_js.php`

**Interfaces:**
- Consumes: all tokens and classes from Task 1; top-nav pattern from Task 4.
- Produces: admin-specific rules live in `assets/accvote.css` under an `/* admin */` section; no other file consumes them.

- [ ] **Step 1: Add failing assertions to the contract test**

Assert `admin/dashboard.php` contains `accvote.css` and `DM+Sans`, contains `.topnav`, and contains no `<style>` block; does not contain `Sora`, `IBM+Plex+Mono`, `data-theme`, `#84cc16`, or `sidebar`; still contains the two CDN script tags with their existing SRI hashes.

- [ ] **Step 2: Run the test to verify it fails**

Run: `php tests/ui_contract.php`
Expected: FAIL for the new admin assertions.

- [ ] **Step 3: Extract CSS and rebuild the shell**

Move the entire inline `<style>` block from `admin/dashboard.php` into the `/* admin */` section of `assets/accvote.css`, translating its token names to the shared tokens while keeping every selector that inline JS references. Replace the font link with DM Sans and add the `accvote.css` link. Replace the sidebar with the forest top navigation from spec §4.5. Do not touch any `<script>` block, PHP logic, or API call.

- [ ] **Step 4: Run contract and JS parse checks**

Run:
```bash
php tests/ui_contract.php
php tests/extract_admin_js.php admin/dashboard.php | ForEach-Object { node --check $_ }
```
Expected: contract all PASS; `node --check` exits 0.

- [ ] **Step 5: Commit**

```bash
git add admin/dashboard.php assets/accvote.css tests/ui_contract.php
git commit -m "feat(ui): extract admin CSS and rebuild admin shell"
```

---

### Task 8: Admin dashboard — panel layouts and chart palette

**Files:**
- Modify: `admin/dashboard.php` (panel markup + Chart.js colour constants)
- Test: `tests/ui_contract.php`, `tests/extract_admin_js.php`

**Interfaces:**
- Consumes: `.feature`, `.panel`, `.table`, `.table-head`, `.table-row`, `.chip`, `.chip-ongoing`, `.chip-scheduled`, `.chip-closed`, `.result-fill` from Task 1.
- Produces: nothing consumed by later tasks.

- [ ] **Step 1: Add failing assertions to the contract test**

Assert `admin/dashboard.php` markup contains `.feature`, `.panel`, `.table-head`, `.chip-ongoing`, `.chip-scheduled`, `.chip-closed`; assert it retains every panel navigation token string (`overview`, `elections`, `candidates`, `students`, `results`, `school-year`, `audit-log`) and the IDs consumed by the inline JS (copy the exact `getElementById` values from the current source into the assertions). Assert Chart.js config contains `#103B2C` and `#E8A816` and no `#84cc16`.

- [ ] **Step 2: Run the test to verify it fails**

Run: `php tests/ui_contract.php`
Expected: FAIL for the new panel assertions.

- [ ] **Step 3: Restyle the seven panels**

Apply spec §4.5: overview feature block + election table; elections list/detail with status chips; candidates, students, school year, audit log as hairline tables/forms; results panels and charts in palette colours. Change class names only where no inline JS selector depends on them; where a JS-referenced class must change, update the selector in the same edit. The only allowed inline-JS edits are Chart.js colour constants and selector renames made necessary by markup changes.

- [ ] **Step 4: Run contract and JS parse checks**

Run:
```bash
php tests/ui_contract.php
php tests/extract_admin_js.php admin/dashboard.php | ForEach-Object { node --check $_ }
```
Expected: contract all PASS; `node --check` exits 0.

- [ ] **Step 5: Commit**

```bash
git add admin/dashboard.php tests/ui_contract.php
git commit -m "feat(ui): restyle all seven admin panels"
```

---

### Task 9: Retire old stylesheets and run full verification

**Files:**
- Delete: `assets/style.css`, `assets/dashboard-app.css`
- Test: `tests/ui_contract.php` plus the project's full suite

**Interfaces:**
- Consumes: completed work from Tasks 1–8.
- Produces: a clean repository with one themed stylesheet.

- [ ] **Step 1: Add a failing assertion that no page references the old stylesheets**

Assert no themed PHP file contains `style.css` or `dashboard-app.css`. Run: `php tests/ui_contract.php`. Expected: PASS — Tasks 2–8 already removed the links. If FAIL, the failing assertion names the file; remove the leftover link before continuing.

- [ ] **Step 2: Delete the old stylesheets**

Run: `git rm assets/style.css assets/dashboard-app.css`
Expected: both files staged for deletion.

- [ ] **Step 3: Run the full automated suite**

Run each and record output:
```bash
php tests/ui_contract.php
php tests/schema_parity.php
powershell -ExecutionPolicy Bypass -File tests\verify-local-env.ps1
powershell -ExecutionPolicy Bypass -File tests\http_smoke.ps1
php tests/extract_admin_js.php admin/dashboard.php | ForEach-Object { node --check $_ }
php tests/extract_admin_js.php student/dashboard.php | ForEach-Object { node --check $_ }
```
Expected: contract all PASS; schema parity PASS; env verifier PASS; HTTP smoke 445 PASS / 0 FAIL; both `node --check` calls exit 0.

- [ ] **Step 4: Browser spot-check at three widths**

Open each screen from spec §4 at 1440px, 390px, and 320px. For each: no horizontal scroll, top nav reaches all destinations, the ballot candidate rows are ≥48px tap targets and the submit bar is visible, results bars and chips are legible, admin tables don't clip, and modals open and close. Fix any regression in the owning task's files and re-run that task's checks.

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "chore(ui): retire legacy stylesheets and verify rebuild"
```

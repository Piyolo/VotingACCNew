# UI Rebuild — Design Spec

**Date:** 2026-11-24
**Status:** Approved for implementation planning
**Project:** School Voting System (`C:\xampp\htdocs\voting-app3`)

## 1. Purpose and success criteria

Replace the visual layer of the entire voting application while leaving its functional design untouched. The current UI (navy/lime sidebar dashboards, Sora + Inter + IBM Plex Mono, light/dark toggle, rounded cards and shadows) reads as generic AI-generated work to the project's judges. The rebuild must look deliberate, warm, and human-made.

Success:

- Every user-visible screen uses one coherent visual system derived from the reference images supplied by the project owner.
- No behavioural change: all PHP logic, database access, APIs, security controls, form field names, element IDs, and JavaScript hooks remain intact.
- The all-in-one ballot flow is preserved — all positions on one page, one submission, existing confirmation modal. No step-by-step wizard.
- Layout works at desktop and mobile widths down to 320px without horizontal scrolling.
- The existing test suite still passes.

### Explicit decisions (confirmed with the project owner)

| Decision | Choice |
|---|---|
| Scope | All surfaces — public, student, and admin |
| Identity | New `accvote` wordmark treatment, reference palette family |
| Character | Warm and human + quietly modern; deliberately not editorial/print-like or formal-institutional |
| Implementation | Template restructure + a shared design system; not a CSS-only override |
| Palette | Exact colors from the reference images (Section 3) |
| Ballot | Keep the current all-in-one structure; do not adopt the reference images' step-by-step wizard |
| Type | DM Sans throughout (refined sans variant); no serif display face |
| Mobile | First-class responsive behaviour required |

## 2. Scope

### In scope

| Surface | Files |
|---|---|
| Landing page | `public/landingpage.php` |
| Public results | `public/results.php` |
| 404 | `public/404.php` |
| Student auth | `student/login.php`, `student/register.php` |
| Student dashboard (home, ballot, results, account) | `student/dashboard.php` |
| Student account helpers | `student/change-password.php`, `student/update-account.php` |
| Admin auth | `admin/login.php` |
| Admin dashboard (7 panels) | `admin/dashboard.php` |
| Stylesheets | `assets/style.css`, `assets/dashboard-app.css`, new `assets/accvote.css` |

### Out of scope

- All PHP business logic, `includes/functions.php`, `config/*`, `admin/api/*`, `student/vote.php`, `student/draft.php`, `student/dashboard-data.php`, `student/photo.php`, `student/icon.php`, `student/change-password.php` and `student/update-account.php` server-side handling, `student/logout.php`, `admin/logout.php`, `public/health.php`, `public/index.php`.
- Database schema, migrations, seed data, security headers, CSRF, rate limits, session handling.
- The `guide/` interactive tour: its copy, annotations, and screenshots describe the old navy/lime UI and will be stale. Flagged as a follow-up; not silently rewritten here.
- The `docs/design-examples/` mockups are retained as exploration artifacts and are not used as production code.

## 3. Visual system

### 3.1 Palette (exact values from the reference)

| Token | Hex | Use |
|---|---|---|
| `--forest` | `#103B2C` | Top navigation, primary buttons, hero panels, selected text |
| `--forest-deep` | `#0B2C21` | Hover/pressed states |
| `--cream` | `#F7F5ED` | Page background, dark-panel foreground text |
| `--cream-selected` | `#F1ECDD` | Selected row / candidate fill |
| `--amber` | `#E8A816` | Primary confirm action, progress fill, current nav underline, number markers |
| `--amber-deep` | `#B07D10` | Section numbers and small amber text on cream |
| `--ink` | `#1F2420` | Body headings, rules, device frame |
| `--muted` | `#6B7269` | Secondary text, metadata |
| `--hairline` | `#DCD7C7` | Borders, dividers, empty tracks |
| `--surface` | `#FFFFFF` | Panels on cream background |
| `--danger` | `#B4472E` | Errors only |

No gradients, no box-shadows for elevation, no glassmorphism, no dark-mode theme toggle. Status is conveyed with three chip styles: solid forest fill (ongoing), dashed outline (scheduled/paused/beige), and beige fill (closed/archived).

### 3.2 Typography

- **Family:** DM Sans, weights 400 / 500 / 600 / 700 / 800. Fallback: `Trebuchet MS`, `system-ui`, `sans-serif`.
- **Loading:** one Google Fonts `<link>` with `preconnect`, pinned to the same URL on every themed page.
- **Scale:** page title 32–40px / -1.2px tracking; section title 20–26px / -0.6px; body 14–16px; metadata 11–12px; micro-labels 10–11px uppercase with ~1px letter-spacing (used sparingly — status and table headers only).
- **Line height:** 1.45 body, 1.05–1.15 display.
- No second display face. No eyebrow label above every heading. No helper paragraph under every heading.

### 3.3 Shape and components

- Corners: 2px on buttons, nav, and panels; 0–4px elsewhere. Circular avatars and radio controls are the only soft shapes.
- Structure: hairline rules and whitespace create hierarchy instead of cards and shadows.
- Buttons: solid forest (default), 1px forest outline (secondary), solid amber (final confirm/destructive-adjacent). Minimum 44px tall, 48px on touch.
- Top navigation: forest bar, `accvote.` wordmark left, links centre, user/logout right. Active link marked with a 2px amber underline. No sidebar on any authenticated screen.
- Candidate rows: full-width hairline-separated rows. Avatar (circular), radio, name, course/year, platform. Selected = cream fill + 3px amber left rule + filled radio. Not an amber ring around a card.
- Progress: a single thin rail (3px) with amber fill, plus a `2/4` style count. No segmented "step 1 of 4" wizard on the ballot.
- Results: name + percentage + count on one line, 5px bar track in hairline with forest fill, amber "Leading" chip. Abstention shown explicitly in muted grey.
- Tables: hairline row dividers, uppercase micro-labels in the header, no zebra striping unless needed for very wide tables.
- Modals: square-cornered cream panel, forest primary action, outline secondary action.

### 3.4 Mobile behaviour

- Breakpoint: 768px switches to single column; 480px tightens spacing and type.
- Right-hand info rail (ballot, admin overview) folds into the page header or above the content; it never becomes a horizontal scroller.
- Candidate rows stack: avatar + name on one line, course/year and platform below, indented under the avatar.
- Every candidate row is a full-width tap target ≥48px tall.
- Form inputs and selects are ≥16px to prevent iOS Safari focus zoom.
- Sticky submit bar at the bottom with bottom padding on content so nothing is obscured.
- Wide admin tables become stacked rows at narrow widths where feasible; otherwise a labelled, keyboard-scrollable container — never silent clipping.
- No horizontal page scroll at 320px.

### 3.5 Accessibility

- Preserve existing `label`, `fieldset`, `legend`, `aria-*`, focus order, and error announcements.
- Visible `:focus-visible` outline in forest or amber on every interactive element.
- Colour is never the only status indicator: chips keep their text labels.
- Touch targets and text sizing follow Section 3.4.

## 4. Surface layouts

### 4.1 Landing page (`public/landingpage.php`)

Two-panel split. Left forest panel: `accvote.` wordmark, large headline, plain-spoken subhead, two CTAs (Student login — amber; Admin sign in — outline), and a quiet footer line about ballot secrecy. Right cream panel: "Elections right now" list with status chips and dates, three short trust markers (anonymous, one per election, live results), and a guide link. At mobile the two panels stack; the forest panel comes first.

### 4.2 Auth screens (`student/login.php`, `student/register.php`, `admin/login.php`)

Same split: forest panel with a short human greeting and reassurance copy, cream panel with a narrow form column. Inputs with hairline borders and generous height; one solid forest submit button; plain-text secondary links beneath. Keep all existing form names, IDs, validation messaging, and inline scripts.

### 4.3 Student dashboard (`student/dashboard.php`)

Top navigation replaces the sidebar. Two render branches (standalone ballot document and SPA shell) share the same stylesheet and components.

- **Home:** page title, open-election feature block, compact "up next" and "your history" cards, latest results panel.
- **Ballot:** the existing all-in-one structure — page title, thin progress rail, election sections with numbered position headings, flat candidate rows, multi-select counts, bottom submit block, existing confirm and success modals. No wizard, no "Next" buttons.
- **Results / my ballots / account:** results panels with bars and leading chips; account panels as simple hairline-bordered forms.

### 4.4 Public results (`public/results.php`)

Header with election name, live/refresh indicator, and turnout. Two-column grid of position panels at desktop, single column at mobile. Explicit abstention rows. Respect the existing server-side visibility rules — no UI change to what is shown or when.

### 4.5 Admin dashboard (`admin/dashboard.php`)

Top navigation: Overview, Elections, Candidates, Students, Results, School year, Audit log; user menu right. Panels keep their current data and actions but adopt the shared visual language: overview with a large turnout feature block and election table; elections with a list/detail split and status chips; candidates, students, school year, and audit log as hairline tables/forms; results charts restyled to the palette (Chart.js colours updated to match tokens). The 7 panel behaviours and every element ID used by the inline JS remain unchanged.

### 4.6 404 (`public/404.php`)

Styled with the same tokens, inlined as a small token block so the page stays self-contained (no session, no DB, no shared stylesheet). Copy the values from Section 3.1; no other styling logic is duplicated.

## 5. Code architecture

1. **New shared stylesheet** `assets/accvote.css` containing tokens, base elements, layout primitives, and all component classes. Loaded via `assetV()` where that helper is already used; other pages emit the URL directly with the same cache-busting convention.
2. **Retire the three duplicated palettes**: remove the inline `:root` blocks from `landingpage.php`, `results.php`, `student/dashboard.php`, and `admin/dashboard.php`; keep `404.php`'s small self-contained token block (Section 4.6). Replace `assets/style.css` and `assets/dashboard-app.css` with the shared file (delete them once no page references them).
3. **Admin CSS extraction**: move the large inline `<style>` block in `admin/dashboard.php` into `assets/accvote.css` (or a small `assets/admin.css` if admin-only rules are substantial). Keep Chart.js and SheetJS CDN tags with their existing SRI hashes.
4. **Inline JS stays inline**: both the student dashboard and admin dashboard main scripts contain PHP echoes. Extracting them would require a config bootstrap and risks breaking working behaviour; explicitly deferred. The only permitted inline-JS edits are visual constants — Chart.js palette colours and any class names that must follow a markup change.
5. **Markup restructure**: change class names and container structure in the PHP templates to use the new component classes. Keep every `id`, `name`, `data-*`, form action, and JS selector that existing scripts depend on. Where a wrapper must change, update the corresponding selector in the same commit.
6. **Fonts**: replace Sora / Inter / IBM Plex Mono links with the single DM Sans link on every themed page.

### File change list (planned)

- Add: `assets/accvote.css`
- Modify: `public/landingpage.php`, `public/results.php`, `public/404.php`, `student/login.php`, `student/register.php`, `student/dashboard.php`, `student/change-password.php`, `student/update-account.php`, `admin/login.php`, `admin/dashboard.php`
- Delete after migration: `assets/style.css`, `assets/dashboard-app.css`
- Update: `.gitignore` (ignore `.superpowers/`)
- No changes to API endpoints, handlers, or database files.

## 6. Verification

Before declaring the rebuild complete:

1. `php tests/schema_parity.php` — unchanged schema behaviour.
2. `powershell -ExecutionPolicy Bypass -File tests\verify-local-env.ps1`
3. `powershell -ExecutionPolicy Bypass -File tests\http_smoke.ps1` — expected baseline 445 PASS / 0 FAIL.
4. `php tests/extract_admin_js.php admin/dashboard.php` then `node --check` on the extracted file — inline JS still parses.
5. Same check for the student dashboard script.
6. Browser spot-check of every screen in Section 4 at desktop (1440px), 390px, and 320px: no horizontal scroll, sticky submit visible, tap targets usable, modals reachable, navigation works.
7. Functional smoke of the ballot: fill a position, skip a position, submit, confirm modal, success state, double-submit rejection, results visibility.

## 7. Risks and mitigations

| Risk | Mitigation |
|---|---|
| Admin dashboard's 278 KB monolith has tightly coupled CSS classes and inline JS selectors | Change CSS/class names only where selectors are verified; run `node --check` and the HTTP smoke suite after each panel |
| Guide tour describes the old UI | Flagged in spec; follow-up task, not part of this rebuild |
| Removing the dark-theme toggle changes behaviour some users rely on | Explicitly approved as part of the rebuild; no theme JS references should remain orphaned |
| Mobile table layouts on dense admin panels | Prefer stacked rows; test at 320px before considering any scroll container |
| Old stylesheets still cached by browsers | `assetV()` cache-busting already in place; delete old files only after all references are gone |

## 8. Non-negotiables

- Do not alter election logic, status transitions, vote storage, ballot secrecy, CSRF, rate limiting, or session handling.
- Do not change form field names or element IDs relied on by APIs/inline JS.
- Do not adopt the reference images' step-by-step ballot wizard.
- Do not introduce a second display font, dark mode, gradients, or card-heavy layouts.

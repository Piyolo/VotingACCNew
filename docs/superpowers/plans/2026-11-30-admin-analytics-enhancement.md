# Admin Analytics Enhancement Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add accurate, database-backed analytics to Overview, Students Register, and Results & Reports without changing voting, eligibility, authorization, or result-publication behavior.

**Architecture:** Add one authenticated, read-only analytics API backed by a focused PHP aggregation module. Reuse the existing eligibility and result-outcome rules, then render responsive Chart.js views with accessible data tables and truthful empty/error states in the existing vanilla-JavaScript admin dashboard.

**Tech Stack:** PHP 8, PDO (MySQL/MariaDB and PostgreSQL), vanilla JavaScript, Chart.js 4, existing CSS theme tokens.

**Spec:** `C:\Users\Piolo Mangilog\.qoder\tmp\C--xampp-htdocs\attachments\7a53227e-8882-41fb-be3e-51f180aa9b9e\e031c5a4-1f77-4b58-a221-191bc0fe8075.txt`

## Global Constraints

- Do not create commits or reset/mutate election, student, or ballot data.
- Preserve authentication, CSRF, rate limiting, hardened sessions, prepared statements, CSP, ballot locks, anonymous ballot storage, escaping, and CSV-injection protections.
- Turnout = distinct eligible students who submitted a ballot / total eligible students.
- Candidate percentage = candidate votes / valid votes for that position.
- Eligible voters are active accounts excluding `dropped` and `graduated`; DSG scope is the election faculty.
- Never expose individual ballot selections.
- Never use browser localStorage for system-wide or historical analytics.
- Do not invent registration dates: `users` has no registration timestamp, so show an explicitly labeled enrollment-cohort chart.
- Reuse existing result visibility and multi-winner/cutoff-tie semantics.
- Prefer backend aggregation, avoid migrations, handle zero denominators, and preserve unrelated uncommitted work.
- Restore the browser to signed-out login, 1440×1000, light theme after UI verification.

## Review Focus

- Students who voted in multiple elections must count once in Overview participation, while per-election ballot totals remain separate.
- A DSG election must use only its faculty’s eligible students in every turnout denominator.
- Empty ballots must count as participation through `ballot_submissions`, not through `votes`.
- Candidate shares must use each position’s valid-vote total and preserve equal ranks and cutoff ties.
- Missing Chart.js, empty datasets, failed requests, long faculty names, and small screens must remain readable and operable.

---

### Task 1: Analytics aggregation API

**Files:**
- Create: `includes/admin_analytics.php`
- Create: `admin/api/analytics.php`
- Modify: `includes/functions.php`
- Modify: `admin/api/elections.php`
- Test: `tests/admin_analytics_contract.php`

**Interfaces:**
- Produces: `eligibleVoterSqlCondition(string $alias = 'u'): string`
- Produces: `adminAnalyticsOverview(PDO $pdo, ?int $schoolYearId): array`
- Produces: `adminAnalyticsStudents(PDO $pdo): array`
- Produces: `adminAnalyticsElection(PDO $pdo, int $electionId): ?array`
- Endpoint: `GET admin/api/analytics.php?scope=overview|students|election&id=<election id>`

- [ ] Add a PHP contract test requiring authenticated analytics routes, shared eligibility SQL, distinct participation, department/year-level aggregates, truthful cohort metadata, election KPIs, and position results sorted by votes with bounded percentages and multi-winner/tie flags.
- [ ] Run `C:\xampp\php\php.exe tests\admin_analytics_contract.php` and confirm the new contract fails before implementation.
- [ ] Add `eligibleVoterSqlCondition()` and use it in the existing election turnout query so the analytics and existing turnout endpoint share one definition.
- [ ] Implement read-only aggregation functions for current-year Overview, the full student register, and one election.
- [ ] Implement the JSON endpoint with `requireAdminLogin()`, method/scope/id validation, and no CSRF requirement for GET.
- [ ] Run the analytics contract plus `tests/election_results_contract.php` and `tests/admin_results_charts.cjs`.

### Task 2: Overview analytics

**Files:**
- Modify: `admin/dashboard.php`
- Modify: `assets/admin-overrides.css`
- Test: `tests/admin_analytics_rendering.cjs`

**Interfaces:**
- Consumes: Task 1 `scope=overview` payload.
- Produces: `fetchOverviewAnalytics()`, `renderOverviewAnalyticsCharts(data)`, `destroyOverviewAnalyticsCharts()`.

- [ ] Add rendering tests for all eight requested KPI cards, doughnut, timestamp-based activity line chart, department turnout bar chart, election-status summary, recent real audit records, accessible chart data equivalents, empty states, and absence of `turnoutHistory`/analytics localStorage use.
- [ ] Run the Node test and confirm failure.
- [ ] Replace client-computed Overview metrics and localStorage history with the analytics API while retaining the existing recent-election actions and real activity feed.
- [ ] Add responsive chart cards and accessible fallback tables; update chart instances on theme changes.
- [ ] Run the rendering test and existing Results chart tests.

### Task 3: Students Register analytics

**Files:**
- Modify: `admin/dashboard.php`
- Modify: `assets/admin-overrides.css`
- Test: `tests/admin_analytics_rendering.cjs`

**Interfaces:**
- Consumes: Task 1 `scope=students` payload and existing student cache/filter state.
- Produces: `renderStudentAnalytics(data)`, `applyStudentHealthFilter(status)`, `destroyStudentAnalyticsCharts()`.

- [ ] Add rendering tests for total/active/unregistered/suspended KPIs, registration-status doughnut, department and year-level charts, explicitly labeled enrollment cohorts instead of a fabricated registration trend, and health links that apply the existing table filters.
- [ ] Run the Node test and confirm failure.
- [ ] Fetch student aggregates alongside the roster, render analytics above the unchanged management table, and wire health actions to existing filters without exposing ballot selections.
- [ ] Add accessible data tables, responsive layouts, loading/empty/error states, and theme refresh.
- [ ] Run the rendering test and student roster/export regression tests.

### Task 4: Results & Reports analytics

**Files:**
- Modify: `admin/dashboard.php`
- Modify: `assets/admin-overrides.css`
- Test: `tests/admin_analytics_rendering.cjs`
- Test: `tests/admin_rendering.cjs`

**Interfaces:**
- Consumes: Task 1 `scope=election&id=` payload.
- Produces: per-position chart rendering using existing `resultsCharts`, `computeWinners()`, report builders, and CSV/print actions.

- [ ] Add tests for six election KPIs, separate descending candidate charts per position, percentages based on position valid votes, equal ranks, multi-winner labels, cutoff-tie handling, department/year participation, conditional party chart, and no individual ballot data.
- [ ] Run the Node tests and confirm failure.
- [ ] Use election analytics for the detail KPIs and participation breakdowns while preserving the existing election selector, metadata, publication controls, and provisional-report warnings.
- [ ] Add one accessible Chart.js horizontal bar chart per position and retain the ranked rows/export behavior.
- [ ] Add department/year-level participation charts and a party chart only when real party data exists.
- [ ] Reconcile Results accessibility contracts, theme rebuilding, reduced-motion rules, and report live-status/busy behavior.
- [ ] Run `tests/admin_analytics_rendering.cjs`, `tests/admin_rendering.cjs`, `tests/admin_results_charts.cjs`, `tests/report_rendering.cjs`, and `tests/election_results_contract.php`.

### Task 5: Regression and browser verification

**Files:**
- Modify: only files required by failing regressions.

- [ ] Run PHP syntax checks on every modified PHP file.
- [ ] Run all non-destructive PHP/Node contract tests and record any pre-existing environment-dependent failures without resetting data.
- [ ] Start/use the local XAMPP site and verify Overview, Students, Results detail, and Reports at desktop and mobile widths, including empty/error fallbacks and theme switching.
- [ ] Confirm no student or election data changed during browser testing.
- [ ] Restore signed-out login, 1440×1000 viewport, light theme, and remove QA artifacts.

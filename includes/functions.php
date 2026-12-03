<?php
/**
 * Reusable helper functions.
 */

// The school's local timezone. Election start/end dates are stored as the
// literal wall-clock value the admin typed in (no timezone attached), so
// anything in PHP that computes "now" to compare against them — vote.php's
// open/closed check, the student dashboard's countdown — needs to run in
// this same timezone or the comparison silently drifts by the UTC offset.
// (syncElectionStatuses() below now does its own timezone conversion
// directly in SQL via `NOW() AT TIME ZONE 'Asia/Manila'`, so it doesn't
// depend on this setting — but every OTHER PHP-side "what time is it right
// now" calculation in the app still does.) Change this if the school is
// ever outside the Philippines.
date_default_timezone_set('Asia/Manila');

// ------------------------------------------------------------------
// Global error handling. display_errors stays OFF so an unexpected
// exception or parse-level problem can never print a stack trace, file
// paths, or query context to a visitor; the real error still lands in
// the server log via log_errors. The exception handler below renders a
// generic message — JSON for API endpoints (they set their Content-Type
// before doing work), a plain HTML page for everything else.
// ------------------------------------------------------------------
ini_set('display_errors', '0');
ini_set('log_errors', '1');

set_exception_handler(function (Throwable $e): void {
    error_log('Uncaught exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

    $isJson = false;
    if (function_exists('headers_list')) {
        foreach (headers_list() as $header) {
            if (stripos($header, 'Content-Type: application/json') === 0) {
                $isJson = true;
                break;
            }
        }
    }

    if (!headers_sent()) {
        http_response_code(500);
    }

    if ($isJson) {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        echo json_encode(['success' => false, 'error' => 'A server error occurred. Please try again later.']);
    } else {
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>Something went wrong</title></head>'
            . '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;'
            . 'font-family:system-ui,sans-serif;background:#f7f5ef;color:#0f172a;text-align:center;padding:1.5rem;">'
            . '<div><h1 style="font-size:1.4rem;margin:0 0 .5rem;">Something went wrong</h1>'
            . '<p style="color:#5c6b81;margin:0 0 1.25rem;">An unexpected error occurred. Please try again later.</p>'
            . '<a href="' . appUrl('public/index.php') . '" style="color:#65a30d;font-weight:600;">&larr; Back to home</a></div>'
            . '</body></html>';
    }
    exit;
});

/**
 * Starts a session with sane, hardened cookie settings.
 * Safe to call multiple times.
 */
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Redirects to the login page unless the user is authenticated.
 * Call at the top of any protected page.
 */
function requireLogin(): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

/**
 * Escapes a string for safe HTML output.
 */
function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function appBasePath(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if ($script === '') {
        return '';
    }

    $script = '/' . ltrim($script, '/');
    if (!preg_match('#^(.*?)(?:/(?:public|student|admin|guide)(?:/|$)|/config/router\.php$)#', $script, $matches)) {
        return '';
    }

    return rtrim($matches[1], '/');
}

function appUrl(string $path): string
{
    return appBasePath() . '/' . ltrim($path, '/');
}

function formatDisplayDate(?string $value): string
{
    $value = trim($value ?? '');
    if ($value === '') {
        return '—';
    }

    try {
        return (new DateTimeImmutable($value))->format('F j, Y');
    } catch (Exception $e) {
        return '—';
    }
}

function eligibleVoterSqlCondition(string $alias = 'u'): string
{
    $safeAlias = preg_replace('/[^a-z0-9_]/i', '', $alias) ?: 'u';
    return $safeAlias . ".registration_status = 'active' AND " . $safeAlias . ".account_status NOT IN ('dropped','graduated')";
}

function electionResultsVisible(?string $visibility, ?string $status, ?string $endDate, ?int $targetSchoolYearStart, ?DateTimeInterface $now = null): bool
{
    if ($status === 'draft' || $visibility === 'never'
        || $targetSchoolYearStart !== currentSchoolYearStartYear($now)
        || $endDate === null || trim($endDate) === '') {
        return false;
    }

    try {
        $timezone = new DateTimeZone('Asia/Manila');
        $now = ($now ?? new DateTimeImmutable('now', $timezone))->setTimezone($timezone);
        $end = new DateTimeImmutable($endDate, $timezone);
        $expiryDay = min(
            (int) $end->format('d'),
            (int) $end->modify('last day of next month')->format('d')
        );
        $expiresAt = $end->setDate((int) $end->format('Y'), (int) $end->format('n') + 1, $expiryDay);
    } catch (Exception $e) {
        return false;
    }

    if ($now >= $expiresAt) {
        return false;
    }

    return $visibility === 'always'
        || ($visibility === 'after' && in_array($status, ['closed', 'archived', 'ended'], true));
}

function electionTieOutcome(array $positions, ?string $status = null): array
{
    $terminal = $status === null || in_array($status, ['closed', 'archived', 'ended'], true);
    $outcome = ['has_tie' => false, 'tied_positions' => [], 'positions' => []];
    foreach ($positions as $position) {
        $candidates = array_values(array_map(static function (array $candidate): array {
            $candidate['id'] = (int) $candidate['id'];
            $candidate['vote_count'] = (int) ($candidate['vote_count'] ?? 0);
            return $candidate;
        }, $position['candidates'] ?? []));
        usort($candidates, static fn(array $a, array $b): int => ($b['vote_count'] <=> $a['vote_count']) ?: ($a['id'] <=> $b['id']));
        $winnerCount = max(0, (int) ($position['winner_count'] ?? 1));
        $cutoffIndex = $winnerCount - 1;
        $cutoffVotes = $candidates[$cutoffIndex]['vote_count'] ?? 0;
        $hasTie = $terminal && $winnerCount > 0 && count($candidates) > $winnerCount
            && $cutoffVotes > 0 && $candidates[$winnerCount]['vote_count'] === $cutoffVotes;
        $tiedIds = $hasTie ? array_column(array_filter($candidates, static fn(array $c): bool => $c['vote_count'] === $cutoffVotes), 'id') : [];
        $hasVotes = array_sum(array_column($candidates, 'vote_count')) > 0;
        $ranked = [];
        $previousVotes = null;
        $previousRank = 0;
        foreach ($candidates as $index => $candidate) {
            $rank = $previousVotes === $candidate['vote_count'] ? $previousRank : $index + 1;
            $isWinner = $hasVotes && ($hasTie
                ? $candidate['vote_count'] > $cutoffVotes
                : $index < $winnerCount);
            $ranked[] = array_replace($candidate, ['rank' => $rank, 'is_winner' => $isWinner]);
            $previousVotes = $candidate['vote_count'];
            $previousRank = $rank;
        }
        $result = array_replace($position, [
            'winner_count' => $winnerCount,
            'candidates' => $ranked,
            'has_tie' => $hasTie,
            'cutoff_votes' => $cutoffVotes,
            'tied_candidate_ids' => $tiedIds,
        ]);
        $outcome['positions'][] = $result;
        if ($hasTie) $outcome['tied_positions'][] = $result;
    }
    $outcome['has_tie'] = $outcome['tied_positions'] !== [];
    return $outcome;
}

function loadElectionOutcome(PDO $pdo, int $electionId): array
{
    $stmt = $pdo->prepare('
        SELECT e.status, ep.id AS election_position_id, ep.position_id, ep.winner_count,
               p.title, c.id AS candidate_id, COUNT(v.id) AS vote_count
        FROM elections e
        LEFT JOIN election_positions ep ON ep.election_id = e.id
        LEFT JOIN positions p ON p.id = ep.position_id
        LEFT JOIN candidates c ON c.position_id = ep.position_id
        LEFT JOIN votes v ON v.candidate_id = c.id
        WHERE e.id = :id
        GROUP BY e.id, e.status, ep.id, ep.position_id, ep.winner_count, p.title, c.id
        ORDER BY ep.id ASC, c.id ASC
    ');
    $stmt->execute(['id' => $electionId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $election = $rows[0] ?? null;
    if (!$election) return electionTieOutcome([], null);
    $positions = [];
    foreach ($rows as $row) {
        $key = (int) $row['election_position_id'];
        if (!isset($positions[$key])) {
            $positions[$key] = [
                'id' => $key,
                'position_id' => (int) $row['position_id'],
                'title' => $row['title'],
                'winner_count' => (int) $row['winner_count'],
                'candidates' => [],
            ];
        }
        if ($row['candidate_id'] !== null) {
            $positions[$key]['candidates'][] = ['id' => (int) $row['candidate_id'], 'vote_count' => (int) $row['vote_count']];
        }
    }
    return electionTieOutcome(array_values($positions), $election['status']);
}

/**
 * Returns an asset path with a ?v= cache-buster derived from the file's
 * last-modified time, e.g. "assets/dashboard-app.css?v=1756108800".
 * Whenever the file changes, the URL changes, so browsers fetch the new
 * copy immediately instead of serving a stale cached stylesheet/script
 * (which is how dark-mode CSS fixes once failed to appear for users).
 * Falls back to a plain version-less path if the file doesn't exist.
 * $prefix is prepended to the EMITTED URL only (e.g. "../" from a page
 * one folder deep); the filesystem stat path stays root-anchored.
 */
function assetV(string $path, string $prefix = ''): string
{
    $full = __DIR__ . '/../' . ltrim($path, '/');
    $mtime = @filemtime($full);
    return $mtime ? $prefix . $path . '?v=' . $mtime : $prefix . $path;
}

/**
 * Generates (or reuses) a CSRF token stored in the session.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validates a submitted CSRF token against the session token.
 */
function verifyCsrfToken(?string $submitted): bool
{
    if (empty($_SESSION['csrf_token']) || empty($submitted)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted);
}

/**
 * Sends a JSON response and terminates the script.
 */
function jsonResponse(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

/**
 * Require admin login. Redirect to admin login page if not authenticated.
 *
 * JSON API endpoints (admin/api/*.php) get a 401 JSON body instead of a
 * redirect: a relative "Location: login.php" sent from /admin/api/ resolves
 * to /admin/api/login.php, which doesn't exist — the client would follow it
 * into a confusing 404/405 instead of a clear "not logged in".
 */
function requireAdminLogin(): void
{
    if (!empty($_SESSION['admin_id'])) {
        return;
    }

    if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Not logged in.']);
        exit;
    }

    header('Location: login.php');   // Relative – works from /admin/
    exit;
}

/**
 * Best-effort real client IP for rate limiting.
 *
 * Behind Render (or any reverse proxy), REMOTE_ADDR is the proxy's IP, so
 * every visitor would share one rate-limit bucket. When a validated
 * X-Forwarded-For chain is present, the first public address wins.
 *
 * Caveat: X-Forwarded-For is client-suppliable when there is no proxy, so
 * only values that parse as PUBLIC IPs are accepted (private/reserved
 * ranges are skipped). A determined attacker can still rotate spoofed
 * IPs — this raises the bar for bulk abuse, it is not an identity system.
 */
function clientIp(): string
{
    $xff = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($xff !== '') {
        foreach (explode(',', $xff) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $candidate;
            }
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

/**
 * Core rate-limit check keyed by an arbitrary identifier string.
 * Login/registration endpoints call the isRateLimited() wrapper (IP-keyed);
 * per-user endpoints (voting, drafts, admin writes) call this directly with
 * a "<bucket>:user:<id>" identifier so one busy IP can't lock everyone out
 * and one user can't hammer their own bucket past the cap.
 */
function isRateLimitedKey(PDO $pdo, string $identifier, int $maxAttempts = 8, int $windowSeconds = 300): bool
{
    // Housekeeping: drop attempts old enough that they can never matter
    // again, so this table doesn't grow forever.
    if (isMysql()) {
        $pdo->prepare('DELETE FROM login_attempts WHERE identifier = :id AND attempted_at < NOW() - INTERVAL 1 HOUR')
            ->execute(['id' => $identifier]);
    } else {
        $pdo->prepare("DELETE FROM login_attempts WHERE identifier = :id AND attempted_at < NOW() - INTERVAL '1 hour'")
            ->execute(['id' => $identifier]);
    }

    $windowSql = isMysql()
        ? 'NOW() - INTERVAL :window SECOND'
        : "NOW() - (:window * INTERVAL '1 second')";
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM login_attempts
        WHERE identifier = :id AND attempted_at > {$windowSql}
    ");
    $stmt->execute(['id' => $identifier, 'window' => $windowSeconds]);

    return (int) $stmt->fetchColumn() >= $maxAttempts;
}

/**
 * Records one attempt against an arbitrary identifier (see isRateLimitedKey()).
 */
function recordAttemptKey(PDO $pdo, string $identifier): void
{
    $pdo->prepare('INSERT INTO login_attempts (identifier) VALUES (:id)')->execute(['id' => $identifier]);
}

/**
 * Simple DB-backed rate limiter for login/registration endpoints. IP-based,
 * so it isn't bulletproof (shared NAT/mobile carriers share an IP, and a
 * determined attacker can rotate IPs), but it raises the bar a lot against
 * scripted brute-forcing or account-enumeration attempts at essentially
 * zero cost to legitimate users, who almost never hit these limits.
 *
 * $bucket separates independent limits per endpoint (e.g. 'student_login',
 * 'admin_login', 'register') so hammering one doesn't lock out another.
 */
function isRateLimited(PDO $pdo, string $bucket, int $maxAttempts = 8, int $windowSeconds = 300): bool
{
    return isRateLimitedKey($pdo, $bucket . ':' . clientIp(), $maxAttempts, $windowSeconds);
}

/**
 * Records one attempt against a rate-limit bucket (see isRateLimited()).
 * Call this once per real login/registration POST, regardless of whether
 * it ultimately succeeds or fails.
 */
function recordAttempt(PDO $pdo, string $bucket): void
{
    recordAttemptKey($pdo, $bucket . ':' . clientIp());
}

/**
 * Auto-transitions election statuses based on the current time, so the
 * schedule the admin saves is actually what runs the election — no one
 * has to remember to click Start or End on the right day.
 *
 *   scheduled -> ongoing  once start_date has arrived (and we're still
 *                before end_date)
 *   scheduled/
 *   ongoing   -> closed   once end_date has passed
 *
 * "draft" elections are deliberately EXCLUDED here. A draft becomes
 * scheduled only when shared election-day setup publishes it with a
 * validated date; only then do these automatic start/end transitions
 * apply.
 *
 * Legacy "paused" and "archived" rows are also never touched. Paused
 * still blocks a new election for its organization, while both legacy
 * states display as Ended in the admin register.
 *
 * TIMEZONE NOTE: start_date/end_date are stored as the literal wall-clock
 * value derived by the server from the election-day date (Philippines
 * time),
 * with no timezone attached — same as activity_logs treats CURRENT_
 * TIMESTAMP as UTC on the frontend (see admin/dashboard.php's
 * parseServerTimestamp()). Postgres's own NOW() returns the current
 * instant in UTC on this host, so comparing it directly against a
 * Philippines-local literal would be off by the UTC+8 offset — an
 * election scheduled to start in 1 minute wouldn't actually flip to
 * "ongoing" until Postgres's UTC clock caught up to that same literal
 * number, ~8 hours late. `NOW() AT TIME ZONE 'Asia/Manila'` converts
 * Postgres's real UTC instant into that same instant's Philippines
 * wall-clock representation, so it's finally comparable apples-to-apples
 * against the literal start_date/end_date values already in the table.
 *
 * Call this once near the top of any page/endpoint that reads elections.
 */
function syncElectionStatuses(PDO $pdo): void
{
    // "Now" as Manila wall-clock, in each driver's own dialect. Postgres:
    // NOW() is UTC on the server, so convert the instant to Asia/Manila.
    // MySQL: UTC_TIMESTAMP() + CONVERT_TZ with a fixed offset needs no tz
    // tables and always works (MariaDB/MySQL both accept '+00:00' offsets).
    $nowSql = isMysql()
        ? "CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+08:00')"
        : "(NOW() AT TIME ZONE 'Asia/Manila')";
    $pdo->exec("
        UPDATE elections SET status = 'ongoing'
        WHERE status IN ('scheduled', 'upcoming')
          AND start_date <= {$nowSql}
          AND end_date > {$nowSql}
    ");
    $pdo->exec("
        UPDATE elections SET status = 'closed'
        WHERE status IN ('scheduled', 'ongoing', 'upcoming')
          AND end_date <= {$nowSql}
    ");
}

/**
 * ================================================================
 * ELECTION LOGOS (SSG site-wide logo + per-department DSG logos)
 * ================================================================
 * Same base64-in-DB storage pattern already used for candidate photos:
 * whatever the browser uploads is stored directly as a data: URL, so it
 * survives redeploys on hosts (like Render) that wipe local disk.
 */

/**
 * Reads a single value from the generic site_settings key/value table.
 * Returns null if the key has never been set (or was explicitly cleared).
 */
function getSiteSetting(PDO $pdo, string $key): ?string
{
    $stmt = $pdo->prepare('SELECT setting_value FROM site_settings WHERE setting_key = :k');
    $stmt->execute(['k' => $key]);
    $value = $stmt->fetchColumn();
    return ($value !== false && $value !== null && $value !== '') ? $value : null;
}

/**
 * Returns [department_code => logo-data-url-or-null] for every department,
 * for bulk-rendering a page full of election cards without a query per card.
 */
function getDepartmentLogos(PDO $pdo): array
{
    $rows = $pdo->query('SELECT code, logo FROM departments')->fetchAll();
    $map = [];
    foreach ($rows as $row) {
        $map[$row['code']] = !empty($row['logo']) ? $row['logo'] : null;
    }
    return $map;
}

/**
 * A plain, generic "institution" glyph — shown whenever an election's
 * type (SSG) or department (DSG) doesn't have a logo uploaded yet, so an
 * election is never left with a broken image or a placeholder emoji.
 * Inline SVG (not a file) so it always matches the current theme color
 * via currentColor, in both light and dark mode.
 */
function defaultElectionLogoSvg(): string
{
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
        . 'stroke-linecap="round" stroke-linejoin="round" class="elogo-placeholder">'
        . '<path d="M3 21h18"/><path d="M5 21V9.5L12 4l7 5.5V21"/><path d="M9 21v-6h6v6"/>'
        . '</svg>';
}

/**
 * Renders the logo/icon markup for one election: its SSG logo, its
 * department's DSG logo, or the generic placeholder glyph if neither has
 * been uploaded. Returns ready-to-echo HTML (the <img> src is already
 * escaped) — safe to drop straight into a template.
 *
 * $ssgLogo:         from getSiteSetting($pdo, 'ssg_logo')
 * $departmentLogos: from getDepartmentLogos($pdo)
 */
function electionLogoHtml(string $type, ?string $departmentCode, ?string $ssgLogo, array $departmentLogos): string
{
    $logo = $type === 'SSG' ? $ssgLogo : ($departmentLogos[$departmentCode ?? ''] ?? null);
    if ($logo) {
        return '<img src="' . h($logo) . '" alt="" class="elogo-img">';
    }
    return defaultElectionLogoSvg();
}

/**
 * ================================================================
 * UPLOAD VALIDATION (candidate photos + election/department logos)
 * ================================================================
 * Both arrive as base64 data: URLs from the browser. The old check only
 * trusted the "data:image/..." string prefix, so a crafted payload with
 * a PNG prefix but arbitrary bytes (SVG/script/HTML) would have been
 * stored unchecked. This validates the DECODED BYTES: the payload must
 * actually parse as a raster image (JPEG/PNG/GIF/WebP) via
 * getimagesize(), with sane dimensions. SVG is deliberately rejected —
 * it can carry embedded script.
 */
function isValidImageDataUrl(string $dataUrl): bool
{
    $comma = strpos($dataUrl, ',');
    if ($comma === false) {
        return false;
    }
    $decoded = base64_decode(substr($dataUrl, $comma + 1), true);
    if ($decoded === false || strlen($decoded) < 8) {
        return false;
    }
    $info = @getimagesizefromstring($decoded);
    if (!is_array($info) || empty($info['mime'])) {
        return false;
    }
    if (!in_array($info['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
        return false;
    }
    $width = (int) ($info[0] ?? 0);
    $height = (int) ($info[1] ?? 0);
    if ($width < 1 || $height < 1 || $width > 5000 || $height > 5000) {
        return false;
    }
    return true;
}

/**
 * Server-side password policy shared by student activation, password
 * changes, and the admin panel's student forms. Returns an error message,
 * or null if the password passes: 8+ characters with a letter and a number.
 */
function passwordPolicyError(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Password must contain both letters and numbers.';
    }
    return null;
}

/**
 * ================================================================
 * SCHOOL YEAR / YEAR LEVEL COMPUTATION
 * ================================================================
 * Normal accounts derive their level from the school year they started.
 * Repeater lifecycle statuses preserve the level selected by the student
 * during activation or a later account update.
 */

/**
 * School years follow the calendar year: 2026 is "2026-2027" from January
 * 1 through December 31. Future years are created only when they arrive.
 */
function currentSchoolYearStartYear(?DateTimeInterface $now = null): int
{
    $now = $now ?? new DateTime('now', new DateTimeZone('Asia/Manila'));
    return (int) $now->format('Y');
}

function studentDashboardElectionIsVisible(array $election, ?int $currentStartYear = null): bool
{
    $status = strtolower((string) ($election['status'] ?? ''));
    if (in_array($status, ['draft', 'archived'], true)) {
        return false;
    }

    $targetStartYear = (int) ($election['target_school_year_start'] ?? 0);
    return $targetStartYear === ($currentStartYear ?? currentSchoolYearStartYear());
}

/**
 * Finds the school_years row for a given start_year, creating it
 * on the fly (label "YYYY-YYYY+1") if it doesn't exist yet. The active-year
 * helper uses this for the current calendar year only.
 */
function getOrCreateSchoolYear(PDO $pdo, int $startYear): array
{
    $stmt = $pdo->prepare('SELECT id, label, start_year, is_active FROM school_years WHERE start_year = :sy');
    $stmt->execute(['sy' => $startYear]);
    $row = $stmt->fetch();
    if ($row) {
        return $row;
    }

    $label = $startYear . '-' . ($startYear + 1);
    if (isMysql()) {
        $pdo->prepare('
            INSERT INTO school_years (label, start_year, sort_order) VALUES (:label, :sy, :sy)
            ON DUPLICATE KEY UPDATE id = id
        ')->execute(['label' => $label, 'sy' => $startYear]);
    } else {
        $pdo->prepare('
            INSERT INTO school_years (label, start_year, sort_order) VALUES (:label, :sy, :sy)
            ON CONFLICT (start_year) DO NOTHING
        ')->execute(['label' => $label, 'sy' => $startYear]);
    }

    $stmt->execute(['sy' => $startYear]);
    return $stmt->fetch();
}

/**
 * The "current" school year, fully calendar-derived — see
 * currentSchoolYearStartYear(). Auto-creates the row if needed and keeps
 * exactly that one row flagged is_active=true (clearing any other),
 * purely so the Settings list has something to visibly label as
 * "current" — nothing computes against the is_active flag itself
 * anymore. Always returns a row; never null.
 */
function getActiveSchoolYear(PDO $pdo): array
{
    $row = getOrCreateSchoolYear($pdo, currentSchoolYearStartYear());
    if (empty($row['is_active'])) {
        $pdo->exec('UPDATE school_years SET is_active = false');
        $pdo->prepare('UPDATE school_years SET is_active = true WHERE id = :id')->execute(['id' => $row['id']]);
        $row['is_active'] = true;
    }
    return $row;
}

/**
 * School years offered to election workflows: the current year plus any
 * other year that already has saved elections. Empty past/future rows are
 * not invented just to fill a dropdown.
 */
function getElectionSchoolYears(PDO $pdo): array
{
    $current = getActiveSchoolYear($pdo);
    $rows = $pdo->query('
        SELECT DISTINCT sy.id, sy.label, sy.start_year, sy.is_active, sy.sort_order
        FROM school_years sy
        INNER JOIN elections e ON e.target_school_year_id = sy.id
        ORDER BY sy.sort_order DESC, sy.start_year DESC
    ')->fetchAll(PDO::FETCH_ASSOC);

    $rows = array_values(array_filter($rows, function ($row) use ($current) {
        return (int) $row['id'] !== (int) $current['id'];
    }));
    array_unshift($rows, [
        'id' => $current['id'],
        'label' => $current['label'],
        'start_year' => $current['start_year'],
        'is_active' => true,
        'sort_order' => $current['sort_order'] ?? $current['start_year'],
    ]);

    return $rows;
}

/**
 * $yearLevelNames: year_levels.name values ordered by sort_order, e.g.
 * ['1st Year', '2nd Year', '3rd Year', '4th Year'] — position in this
 * array (1-based) is what the computed index maps to.
 *
 * Returns:
 *   'index'   -> 1-based year number since the student started (1 = the
 *                school year they started in)
 *   'label'   -> the matching year_levels name, or null if the index runs
 *                past the configured list (index >= 5 with the standard
 *                4-entry list) or a list entry is missing
 *   'blocked' -> true once index >= 5 ("more than 4 years" = the 5th
 *                school year onward)
 */
function computeYearLevel(int $studentStartYear, int $activeStartYear, array $yearLevelNames): array
{
    $index = ($activeStartYear - $studentStartYear) + 1;
    if ($index < 1) {
        $index = 1; // guards against bad/future-dated data rather than erroring
    }
    $label = $yearLevelNames[$index - 1] ?? null;
    return ['index' => $index, 'label' => $label, 'blocked' => $index >= 5];
}

/**
 * Student-side declaration check (registration + update-account).
 * Returns ['ok'=>bool, 'error'=>?string, 'account_status'=>string, 'year_level'=>?string]
 *  - claim empty or equals computed (and not blocked) -> normal + computed label
 *  - claim index > computed index (when not blocked)  -> error "can't be higher"
 *  - claim differs, or computed index >= 5            -> $claimedStatus must be one of
 *    the 3 repeater statuses, else error
 * Admins are NOT bound by this helper (they may use all six statuses).
 */
function resolveYearDeclaration(int $startYear, ?string $claimedLabel, ?string $claimedStatus, array $yearLevelNames, ?int $activeStartYear = null): array
{
    $activeStartYear = $activeStartYear ?? currentSchoolYearStartYear();
    $computed = computeYearLevel($startYear, $activeStartYear, $yearLevelNames);
    $claimedLabel = trim((string) $claimedLabel);
    $claimedStatus = trim((string) $claimedStatus);
    $repeaterStatuses = ['repeating', 'undergrad_repeating', 'suspended_repeating'];

    $fail = function (string $msg): array {
        return ['ok' => false, 'error' => $msg, 'account_status' => 'normal', 'year_level' => null];
    };

    if (!$computed['blocked'] && ($claimedLabel === '' || $claimedLabel === $computed['label'])) {
        // A repeater can legitimately sit at the level their start year
        // computes to — someone repeating 2nd year IS a 2nd year, and
        // that is precisely the case the voluntary "Update Year Level"
        // flow exists to record (a student correcting their status long
        // before they ever cross the 4-year threshold).
        //
        // Without this, an explicitly claimed repeater status is silently
        // normalised away here and update-account.php reports "nothing
        // changed", leaving the student permanently unable to declare it.
        // Only an explicit, valid level selection can carry a status —
        // a blank level still means "no declaration made".
        if ($claimedLabel !== '' && in_array($claimedStatus, $repeaterStatuses, true)) {
            return ['ok' => true, 'error' => null, 'account_status' => $claimedStatus, 'year_level' => $claimedLabel];
        }
        return ['ok' => true, 'error' => null, 'account_status' => 'normal', 'year_level' => $computed['label']];
    }

    $claimedPos = array_search($claimedLabel, $yearLevelNames, true);
    if ($claimedLabel === '' || $claimedPos === false) {
        return $fail('Please select your current year level.');
    }
    $claimedIndex = $claimedPos + 1;

    if (!$computed['blocked'] && $claimedIndex > $computed['index']) {
        return $fail("Your year level can't be higher than your start year allows. Pick the same level or lower.");
    }

    if (!in_array($claimedStatus, $repeaterStatuses, true)) {
        return $fail('Please tell us your current enrollment status.');
    }

    return ['ok' => true, 'error' => null, 'account_status' => $claimedStatus, 'year_level' => $claimedLabel];
}

/**
 * Format check for student IDs: the school's real IDs are always exactly
 * 9 digits. Shared by admin/api/students.php (admin create/edit/import)
 * and student/register.php (preloaded-record activation), so the one real
 * rule lives in one place.
 */
function validateStudentIdFormat(string $studentId): bool
{
    return (bool) preg_match('/^\d{9}$/', $studentId);
}

/**
 * Ongoing elections for the "voting is open" banner on public and
 * authentication pages. Election days use a shared 8:00 AM–5:00 PM Manila
 * window. Caller must run syncElectionStatuses($pdo) first.
 */
function getOngoingElectionsBanner(PDO $pdo): array
{
    return $pdo->query("
        SELECT e.name, e.type, e.department, e.end_date,
               sy.label AS target_school_year_label
        FROM elections e
        LEFT JOIN school_years sy ON sy.id = e.target_school_year_id
        WHERE e.status = 'ongoing'
        ORDER BY e.end_date ASC
    ")->fetchAll();
}
<?php
/**
 * admin/api/elections.php
 *
 * Real DB-backed CRUD for the admin "Election Management" panel.
 *
 * Data model recap (see schema.sql + migration.sql):
 *   elections            — one row per election (name, type, dept, schedule, status,
 *                           results_visibility, parties_enabled, parties JSONB array)
 *   positions            — a NEW row is created for every position added to an election
 *                           (titles are not shared/reused across elections on purpose,
 *                           so one election's candidates never leak into another's)
 *   election_positions   — links a position to an election, plus winner_count /
 *                           candidate_limit / year_restriction ("limit to see")
 *   candidates           — belongs to exactly one position_id (and therefore, transitively,
 *                           to exactly one election)
 *
 * IMPORTANT: positions.id -> election_positions.position_id and
 * positions.id -> candidates.position_id must both be ON DELETE CASCADE
 * (see migration.sql). That is what lets us clean up an election's old
 * positions/candidates/votes in one DELETE FROM positions WHERE id IN (...)
 * whenever the admin edits or deletes an election, instead of leaving
 * orphaned rows behind (which is what the first draft of this file did).
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/election_day_drafts.php';
require_once __DIR__ . '/../../config/db.php';

startSecureSession();
requireAdminLogin();
header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$pdo = getDbConnection();
syncElectionStatuses($pdo);

function respond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

class ElectionBatchException extends RuntimeException
{
}

// Candidate photos are stored directly in the database as the same
// base64 data: URL the browser already sends — not written to local disk.
// Free-tier hosts like Render wipe local disk on every redeploy, which
// would silently blank out every candidate's photo; storing it in
// Postgres survives deploys/restarts with no extra service (S3,
// Cloudinary, etc.) to set up, and works identically in local dev and
// production. The tradeoff is DB size, which is why validatePayload()
// below caps how large a single photo can be.
//
// Only two shapes are accepted: a data:image/ URL (a real upload from the
// wizard) or a legacy assets/... path (candidates saved before photos
// moved into the database). Anything else is rejected rather than passed
// through — this field renders straight into an <img src="..."> in the
// admin wizard's own preview, so accepting arbitrary strings here would
// be a stored-XSS hole for anyone who could reach this endpoint directly
// (bypassing the file picker) rather than through the normal upload flow.
function saveCandidatePhoto(?string $base64): ?string
{
    if (!$base64) return null;
    if (strpos($base64, 'data:image/') === 0) {
        // Byte-level validation: the decoded payload must actually parse as
        // a raster image (see isValidImageDataUrl() in functions.php), not
        // merely carry the right string prefix. Invalid data is dropped
        // here as a final guard; validatePayload() already rejects it with
        // a proper error message before this is ever reached.
        return isValidImageDataUrl($base64) ? $base64 : null;
    }
    if (strpos($base64, 'assets/') === 0) return $base64; // legacy pre-migration path
    return null;
}

// Rough base64 -> decoded-byte-size estimate, good enough for a size cap.
function base64ApproxBytes(string $base64): int
{
    $comma = strpos($base64, ',');
    $encoded = $comma !== false ? substr($base64, $comma + 1) : $base64;
    return (int) (strlen($encoded) * 3 / 4);
}

function splitElectionType(array $input): array
{
    $type = $input['type'] ?? '';
    $department = $type === 'DSG' ? trim($input['department'] ?? '') : null;
    if ($department === '') $department = null;
    return [$type, $department];
}

function validDepartmentCodes(PDO $pdo): array
{
    return $pdo->query('SELECT code FROM departments')->fetchAll(PDO::FETCH_COLUMN);
}

function resolveElectionTargetSchoolYearId(PDO $pdo, array $input): int
{
    $years = getElectionSchoolYears($pdo);
    $requested = (int) ($input['target_school_year_id'] ?? 0);
    if ($requested === 0) {
        return (int) $years[0]['id'];
    }
    foreach ($years as $year) {
        if ((int) $year['id'] === $requested) {
            return $requested;
        }
    }
    throw new ElectionBatchException('Choose a current school year or a year with saved elections.', 400);
}

// An organization can have only one election that has started or is queued
// to start. Ended elections no longer block a new election in the same year.
function startedElectionConflict(PDO $pdo, string $type, ?string $department, int $excludeId = 0): ?string
{
    if ($type === 'SSG') {
        $stmt = $pdo->prepare("SELECT id FROM elections WHERE type = 'SSG' AND status IN ('scheduled', 'ongoing', 'paused', 'upcoming') AND id != :id LIMIT 1");
        $stmt->execute(['id' => $excludeId]);
        return $stmt->fetch() ? 'An SSG election is already upcoming or ongoing.' : null;
    }
    if ($type === 'DSG') {
        $stmt = $pdo->prepare("SELECT id FROM elections WHERE type = 'DSG' AND department = :dept AND status IN ('scheduled', 'ongoing', 'paused', 'upcoming') AND id != :id LIMIT 1");
        $stmt->execute(['dept' => $department, 'id' => $excludeId]);
        return $stmt->fetch() ? 'A DSG election for this faculty is already upcoming or ongoing.' : null;
    }
    return null;
}

function assertNoStartedElection(PDO $pdo, string $type, ?string $department, int $excludeId = 0): void
{
    $conflict = startedElectionConflict($pdo, $type, $department, $excludeId);
    if ($conflict !== null) respond(['error' => $conflict], 409);
}

function lockElectionCreationRows(PDO $pdo, int $targetSchoolYearId): void
{
    // The current-year row is the shared mutex for every creation path;
    // locking only the target year lets different-year requests race.
    $currentLock = $pdo->prepare('SELECT id FROM school_years WHERE start_year = :year FOR UPDATE');
    $currentLock->execute(['year' => currentSchoolYearStartYear()]);
    $currentId = (int) $currentLock->fetchColumn();
    if ($currentId === 0) {
        throw new RuntimeException('Current school year is missing.');
    }
    if ($targetSchoolYearId !== $currentId) {
        $targetLock = $pdo->prepare('SELECT id FROM school_years WHERE id = :id FOR UPDATE');
        $targetLock->execute(['id' => $targetSchoolYearId]);
    }
}

function electionDaySchedule(string $date, string $startTime = '08:00', string $endTime = '17:00'): array
{
    $timezone = new DateTimeZone('Asia/Manila');
    $now = new DateTimeImmutable('now', $timezone);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        throw new ElectionBatchException('Choose an election date.', 400);
    }
    [$year, $month, $day] = array_map('intval', explode('-', $date));
    if (!checkdate($month, $day, $year)) {
        throw new ElectionBatchException('Choose a valid election date.', 400);
    }
    if ($date < $now->format('Y-m-d')) {
        throw new ElectionBatchException('Election day cannot be in the past.', 400);
    }
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $startTime) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $endTime)) {
        throw new ElectionBatchException('Choose valid voting start and end times.', 400);
    }
    if ($endTime <= $startTime) {
        throw new ElectionBatchException('End time must be later than start time.', 400);
    }

    $start = new DateTimeImmutable(sprintf('%s %s:00', $date, $startTime), $timezone);
    $end = new DateTimeImmutable(sprintf('%s %s:00', $date, $endTime), $timezone);
    if ($date === $now->format('Y-m-d') && $now >= $end) {
        throw new ElectionBatchException('Today\'s selected election window has already ended.', 400);
    }

    return [
        'date' => $date,
        'start' => $start->format('Y-m-d H:i:s'),
        'end' => $end->format('Y-m-d H:i:s'),
        'status' => $now >= $start ? 'ongoing' : 'scheduled',
    ];
}

function validatePayload(array $input, bool $requirePositions, array $validDepartmentCodes = [], bool $requireSchedule = true): array
{
    $errors = [];
    $type = $input['type'] ?? '';
    if (!in_array($type, ['SSG', 'DSG'], true)) $errors[] = 'Choose a valid election type.';
    if ($type === 'DSG' && empty(trim($input['department'] ?? ''))) $errors[] = 'Select a faculty.';
    if ($type === 'DSG' && !in_array(trim($input['department'] ?? ''), $validDepartmentCodes, true)) $errors[] = 'Select a recognized faculty.';
    if (!in_array($input['results_visibility'] ?? 'after', ['always', 'after', 'never'], true)) $errors[] = 'Choose a valid results visibility.';
    if (empty(trim($input['name'] ?? ''))) {
        $errors[] = 'Enter an election name.';
    } elseif (mb_strlen(trim($input['name'])) > 100) {
        $errors[] = 'Election name is too long (max 100 characters).';
    }
    if ($requireSchedule) {
        if (empty($input['start']) || empty($input['end'])) $errors[] = 'Set a start and end date/time.';
        if (!empty($input['start']) && !empty($input['end']) && strtotime($input['end']) <= strtotime($input['start'])) {
            $errors[] = 'End time must be after the start time.';
        }
    }
    if (!empty($input['parties_enabled'])) {
        foreach (($input['parties'] ?? []) as $p) {
            if (trim((string)$p) === '') { $errors[] = 'Fill in all party names, or disable parties.'; break; }
            if (mb_strlen(trim((string)$p)) > 100) { $errors[] = 'Party name "' . mb_substr(trim((string)$p), 0, 30) . '…" is too long (max 100 characters).'; }
        }
    }

    if ($requirePositions) {
        $positions = $input['positions'] ?? [];
        if (!is_array($positions) || empty($positions)) {
            $errors[] = 'Add at least one position.';
        }
        foreach ($positions as $i => $p) {
            $rawTitle = trim($p['title'] ?? '');
            $label = $rawTitle !== '' ? mb_substr($rawTitle, 0, 50) : ('#' . ($i + 1));
            if ($rawTitle === '') {
                $errors[] = 'Position #' . ($i + 1) . ' needs a name.';
            } elseif (mb_strlen($rawTitle) > 50) {
                $errors[] = 'Position name "' . mb_substr($rawTitle, 0, 30) . '…" is too long (max 50 characters).';
            }
            $candidates = $p['candidates'] ?? [];
            $candCount = is_array($candidates) ? count($candidates) : 0;
            $winners = (int)($p['winner_count'] ?? 1);
            if ($candCount < 1) $errors[] = 'Position "' . $label . '" needs at least 1 candidate.';
            if ($winners < 1) $errors[] = 'Position "' . $label . '" needs at least 1 winner.';
            if ($winners > $candCount) $errors[] = 'Position "' . $label . '" can\'t have more winners than candidates.';
            foreach ($candidates as $j => $c) {
                $name = trim($c['name'] ?? '');
                if ($name === '') {
                    $errors[] = 'Candidate ' . ($j + 1) . ' in position "' . $label . '" needs a name.';
                } elseif (mb_strlen($name) > 100) {
                    // Matches the actual candidates.name column width —
                    // without this check, an over-length name reaches
                    // Postgres and fails as a raw, unhelpful 500 error
                    // instead of a clear validation message here.
                    $errors[] = 'Name for candidate ' . ($j + 1) . ' in position "' . $label . '" is too long (max 100 characters).';
                }
                $candDept = trim((string) ($c['department'] ?? ''));
                if ($candDept === '') {
                    $errors[] = 'Candidate ' . ($j + 1) . ' in position "' . $label . '" needs a faculty.';
                } elseif (mb_strlen($candDept) > 150) {
                    $errors[] = 'Faculty for candidate ' . ($j + 1) . ' in position "' . $label . '" is too long (max 150 characters).';
                } elseif (!in_array($candDept, $validDepartmentCodes, true)) {
                    $errors[] = 'Faculty for candidate ' . ($j + 1) . ' in position "' . $label . '" is not a recognized faculty.';
                }
                if (!empty($c['party']) && mb_strlen($c['party']) > 100) {
                    $errors[] = 'Party for candidate ' . ($j + 1) . ' in position "' . $label . '" is too long (max 100 characters).';
                }
                $photo = $c['photo'] ?? '';
                if ($photo && strpos($photo, 'data:image/') === 0) {
                    if (base64ApproxBytes($photo) > 2 * 1024 * 1024) {
                        $errors[] = 'Photo for candidate ' . ($j + 1) . ' in position "' . $label . '" is too large (max 2MB) — please use a smaller image.';
                    } elseif (!isValidImageDataUrl($photo)) {
                        $errors[] = 'Photo for candidate ' . ($j + 1) . ' in position "' . $label . '" is not a valid image file (use PNG, JPEG, GIF, or WebP).';
                    }
                }
            }
        }
    }

    return $errors;
}

// Delete a set of position rows. Thanks to ON DELETE CASCADE on
// election_positions.position_id and candidates.position_id (see
// migration.sql), this also removes their election_positions link rows,
// their candidates, and (via candidates -> votes cascade) any votes cast
// for those candidates.
function deletePositions(PDO $pdo, array $positionIds): void
{
    $positionIds = array_values(array_unique(array_map('intval', $positionIds)));
    if (!$positionIds) return;
    $placeholders = implode(',', array_fill(0, count($positionIds), '?'));
    $pdo->prepare("DELETE FROM positions WHERE id IN ($placeholders)")->execute($positionIds);
}

function electionVoteCount(PDO $pdo, int $electionId): int
{
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM votes v
        JOIN election_positions ep ON ep.position_id = v.position_id
        WHERE ep.election_id = :eid
    ');
    $stmt->execute(['eid' => $electionId]);
    return (int) $stmt->fetchColumn();
}

function electionHasSubmittedBallot(PDO $pdo, int $electionId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM ballot_submissions WHERE election_id = :eid LIMIT 1');
    $stmt->execute(['eid' => $electionId]);
    return $stmt->fetchColumn() !== false;
}

/**
 * Distinct voters who have cast at least one ballot in this election, and
 * the number of students actually eligible to do so.
 *
 * "Ballots cast" counts DISTINCT voters, not vote rows: one voter fills a
 * whole ballot, so a multi-position election records several rows per
 * person. Counting rows would report turnout far above 100%.
 *
 * "Eligible" is the set who could genuinely vote right now:
 *   - registration_status = 'active'  (an 'unregistered' row has no
 *     password yet, so it can never reach a ballot)
 *   - account_status NOT IN ('dropped','graduated')  (login.php refuses
 *     these outright)
 * Scoped to the election's own faculty for a DSG, since a DSG ballot is
 * only open to that faculty. SSG is open to every active student.
 */
function electionTurnout(PDO $pdo, int $electionId, string $type, ?string $department): array
{
    $ballotsStmt = $pdo->prepare('
        SELECT COUNT(DISTINCT user_id) FROM ballot_submissions
        WHERE election_id = :eid
    ');
    $ballotsStmt->execute(['eid' => $electionId]);
    $ballotsCast = (int) $ballotsStmt->fetchColumn();

    if ($type === 'DSG' && $department !== null && $department !== '') {
        $eligStmt = $pdo->prepare("
            SELECT COUNT(*) FROM users
            WHERE registration_status = 'active'
              AND account_status NOT IN ('dropped','graduated')
              AND department = :dept
        ");
        $eligStmt->execute(['dept' => $department]);
    } else {
        $eligStmt = $pdo->prepare("
            SELECT COUNT(*) FROM users
            WHERE registration_status = 'active'
              AND account_status NOT IN ('dropped','graduated')
        ");
        $eligStmt->execute();
    }
    $eligible = (int) $eligStmt->fetchColumn();

    return [
        'ballots_cast'   => $ballotsCast,
        'eligible_voters' => $eligible,
        'turnout_pct'    => $eligible > 0 ? round($ballotsCast / $eligible * 100, 1) : 0.0,
    ];
}

function insertPositionsAndCandidates(PDO $pdo, int $electionId, array $positions, bool $partiesEnabled): void
{
    // Postgres returns the new id via RETURNING; MySQL/MariaDB exposes it
    // through lastInsertId(). Both are safe inside this loop because each
    // insert is its own statement on the same connection.
    if (isMysql()) {
        $posInsert = $pdo->prepare('INSERT INTO positions (title) VALUES (:title)');
    } else {
        $posInsert = $pdo->prepare('INSERT INTO positions (title) VALUES (:title) RETURNING id');
    }
    $epInsert = $pdo->prepare('
        INSERT INTO election_positions (election_id, position_id, winner_count, candidate_limit, year_restriction)
        VALUES (:eid, :pid, :winners, :limit_c, :year)
    ');
    $candInsert = $pdo->prepare('
        INSERT INTO candidates (position_id, name, photo, candidate_year, department, platform, party)
        VALUES (:pid, :name, :photo, :year, :department, :platform, :party)
    ');

    foreach ($positions as $posData) {
        $title = trim($posData['title']);
        $posInsert->execute(['title' => $title]);
        $posId = isMysql()
            ? (int) $pdo->lastInsertId()
            : (int) $posInsert->fetchColumn();

        $candidates = $posData['candidates'] ?? [];
        $yearRestriction = trim($posData['year_restriction'] ?? '');

        $epInsert->execute([
            'eid' => $electionId,
            'pid' => $posId,
            'winners' => (int) ($posData['winner_count'] ?? 1),
            'limit_c' => count($candidates) ?: null,
            'year' => $yearRestriction !== '' ? $yearRestriction : null,
        ]);

        foreach ($candidates as $cand) {
            $photoPath = saveCandidatePhoto($cand['photo'] ?? null);
            $candInsert->execute([
                'pid' => $posId,
                'name' => trim($cand['name']),
                'photo' => $photoPath,
                'year' => $cand['candidate_year'] ?? '',
                'department' => trim($cand['department'] ?? ''),
                'platform' => $cand['platform'] ?? '',
                'party' => $partiesEnabled ? ($cand['party'] ?: 'No Party / Independent') : 'No Party / Independent',
            ]);
        }
    }
}

function prepareElectionBatch(PDO $pdo, array $input): array
{
    $elections = $input['elections'] ?? null;
    if (!is_array($elections) || empty($elections)) {
        throw new ElectionBatchException('Configure at least one organization before starting election day.', 400);
    }
    if (count($elections) > 50) {
        throw new ElectionBatchException('Too many elections in one election day.', 400);
    }

    $schedule = electionDaySchedule(
        (string) ($input['start_date'] ?? ''),
        (string) ($input['start_time'] ?? '08:00'),
        (string) ($input['end_time'] ?? '17:00')
    );
    $targetSchoolYearId = resolveElectionTargetSchoolYearId($pdo, $input);
    $validDepartmentCodes = validDepartmentCodes($pdo);
    $prepared = [];
    $organizations = [];
    $existingIds = [];

    foreach ($elections as $election) {
        if (!is_array($election)) {
            throw new ElectionBatchException('Each organization needs a valid election setup.', 400);
        }
        $errors = validatePayload($election, true, $validDepartmentCodes, false);
        if ($errors) throw new ElectionBatchException(implode(' ', $errors), 400);

        [$type, $department] = splitElectionType($election);
        $key = $type === 'SSG' ? 'SSG' : 'DSG:' . $department;
        if (isset($organizations[$key])) {
            throw new ElectionBatchException('The same organization appears more than once in this election day.', 400);
        }
        $organizations[$key] = true;
        $existingId = (int) ($election['existing_id'] ?? 0);
        if ($existingId < 0 || (isset($election['existing_id']) && (!is_numeric($election['existing_id']) || $existingId <= 0))) {
            throw new ElectionBatchException('Each saved draft needs a valid election ID.', 400);
        }
        if ($existingId > 0 && isset($existingIds[$existingId])) {
            throw new ElectionBatchException('The same saved draft appears more than once in this election day.', 400);
        }
        if ($existingId > 0) $existingIds[$existingId] = true;
        $conflict = startedElectionConflict($pdo, $type, $department, $existingId);
        if ($conflict !== null) throw new ElectionBatchException($conflict, 409);
        $prepared[] = [$election, $type, $department, $existingId];
    }

    return [$prepared, $schedule, $targetSchoolYearId];
}

function insertPreparedElectionBatch(PDO $pdo, array $prepared, array $schedule, int $targetSchoolYearId): array
{
    $ids = [];
    foreach ($prepared as [$election, $type, $department, $existingId]) {
        $conflict = startedElectionConflict($pdo, $type, $department, $existingId);
        if ($conflict !== null) throw new ElectionBatchException($conflict, 409);
        $values = [
            'name' => trim($election['name']),
            'type' => $type,
            'department' => $department,
            'status' => $schedule['status'],
            'start' => $schedule['start'],
            'end' => $schedule['end'],
            'visibility' => $election['results_visibility'] ?? 'after',
            'parties_enabled' => !empty($election['parties_enabled']) ? 1 : 0,
            'parties' => json_encode($election['parties'] ?? []),
            'target_sy' => $targetSchoolYearId,
        ];

        if ($existingId > 0) {
            $draftStmt = $pdo->prepare('SELECT * FROM elections WHERE id = :id FOR UPDATE');
            $draftStmt->execute(['id' => $existingId]);
            $draft = $draftStmt->fetch(PDO::FETCH_ASSOC);
            if (!$draft) throw new ElectionBatchException('A saved draft in this election day no longer exists.', 409);
            if ($draft['status'] !== 'draft') throw new ElectionBatchException('Only draft elections can be added to an election day.', 409);
            if (electionVoteCount($pdo, $existingId) > 0 || electionHasSubmittedBallot($pdo, $existingId)) {
                throw new ElectionBatchException('A saved draft already has a submitted ballot and cannot be published.', 409);
            }
            $partiesSql = isMysql() ? 'parties = :parties' : 'parties = :parties::jsonb';
            $pdo->prepare('
                UPDATE elections SET
                    name = :name, type = :type, department = :department,
                    status = :status, start_date = :start, end_date = :end,
                    results_visibility = :visibility, parties_enabled = :parties_enabled, ' . $partiesSql . ',
                    target_school_year_id = :target_sy
                WHERE id = :id
            ')->execute($values + ['id' => $existingId]);
            $id = $existingId;
            $oldPosStmt = $pdo->prepare('SELECT position_id FROM election_positions WHERE election_id = :id');
            $oldPosStmt->execute(['id' => $id]);
            deletePositions($pdo, $oldPosStmt->fetchAll(PDO::FETCH_COLUMN));
        } else {
            if (isMysql()) {
                $stmt = $pdo->prepare('
                    INSERT INTO elections (name, type, department, status, start_date, end_date,
                                           results_visibility, parties_enabled, parties, target_school_year_id)
                    VALUES (:name, :type, :department, :status, :start, :end, :visibility, :parties_enabled, :parties, :target_sy)
                ');
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO elections (name, type, department, status, start_date, end_date,
                                           results_visibility, parties_enabled, parties, target_school_year_id)
                    VALUES (:name, :type, :department, :status, :start, :end, :visibility, :parties_enabled, :parties::jsonb, :target_sy)
                    RETURNING id
                ');
            }
            $stmt->execute($values);
            $id = isMysql() ? (int) $pdo->lastInsertId() : (int) $stmt->fetchColumn();
        }
        insertPositionsAndCandidates($pdo, $id, $election['positions'], !empty($election['parties_enabled']));
        $ids[] = $id;
    }

    $startLabel = (new DateTimeImmutable($schedule['start'], new DateTimeZone('Asia/Manila')))->format('g:i A');
    $endLabel = (new DateTimeImmutable($schedule['end'], new DateTimeZone('Asia/Manila')))->format('g:i A');
    $pdo->prepare('INSERT INTO activity_logs (admin_username, action) VALUES (:u, :a)')
        ->execute([
            'u' => 'admin:' . ($_SESSION['admin_username'] ?? 'unknown'),
            'a' => sprintf('Started election day for %d organization(s) on %s, %s–%s', count($ids), formatDisplayDate($schedule['date']), $startLabel, $endLabel),
        ]);
    return $ids;
}

function createElectionBatch(PDO $pdo, array $input): void
{
    try {
        [$prepared, $schedule, $targetSchoolYearId] = prepareElectionBatch($pdo, $input);
        $pdo->beginTransaction();
        lockElectionCreationRows($pdo, $targetSchoolYearId);
        $ids = insertPreparedElectionBatch($pdo, $prepared, $schedule, $targetSchoolYearId);
        $pdo->commit();
        respond(['success' => true, 'ids' => $ids, 'start_date' => $schedule['start'], 'end_date' => $schedule['end']]);
    } catch (ElectionBatchException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        respond(['error' => $e->getMessage()], $e->getCode() ?: 400);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Create election batch failed: ' . $e->getMessage());
        respond(['error' => 'Could not start election day. No elections were changed.'], 500);
    }
}

function fetchElectionDayDraft(PDO $pdo, int $id, int $adminId, bool $forUpdate = false)
{
    $stmt = $pdo->prepare('
        SELECT d.*, sy.label AS target_school_year_label
        FROM election_day_drafts d
        JOIN school_years sy ON sy.id = d.target_school_year_id
        WHERE d.id = :id AND d.created_by = :admin
        ' . ($forUpdate ? 'FOR UPDATE' : '') . '
    ');
    $stmt->execute(['id' => $id, 'admin' => $adminId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? formatElectionDayDraftRow($row) : null;
}

function saveElectionDayDraft(PDO $pdo, array $input): void
{
    $years = getElectionSchoolYears($pdo);
    [$state, $error] = normalizeElectionDayDraftState(
        $input,
        validDepartmentCodes($pdo),
        array_column($years, 'id')
    );
    if ($error !== null) respond(['error' => $error], 400);

    $id = (int) ($input['id'] ?? 0);
    if ($id < 0 || (array_key_exists('id', $input) && $input['id'] !== null && (!is_numeric($input['id']) || $id <= 0))) {
        respond(['error' => 'Invalid election day draft ID.'], 400);
    }
    $adminId = (int) ($_SESSION['admin_id'] ?? 0);
    $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    try {
        if ($id > 0) {
            $pdo->beginTransaction();
            if (!fetchElectionDayDraft($pdo, $id, $adminId, true)) {
                $pdo->rollBack();
                respond(['error' => 'Election day draft not found.'], 404);
            }
            $pdo->prepare('UPDATE election_day_drafts SET title = :title, target_school_year_id = :year, state = :state WHERE id = :id AND created_by = :admin')
                ->execute(['title' => $state['title'], 'year' => $state['targetSchoolYearId'], 'state' => $json, 'id' => $id, 'admin' => $adminId]);
            $pdo->commit();
        } else {
            $pdo->prepare('INSERT INTO election_day_drafts (title, target_school_year_id, state, created_by) VALUES (:title, :year, :state, :admin)')
                ->execute(['title' => $state['title'], 'year' => $state['targetSchoolYearId'], 'state' => $json, 'admin' => $adminId]);
            $id = (int) $pdo->lastInsertId();
        }
        $draft = fetchElectionDayDraft($pdo, $id, $adminId);
        respond(['success' => true, 'draft' => $draft]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Save election day draft failed: ' . $e->getMessage());
        respond(['error' => 'Could not save the election day draft.'], 500);
    }
}

function publishElectionDayDraft(PDO $pdo, int $id): void
{
    $adminId = (int) ($_SESSION['admin_id'] ?? 0);
    try {
        $pdo->beginTransaction();
        $draft = fetchElectionDayDraft($pdo, $id, $adminId, true);
        if (!$draft) {
            $pdo->rollBack();
            respond(['error' => 'Election day draft not found.'], 404);
        }
        $state = $draft['state'];
        $years = getElectionSchoolYears($pdo);
        [$state, $error] = normalizeElectionDayDraftState($state, validDepartmentCodes($pdo), array_column($years, 'id'));
        if ($error !== null) throw new ElectionBatchException($error, 400);
        if (!$state['selectedOrganizations']) {
            throw new ElectionBatchException('Select at least one organization before starting election day.', 400);
        }

        $elections = [];
        foreach ($state['selectedOrganizations'] as $key) {
            if (!isset($state['elections'][$key]) || !is_array($state['elections'][$key])) {
                throw new ElectionBatchException('Every selected organization needs a ballot before starting election day.', 400);
            }
            $ballot = $state['elections'][$key];
            $ballot['type'] = strpos($key, 'DSG:') === 0 ? 'DSG' : 'SSG';
            $ballot['department'] = $ballot['type'] === 'DSG' ? substr($key, 4) : null;
            $ballot['results_visibility'] = $ballot['resultsVisibility'] ?? $ballot['results_visibility'] ?? 'after';
            $ballot['parties_enabled'] = !empty($ballot['partiesEnabled']);
            $elections[] = $ballot;
        }

        [$prepared, $schedule, $targetSchoolYearId] = prepareElectionBatch($pdo, [
            'start_date' => $state['startDate'],
            'start_time' => $state['startTime'],
            'end_time' => $state['endTime'],
            'target_school_year_id' => $state['targetSchoolYearId'],
            'elections' => $elections,
        ]);
        lockElectionCreationRows($pdo, $targetSchoolYearId);
        $ids = insertPreparedElectionBatch($pdo, $prepared, $schedule, $targetSchoolYearId);
        $pdo->prepare('DELETE FROM election_day_drafts WHERE id = :id AND created_by = :admin')
            ->execute(['id' => $id, 'admin' => $adminId]);
        $pdo->commit();
        respond(['success' => true, 'ids' => $ids, 'start_date' => $schedule['start'], 'end_date' => $schedule['end']]);
    } catch (ElectionBatchException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        respond(['error' => $e->getMessage()], $e->getCode() ?: 400);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Publish election day draft failed: ' . $e->getMessage());
        respond(['error' => 'Could not start election day. The draft was kept and no elections were changed.'], 500);
    }
}

// ------------------------------------------------------------------
// GET: list all elections, or fetch a single election with full detail
// ------------------------------------------------------------------
if ($method === 'GET') {
    if (array_key_exists('drafts', $_GET)) {
        $stmt = $pdo->prepare('
            SELECT d.*, sy.label AS target_school_year_label
            FROM election_day_drafts d
            JOIN school_years sy ON sy.id = d.target_school_year_id
            WHERE d.created_by = :admin
            ORDER BY d.updated_at DESC, d.id DESC
        ');
        $stmt->execute(['admin' => (int) ($_SESSION['admin_id'] ?? 0)]);
        respond(array_map('formatElectionDayDraftRow', $stmt->fetchAll(PDO::FETCH_ASSOC)));
    }

    if (isset($_GET['draft_id'])) {
        $draftId = (int) $_GET['draft_id'];
        if ($draftId <= 0) respond(['error' => 'Invalid election day draft ID.'], 400);
        $draft = fetchElectionDayDraft($pdo, $draftId, (int) ($_SESSION['admin_id'] ?? 0));
        if (!$draft) respond(['error' => 'Election day draft not found.'], 404);
        respond(['draft' => $draft]);
    }

    $id = $_GET['id'] ?? null;

    if ($id) {
        $stmt = $pdo->prepare('
            SELECT e.*, sy.label AS target_school_year_label, sy.start_year AS target_school_year_start
            FROM elections e
            LEFT JOIN school_years sy ON sy.id = e.target_school_year_id
            WHERE e.id = :id
        ');
        $stmt->execute(['id' => (int) $id]);
        $election = $stmt->fetch();

        if (!$election) {
            respond(['error' => 'Election not found'], 404);
        }

        $posStmt = $pdo->prepare('
            SELECT ep.position_id, p.title, ep.winner_count, ep.candidate_limit, ep.year_restriction
            FROM election_positions ep
            JOIN positions p ON p.id = ep.position_id
            WHERE ep.election_id = :eid
            ORDER BY ep.id
        ');
        $posStmt->execute(['eid' => $election['id']]);
        $positions = $posStmt->fetchAll();

        $candStmt = $pdo->prepare('
            SELECT c.id, c.name, c.photo, c.candidate_year, c.department, c.platform, c.party,
                   COUNT(v.id) AS vote_count
            FROM candidates c
            LEFT JOIN votes v ON v.candidate_id = c.id
            WHERE c.position_id = :pid
            GROUP BY c.id, c.name, c.photo, c.candidate_year, c.department, c.platform, c.party
            ORDER BY c.name ASC
        ');
        foreach ($positions as &$pos) {
            $candStmt->execute(['pid' => $pos['position_id']]);
            $pos['winner_count'] = (int) $pos['winner_count'];
            $pos['candidate_limit'] = $pos['candidate_limit'] !== null ? (int) $pos['candidate_limit'] : null;
            $pos['candidates'] = array_map(function ($c) {
                $c['vote_count'] = (int) $c['vote_count'];
                return $c;
            }, $candStmt->fetchAll());
        }
        unset($pos);

        $election['positions'] = $positions;
        $election['outcome'] = electionTieOutcome($positions, $election['status']);
        $election['has_tie'] = $election['outcome']['has_tie'];
        $election['parties'] = json_decode($election['parties'] ?? '[]', true) ?: [];
        $election['parties_enabled'] = (bool) $election['parties_enabled'];
        $election['vote_count'] = electionVoteCount($pdo, (int) $election['id']);
        $election['public_results_visible'] = electionResultsVisible(
            $election['results_visibility'],
            $election['status'],
            $election['end_date'],
            $election['target_school_year_start'] !== null ? (int) $election['target_school_year_start'] : null
        );

        // Turnout figures for the admin charts. The "eligible" definition
        // here is the SAME one results.php uses (active registration,
        // excluding dropped/graduated students), so admin and public
        // turnout percentages always agree.
        $election = array_merge(
            $election,
            electionTurnout($pdo, (int) $election['id'], (string) $election['type'], $election['department'])
        );

        respond($election);
    }

    $stmt = $pdo->query('
        SELECT e.id, e.name, e.type, e.department, e.status, e.start_date, e.end_date,
               e.results_visibility, e.parties_enabled, e.parties,
               e.target_school_year_id, sy.label AS target_school_year_label
        FROM elections e
        LEFT JOIN school_years sy ON sy.id = e.target_school_year_id
        ORDER BY e.start_date DESC
    ');
    $list = $stmt->fetchAll();
    foreach ($list as &$e) {
        $e['parties'] = json_decode($e['parties'] ?? '[]', true) ?: [];
        $e['parties_enabled'] = (bool) $e['parties_enabled'];
        $e['has_tie'] = loadElectionOutcome($pdo, (int) $e['id'])['has_tie'];
    }
    unset($e);
    respond($list);
}

// Every other method is a write — require CSRF from the JSON body.
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    respond(['error' => 'Invalid request body.'], 400);
}
if (!verifyCsrfToken($input['csrf_token'] ?? null)) {
    respond(['error' => 'Your session expired. Please refresh and try again.'], 403);
}

// Per-admin rate limit on every write. The cap is deliberately generous —
// a busy admin wizard fires several requests in quick succession — but it
// stops a runaway client or compromised session from hammering the
// database with unbounded writes.
$adminWriteKey = 'admin_write:admin:' . (int) ($_SESSION['admin_id'] ?? 0);
if (isRateLimitedKey($pdo, $adminWriteKey, 120, 60)) {
    respond(['error' => 'Too many requests. Please slow down.'], 429);
}
recordAttemptKey($pdo, $adminWriteKey);

// ------------------------------------------------------------------
// POST: create a brand-new election (always a "full" payload)
// ------------------------------------------------------------------
if ($method === 'POST') {
    $action = $input['action'] ?? '';
    if ($action === 'save') {
        saveElectionDayDraft($pdo, $input);
    }
    if ($action === 'publish') {
        $draftId = (int) ($input['draft_id'] ?? 0);
        if ($draftId <= 0) respond(['error' => 'Invalid election day draft ID.'], 400);
        publishElectionDayDraft($pdo, $draftId);
    }
    if (array_key_exists('elections', $input) && array_key_exists('start_date', $input)) {
        createElectionBatch($pdo, $input);
    }

    respond(['error' => 'Use the election day setup to save or start elections.'], 400);
}

// ------------------------------------------------------------------
// PUT: update results visibility or an election's ballot details.
// Election-day dates and lifecycle status are managed only by the batch
// creation endpoint and the schedule synchronizer.
// ------------------------------------------------------------------
if ($method === 'PUT') {
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) respond(['error' => 'Invalid election ID.'], 400);

    $existingStmt = $pdo->prepare('SELECT * FROM elections WHERE id = :id');
    $existingStmt->execute(['id' => $id]);
    $current = $existingStmt->fetch();
    if (!$current) respond(['error' => 'Election not found.'], 404);

    $hasPositions = array_key_exists('positions', $input);

    try {
        if (!$hasPositions) {
            foreach (['status', 'start', 'end', 'target_school_year_id'] as $lockedField) {
                if (array_key_exists($lockedField, $input)) {
                    respond(['error' => 'Election dates and lifecycle status cannot be edited here.'], 400);
                }
            }
            if (!array_key_exists('results_visibility', $input)) {
                respond(['error' => 'Nothing to update.'], 400);
            }
            if (!in_array($input['results_visibility'], ['always', 'after', 'never'], true)) {
                respond(['error' => 'Invalid results visibility.'], 400);
            }
            $pdo->prepare('UPDATE elections SET results_visibility = :vis WHERE id = :id')
                ->execute(['vis' => $input['results_visibility'], 'id' => $id]);
            respond(['success' => true]);
        }

        foreach (['status', 'start', 'end', 'target_school_year_id'] as $lockedField) {
            if (array_key_exists($lockedField, $input)) {
                respond(['error' => 'Election dates and lifecycle status cannot be edited here.'], 400);
            }
        }

        $isDraftSave = !empty($input['is_draft_save']);
        if ($isDraftSave) {
            $input['positions'] = array_values(array_filter($input['positions'] ?? [], function ($p) {
                return trim($p['title'] ?? '') !== '';
            }));
        }

        $errors = validatePayload($input, !$isDraftSave, validDepartmentCodes($pdo), false);
        if ($errors) respond(['error' => implode(' ', $errors)], 400);

        [$type, $department] = splitElectionType($input);
        $pdo->beginTransaction();

        $yearLock = $pdo->prepare('SELECT id FROM school_years WHERE id = :id FOR UPDATE');
        $yearLock->execute(['id' => $current['target_school_year_id']]);
        $lockStmt = $pdo->prepare('SELECT * FROM elections WHERE id = :id FOR UPDATE');
        $lockStmt->execute(['id' => $id]);
        $locked = $lockStmt->fetch(PDO::FETCH_ASSOC);
        if (!$locked) {
            $pdo->rollBack();
            respond(['error' => 'Election not found.'], 404);
        }
        if (in_array($locked['status'], ['ongoing', 'paused'], true)) {
            $pdo->rollBack();
            respond(['error' => 'This election is active, so its positions and candidates cannot be edited.'], 409);
        }
        if (electionVoteCount($pdo, $id) > 0 || electionHasSubmittedBallot($pdo, $id)) {
            $pdo->rollBack();
            respond(['error' => 'This election already has a submitted ballot, so its positions and candidates can\'t be edited anymore. You can still change its results visibility.'], 409);
        }

        assertNoStartedElection($pdo, $type, $department, $id);

        $partiesSql = isMysql() ? 'parties = :parties' : 'parties = :parties::jsonb';
        $pdo->prepare('
            UPDATE elections SET
                name = :name, type = :type, department = :department,
                results_visibility = :visibility, parties_enabled = :parties_enabled, ' . $partiesSql . '
            WHERE id = :id
        ')->execute([
            'id' => $id,
            'name' => trim($input['name']),
            'type' => $type,
            'department' => $department,
            'visibility' => $input['results_visibility'] ?? 'after',
            'parties_enabled' => !empty($input['parties_enabled']) ? 1 : 0,
            'parties' => json_encode($input['parties'] ?? []),
        ]);

        // Wipe the old positions (cascades election_positions + candidates + votes
        // for those candidates — see deletePositions() docblock above) and
        // recreate them fresh. Safe here because we already confirmed above
        // that this election has no votes or submitted ballots.
        $oldPosStmt = $pdo->prepare('SELECT position_id FROM election_positions WHERE election_id = :id');
        $oldPosStmt->execute(['id' => $id]);
        deletePositions($pdo, $oldPosStmt->fetchAll(PDO::FETCH_COLUMN));

        insertPositionsAndCandidates($pdo, $id, $input['positions'], !empty($input['parties_enabled']));

        $pdo->commit();
        respond(['success' => true]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Update election failed: ' . $e->getMessage());
        respond(['error' => 'Could not save changes.'], 500);
    }
}

// ------------------------------------------------------------------
// DELETE: remove an election and everything that belongs only to it
// ------------------------------------------------------------------
if ($method === 'DELETE') {
    if (array_key_exists('draft_id', $input)) {
        $draftId = (int) $input['draft_id'];
        if ($draftId <= 0) respond(['error' => 'Invalid election day draft ID.'], 400);
        if (empty($input['confirm_delete'])) {
            respond(['error' => 'Refusing to delete: missing explicit confirmation.'], 409);
        }
        $adminId = (int) ($_SESSION['admin_id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $draft = fetchElectionDayDraft($pdo, $draftId, $adminId, true);
            if (!$draft) {
                $pdo->rollBack();
                respond(['error' => 'Election day draft not found.'], 404);
            }
            $pdo->prepare('DELETE FROM election_day_drafts WHERE id = :id AND created_by = :admin')
                ->execute(['id' => $draftId, 'admin' => $adminId]);
            $pdo->prepare('INSERT INTO activity_logs (admin_username, action) VALUES (:u, :a)')
                ->execute(['u' => 'admin:' . ($_SESSION['admin_username'] ?? 'unknown'), 'a' => 'Deleted election day draft: ' . $draft['title']]);
            $pdo->commit();
            respond(['success' => true]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Delete election day draft failed: ' . $e->getMessage());
            respond(['error' => 'Could not delete the election day draft.'], 500);
        }
    }

    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) respond(['error' => 'Invalid election ID.'], 400);

    // Deleting an election cascade-deletes every vote ever cast in
    // it. The browser confirm is not a guard — require an explicit
    // server-side acknowledgement, and record what is being
    // destroyed in the audit log inside the same transaction.
    if (empty($input['confirm_delete'])) {
        respond(['error' => 'Refusing to delete: missing explicit confirmation. This election and all its votes will be permanently removed.'], 409);
    }

    try {
        $pdo->beginTransaction();

        $lockStmt = $pdo->prepare('SELECT id, status FROM elections WHERE id = :id FOR UPDATE');
        $lockStmt->execute(['id' => $id]);
        $election = $lockStmt->fetch(PDO::FETCH_ASSOC);
        if (!$election) {
            $pdo->rollBack();
            respond(['error' => 'Election not found.'], 404);
        }

        if ($election['status'] === 'ongoing') {
            $pdo->rollBack();
            respond(['error' => 'Refusing to delete: this election is ongoing. Try again after its election day ends.'], 409);
        }
        $voteCount = electionVoteCount($pdo, $id);
        if ($voteCount > 0) {
            $pdo->prepare('INSERT INTO activity_logs (admin_username, action) VALUES (:u, :a)')
                ->execute([
                    'u' => 'admin:' . ($_SESSION['admin_username'] ?? 'unknown'),
                    'a' => sprintf('Deleted election #%d with %d recorded vote(s) — votes destroyed with the election', $id, $voteCount),
                ]);
        }

        $posStmt = $pdo->prepare('SELECT position_id FROM election_positions WHERE election_id = :id');
        $posStmt->execute(['id' => $id]);
        $positionIds = $posStmt->fetchAll(PDO::FETCH_COLUMN);

        $del = $pdo->prepare('DELETE FROM elections WHERE id = :id');
        $del->execute(['id' => $id]);
        if ($del->rowCount() === 0) {
            $pdo->rollBack();
            respond(['error' => 'Election not found.'], 404);
        }

        // Positions created for this election aren't shared with any other
        // election, so it's safe to remove them (and, via cascade, their
        // candidates and votes) once the election row itself is gone.
        deletePositions($pdo, $positionIds);

        $pdo->commit();
        respond(['success' => true]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Delete election failed: ' . $e->getMessage());
        respond(['error' => 'Could not delete the election.'], 500);
    }
}

respond(['error' => 'Method not allowed.'], 405);
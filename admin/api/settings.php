<?php
/**
 * admin/api/settings.php
 *
 * CRUD for the reference lists that power dropdowns elsewhere in the admin
 * panel: Departments (Faculties), Programs, School Years, and Year Levels.
 * These used to be hardcoded JS arrays inside admin/dashboard.php — this
 * makes them admin-editable instead. See migration_settings.sql for the
 * schema and why users.department/users.year_level/users.school_year_id/
 * elections.department deliberately stay plain text with no foreign key.
 *
 * Also serves election LOGOS:
 *   - Each department can have its own logo (departments.logo), shown on
 *     that department's DSG elections everywhere in the app.
 *   - A single site-wide SSG logo lives in the generic site_settings
 *     key/value table (SSG isn't a department, so it has nowhere else to
 *     live). See migration_logos.sql.
 * Both are stored the same way candidate photos already are — as the
 * browser's own base64 data: URL, directly in Postgres, capped at 2MB.
 *
 * A single "type" field ('department' | 'program' | 'school_year' | 'year_level' |
 * 'department_logo' | 'site_setting') routes POST/PUT/DELETE to the right
 * sub-resource, since these are all small and closely related — keeps
 * this to one file instead of several near-identical ones.
 *
 * Student programs use the new `programs` table. The retired `majors`
 * table remains untouched for legacy installations.
 *
 * "school_year" rows are read-only here: labels and start years follow the
 * calendar rule in includes/functions.php, and the dropdown includes only
 * the current year plus years that already have saved elections.
 * GET auto-ensures only the current calendar school year exists.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../config/db.php';

startSecureSession();
requireAdminLogin();
header('Content-Type: application/json');

$pdo = getDbConnection();
$method = $_SERVER['REQUEST_METHOD'];

function respond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function nextSortOrder(PDO $pdo, string $table, ?array $where = null): int
{
    $sql = "SELECT COALESCE(MAX(sort_order), -1) FROM $table";
    if ($where) {
        $sql .= ' WHERE ' . $where['clause'];
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($where['params'] ?? []);
    return ((int) $stmt->fetchColumn()) + 1;
}

function positiveId(mixed $value): ?int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

// Rough base64 -> decoded-byte-size estimate, good enough for a size cap.
// Same helper as admin/api/elections.php uses for candidate photos.
function base64ApproxBytes(string $base64): int
{
    $comma = strpos($base64, ',');
    $encoded = $comma !== false ? substr($base64, $comma + 1) : $base64;
    return (int) (strlen($encoded) * 3 / 4);
}

// Validates an uploaded logo image: must be a real data:image/ URL whose
// DECODED BYTES actually parse as a raster image (PNG/JPEG/GIF/WebP — see
// isValidImageDataUrl() in functions.php; SVG and anything else is
// rejected), capped at 2MB (matches the candidate-photo cap in
// admin/api/elections.php).
// Returns an error string, or null if the image is fine (or empty/absent,
// which is valid — it means "clear the logo").
function validateLogoUpload(?string $value): ?string
{
    if (empty($value)) {
        return null; // clearing the logo — always allowed
    }
    if (strpos($value, 'data:image/') !== 0) {
        return 'Invalid image data.';
    }
    if (base64ApproxBytes($value) > 2 * 1024 * 1024) {
        return 'Logo is too large (max 2MB) — please use a smaller image.';
    }
    if (!isValidImageDataUrl($value)) {
        return 'That file is not a valid image (use PNG, JPEG, GIF, or WebP).';
    }
    return null;
}

// ------------------------------------------------------------------
// GET: everything needed to populate dropdowns + the Settings panel
// ------------------------------------------------------------------
if ($method === 'GET') {
    $departments = $pdo->query('SELECT id, code, name, sort_order, logo FROM departments ORDER BY sort_order, code')->fetchAll();
    $programs = $pdo->query('SELECT p.id, p.department_id, p.name, p.sort_order, d.name AS faculty_name FROM programs p JOIN departments d ON d.id = p.department_id ORDER BY d.sort_order, d.name, p.sort_order, p.name')->fetchAll();
    $yearLevels = $pdo->query('SELECT id, name, sort_order FROM year_levels ORDER BY sort_order, name')->fetchAll();

    $schoolYears = getElectionSchoolYears($pdo);
    $ssgLogo = getSiteSetting($pdo, 'ssg_logo');

    respond([
        'departments' => $departments,
        'programs' => $programs,
        'year_levels' => $yearLevels,
        'school_years' => array_map(function ($sy) {
            $sy['is_active'] = (bool) $sy['is_active'];
            return $sy;
        }, $schoolYears),
        'site_settings' => ['ssg_logo' => $ssgLogo],
    ]);
}

// Every other method is a write — require CSRF from the JSON body.
$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) {
    respond(['error' => 'Invalid request body.'], 400);
}
if (!verifyCsrfToken($body['csrf_token'] ?? null)) {
    respond(['error' => 'Your session expired. Please refresh and try again.'], 403);
}

// Per-admin rate limit on every write (same policy as the other admin APIs).
$adminWriteKey = 'admin_write:admin:' . (int) ($_SESSION['admin_id'] ?? 0);
if (isRateLimitedKey($pdo, $adminWriteKey, 120, 60)) {
    respond(['error' => 'Too many requests. Please slow down.'], 429);
}
recordAttemptKey($pdo, $adminWriteKey);

$type = $body['type'] ?? '';
if (!in_array($type, ['department', 'program', 'school_year', 'year_level', 'department_logo', 'site_setting'], true)) {
    respond(['error' => 'Invalid type.'], 400);
}
if ($type === 'school_year') {
    respond(['error' => 'School years are managed automatically from the calendar and saved elections.'], 405);
}

// ------------------------------------------------------------------
// POST: create
// ------------------------------------------------------------------
if ($method === 'POST') {
    if ($type === 'department') {
        // The admin only enters a Faculty NAME now — "Code" was removed
        // from the UI as redundant (adviser wants everything labeled with
        // the complete faculty name). Internally, code and name are kept
        // IDENTICAL — code remains the actual value stored on
        // users.department / elections.department / candidates.department,
        // so nothing else in the app needs to change; it just always
        // holds the full name now instead of a short abbreviation. See
        // migration_faculty_full_name.sql for the column-width changes
        // that make this safe.
        $name = trim($body['name'] ?? '');
        if ($name === '') respond(['error' => 'Faculty name is required.'], 400);
        if (mb_strlen($name) > 150) respond(['error' => 'Faculty name is too long (max 150 characters).'], 400);

        $check = $pdo->prepare('SELECT id FROM departments WHERE code = :code');
        $check->execute(['code' => $name]);
        if ($check->fetch()) respond(['error' => 'A faculty with that name already exists.'], 409);

        $sort = nextSortOrder($pdo, 'departments');
        $pdo->prepare('INSERT INTO departments (code, name, sort_order) VALUES (:code, :name, :sort)')
            ->execute(['code' => $name, 'name' => $name, 'sort' => $sort]);
        respond(['success' => true]);
    }

    if ($type === 'program') {
        $departmentId = positiveId($body['department_id'] ?? null);
        $name = is_string($body['name'] ?? null) ? trim($body['name']) : '';
        if ($departmentId === null) respond(['error' => 'Select a faculty for this program.'], 400);
        if ($name === '') respond(['error' => 'Program name is required.'], 400);
        if (mb_strlen($name) > 150) respond(['error' => 'Program name is too long (max 150 characters).'], 400);

        $faculty = $pdo->prepare('SELECT id FROM departments WHERE id = :id');
        $faculty->execute(['id' => $departmentId]);
        if (!$faculty->fetch()) respond(['error' => 'Faculty not found.'], 404);

        $check = $pdo->prepare('SELECT id FROM programs WHERE department_id = :department_id AND LOWER(name) = LOWER(:name)');
        $check->execute(['department_id' => $departmentId, 'name' => $name]);
        if ($check->fetch()) respond(['error' => 'A program with that name already exists in this faculty.'], 409);

        $sort = nextSortOrder($pdo, 'programs', [
            'clause' => 'department_id = :department_id',
            'params' => ['department_id' => $departmentId],
        ]);
        try {
            $pdo->prepare('INSERT INTO programs (department_id, name, sort_order) VALUES (:department_id, :name, :sort)')
                ->execute(['department_id' => $departmentId, 'name' => $name, 'sort' => $sort]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062 || $e->getCode() === '23505') {
                respond(['error' => 'A program with that name already exists in this faculty.'], 409);
            }
            throw $e;
        }
        respond(['success' => true]);
    }

    if ($type === 'year_level') {
        $name = trim($body['name'] ?? '');
        if ($name === '') respond(['error' => 'Year level name is required.'], 400);
        if (mb_strlen($name) > 20) respond(['error' => 'Year level name is too long (max 20 characters).'], 400);

        $check = $pdo->prepare('SELECT id FROM year_levels WHERE name = :name');
        $check->execute(['name' => $name]);
        if ($check->fetch()) respond(['error' => 'That year level already exists.'], 409);

        $sort = nextSortOrder($pdo, 'year_levels');
        $pdo->prepare('INSERT INTO year_levels (name, sort_order) VALUES (:name, :sort)')
            ->execute(['name' => $name, 'sort' => $sort]);
        respond(['success' => true]);
    }

    // 'department_logo' and 'site_setting' are only ever updates to an
    // existing row (a department, or a known settings key) — there's
    // nothing meaningful to "create" for them, so POST falls through to
    // "Method not allowed" for those types. Use PUT to set/clear a logo.
    respond(['error' => 'Method not allowed for this type.'], 405);
}

// ------------------------------------------------------------------
// PUT: update (including reorder + logo upload), with an explicit bulk-
// update when a rename actually changes a value that's stored elsewhere
// (department code, major name, year level name) — never silent, always
// in the same transaction as the rename itself.
// ------------------------------------------------------------------
if ($method === 'PUT') {
    if ($type === 'department') {
        // Single-field rename now — the admin only edits a Faculty NAME,
        // and code is kept identical to it internally (see the POST
        // handler above and migration_faculty_full_name.sql). old_code
        // is how the existing row is found; the new name becomes both
        // the new code and the new name.
        $oldCode = trim($body['old_code'] ?? '');
        $newName = trim($body['name'] ?? '');
        $sortOrder = array_key_exists('sort_order', $body) ? (int) $body['sort_order'] : null;

        if ($oldCode === '') respond(['error' => 'Missing faculty identifier.'], 400);
        $existing = $pdo->prepare('SELECT code FROM departments WHERE code = :code');
        $existing->execute(['code' => $oldCode]);
        if (!$existing->fetch()) respond(['error' => 'Faculty not found.'], 404);

        if ($newName === '') respond(['error' => 'Faculty name cannot be empty.'], 400);
        if (mb_strlen($newName) > 150) respond(['error' => 'Faculty name is too long (max 150 characters).'], 400);

        $newCode = $newName; // code always mirrors name
        if ($newCode !== $oldCode) {
            $dupCheck = $pdo->prepare('SELECT id FROM departments WHERE code = :code AND code != :old');
            $dupCheck->execute(['code' => $newCode, 'old' => $oldCode]);
            if ($dupCheck->fetch()) respond(['error' => 'A faculty with that name already exists.'], 409);
        }

        try {
            $pdo->beginTransaction();

            $fields = ['name = :name'];
            $values = ['old' => $oldCode, 'name' => $newName];
            if ($newCode !== $oldCode) {
                $fields[] = 'code = :new_code';
                $values['new_code'] = $newCode;
            }
            if ($sortOrder !== null) {
                $fields[] = 'sort_order = :sort';
                $values['sort'] = $sortOrder;
            }
            $pdo->prepare('UPDATE departments SET ' . implode(', ', $fields) . ' WHERE code = :old')->execute($values);

            $affected = ['users' => 0, 'elections' => 0];
            if ($newCode !== $oldCode) {
                // users.department / elections.department are plain text
                // with no FK, so those need an explicit bulk-update here,
                // in the same transaction, so nothing is left pointing at
                // a faculty name that no longer exists. candidates.department
                // DOES have a real FK (ON UPDATE CASCADE), so it follows
                // automatically.
                $u = $pdo->prepare('UPDATE users SET department = :new WHERE department = :old');
                $u->execute(['new' => $newCode, 'old' => $oldCode]);
                $affected['users'] = $u->rowCount();

                $e = $pdo->prepare('UPDATE elections SET department = :new WHERE department = :old');
                $e->execute(['new' => $newCode, 'old' => $oldCode]);
                $affected['elections'] = $e->rowCount();
            }

            $pdo->commit();
            respond(['success' => true, 'updated_students' => $affected['users'], 'updated_elections' => $affected['elections']]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Update department failed: ' . $e->getMessage());
            respond(['error' => 'Could not save changes.'], 500);
        }
    }

    if ($type === 'program') {
        $id = positiveId($body['id'] ?? null);
        $departmentId = positiveId($body['department_id'] ?? null);
        $name = is_string($body['name'] ?? null) ? trim($body['name']) : '';
        if ($id === null) respond(['error' => 'Invalid program.'], 400);
        if ($departmentId === null) respond(['error' => 'Select a faculty for this program.'], 400);
        if ($name === '') respond(['error' => 'Program name cannot be empty.'], 400);
        if (mb_strlen($name) > 150) respond(['error' => 'Program name is too long (max 150 characters).'], 400);

        $existing = $pdo->prepare('SELECT id, department_id FROM programs WHERE id = :id');
        $existing->execute(['id' => $id]);
        $currentProgram = $existing->fetch();
        if (!$currentProgram) respond(['error' => 'Program not found.'], 404);

        $faculty = $pdo->prepare('SELECT id FROM departments WHERE id = :id');
        $faculty->execute(['id' => $departmentId]);
        if (!$faculty->fetch()) respond(['error' => 'Faculty not found.'], 404);

        $check = $pdo->prepare('SELECT id FROM programs WHERE department_id = :department_id AND LOWER(name) = LOWER(:name) AND id != :id');
        $check->execute(['department_id' => $departmentId, 'name' => $name, 'id' => $id]);
        if ($check->fetch()) respond(['error' => 'A program with that name already exists in this faculty.'], 409);

        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE programs SET department_id = :department_id, name = :name WHERE id = :id')
                ->execute(['department_id' => $departmentId, 'name' => $name, 'id' => $id]);
            if ((int) $currentProgram['department_id'] !== $departmentId) {
                $facultyCode = $pdo->prepare('SELECT code FROM departments WHERE id = :id');
                $facultyCode->execute(['id' => $departmentId]);
                $pdo->prepare('UPDATE users SET department = :new WHERE program_id = :id')
                    ->execute(['new' => $facultyCode->fetchColumn(), 'id' => $id]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (($e->errorInfo[1] ?? null) === 1062 || $e->getCode() === '23505') {
                respond(['error' => 'A program with that name already exists in this faculty.'], 409);
            }
            throw $e;
        }
        respond(['success' => true]);
    }

    if ($type === 'department_logo') {
        $code = trim($body['code'] ?? '');
        if ($code === '') respond(['error' => 'Missing department code.'], 400);

        $existing = $pdo->prepare('SELECT code FROM departments WHERE code = :code');
        $existing->execute(['code' => $code]);
        if (!$existing->fetch()) respond(['error' => 'Department not found.'], 404);

        // An absent/empty 'logo' means "clear it" — that's intentional
        // (see the Remove Logo button in the admin panel), not an error.
        $logoInput = $body['logo'] ?? null;
        if ($error = validateLogoUpload($logoInput)) {
            respond(['error' => $error], 400);
        }

        $pdo->prepare('UPDATE departments SET logo = :logo WHERE code = :code')
            ->execute(['logo' => $logoInput ?: null, 'code' => $code]);
        respond(['success' => true]);
    }

    if ($type === 'site_setting') {
        // Only known keys are writable here — this endpoint is deliberately
        // not a general-purpose key/value store the client can write
        // anything to; it's just where the SSG logo (and future site-wide
        // assets like it) live.
        $key = trim($body['key'] ?? '');
        if (!in_array($key, ['ssg_logo'], true)) {
            respond(['error' => 'Unknown setting.'], 400);
        }

        $valueInput = $body['value'] ?? null;
        if ($error = validateLogoUpload($valueInput)) {
            respond(['error' => $error], 400);
        }
        $value = $valueInput ?: null;

        if (isMysql()) {
            $pdo->prepare('
                INSERT INTO site_settings (setting_key, setting_value, updated_at)
                VALUES (:k, :v, NOW())
                ON DUPLICATE KEY UPDATE setting_value = :v2, updated_at = NOW()
            ')->execute(['k' => $key, 'v' => $value, 'v2' => $value]);
        } else {
            $pdo->prepare('
                INSERT INTO site_settings (setting_key, setting_value, updated_at)
                VALUES (:k, :v, NOW())
                ON CONFLICT (setting_key) DO UPDATE SET setting_value = :v2, updated_at = NOW()
            ')->execute(['k' => $key, 'v' => $value, 'v2' => $value]);
        }
        respond(['success' => true]);
    }

    if ($type === 'year_level') {
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) respond(['error' => 'Invalid year level.'], 400);

        $existing = $pdo->prepare('SELECT id, name FROM year_levels WHERE id = :id');
        $existing->execute(['id' => $id]);
        $current = $existing->fetch();
        if (!$current) respond(['error' => 'Year level not found.'], 404);

        $newName = trim($body['name'] ?? $current['name']);
        $sortOrder = array_key_exists('sort_order', $body) ? (int) $body['sort_order'] : null;
        if ($newName === '') respond(['error' => 'Year level name cannot be empty.'], 400);
        if (mb_strlen($newName) > 20) respond(['error' => 'Year level name is too long (max 20 characters).'], 400);

        if ($newName !== $current['name']) {
            $dupCheck = $pdo->prepare('SELECT id FROM year_levels WHERE name = :name AND id != :id');
            $dupCheck->execute(['name' => $newName, 'id' => $id]);
            if ($dupCheck->fetch()) respond(['error' => 'That year level already exists.'], 409);
        }

        try {
            $pdo->beginTransaction();

            $fields = ['name = :name'];
            $values = ['id' => $id, 'name' => $newName];
            if ($sortOrder !== null) {
                $fields[] = 'sort_order = :sort';
                $values['sort'] = $sortOrder;
            }
            $pdo->prepare('UPDATE year_levels SET ' . implode(', ', $fields) . ' WHERE id = :id')->execute($values);

            $affected = ['users' => 0, 'positions' => 0];
            if ($newName !== $current['name']) {
                $u = $pdo->prepare('UPDATE users SET year_level = :new WHERE year_level = :old');
                $u->execute(['new' => $newName, 'old' => $current['name']]);
                $affected['users'] = $u->rowCount();

                // A position's "limit to see" (year_restriction) also
                // stores this same text value — keep it in sync too.
                $p = $pdo->prepare('UPDATE election_positions SET year_restriction = :new WHERE year_restriction = :old');
                $p->execute(['new' => $newName, 'old' => $current['name']]);
                $affected['positions'] = $p->rowCount();
            }

            $pdo->commit();
            respond(['success' => true, 'updated_students' => $affected['users'], 'updated_positions' => $affected['positions']]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Update year level failed: ' . $e->getMessage());
            respond(['error' => 'Could not save changes.'], 500);
        }
    }
}

// ------------------------------------------------------------------
// DELETE: blocked if anything currently uses the value, same pattern as
// "can't delete an election with votes already cast" elsewhere in the app.
// ------------------------------------------------------------------
if ($method === 'DELETE') {
    if ($type === 'program') {
        $id = positiveId($body['id'] ?? null);
        if ($id === null) respond(['error' => 'Invalid program.'], 400);

        $existing = $pdo->prepare('SELECT id FROM programs WHERE id = :id');
        $existing->execute(['id' => $id]);
        if (!$existing->fetch()) respond(['error' => 'Program not found.'], 404);

        $assigned = $pdo->prepare('SELECT COUNT(*) FROM users WHERE program_id = :id');
        $assigned->execute(['id' => $id]);
        if ((int) $assigned->fetchColumn() > 0) {
            respond(['error' => 'Cannot delete — students are still assigned to this program. Reassign them first.'], 409);
        }

        $pdo->prepare('DELETE FROM programs WHERE id = :id')->execute(['id' => $id]);
        respond(['success' => true]);
    }

    if ($type === 'department') {
        $code = trim($body['code'] ?? '');
        if ($code === '') respond(['error' => 'Missing faculty identifier.'], 400);

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE department = :code');
        $stmt->execute(['code' => $code]);
        $uCount = (int) $stmt->fetchColumn();

        $stmt2 = $pdo->prepare('SELECT COUNT(*) FROM elections WHERE department = :code');
        $stmt2->execute(['code' => $code]);
        $eCount = (int) $stmt2->fetchColumn();

        // candidates.department references departments(code) with
        // ON DELETE RESTRICT — a faculty used only by candidates
        // (e.g. SSG candidates, where elections.department is NULL)
        // passes the users/elections counts above and then blows up
        // as a raw FK violation. Check it too.
        $candStmt = $pdo->prepare('SELECT COUNT(*) FROM candidates WHERE department = :code');
        $candStmt->execute(['code' => $code]);
        $cCount = (int) $candStmt->fetchColumn();

        $faculty = $pdo->prepare('SELECT id FROM departments WHERE code = :code');
        $faculty->execute(['code' => $code]);
        $facultyId = $faculty->fetchColumn();
        $pCount = 0;
        if ($facultyId !== false) {
            $programStmt = $pdo->prepare('SELECT COUNT(*) FROM programs WHERE department_id = :department_id');
            $programStmt->execute(['department_id' => $facultyId]);
            $pCount = (int) $programStmt->fetchColumn();
        }

        if ($uCount > 0 || $eCount > 0 || $cCount > 0 || $pCount > 0) {
            $parts = [];
            if ($uCount > 0) $parts[] = "$uCount student" . ($uCount === 1 ? '' : 's');
            if ($eCount > 0) $parts[] = "$eCount election" . ($eCount === 1 ? '' : 's');
            if ($cCount > 0) $parts[] = "$cCount candidate" . ($cCount === 1 ? '' : 's');
            if ($pCount > 0) $parts[] = "$pCount program" . ($pCount === 1 ? '' : 's');
            respond(['error' => 'Cannot delete — ' . implode(' and ', $parts) . ' still use this faculty. Reassign them first.'], 409);
        }

        // Its logo (if any) goes with the row — nothing else references it.
        try {
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM departments WHERE code = :code')->execute(['code' => $code]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Delete department failed: ' . $e->getMessage());
            respond(['error' => 'Could not delete the faculty. Please try again.'], 500);
        }
        respond(['success' => true]);
    }

    if ($type === 'year_level') {
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) respond(['error' => 'Invalid year level.'], 400);

        $stmt = $pdo->prepare('SELECT name FROM year_levels WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $yl = $stmt->fetch();
        if (!$yl) respond(['error' => 'Year level not found.'], 404);

        $uStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE year_level = :name');
        $uStmt->execute(['name' => $yl['name']]);
        $uCount = (int) $uStmt->fetchColumn();

        $pStmt = $pdo->prepare('SELECT COUNT(*) FROM election_positions WHERE year_restriction = :name');
        $pStmt->execute(['name' => $yl['name']]);
        $pCount = (int) $pStmt->fetchColumn();

        if ($uCount > 0 || $pCount > 0) {
            $parts = [];
            if ($uCount > 0) $parts[] = "$uCount student" . ($uCount === 1 ? '' : 's');
            if ($pCount > 0) $parts[] = "$pCount position" . ($pCount === 1 ? '' : 's') . ' restricted to it';
            respond(['error' => 'Cannot delete — ' . implode(' and ', $parts) . ' still use this year level.'], 409);
        }

        try {
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM year_levels WHERE id = :id')->execute(['id' => $id]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Delete year level failed: ' . $e->getMessage());
            respond(['error' => 'Could not delete the year level. Please try again.'], 500);
        }
        respond(['success' => true]);
    }

    // 'department_logo' and 'site_setting' are cleared via PUT with an
    // empty value (see above) rather than DELETE — a logo isn't its own
    // row, it's a field on one, so there's nothing distinct to DELETE.
    respond(['error' => 'Method not allowed for this type.'], 405);
}

respond(['error' => 'Method not allowed.'], 405);
<?php

require_once __DIR__ . '/functions.php';

function loadStudentActivationRecord(PDO $pdo, string $studentId): array
{
    $stmt = $pdo->prepare('
        SELECT u.id, u.student_id, u.name, u.department, u.year_level,
               u.registration_status, u.account_status,
               p.name AS program, sy.label AS school_year_label
        FROM users u
        LEFT JOIN programs p ON p.id = u.program_id
        LEFT JOIN school_years sy ON sy.id = u.school_year_id
        WHERE u.student_id = :student_id
    ');
    $stmt->execute(['student_id' => $studentId]);
    $student = $stmt->fetch();

    if (!$student) {
        return ['ok' => false, 'error' => 'We could not find an unregistered record for that Student ID. Please check the ID or contact the election administrator.', 'student' => null];
    }
    if ($student['registration_status'] === 'suspended') {
        return ['ok' => false, 'error' => 'This account has been suspended. Please contact the election administrator.', 'student' => null];
    }
    if ($student['registration_status'] !== 'unregistered') {
        return ['ok' => false, 'error' => 'This Student ID is already activated. Please log in instead.', 'student' => null];
    }
    if (in_array($student['account_status'], ['dropped', 'graduated'], true)) {
        return ['ok' => false, 'error' => 'This student record is not eligible for activation. Please contact the election administrator.', 'student' => null];
    }
    if ($student['name'] === '' || $student['department'] === '' || !$student['program'] || !$student['school_year_label'] || !$student['year_level']) {
        return ['ok' => false, 'error' => 'This student record is missing official enrollment details. Please contact the election administrator before activating it.', 'student' => null];
    }

    return ['ok' => true, 'error' => null, 'student' => $student];
}

function activateStudentRecord(PDO $pdo, string $studentId, string $password, string $yearLevel, bool $confirmYearLevel): array
{
    if (($policyError = passwordPolicyError($password)) !== null) {
        return ['ok' => false, 'error' => $policyError, 'year_level_changed' => false];
    }

    $stmt = $pdo->prepare('SELECT id, registration_status, account_status, year_level FROM users WHERE student_id = :student_id');
    $stmt->execute(['student_id' => $studentId]);
    $student = $stmt->fetch();
    if (!$student) {
        return ['ok' => false, 'error' => 'Student record not found.', 'year_level_changed' => false];
    }
    if ($student['registration_status'] === 'suspended') {
        return ['ok' => false, 'error' => 'This account has been suspended. Please contact the election administrator.', 'year_level_changed' => false];
    }
    if ($student['registration_status'] !== 'unregistered') {
        return ['ok' => false, 'error' => 'This Student ID is already activated. Please log in instead.', 'year_level_changed' => false];
    }

    $accountStatus = $student['account_status'] ?: 'normal';
    if (in_array($accountStatus, ['dropped', 'graduated'], true)) {
        return ['ok' => false, 'error' => 'This student record is not eligible for activation. Please contact the election administrator.', 'year_level_changed' => false];
    }

    $yearLevels = $pdo->query('SELECT name FROM year_levels ORDER BY sort_order, name')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array($yearLevel, $yearLevels, true)) {
        return ['ok' => false, 'error' => 'Please select a valid year level.', 'year_level_changed' => false];
    }

    $currentLevel = (string) ($student['year_level'] ?? '');
    $yearLevelChanged = $yearLevel !== $currentLevel;
    if ($yearLevelChanged && !$confirmYearLevel) {
        return ['ok' => false, 'error' => 'Please confirm the year level change before activating this account.', 'year_level_changed' => true];
    }
    if ($yearLevelChanged && $accountStatus === 'normal') {
        $accountStatus = 'repeating';
    }

    $update = $pdo->prepare("
        UPDATE users
        SET password = :password,
            registration_status = 'active',
            password_reset_pending = FALSE,
            year_level = :year_level,
            account_status = :account_status
        WHERE id = :id
          AND registration_status = 'unregistered'
          AND COALESCE(account_status, 'normal') = :expected_status
          AND COALESCE(year_level, '') = :expected_level
    ");
    $update->execute([
        'password' => password_hash($password, PASSWORD_DEFAULT),
        'year_level' => $yearLevel,
        'account_status' => $accountStatus,
        'id' => $student['id'],
        'expected_status' => $student['account_status'] ?: 'normal',
        'expected_level' => $currentLevel,
    ]);
    if ($update->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'This account changed while it was being activated. Please review the record again.', 'year_level_changed' => $yearLevelChanged];
    }

    return ['ok' => true, 'error' => null, 'year_level_changed' => $yearLevelChanged];
}

function prepareStudentImportRows(array $rows, array $departmentCodes, array $programs, array $schoolYears, array $yearLevelNames, array $existingIds, ?int $activeStartYear = null): array
{
    if (count($rows) > 2000) {
        return ['error' => 'A spreadsheet may contain at most 2,000 student rows.', 'rows' => [], 'skipped' => []];
    }

    $activeStartYear = $activeStartYear ?? currentSchoolYearStartYear();
    $departments = array_fill_keys($departmentCodes, true);
    $programMap = [];
    foreach ($programs as $program) {
        $programMap[(int) $program['id']] = (string) $program['code'];
    }
    $schoolYearMap = [];
    foreach ($schoolYears as $schoolYear) {
        $schoolYearMap[(int) $schoolYear['id']] = (int) $schoolYear['start_year'];
    }
    $existing = array_fill_keys($existingIds, true);
    $validStatuses = ['normal', 'repeating', 'undergrad_repeating', 'suspended_repeating', 'dropped', 'graduated'];
    $valid = [];
    $skipped = [];
    $seen = [];

    foreach ($rows as $index => $row) {
        $rowNumber = $index + 2;
        if (!is_array($row)) {
            $skipped[] = ['row' => $rowNumber, 'student_id' => '', 'error' => 'This row is not a valid student record.'];
            continue;
        }
        $value = static fn(string $key): string => is_scalar($row[$key] ?? null) ? trim((string) $row[$key]) : '';
        $studentId = $value('student_id');
        $name = $value('fullName');
        $department = $value('department');
        $programId = (int) $value('programId');
        $schoolYearId = (int) $value('schoolYearId');
        $yearLevel = $value('yearLevel');
        $email = $value('email');
        $accountStatus = $value('accountStatus') ?: 'normal';
        $error = '';

        if (isset($existing[$studentId]) || isset($seen[$studentId])) {
            $error = 'This Student ID already exists.';
        } elseif (!validateStudentIdFormat($studentId)) {
            $error = 'Student ID must be exactly 9 digits.';
        } elseif ($name === '' || mb_strlen($name) > 100) {
            $error = 'Full name is required and must be 100 characters or fewer.';
        } elseif (!isset($departments[$department])) {
            $error = 'Select a valid faculty.';
        } elseif (!isset($programMap[$programId])) {
            $error = 'Select a valid program.';
        } elseif ($programMap[$programId] !== $department) {
            $error = 'The selected program does not belong to that faculty.';
        } elseif (!isset($schoolYearMap[$schoolYearId])) {
            $error = 'Select a valid school year.';
        } elseif (!in_array($accountStatus, $validStatuses, true)) {
            $error = 'Select a valid lifecycle status.';
        } elseif ($email !== '' && (mb_strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $error = 'Enter a valid email address of 100 characters or fewer.';
        } elseif ($accountStatus === 'normal') {
            $computed = computeYearLevel($schoolYearMap[$schoolYearId], $activeStartYear, $yearLevelNames);
            if ($computed['label'] === null) {
                $error = 'This student is past the configured year levels. Choose a lifecycle status and year level.';
            } else {
                $yearLevel = $computed['label'];
            }
        } elseif (!in_array($yearLevel, $yearLevelNames, true)) {
            $error = 'Select a valid year level for this lifecycle status.';
        }

        if ($error !== '') {
            $skipped[] = ['row' => $rowNumber, 'student_id' => $studentId, 'error' => $error];
            continue;
        }

        $seen[$studentId] = true;
        $valid[] = [
            'student_id' => $studentId,
            'fullName' => $name,
            'department' => $department,
            'programId' => $programId,
            'schoolYearId' => $schoolYearId,
            'yearLevel' => $yearLevel,
            'email' => $email,
            'accountStatus' => $accountStatus,
            'registration_status' => 'unregistered',
            'password' => null,
        ];
    }

    return ['error' => null, 'rows' => $valid, 'skipped' => $skipped];
}

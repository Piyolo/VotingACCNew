<?php

function electionDayOrganizationKeys(array $departmentCodes): array
{
    return array_merge(['SSG'], array_map(static fn(string $code): string => 'DSG:' . $code, $departmentCodes));
}

function normalizeElectionDayDraftState(array $input, array $departmentCodes, array $schoolYearIds): array
{
    $errors = [];
    $organizationKeys = electionDayOrganizationKeys($departmentCodes);
    $title = trim((string) ($input['title'] ?? ''));
    if ($title === '') {
        $errors[] = 'Enter an election day title.';
    } elseif (mb_strlen($title) > 120) {
        $errors[] = 'Election day title is too long (max 120 characters).';
    }

    foreach (['startDate' => 10, 'startTime' => 5, 'endTime' => 5] as $field => $maxLength) {
        if (isset($input[$field]) && (!is_string($input[$field]) || mb_strlen($input[$field]) > $maxLength)) {
            $errors[] = 'The election day schedule is invalid.';
        }
    }

    $targetSchoolYearId = (int) ($input['targetSchoolYearId'] ?? 0);
    if ($targetSchoolYearId <= 0 || !in_array($targetSchoolYearId, array_map('intval', $schoolYearIds), true)) {
        $errors[] = 'Choose a valid target school year.';
    }

    $selected = $input['selectedOrganizations'] ?? [];
    if (!is_array($selected)) {
        $errors[] = 'Selected organizations are invalid.';
        $selected = [];
    }
    $selected = array_values(array_unique(array_map('strval', $selected)));
    if (count($selected) > 50) $errors[] = 'Too many organizations are selected.';
    foreach ($selected as $key) {
        if (!in_array($key, $organizationKeys, true)) $errors[] = 'Select only recognized organizations.';
    }

    $elections = $input['elections'] ?? [];
    if (!is_array($elections)) {
        $errors[] = 'Organization ballots are invalid.';
        $elections = [];
    }
    if (count($elections) > 50) $errors[] = 'Too many organization ballots.';

    $normalizedElections = [];
    $ballotFields = ['id', 'type', 'department', 'name', 'status', 'resultsVisibility', 'results_visibility', 'targetSchoolYearLabel', 'partiesEnabled', 'parties', 'positions', 'existing_id'];
    $positionFields = ['id', 'position_id', 'title', 'winner_count', 'candidate_limit', 'year_restriction', 'candidates'];
    $candidateFields = ['id', 'name', 'photo', 'candidate_year', 'department', 'platform', 'party'];
    foreach ($elections as $key => $ballot) {
        if (!in_array((string) $key, $organizationKeys, true)) {
            $errors[] = 'A ballot belongs to an unrecognized organization.';
            continue;
        }
        if (!is_array($ballot)) {
            $errors[] = 'Each organization ballot must be an object.';
            continue;
        }
        $ballot = array_intersect_key($ballot, array_flip($ballotFields));
        $expectedType = strpos((string) $key, 'DSG:') === 0 ? 'DSG' : 'SSG';
        $expectedDepartment = $expectedType === 'DSG' ? substr((string) $key, 4) : null;
        if (isset($ballot['type']) && $ballot['type'] !== $expectedType) {
            $errors[] = 'An organization ballot has the wrong election type.';
        }
        if ($expectedType === 'DSG' && isset($ballot['department']) && (string) $ballot['department'] !== $expectedDepartment) {
            $errors[] = 'An organization ballot has the wrong faculty.';
        }
        foreach (['name' => 100, 'resultsVisibility' => 20, 'results_visibility' => 20, 'targetSchoolYearLabel' => 20] as $field => $maxLength) {
            if (isset($ballot[$field]) && (!is_string($ballot[$field]) || mb_strlen($ballot[$field]) > $maxLength)) {
                $errors[] = 'An election ballot contains text that is too long.';
            }
        }
        if (isset($ballot['resultsVisibility']) && !in_array($ballot['resultsVisibility'], ['always', 'after', 'never'], true)) {
            $errors[] = 'Choose a valid results visibility.';
        }
        if (isset($ballot['results_visibility']) && !in_array($ballot['results_visibility'], ['always', 'after', 'never'], true)) {
            $errors[] = 'Choose a valid results visibility.';
        }
        if (isset($ballot['parties']) && !is_array($ballot['parties'])) {
            $errors[] = 'Party names are invalid.';
        } elseif (isset($ballot['parties'])) {
            if (count($ballot['parties']) > 50) $errors[] = 'Too many parties.';
            foreach ($ballot['parties'] as $party) {
                if (!is_string($party) || mb_strlen($party) > 100) $errors[] = 'A party name is too long.';
            }
        }

        $positions = $ballot['positions'] ?? [];
        if (!is_array($positions)) {
            $errors[] = 'Positions are invalid.';
            $positions = [];
        }
        if (count($positions) > 50) $errors[] = 'Too many positions in one ballot.';
        $normalizedPositions = [];
        foreach ($positions as $position) {
            if (!is_array($position)) {
                $errors[] = 'Each position must be an object.';
                continue;
            }
            $position = array_intersect_key($position, array_flip($positionFields));
            foreach (['title' => 50, 'year_restriction' => 20] as $field => $maxLength) {
                if (isset($position[$field]) && (!is_string($position[$field]) || mb_strlen($position[$field]) > $maxLength)) {
                    $errors[] = 'A position contains text that is too long.';
                }
            }
            $candidates = $position['candidates'] ?? [];
            if (!is_array($candidates)) {
                $errors[] = 'Candidates are invalid.';
                $candidates = [];
            }
            if (count($candidates) > 100) $errors[] = 'Too many candidates in one position.';
            $normalizedCandidates = [];
            foreach ($candidates as $candidate) {
                if (!is_array($candidate)) {
                    $errors[] = 'Each candidate must be an object.';
                    continue;
                }
                $candidate = array_intersect_key($candidate, array_flip($candidateFields));
                foreach (['name' => 100, 'candidate_year' => 20, 'department' => 150, 'party' => 100, 'platform' => 10000] as $field => $maxLength) {
                    if (isset($candidate[$field]) && (!is_string($candidate[$field]) || mb_strlen($candidate[$field]) > $maxLength)) {
                        $errors[] = 'A candidate contains text that is too long.';
                    }
                }
                if (!empty($candidate['department']) && !in_array($candidate['department'], $departmentCodes, true)) {
                    $errors[] = 'A candidate has an unrecognized faculty.';
                }
                $photo = (string) ($candidate['photo'] ?? '');
                if ($photo !== '') {
                    $comma = strpos($photo, ',');
                    $encoded = $comma !== false ? substr($photo, $comma + 1) : $photo;
                    if (strpos($photo, 'data:image/') === 0) {
                        if (strlen($encoded) * 3 / 4 > 2 * 1024 * 1024 || !isValidImageDataUrl($photo)) {
                            $errors[] = 'A candidate photo is invalid or too large.';
                        }
                    } elseif (strpos($photo, 'assets/') !== 0) {
                        $errors[] = 'A candidate photo has an invalid source.';
                    }
                }
                $normalizedCandidates[] = $candidate;
            }
            $position['candidates'] = $normalizedCandidates;
            $normalizedPositions[] = $position;
        }
        if (array_key_exists('positions', $ballot)) $ballot['positions'] = $normalizedPositions;
        $normalizedElections[(string) $key] = $ballot;
    }

    if ($errors) return [null, implode(' ', array_unique($errors))];

    $state = [
        'title' => $title,
        'startDate' => (string) ($input['startDate'] ?? ''),
        'startTime' => (string) ($input['startTime'] ?? ''),
        'endTime' => (string) ($input['endTime'] ?? ''),
        'targetSchoolYearId' => $targetSchoolYearId,
        'selectedOrganizations' => $selected,
        'elections' => $normalizedElections,
    ];
    if (strlen(json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) > 12 * 1024 * 1024) {
        return [null, 'This election day draft is too large to save.'];
    }
    return [$state, null];
}

function decodeElectionDayDraftState(string $json): array
{
    $state = json_decode($json, true);
    return is_array($state) ? $state : [];
}

function formatElectionDayDraftRow(array $row): array
{
    $row['id'] = (int) $row['id'];
    $row['created_by'] = (int) $row['created_by'];
    $row['target_school_year_id'] = $row['target_school_year_id'] !== null ? (int) $row['target_school_year_id'] : null;
    $row['state'] = decodeElectionDayDraftState((string) $row['state']);
    return $row;
}

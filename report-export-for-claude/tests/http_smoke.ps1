# HTTP smoke tests — voting-app3 (XAMPP Apache + local MariaDB).
# Originally built against voting-app2-updated; repointed 2026-10-30 and
# extended (SY1/WF1/API1/INT1/RPT1 sections) for the school-year system.
# Run: powershell -NoProfile -File tests/http_smoke.ps1
# Exit 0 = all PASS. Any FAIL prints and exits 1 at the end.
#
# The voting-flow sections below open elections and vote as the fixture
# student exactly as the app would. This database is the human's live
# demo data, so the SUITE PRELUDE snapshots every row the sections touch
# and the SUITE EPILOGUE (always the last block) restores it. The
# epilogue also runs from a script-level trap if a terminating error occurs.

$ErrorActionPreference = 'Stop'
Set-Location (Split-Path -Parent $PSScriptRoot)
$base = if ($env:VOTING_APP_BASE_URL) { $env:VOTING_APP_BASE_URL.TrimEnd('/') } else { "http://localhost/voting-app3-qoder" }
$failures = 0

function Assert-True([string]$name, [bool]$ok, [string]$detail = '') {
    if ($ok) { Write-Output "PASS: $name" }
    else { $script:failures++; Write-Output "FAIL: $name$(if ($detail) { " - $detail" })" }
}

# One-pixel transparent PNG — deterministic image fixture for 200-branch tests.
$pngDataUrl = "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=="

function Invoke-Get([string]$url) {
    $bodyFile = [System.IO.Path]::GetTempFileName()
    $headerFile = [System.IO.Path]::GetTempFileName()
    $code = curl.exe -s -D $headerFile -o $bodyFile -w "%{http_code}" $url
    $headers = Get-Content $headerFile -Raw
    $body = [System.IO.File]::ReadAllBytes($bodyFile)
    $bodyText = [System.Text.Encoding]::UTF8.GetString($body)
    Remove-Item $bodyFile, $headerFile -Force
    return [pscustomobject]@{ Code = ($code -join '').Trim(); Headers = $headers; Body = $body; Text = $bodyText }
}

# ----------------------------------------------------------------
# Section: SUITE PRELUDE — snapshot the human's live demo data
# ----------------------------------------------------------------
# Several sections mutate rows that already exist: elections 1-2's
# status/schedule (Task 4/7 fixtures), the fixture student's ballots
# and votes, candidate photos, and the SSG logo (Task 3). Snapshot all
# of them here; the SUITE EPILOGUE at the very end puts them back, so
# a green run leaves the database exactly as it found it.
$mysql = "C:\xampp\mysql\bin\mysql.exe"

function Invoke-Mysql([string]$sql) {
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try { return (& $mysql -N -B -u root voting_app -e $sql 2>&1 | Out-String).Trim() }
    finally { $ErrorActionPreference = $old }
}

# JSON parse helper for the new sections: a malformed API body must
# FAIL an assertion, not raise a terminating error that kills the run
# before the epilogue can restore the demo data.
function ConvertFrom-JsonSafe([string]$s) {
    try { return ($s | ConvertFrom-Json) } catch { return $null }
}

function Invoke-MysqlOut([string]$sql) {
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try { return (& $mysql -N -B -u root voting_app -e $sql 2>&1 | Out-String).Trim() }
    finally { $ErrorActionPreference = $old }
}

function Save-MaintenanceSnapshot([string]$path) {
    $errorFile = [System.IO.Path]::GetTempFileName()
    try {
        & "C:\xampp\mysql\bin\mysqldump.exe" -u root --no-create-info --skip-add-locks --skip-disable-keys --skip-comments --compact --order-by-primary --default-character-set=utf8mb4 voting_app vote_drafts login_attempts activity_logs 2>$errorFile | Set-Content -LiteralPath $path -Encoding UTF8
        if ($LASTEXITCODE -ne 0) {
            throw "Could not snapshot maintenance tables: $(Get-Content $errorFile -Raw)"
        }
    } finally {
        Remove-Item $errorFile -Force -ErrorAction SilentlyContinue
    }
}

function Invoke-JsonRequest([string]$method, [string]$url, [string]$jar, [hashtable]$payload) {
    $bodyFile = [System.IO.Path]::GetTempFileName()
    $outputFile = [System.IO.Path]::GetTempFileName()
    try {
        [System.IO.File]::WriteAllText($bodyFile, ($payload | ConvertTo-Json -Depth 12 -Compress))
        $code = (curl.exe -s -b $jar -X $method -o $outputFile -w "%{http_code}" $url --data-binary "@$bodyFile") -join ''
        $text = [System.IO.File]::ReadAllText($outputFile)
        return [pscustomobject]@{ Code = $code.Trim(); Text = $text; Json = (ConvertFrom-JsonSafe $text) }
    } finally {
        Remove-Item $bodyFile, $outputFile -Force -ErrorAction SilentlyContinue
    }
}

function Invoke-FormRequest([string]$url, [string]$jar, [hashtable]$fields) {
    $bodyFile = [System.IO.Path]::GetTempFileName()
    $outputFile = [System.IO.Path]::GetTempFileName()
    try {
        $pairs = foreach ($key in $fields.Keys) {
            "$([uri]::EscapeDataString([string]$key))=$([uri]::EscapeDataString([string]$fields[$key]))"
        }
        [System.IO.File]::WriteAllText($bodyFile, ($pairs -join '&'))
        $code = (curl.exe -s -b $jar -c $jar -X POST -o $outputFile -w "%{http_code}" $url --data-binary "@$bodyFile") -join ''
        $text = [System.IO.File]::ReadAllText($outputFile)
        return [pscustomobject]@{ Code = $code.Trim(); Text = $text }
    } finally {
        Remove-Item $bodyFile, $outputFile -Force -ErrorAction SilentlyContinue
    }
}

function New-SmokeBallot([string]$name, [string]$type, [string]$department, [string]$candidate) {
    return @{
        type = $type
        department = $department
        name = $name
        results_visibility = 'after'
        parties_enabled = $false
        positions = @(@{
            title = 'President'
            winner_count = 1
            year_restriction = ''
            candidates = @(@{
                name = $candidate
                department = $department
                candidate_year = ''
                platform = ''
                party = ''
                photo = ''
            })
        })
    }
}

function New-SmokeElectionDayBatch([string]$prefix) {
    $codes = @((Invoke-MysqlOut "SELECT code FROM departments ORDER BY id;") -split "`r?`n" | Where-Object { $_ -ne '' })
    if ($codes.Count -eq 0) { throw 'Cannot build an election-day fixture without faculties.' }
    $ballots = @(New-SmokeBallot "$prefix SSG" 'SSG' $codes[0] "$prefix SSG Candidate")
    foreach ($code in $codes) {
        $ballots += New-SmokeBallot "$prefix $code" 'DSG' $code "$prefix $code Candidate"
    }
    return $ballots
}

function Get-ManilaNow {
    return [System.TimeZoneInfo]::ConvertTimeBySystemTimeZoneId([DateTime]::UtcNow, 'SE Asia Standard Time')
}

function Get-SmokeElectionDate([int]$daysAhead = 7) {
    return (Get-ManilaNow).AddDays($daysAhead).ToString('yyyy-MM-dd')
}

function Get-CurrentSchoolYearId {
    $year = (Get-ManilaNow).Year
    return Invoke-MysqlOut "SELECT id FROM school_years WHERE start_year=$year ORDER BY id LIMIT 1;"
}

function New-SmokeDraft([string]$name, [string]$department, [string]$candidate, [int]$schoolYearId, [string]$status = 'draft', [string]$visibility = 'after', [int]$daysAhead = 7) {
    & $mysql -u root voting_app -e "INSERT IGNORE INTO departments (code,name,sort_order) VALUES ('$department','$department Faculty',9002);" 2>&1 | Out-Null
    $scheduleDate = Get-SmokeElectionDate $daysAhead
    return Invoke-MysqlOut @"
INSERT INTO elections (name,type,department,status,start_date,end_date,results_visibility,parties_enabled,parties,target_school_year_id)
VALUES ('$name','DSG','$department','$status','$scheduleDate 08:00:00','$scheduleDate 17:00:00','$visibility',0,'[]',$schoolYearId);
SET @smoke_election_id=LAST_INSERT_ID();
INSERT INTO positions (title) VALUES ('President');
SET @smoke_position_id=LAST_INSERT_ID();
INSERT INTO election_positions (election_id,position_id,winner_count,candidate_limit,year_restriction)
VALUES (@smoke_election_id,@smoke_position_id,1,1,'');
INSERT INTO candidates (position_id,name,photo,candidate_year,department,platform,party)
VALUES (@smoke_position_id,'$candidate',NULL,'','$department','','No Party / Independent');
SELECT @smoke_election_id;
"@
}

# Elections 1-2 are the only pre-existing elections the fixtures touch.
$eSnap = Invoke-Mysql "SELECT id, status, start_date, end_date, target_school_year_id FROM elections WHERE id IN (1,2) ORDER BY id;"
$e2DeptSnap = Invoke-MysqlOut "SELECT IFNULL(department,'@@NULL@@') FROM elections WHERE id=2;"
# Fixture student 987654321 (Juan): votes + ballot locks + legacy flag.
$uidFix = Invoke-Mysql "SELECT id FROM users WHERE student_id='987654321';"
$vSnap = Invoke-Mysql "SELECT user_id, candidate_id, position_id, voted_at FROM votes WHERE user_id=$uidFix ORDER BY id;"
$bSnap = Invoke-Mysql "SELECT user_id, election_id, submitted_at FROM ballot_submissions WHERE user_id=$uidFix ORDER BY user_id, election_id;"
$hvSnap = Invoke-Mysql "SELECT has_voted FROM users WHERE id=$uidFix;"
# Photos and the SSG logo (Task 3 rewrites both).
$phSnap = Invoke-Mysql "SELECT id, IFNULL(photo,'@@NULL@@') FROM candidates ORDER BY id;"
$logoSnap = Invoke-Mysql "SELECT IFNULL(setting_value,'@@NULL@@') FROM site_settings WHERE setting_key='ssg_logo';"
# updated_at carries ON UPDATE CURRENT_TIMESTAMP — snapshot id+timestamp
# so the epilogue can put the timestamp back after restoring the value.
$logoMeta = Invoke-Mysql "SELECT id, IFNULL(updated_at,'@@NULL@@') FROM site_settings WHERE setting_key='ssg_logo';"
# activity_logs: the A4 maintenance and logs sections append audit lines
# as the REAL admin (Pruned… / Unblocked…), which A4's own fixture cleanup
# (admin_username='fixture') misses — they'd accumulate every run. Snapshot
# the high-water id; the epilogue truncates back to it. (A4's age-prune only
# removes rows >365 days old; this demo DB has none, so truncation is exact.)
$logMaxId = Invoke-Mysql "SELECT IFNULL(MAX(id),0) FROM activity_logs;"
$maintenanceSnapshotFile = [System.IO.Path]::GetTempFileName()
$script:fixturesRestored = $false
Save-MaintenanceSnapshot $maintenanceSnapshotFile
$maintenanceSnap = (Get-Content $maintenanceSnapshotFile -Raw)
$maintenanceMeta = Invoke-Mysql "SELECT id, IFNULL(setting_value,'@@NULL@@'), IFNULL(updated_at,'@@NULL@@') FROM site_settings WHERE setting_key='maintenance_last_run';"
$fixtureUserSnap = Invoke-MysqlOut "SELECT password, IFNULL(password_reset_pending,0), has_voted FROM users WHERE id=$uidFix;"
$allElectionSnap = Invoke-MysqlOut "SELECT id, status, start_date, end_date, target_school_year_id FROM elections ORDER BY id;"
$schoolYearMaxId = Invoke-MysqlOut "SELECT IFNULL(MAX(id),0) FROM school_years;"
$schoolYearSnap = Invoke-MysqlOut "SELECT id, label, start_year, is_active, sort_order, created_at FROM school_years ORDER BY id;"
$protectedElectionSnap = Invoke-MysqlOut "SELECT id, name, type, IFNULL(department,''), status, start_date, end_date, target_school_year_id FROM elections WHERE id=114;"
$userCountSnap = Invoke-MysqlOut "SELECT COUNT(*) FROM users;"
$activationFixtureIds = @('900000001','900000002','900000003','900000004','900000005','900000006','900000007','900000008','900000009','900000010')
$activationFixtureSql = ($activationFixtureIds | ForEach-Object { "'$_'" }) -join ','
$activationFixtureCollisions = Invoke-MysqlOut "SELECT COUNT(*) FROM users WHERE student_id IN ($activationFixtureSql);"
$script:activationFixtureIdsSafe = $false
Assert-True "prelude: activation fixture IDs are unused" ($activationFixtureCollisions -eq '0') "got $activationFixtureCollisions collisions"
if ($activationFixtureCollisions -ne '0') { throw 'Activation fixture IDs already exist; refusing to touch those records.' }
$script:activationFixtureIdsSafe = $true
Assert-True "prelude: activity_logs high-water id captured" ($logMaxId -match '^\d+$') "got '$logMaxId'"
Assert-True "prelude: automatic-maintenance tables snapshotted" ($maintenanceSnap -match 'INSERT INTO `activity_logs`' -or $logMaxId -eq '0') "snapshot missing"
Assert-True "prelude: school-year high-water id captured" ($schoolYearMaxId -match '^\d+$') "got '$schoolYearMaxId'"
Assert-True "prelude: fixture student id found" ($uidFix -match '^[1-9]\d*$') "got '$uidFix'"
Assert-True "prelude: elections 1-2 snapshotted" ((($eSnap -split "`n") | Where-Object { $_ -ne '' }).Count -eq 2) "got: $eSnap"
Assert-True "prelude: candidate photos snapshotted" ($phSnap -ne '') "nothing captured"
Assert-True "prelude: ssg_logo snapshotted" ($logoSnap -ne '') "nothing captured"
# $vSnap/$bSnap/$hvSnap are deliberately unasserted: a prior crashed
# run may legitimately have left them empty, and the epilogue's
# delete+reinsert restore handles empty snapshots correctly.

function Restore-SuiteFixtures {
    if ($script:fixturesRestored) { return }
    & $mysql -u root voting_app -e @"
DELETE p FROM positions p
INNER JOIN election_positions ep ON ep.position_id = p.id
INNER JOIN elections e ON e.id = ep.election_id
WHERE e.name LIKE 'SMOKE %';
DELETE FROM elections WHERE name LIKE 'SMOKE %';
DELETE FROM programs WHERE department_id IN (SELECT id FROM departments WHERE code LIKE 'SMOKE-%');
DELETE FROM departments WHERE code LIKE 'SMOKE-%';
"@ 2>&1 | Out-Null
    if ($script:activationFixtureIdsSafe) {
        & $mysql -u root voting_app -e "DELETE FROM users WHERE student_id IN ($activationFixtureSql);" 2>&1 | Out-Null
    }
    & $mysql -u root voting_app -e @"
DELETE sy FROM school_years sy
LEFT JOIN elections e ON e.target_school_year_id = sy.id
LEFT JOIN users u ON u.school_year_id = sy.id
WHERE sy.id > $schoolYearMaxId AND e.id IS NULL AND u.id IS NULL;
UPDATE school_years SET is_active = 0;
DELETE FROM vote_drafts;
DELETE FROM login_attempts;
DELETE FROM activity_logs;
"@ 2>&1 | Out-Null
    Get-Content $maintenanceSnapshotFile -Raw | & $mysql -u root voting_app
    if ($LASTEXITCODE -ne 0) { throw 'Could not restore automatic-maintenance tables.' }

    if ($maintenanceMeta -eq '') {
        & $mysql -u root voting_app -e "DELETE FROM site_settings WHERE setting_key='maintenance_last_run';" 2>&1 | Out-Null
    } else {
        $mm = $maintenanceMeta -split "`t"
        if ($mm.Count -ge 3 -and $mm[0] -match '^\d+$') {
            $maintenanceValue = if ($mm[1] -eq '@@NULL@@') { 'NULL' } else { "'$($mm[1])'" }
            $maintenanceTime = if ($mm[2] -eq '@@NULL@@') { 'NULL' } else { "'$($mm[2])'" }
            & $mysql -u root voting_app -e "INSERT INTO site_settings (id,setting_key,setting_value,updated_at) VALUES ($($mm[0]),'maintenance_last_run',$maintenanceValue,$maintenanceTime) ON DUPLICATE KEY UPDATE setting_value=$maintenanceValue, updated_at=$maintenanceTime;" 2>&1 | Out-Null
        }
    }

    foreach ($row in ($schoolYearSnap -split "`r?`n")) {
        $row = $row.Trim()
        if ($row -eq '') { continue }
        $p = $row -split "`t"
        if ($p[0] -match '^\d+$' -and $p[3] -eq '1') {
            & $mysql -u root voting_app -e "UPDATE school_years SET is_active=1 WHERE id=$($p[0]);" 2>&1 | Out-Null
        }
    }

    foreach ($row in ($allElectionSnap -split "`r?`n")) {
        $row = $row.Trim()
        if ($row -eq '') { continue }
        $p = $row -split "`t"
        if ($p[0] -match '^\d+$' -and $p[1] -ne '') {
            $start = if ($p[2] -eq 'NULL') { 'NULL' } else { "'$($p[2])'" }
            $end = if ($p[3] -eq 'NULL') { 'NULL' } else { "'$($p[3])'" }
            $targetYear = if ($p[4] -eq 'NULL') { 'NULL' } else { "$($p[4])" }
            & $mysql -u root voting_app -e "UPDATE elections SET status='$($p[1])', start_date=$start, end_date=$end, target_school_year_id=$targetYear WHERE id=$($p[0]);" 2>&1 | Out-Null
        }
    }

    if ($uidFix -match '^[1-9]\d*$') {
        $u = $fixtureUserSnap -split "`t"
        if ($u.Count -ge 3 -and $u[0] -ne '') {
            & $mysql -u root voting_app -e "UPDATE users SET password='$($u[0])', password_reset_pending=$($u[1]), has_voted=$($u[2]) WHERE id=$uidFix;" 2>&1 | Out-Null
        }
        & $mysql -u root voting_app -e "DELETE FROM votes WHERE user_id=$uidFix; DELETE FROM ballot_submissions WHERE user_id=$uidFix;" 2>&1 | Out-Null
        foreach ($row in ($vSnap -split "`r?`n")) {
            $row = $row.Trim()
            if ($row -eq '') { continue }
            $p = $row -split "`t"
            if ($p.Count -ge 4 -and $p[0] -match '^\d+$' -and $p[1] -match '^\d+$' -and $p[2] -match '^\d+$') {
                & $mysql -u root voting_app -e "INSERT INTO votes (user_id, candidate_id, position_id, voted_at) VALUES ($($p[0]), $($p[1]), $($p[2]), '$($p[3])');" 2>&1 | Out-Null
            }
        }
        foreach ($row in ($bSnap -split "`r?`n")) {
            $row = $row.Trim()
            if ($row -eq '') { continue }
            $p = $row -split "`t"
            if ($p.Count -ge 3 -and $p[0] -match '^\d+$' -and $p[1] -match '^\d+$') {
                & $mysql -u root voting_app -e "INSERT INTO ballot_submissions (user_id, election_id, submitted_at) VALUES ($($p[0]), $($p[1]), '$($p[2])');" 2>&1 | Out-Null
            }
        }
    }

    foreach ($row in ($phSnap -split "`r?`n")) {
        $row = $row.Trim()
        if ($row -eq '') { continue }
        $p = $row -split "`t", 2
        if ($p[0] -notmatch '^\d+$') { continue }
        if ($p[1] -eq '@@NULL@@' -or $p.Count -lt 2) {
            & $mysql -u root voting_app -e "UPDATE candidates SET photo=NULL WHERE id=$($p[0]);" 2>&1 | Out-Null
        } else {
            & $mysql -u root voting_app -e "UPDATE candidates SET photo='$($p[1])' WHERE id=$($p[0]);" 2>&1 | Out-Null
        }
    }
    if ($logoSnap -eq '') {
        & $mysql -u root voting_app -e "DELETE FROM site_settings WHERE setting_key='ssg_logo';" 2>&1 | Out-Null
    } elseif ($logoSnap -eq '@@NULL@@') {
        & $mysql -u root voting_app -e "UPDATE site_settings SET setting_value=NULL WHERE setting_key='ssg_logo';" 2>&1 | Out-Null
    } else {
        & $mysql -u root voting_app -e "UPDATE site_settings SET setting_value='$logoSnap' WHERE setting_key='ssg_logo';" 2>&1 | Out-Null
    }

    $e2Dept = if ($e2DeptSnap -eq '@@NULL@@') { 'NULL' } else { "'$e2DeptSnap'" }
    & $mysql -u root voting_app -e "UPDATE elections SET department=$e2Dept WHERE id=2;" 2>&1 | Out-Null
    $eNow = Invoke-MysqlOut "SELECT id, status, start_date, end_date, target_school_year_id FROM elections WHERE id IN (1,2) ORDER BY id;"
    Assert-True "epilogue: elections 1-2 restored byte-identical" ($eNow -eq $eSnap) "now[$eNow] snap[$eSnap]"
    $e2DeptNow = Invoke-MysqlOut "SELECT IFNULL(department,'@@NULL@@') FROM elections WHERE id=2;"
    Assert-True "epilogue: election 2 faculty restored" ($e2DeptNow -eq $e2DeptSnap) "now[$e2DeptNow] snap[$e2DeptSnap]"
    $allENow = Invoke-MysqlOut "SELECT id, status, start_date, end_date, target_school_year_id FROM elections ORDER BY id;"
    Assert-True "epilogue: every pre-existing election schedule restored" ($allENow -eq $allElectionSnap) "election schedules drifted"
    $protectedNow = Invoke-MysqlOut "SELECT id, name, type, IFNULL(department,''), status, start_date, end_date, target_school_year_id FROM elections WHERE id=114;"
    Assert-True "epilogue: protected election 114 untouched" ($protectedNow -eq $protectedElectionSnap) "now[$protectedNow] snap[$protectedElectionSnap]"
    $smokeLeft = Invoke-MysqlOut "SELECT COUNT(*) FROM elections WHERE name LIKE 'SMOKE %';"
    Assert-True "epilogue: no smoke elections remain" ($smokeLeft -eq '0') "got $smokeLeft"
    $smokeDepts = Invoke-MysqlOut "SELECT COUNT(*) FROM departments WHERE code LIKE 'SMOKE-%';"
    Assert-True "epilogue: no smoke departments remain" ($smokeDepts -eq '0') "got $smokeDepts"
    $smokePrograms = Invoke-MysqlOut "SELECT COUNT(*) FROM programs WHERE name LIKE 'SMOKE%';"
    Assert-True "epilogue: no smoke programs remain" ($smokePrograms -eq '0') "got $smokePrograms"
    $activationLeft = Invoke-MysqlOut "SELECT COUNT(*) FROM users WHERE student_id IN ($activationFixtureSql);"
    Assert-True "epilogue: no activation or import fixture users remain" ($activationLeft -eq '0') "got $activationLeft"
    $userCountNow = Invoke-MysqlOut "SELECT COUNT(*) FROM users;"
    Assert-True "epilogue: student row count restored" ($userCountNow -eq $userCountSnap) "now '$userCountNow' snap '$userCountSnap'"
    if ($uidFix -match '^[1-9]\d*$') {
        $userNow = Invoke-MysqlOut "SELECT password, IFNULL(password_reset_pending,0), has_voted FROM users WHERE id=$uidFix;"
        Assert-True "epilogue: fixture credentials and flags restored" ($userNow -eq $fixtureUserSnap) "user row drifted"
        $vNow = Invoke-MysqlOut "SELECT user_id, candidate_id, position_id, voted_at FROM votes WHERE user_id=$uidFix ORDER BY id;"
        $bNow = Invoke-MysqlOut "SELECT user_id, election_id, submitted_at FROM ballot_submissions WHERE user_id=$uidFix ORDER BY user_id, election_id;"
        Assert-True "epilogue: fixture student votes restored" ($vNow -eq $vSnap) "row count or content drifted"
        Assert-True "epilogue: fixture student ballot locks restored" ($bNow -eq $bSnap) "row count or content drifted"
    }
    $phNow = Invoke-MysqlOut "SELECT id, IFNULL(photo,'@@NULL@@') FROM candidates ORDER BY id;"
    Assert-True "epilogue: candidate photos restored" ($phNow -eq $phSnap) "candidate photos drifted"
    if ($logoSnap -eq '') {
        $logoCnt = Invoke-MysqlOut "SELECT COUNT(*) FROM site_settings WHERE setting_key='ssg_logo';"
        Assert-True "epilogue: ssg_logo row removed as found" ($logoCnt -eq '0') "got $logoCnt rows"
    } else {
        $logoNow = Invoke-MysqlOut "SELECT IFNULL((SELECT setting_value FROM site_settings WHERE setting_key='ssg_logo'), '@@NULL@@');"
        Assert-True "epilogue: ssg_logo restored" ($logoNow -eq $logoSnap) "logo drifted"
        if ($logoMeta -match '^(\d+)\|') {
            $lmId = [int]$Matches[1]
            $lmTs = ($logoMeta -split '\|', 2)[1]
            if ($lmTs -eq '@@NULL@@') {
                & $mysql -u root voting_app -e "UPDATE site_settings SET updated_at=NULL WHERE id=$lmId;" 2>&1 | Out-Null
            } elseif ($lmTs -ne '') {
                & $mysql -u root voting_app -e "UPDATE site_settings SET updated_at='$lmTs' WHERE id=$lmId;" 2>&1 | Out-Null
            }
        }
    }
    $syNow = Invoke-MysqlOut "SELECT id, label, start_year, is_active, sort_order, created_at FROM school_years ORDER BY id;"
    Assert-True "epilogue: school years restored" ($syNow -eq $schoolYearSnap) "school years drifted"
    $logNow = Invoke-MysqlOut "SELECT IFNULL(MAX(id),0) FROM activity_logs;"
    Assert-True "epilogue: activity log high-water restored" ($logNow -eq $logMaxId) "now '$logNow' snap '$logMaxId'"
    $maintenanceVerifyFile = [System.IO.Path]::GetTempFileName()
    try {
        Save-MaintenanceSnapshot $maintenanceVerifyFile
        $maintenanceNow = Get-Content $maintenanceVerifyFile -Raw
        $mismatchDetail = 'drafts, attempts, or logs drifted'
        if ($maintenanceNow -ne $maintenanceSnap) {
            $compareLength = [Math]::Min($maintenanceNow.Length, $maintenanceSnap.Length)
            $firstDifference = 0
            while ($firstDifference -lt $compareLength -and $maintenanceNow[$firstDifference] -eq $maintenanceSnap[$firstDifference]) {
                $firstDifference++
            }
            $mismatchDetail = "lengths now=$($maintenanceNow.Length) snap=$($maintenanceSnap.Length); first difference=$firstDifference; now='$($maintenanceNow.Substring($firstDifference, [Math]::Min(50, $maintenanceNow.Length - $firstDifference)))'; snap='$($maintenanceSnap.Substring($firstDifference, [Math]::Min(50, $maintenanceSnap.Length - $firstDifference)))'"
        }
        Assert-True "epilogue: automatic-maintenance tables restored exactly" ($maintenanceNow -eq $maintenanceSnap) $mismatchDetail
        $maintenanceNowMeta = Invoke-Mysql "SELECT id, IFNULL(setting_value,'@@NULL@@'), IFNULL(updated_at,'@@NULL@@') FROM site_settings WHERE setting_key='maintenance_last_run';"
        Assert-True "epilogue: automatic-maintenance daily guard restored" ($maintenanceNowMeta -eq $maintenanceMeta) "guard drifted"
    } finally {
        Remove-Item $maintenanceVerifyFile -Force -ErrorAction SilentlyContinue
    }
    $script:fixturesRestored = $true
}

trap {
    $restoreFailure = ''
    try {
        Restore-SuiteFixtures
    } catch {
        $restoreFailure = " restore failed: $($_.Exception.Message)"
    }
    Write-Output "FAIL: suite aborted; fixture restore attempted$restoreFailure; restored=$script:fixturesRestored - $($_.Exception.Message)"
    Write-Output "TRACE: $($_.ScriptStackTrace)"
    if ($failures -gt 0) { Write-Output "`n$failures assertion(s) failed" }
    exit 1
}

# ----------------------------------------------------------------
# Section: image endpoints (Task 3)
# ----------------------------------------------------------------
# Fixture: the seed DB ships with no candidate photos and no logos, so
# seed exactly one of each to exercise the 200 branches; id=2 / DSG
# election 2 stay imageless to exercise the 404 branches.
$mysql = "C:\xampp\mysql\bin\mysql.exe"
& $mysql -u root voting_app -e "UPDATE candidates SET photo='$pngDataUrl' WHERE id=1; UPDATE candidates SET photo=NULL WHERE id=2; INSERT INTO site_settings (setting_key, setting_value) VALUES ('ssg_logo', '$pngDataUrl') ON DUPLICATE KEY UPDATE setting_value='$pngDataUrl';" 2>&1 | Out-Null

$r = Invoke-Get "$base/student/photo.php?c=1"
Assert-True "photo.php c=1 returns 200" ($r.Code -eq "200") "got $($r.Code)"
Assert-True "photo.php c=1 Cache-Control public" ($r.Headers -match "Cache-Control:\s*public") ($r.Headers -split "`n" | Select-String "Cache" | Out-String)
Assert-True "photo.php c=1 Content-Type image" ($r.Headers -match "Content-Type:\s*image/") ""
$fixtureBytes = [Convert]::FromBase64String($pngDataUrl.Split(',')[1]).Length
Assert-True "photo.php c=1 bytes match fixture" ($r.Body.Length -eq $fixtureBytes) "got $($r.Body.Length), want $fixtureBytes"

$r = Invoke-Get "$base/student/photo.php?c=2"
Assert-True "photo.php c=2 (no photo) returns 404" ($r.Code -eq "404") "got $($r.Code)"

$r = Invoke-Get "$base/student/photo.php?c=999999"
Assert-True "photo.php unknown id returns 404" ($r.Code -eq "404") "got $($r.Code)"
Assert-True "photo.php 404 body leaks nothing" ($r.Text -notmatch "SQLSTATE|PDO|neon|password") $r.Text.Substring(0, [Math]::Min(120, $r.Text.Length))

$r = Invoke-Get "$base/student/icon.php?e=1"
Assert-True "icon.php e=1 (ssg_logo set) returns 200" ($r.Code -eq "200") "got $($r.Code)"
Assert-True "icon.php e=1 Cache-Control public" ($r.Headers -match "Cache-Control:\s*public") ""
Assert-True "icon.php e=1 Content-Type image" ($r.Headers -match "Content-Type:\s*image/") ""

$r = Invoke-Get "$base/student/icon.php?e=2"
Assert-True "icon.php e=2 (DSG, no dept logo) returns 404" ($r.Code -eq "404") "got $($r.Code)"

$r = Invoke-Get "$base/student/icon.php?e=999999"
Assert-True "icon.php unknown election returns 404" ($r.Code -eq "404") "got $($r.Code)"
Assert-True "icon.php 404 body leaks nothing" ($r.Text -notmatch "SQLSTATE|PDO|neon|password") $r.Text.Substring(0, [Math]::Min(120, $r.Text.Length))

# ----------------------------------------------------------------
# Section: skippable ballot + abstention lock (Task 4)
# ----------------------------------------------------------------
$jar = [System.IO.Path]::GetTempFileName()

# Fixtures: both eligible elections (SSG #1, own-dept DSG #2) open with a
# fresh window; clear this student's previous ballot/votes so the section
# is re-runnable; clear login_attempts (the shared rate-limit bucket for
# login + vote keys) so rapid test reruns never mask a real failure.
$uidSql = "(SELECT id FROM users WHERE student_id='987654321')"
$privacySchoolYearId = Get-CurrentSchoolYearId
& $mysql -u root voting_app -e @"
UPDATE elections SET status='ongoing', start_date=DATE_SUB(NOW(), INTERVAL 1 DAY), end_date=DATE_ADD(NOW(), INTERVAL 7 DAY), target_school_year_id=$privacySchoolYearId WHERE id IN (1,2);
UPDATE elections SET department=(SELECT department FROM users WHERE student_id='987654321') WHERE id=2;
DELETE FROM ballot_submissions WHERE user_id=$uidSql;
DELETE FROM votes WHERE user_id=$uidSql;
UPDATE users SET has_voted=0 WHERE id=$uidSql;
DELETE FROM login_attempts;
"@ 2>&1 | Out-Null

$loginHtml = ((curl.exe -s -c $jar "$base/student/login.php") -join "`n")
$token = [regex]::Match($loginHtml, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
Assert-True "login form yields csrf token" ($token -ne "") "not found in login page"
$loginCode = curl.exe -s -b $jar -c $jar -o NUL -w "%{http_code}" -X POST "$base/student/login.php" -d "csrf_token=$token&student_id=987654321&password=password123"
Assert-True "login succeeds (302)" ($loginCode -eq "302") "got $loginCode"

# Results privacy is enforced by the JSON endpoint, not only by the browser.
$privacyDepartment = Invoke-MysqlOut "SELECT department FROM users WHERE student_id='987654321';"
$privacyPastSchoolYearId = Invoke-MysqlOut "SELECT id FROM school_years WHERE start_year = (SELECT start_year FROM school_years WHERE id=$privacySchoolYearId) - 1 ORDER BY id LIMIT 1;"
$privacyNeverId = New-SmokeDraft 'SMOKE PRIVACY NEVER' $privacyDepartment 'SMOKE PRIVACY NEVER Candidate' $privacySchoolYearId -status 'ended' -visibility 'never' -daysAhead -1
$privacyAfterId = New-SmokeDraft 'SMOKE PRIVACY AFTER ONGOING' $privacyDepartment 'SMOKE PRIVACY AFTER ONGOING Candidate' $privacySchoolYearId -status 'ongoing' -visibility 'after'
$privacyEndedId = New-SmokeDraft 'SMOKE PRIVACY AFTER ENDED' $privacyDepartment 'SMOKE PRIVACY AFTER ENDED Candidate' $privacySchoolYearId -status 'ended' -visibility 'after' -daysAhead -1
$privacyPastId = New-SmokeDraft 'SMOKE PRIVACY PAST YEAR ENDED' $privacyDepartment 'SMOKE PRIVACY PAST YEAR ENDED Candidate' $privacyPastSchoolYearId -status 'ended' -visibility 'after' -daysAhead -1
$privacyAlwaysId = New-SmokeDraft 'SMOKE PRIVACY ALWAYS' $privacyDepartment 'SMOKE PRIVACY ALWAYS Candidate' $privacySchoolYearId -status 'ongoing' -visibility 'always'
& $mysql -u root voting_app -e "UPDATE elections SET start_date=DATE_SUB(NOW(), INTERVAL 1 DAY), end_date=DATE_ADD(NOW(), INTERVAL 7 DAY) WHERE id IN ($privacyAfterId,$privacyAlwaysId);" 2>&1 | Out-Null
foreach ($privacyId in @($privacyNeverId, $privacyAfterId, $privacyEndedId, $privacyPastId, $privacyAlwaysId)) {
    & $mysql -u root voting_app -e @"
INSERT INTO votes (user_id,candidate_id,position_id,voted_at)
SELECT $uidFix,c.id,c.position_id,NOW()
FROM candidates c
JOIN election_positions ep ON ep.position_id=c.position_id
WHERE ep.election_id=$privacyId;
"@ 2>&1 | Out-Null
}

$privacyData = ((curl.exe -s -b $jar "$base/student/dashboard-data.php") -join "") | ConvertFrom-Json
$privacyExpectations = @(
    @{ Id = [int]$privacyNeverId; Returned = $true; Visible = $false; Count = $null; Label = 'never' },
    @{ Id = [int]$privacyAfterId; Returned = $true; Visible = $false; Count = $null; Label = 'ongoing after' },
    @{ Id = [int]$privacyEndedId; Returned = $true; Visible = $true; Count = 1; Label = 'legacy ended after' },
    @{ Id = [int]$privacyPastId; Returned = $false; Visible = $false; Count = $null; Label = 'past-year ended after' },
    @{ Id = [int]$privacyAlwaysId; Returned = $true; Visible = $true; Count = 1; Label = 'always' }
)
foreach ($expectation in $privacyExpectations) {
    $privacyElection = @($privacyData.elections | Where-Object { [int]$_.id -eq $expectation.Id })[0]
    $privacyReturned = $null -ne $privacyElection
    $privacyCandidate = if ($privacyReturned -and @($privacyElection.positions).Count -gt 0) { @($privacyElection.positions[0].candidates)[0] } else { $null }
    Assert-True "privacy: $($expectation.Label) election presence is correct" ($privacyReturned -eq $expectation.Returned) "returned=$privacyReturned"
    $visibilityCorrect = if ($privacyReturned) { $privacyElection.config.results_visible -eq $expectation.Visible } else { -not $expectation.Visible }
    $tallyCorrect = if ($privacyReturned) { $null -ne $privacyCandidate -and $privacyCandidate.vote_count -eq $expectation.Count } else { $null -eq $privacyCandidate -and $null -eq $expectation.Count }
    Assert-True "privacy: $($expectation.Label) visibility flag is correct" $visibilityCorrect "got $($privacyElection.config.results_visible)"
    Assert-True "privacy: $($expectation.Label) tally exposure is correct" $tallyCorrect "got $($privacyCandidate.vote_count)"
}

$privacyPublic = Invoke-Get "$base/public/results.php"
Assert-True "privacy: public page exposes legacy ended after results" ($privacyPublic.Text -match 'SMOKE PRIVACY AFTER ENDED Candidate') ""
Assert-True "privacy: public page exposes always results" ($privacyPublic.Text -match 'SMOKE PRIVACY ALWAYS Candidate') ""
Assert-True "privacy: public page hides never results" ($privacyPublic.Text -notmatch 'SMOKE PRIVACY NEVER Candidate') ""
Assert-True "privacy: public page hides ongoing after results" ($privacyPublic.Text -notmatch 'SMOKE PRIVACY AFTER ONGOING Candidate') ""
Assert-True "privacy: public page hides past-school-year results" ($privacyPublic.Text -notmatch 'SMOKE PRIVACY PAST YEAR ENDED Candidate') ""

& $mysql -u root voting_app -e @"
DELETE v FROM votes v
JOIN candidates c ON c.id=v.candidate_id
JOIN election_positions ep ON ep.position_id=c.position_id
JOIN elections e ON e.id=ep.election_id
WHERE e.name LIKE 'SMOKE PRIVACY %';
DELETE p FROM positions p
JOIN election_positions ep ON ep.position_id=p.id
JOIN elections e ON e.id=ep.election_id
WHERE e.name LIKE 'SMOKE PRIVACY %';
DELETE FROM elections WHERE name LIKE 'SMOKE PRIVACY %';
"@ 2>&1 | Out-Null

$data = ((curl.exe -s -b $jar "$base/student/dashboard-data.php") -join "") | ConvertFrom-Json
$votable = @($data.elections | Where-Object { [int]$_.id -ne 114 -and $_.config.status -eq 'ongoing' -and -not $_.hasVoted -and $_.totalPositions -gt 0 })
Assert-True "fixture yields at least 2 votable elections" ($votable.Count -ge 2) "got $($votable.Count)"
Assert-True "protected election 114 is excluded from voting fixtures" (@($votable | ForEach-Object { [int]$_.id }) -notcontains 114) ""

$first = $votable[0]

# 1. Empty ballot (no position_* fields at all) must be accepted as an
#    abstention. Response contract after the combined-ballot rework:
#    submitted_elections names every election this submit locked.
$respText = ((curl.exe -s -b $jar -X POST "$base/student/vote.php" -d "csrf_token=$token&election_id=$($first.id)") -join "")
$resp = $respText | ConvertFrom-Json
Assert-True "empty ballot accepted" ($resp.success -eq $true) $respText
Assert-True "response carries submitted_elections key" (($resp.PSObject.Properties.Name -contains 'submitted_elections')) $respText
if (($resp.PSObject.Properties.Name -contains 'submitted_elections')) {
    Assert-True "submitted_elections lists the locked election" (@($resp.submitted_elections) -contains [int]$first.id) "got: $respText"
}

# 2. Re-submitting the same election must 409 (the lock).
$code2 = curl.exe -s -b $jar -o NUL -w "%{http_code}" -X POST "$base/student/vote.php" -d "csrf_token=$token&election_id=$($first.id)"
Assert-True "re-submit returns 409" ($code2 -eq "409") "got $code2"

# 3. The dashboard must now report the election as voted.
$data2 = ((curl.exe -s -b $jar "$base/student/dashboard-data.php") -join "") | ConvertFrom-Json
$eAfter = $data2.elections | Where-Object { $_.id -eq $first.id }
Assert-True "hasVoted flips true after empty submit" ($eAfter.hasVoted -eq $true) "hasVoted=$($eAfter.hasVoted)"

# ----------------------------------------------------------------
# Section: payload contract — URLs instead of base64 (Task 5)
# ----------------------------------------------------------------
$respRaw = ((curl.exe -s -b $jar "$base/student/dashboard-data.php") -join "")
$respBytes = [System.Text.Encoding]::UTF8.GetByteCount($respRaw)
Assert-True "payload has photo_url" ($respRaw -match '"photo_url"') ""
Assert-True "payload has icon_url" ($respRaw -match '"icon_url"') ""
Assert-True "payload contains no inline data:image" ($respRaw -notmatch 'data:image') ($respRaw.Substring([Math]::Max(0, $respRaw.IndexOf('data:image')), [Math]::Min(120, $respRaw.Length)))
Assert-True "payload under 50KB" ($respBytes -lt 50000) "got $respBytes bytes"

# ----------------------------------------------------------------
# Section: continuous scroll ballot (Task 6)
# ----------------------------------------------------------------
# Reset this student's ballot state so the target election renders a
# fresh form. Photo fixture: candidate 1 photoed (the target ballot
# includes it — proves the photo.php path), everyone else NULL so
# Task 3's "no photo -> 404" invariant holds on reruns.
$uidSql2 = "(SELECT id FROM users WHERE student_id='987654321')"
& $mysql -u root voting_app -e @"
DELETE FROM ballot_submissions WHERE user_id=$uidSql2;
DELETE FROM votes WHERE user_id=$uidSql2;
UPDATE candidates SET photo='$pngDataUrl' WHERE id = 1;
UPDATE candidates SET photo=NULL WHERE id <> 1;
DELETE FROM login_attempts;
"@ 2>&1 | Out-Null

$ballotTarget = $votable[0]
$ballotHtml = ((curl.exe -s -b $jar "$base/student/dashboard.php?page=vote&election_id=$($ballotTarget.id)") -join "`n")
Assert-True "ballot page renders voteForm" ($ballotHtml -match 'id="voteForm"') ""
Assert-True "stays votable (no already-voted alert)" ($ballotHtml -notmatch 'already voted in this election') ""
Assert-True "no step-machine JS (ballotNext)" ($ballotHtml -notmatch 'ballotNext') ""
Assert-True "no review/summary (ballotSummaryList)" ($ballotHtml -notmatch 'ballotSummaryList') ""
Assert-True "no Save & Exit" ($ballotHtml -notmatch 'ballotSaveExitBtn|Save &amp; Exit') ""
Assert-True "no Back/Continue nav" ($ballotHtml -notmatch 'ballotPrev\(|ballotGoTo\(|Continue &rarr;') ""
Assert-True "no exit-guard popup" ($ballotHtml -notmatch 'handleBallotExitClick') ""
Assert-True "no draft endpoint refs" ($ballotHtml -notmatch 'draft\.php|saveDraftAndExit') ""
Assert-True "no receipt sheet markup" ($ballotHtml -notmatch 'ballot-summary-sheet|Review Your Ballot') ""
$posSections = ([regex]::Matches($ballotHtml, '<div class="ballot-step" data-step=')).Count
Assert-True "all position sections rendered in one page" ($posSections -eq $ballotTarget.totalPositions) "got $posSections, want $($ballotTarget.totalPositions)"
Assert-True "candidate images use photo.php" ($ballotHtml -match 'src="photo\.php\?c=') ""
Assert-True "ballot HTML has no inline data:image" ($ballotHtml -notmatch 'data:image') ""
Assert-True "no per-input base64 data-candidate-photo" ($ballotHtml -notmatch 'data-candidate-photo') ""
Assert-True "submit button exists at end" ($ballotHtml -match 'id="submitBtn"') ""
Assert-True "confirm modal: Cast my ballot + Return to ballot" (($ballotHtml -match 'Cast my ballot') -and ($ballotHtml -match 'Return to ballot')) ""
Assert-True "answered-positions label present" ($ballotHtml -match 'ballotProgressLabel') ""

# The old continuous=1 chain param is gone (combined-ballot rework).
# A single-election request must stay single (data-election, no
# data-combined); the combined URL flips the form to combined mode.
$contHtml = ((curl.exe -s -b $jar "$base/student/dashboard.php?page=vote&combined=1") -join "`n")
Assert-True "combined=1 sets data-combined on form" ($contHtml -match 'data-combined="1"') ""
Assert-True "single-election ballot is not combined" ($ballotHtml -notmatch 'data-combined') ""

# ----------------------------------------------------------------
# Section: Vote All continuous election chain (Task 7)
# ----------------------------------------------------------------
# Self-contained fixture: both eligible elections open, student's ballot
# state cleared, rate-limit bucket empty — the section is re-runnable.
$uidSql3 = "(SELECT id FROM users WHERE student_id='987654321')"
& $mysql -u root voting_app -e @"
UPDATE elections SET status='ongoing', start_date=DATE_SUB(NOW(), INTERVAL 1 DAY), end_date=DATE_ADD(NOW(), INTERVAL 7 DAY), target_school_year_id=$privacySchoolYearId WHERE id IN (1,2);
DELETE FROM ballot_submissions WHERE user_id=$uidSql3;
DELETE FROM votes WHERE user_id=$uidSql3;
UPDATE users SET has_voted=0 WHERE id=$uidSql3;
DELETE FROM login_attempts;
"@ 2>&1 | Out-Null

# (a) votable list — the client's canVote predicate, evaluated server-side
$chainData = ((curl.exe -s -b $jar "$base/student/dashboard-data.php") -join "") | ConvertFrom-Json
$chainIds = @($chainData.elections | Where-Object { [int]$_.id -ne 114 -and $_.config.status -eq 'ongoing' -and -not $_.hasVoted -and $_.totalPositions -gt 0 } | ForEach-Object { [int]$_.id })
Assert-True "chain fixture: at least 2 votable elections" ($chainIds.Count -ge 2) "got $($chainIds.Count)"
Assert-True "combined ballot excludes protected election 114" ($chainIds -notcontains 114) ""

# Vote All UI sources (combined-ballot redesign) — fetched BEFORE the
# submit while the elections are still unvoted.
$homeHtml = ((curl.exe -s -b $jar "$base/student/dashboard.php?page=home") -join "")
Assert-True "home source has Vote All button id" ($homeHtml -match 'startVoteAllBtn') ""
Assert-True "home source has Vote for all open elections label" ($homeHtml -match 'Vote for all open elections') ""
Assert-True "home card links the combined ballot" ($homeHtml -match 'combined=1') ""
Assert-True "home source opens remaining branch" ($homeHtml -match 'if \(remaining\.length > 0\)') ""
Assert-True "featured hero selection removed" ($homeHtml -notmatch 'heroActionable') ""

$chainBallotHtml = ((curl.exe -s -b $jar "$base/student/dashboard.php?page=vote&combined=1") -join "")
Assert-True "combined ballot sets data-combined" ($chainBallotHtml -match 'data-combined="1"') ""
Assert-True "combined ballot posts every election id" ($chainBallotHtml -match 'name="combined_elections\[\]"') ""
Assert-True "combined ballot titled Your Combined Ballot" ($chainBallotHtml -match 'Your Combined Ballot') ""
Assert-True "ballot has confirm modal" ($chainBallotHtml -match 'id="ballotConfirmModal"') ""
Assert-True "ballot has success modal" ($chainBallotHtml -match 'id="ballotSuccessModal"') ""

# (b) ONE submit locks every open election: combined_elections[] carries
# the whole votable list, submitted_elections reports them all back.
$comboBody = "csrf_token=$token&combined=1"
foreach ($cid in $chainIds) { $comboBody += "&combined_elections[]=$cid" }
$linkResp = ((curl.exe -s -b $jar -X POST "$base/student/vote.php" -d $comboBody) -join "") | ConvertFrom-Json
Assert-True "combined submit succeeds" ($linkResp.success -eq $true) ($linkResp | ConvertTo-Json -Compress)
$gotStr = (@($linkResp.submitted_elections) | ForEach-Object { [int]$_ } | Sort-Object) -join ','
$wantStr = (@($chainIds) | ForEach-Object { [int]$_ } | Sort-Object) -join ','
Assert-True "submitted_elections lists every chained election" ($gotStr -eq $wantStr) "got [$gotStr], want [$wantStr]"
if (@($chainIds).Count -gt 1) {
    Assert-True "multi-election response uses combined copy" ($linkResp.message -match 'combined ballot for') "got: $($linkResp.message)"
}

# After the combined submit: every chained election reports hasVoted
$chainData2 = ((curl.exe -s -b $jar "$base/student/dashboard-data.php") -join "") | ConvertFrom-Json
$stillOpen = @($chainData2.elections | Where-Object { $_.id -in $chainIds -and -not $_.hasVoted })
Assert-True "all chained elections report hasVoted" ($stillOpen.Count -eq 0) ("still unvoted: " + (($stillOpen | ForEach-Object { $_.id }) -join ','))

# Reset so the suite stays re-runnable
& $mysql -u root voting_app -e @"
DELETE FROM ballot_submissions WHERE user_id=$uidSql3;
DELETE FROM votes WHERE user_id=$uidSql3;
UPDATE users SET has_voted=0 WHERE id=$uidSql3;
"@ 2>&1 | Out-Null

# ----------------------------------------------------------------
# Section: nav cleanup + draft remnants (Task 8)
# ----------------------------------------------------------------
$payloadRaw = (curl.exe -s -b $jar "$base/student/dashboard-data.php") -join ""
Assert-True "payload has no answeredPositionIds" ($payloadRaw -notmatch 'answeredPositionIds') ""

$shellHtml = ((curl.exe -s -b $jar "$base/student/dashboard.php?page=home") -join "")
Assert-True "shell has no quick-action markup" ($shellHtml -notmatch 'quick-action') ""
Assert-True "shell has no ballot progress stepper" ($shellHtml -notmatch 'renderBallotProgressStepper') ""
Assert-True "shell has no answeredPositionIds use" ($shellHtml -notmatch 'answeredPositionIds') ""
Assert-True "shell has no draftsByElection" ($shellHtml -notmatch 'draftsByElection') ""
Assert-True "sidebar label is Vote Now" ($shellHtml -match 'Vote Now') ""
Assert-True "sidebar has no bare Vote label" ($shellHtml -notmatch '>Vote<') ""

# ----------------------------------------------------------------
# Section: admin single-candidate wizard (Task 9)
# ----------------------------------------------------------------
# Source-level checks on the wizard JS inside admin/dashboard.php —
# no admin session needed, and they pin the exact three edits.
$adminSrc = Get-Content .\admin\dashboard.php -Raw
$adminOverrideCss = Get-Content .\assets\admin-overrides.css -Raw
$themeCss = Get-Content .\assets\theme.css -Raw
$seedBlock = [regex]::Match($adminSrc, 'function setPositionCount[\s\S]*?function updateCandidateCount').Value
$seedRows = ([regex]::Matches($seedBlock, "\{name:'', photo:''")).Count
Assert-True "wizard seeds exactly 1 candidate row" ($seedRows -eq 1) "got $seedRows seed rows"
$blankBlock = [regex]::Match($adminSrc, 'function blankElectionBallot[\s\S]*?function blankDraft').Value
$blankRows = ([regex]::Matches($blankBlock, "\{name:'', photo:''")).Count
Assert-True "blankDraft seeds exactly 1 candidate row" ($blankRows -eq 1) "got $blankRows seed rows"
Assert-True "candidates count input defaults to 1" ($adminSrc -match 'p\.candidates\.length \|\| 1') ""
Assert-True "candidates count input has highlight id" ($adminSrc -match 'id="pos_cands_\$\{i\}"') ""
Assert-True "candCount<1 error highlights its field" ($adminSrc -match "wizardInvalidFields\.add\('pos_cands_'\+i\)") ""
# Backup-imported Results detail view must carry the spec's uncontested
# label (plan item 6): grey pill in the position header + the explanatory
# note under the candidate rows.
Assert-True "detail view flags uncontested positions" ($adminSrc -match 'status-pill normal">UNCONTESTED') ""
Assert-True "detail view explains uncontested label" ($adminSrc -match 'only one candidate stood') ""
# Admin reset-vote was removed with the combined-ballot rework: the
# Students panel only REPORTS voted elections now (voted_election_ids
# from ballot_submissions) and never deletes a real lock. Pin that the
# destructive handler stays gone — a half-reverted version (votes
# cleared, ballot_submissions lock left behind) would lock students out
# of elections they could no longer vote in.
$studentsSrc = Get-Content .\admin\api\students.php -Raw
$adminDashSrc = Get-Content .\admin\dashboard.php -Raw
Assert-True "admin reset-vote handler stays removed" ($studentsSrc -notmatch 'resetVotesForElection') "stale handler in students.php"
Assert-True "admin reset-vote UI stays removed" ($adminDashSrc -notmatch 'resetVotesForElection') "stale UI in admin/dashboard.php"
# Local MySQL (emulated PDO prepares) returns string ids from elections.php
# while voted_election_ids are ints — a strict .includes(e.id) never matched,
# so the student-detail Reset button could never render. The compare must
# coerce types.
Assert-True "voted-status compares coerce election id types" ($adminSrc -match 'String\(vid\) === String\(e\.id\)') ""

# ----------------------------------------------------------------
# Section: admin print reports, ranked General scope, and no reorder controls
# ----------------------------------------------------------------
# (a) The official-report entry stays separate from the two view modes:
#     a segmented Results overview / Election detail switch on the left,
#     with the primary Official reports action on the right.
Assert-True "results mode bar keeps the view switch left" ($adminSrc -match '(?s)results-mode-bar[\s\S]{0,300}class="view-switch"[^>]*>\s*<button[^>]*>Results overview</button>\s*<button[^>]*>Election detail</button>\s*</div>') "view switch not isolated"
Assert-True "Official reports is a standalone primary button on the right" ($adminSrc -match '(?s)results-mode-bar[\s\S]{0,700}<button type="button" id="resultsReportsView" class="btn btn-primary[^"]*"[^>]*aria-pressed="[^"]+"[^>]*onclick="changeResultsView\(''reports''\)">Official reports</button>') "reports button not primary/right-side"
Assert-True "reports button shows an active style on the reports view" ($adminSrc -match 'reports-btn-active') "no active style"
Assert-True "reports active style is defined in CSS" ($adminOverrideCss -match '\.reports-btn-active\s*\{') "CSS rule missing"
# (b) General includes ranked candidates; SSG/DSG remain winners-only and
#     all outputs share the checked-section list. Reports are print-only.
Assert-True "General report scope includes SSG and DSG" ($adminSrc -match "let reportType = 'General'" -and $adminSrc -match "reportType === 'General' \|\| election.type === reportType") "General scope missing"
Assert-True "winners-only print table keeps only position and candidate columns" ($adminSrc -match '<th(?: scope=\"col\")?>Position</th><th(?: scope=\"col\")?>Candidate Name</th>' -and $adminSrc -notmatch '<th>Election</th>') "winners-only columns missing"
Assert-True "General print tables omit election and position columns" ($adminSrc -notmatch '<th>Election</th>' -and $adminSrc -notmatch '<th>Position</th><th>Ranking</th>' -and [regex]::IsMatch($adminSrc, [regex]::Escape('<h4>${escapeHtml(position.title)}</h4>'))) "General table layout is not position-based"
Assert-True "General print tables keep ranking candidate and votes" ($adminSrc -match 'class="candidate-rank"' -and $adminSrc -match 'class="candidate-name"' -and $adminSrc -match 'class="candidate-votes"') "ranked General cells missing"
Assert-True "General elections start on separate printed pages" ($adminSrc -match 'general-section \+ \.general-section\{break-before:page;page-break-before:always;\}') "General page break missing"
Assert-True "obsolete report exports are removed" ($adminSrc -notmatch 'Save as PDF|Export XLSX|Export DOC|saveReportAsPDF|exportReportXLSX|exportReportDoc') "obsolete export remains"
Assert-True "print output reads the shared selected-section helper" ([regex]::IsMatch($adminSrc, "(?s)function reportPrintableHTML\(\)\{[\s\S]{0,600}reportSectionsForPrint\(\)")) "print does not use selected sections"
Assert-True "print preview action includes an icon" ($adminSrc -match 'onclick="openReportPrintPreview\(false\)"><svg') "print icon missing"
Assert-True "report preview has a select-all control" ($adminSrc -match 'toggleAllReportSections') "no select-all handler"
Assert-True "report sections have per-section checkboxes" ($adminSrc -match 'toggleReportSection\(') "no per-section handler"
Assert-True "position and report reorder controls are removed" ($adminSrc -notmatch 'attachRowDrag|movePosition|moveReportSection|drag-handle|Hold and drag to reorder') "obsolete reorder controls remain"
# Results default to the calendar-current school year, with type coercion
# so numeric API IDs cannot silently fall back to an older year.
Assert-True "results school year default coerces option types" ($adminSrc -match 'String\(sy\.start_year\) === String\(currentSchoolYearStartYearClient\(\)\)') "find() still type-mismatches"
Assert-True "results school year defaults to the current calendar year" ($adminSrc -match 'resultsSchoolYearId = current \? String\(current\.id\) : null;') "default not the current year"
Assert-True "reports reuse the shared results school-year state" ($adminSrc -match 'filterResultsElections\(allElections, resultsSchoolYearId\)' -and $adminSrc -notmatch 'reportTargetSchoolYearId|reportSchoolYear') "separate report year state remains"

# ----------------------------------------------------------------
# Section: 9.5 batch — brand port (landing fonts carried inward)
# ----------------------------------------------------------------
$studentCss = Get-Content .\assets\dashboard-app.css -Raw
$dashSrc = Get-Content .\student\dashboard.php -Raw
Assert-True "student css defines the landing fonts as tokens" ($studentCss -match "--font-display: 'Sora'" -and $studentCss -match "--font-mono: 'IBM Plex Mono'") "font tokens missing"
Assert-True "student page header uses the display font" ($studentCss -match '(?s)\.page-header h1 \{[^}]*font-family: var\(--font-display\)') "page-header h1 still system-ui"
Assert-True "student section titles use the display font" ($studentCss -match '(?s)\.section-title \{[^}]*font-family: var\(--font-display\)') "section-title still system-ui"
Assert-True "sticky ballot title uses the display font" ($studentCss -match '(?s)\.ballot-title \{[^}]*font-family: var\(--font-display\)') "ballot-title still system-ui"
Assert-True "ballot position titles carry the lime accent" ($studentCss -match '(?s)\.ballot-position-title \{[^}]*border-left: 3px solid var\(--accent\)') "no lime accent on position titles"
Assert-True "ballot branch head loads the brand fonts" (([regex]::Matches($dashSrc, 'family=Sora')).Count -ge 2) "font link missing from a dashboard head"
Assert-True "admin head loads the brand fonts" ($adminSrc -match 'family=Sora') "no font link in admin head"
Assert-True "admin section titles use the display font" ($adminSrc -match '(?s)\.section-title\{[^}]*font-family:var\(--font-display\)') "admin titles still system fonts"
Assert-True "admin stat tile labels use the mono eyebrow" ($adminSrc -match '(?s)\.stat-tile \.k\{[^}]*font-family:var\(--font-mono\)') "stat labels not mono"
# Two deliberate sub-.75rem exceptions (both fixed-size UI chrome, not
# flowing informational text): the admin candidate-tab subtitle and the
# dashboard progress-split item. Strip them, then the no-tiny-label
# contract applies to everything else.
$studentCssScoped = $studentCss -replace '\.cand-tab-btn \.cand-tab-sub\{[^}]*\}', '' -replace '\.progress-split-item\{[^}]*\}', ''
Assert-True "no informational label below .75rem in student css" (-not ($studentCssScoped -match 'font-size:\s*0?\.6[0-9]rem|font-size:\s*0?\.7[0-4]rem')) "tiny label sizes remain"

# ----------------------------------------------------------------
# Section: 9.5 batch — has_voted retirement (reads)
# ----------------------------------------------------------------
# decisions must read ballot_submissions, not the legacy flag; the flag's
# WRITE stays only because the partner's uncommitted login.php redirects on
# it — flagged in the ledger, not edited.
Assert-True "student dashboard no longer selects the legacy has_voted flag" ($dashSrc -notmatch "SELECT id, name, has_voted, department, year_level FROM users") "flag still selected in dashboard.php"
$ddSrc = Get-Content .\student\dashboard-data.php -Raw
Assert-True "dashboard-data no longer selects the legacy has_voted flag" ($ddSrc -notmatch 'has_voted') "flag still selected in dashboard-data.php"
$studentsApiSrc = Get-Content .\admin\api\students.php -Raw
Assert-True "admin student list derives voted from ballot_submissions" ($studentsApiSrc -match 'COUNT\(bs\.election_id\) AS vote_count' -and $studentsApiSrc -match 'has_voted.{0,50}vote_count') "chip still reads the legacy column"

# ----------------------------------------------------------------
# Section: 9.5 batch — login throttling (characterized, pre-existing)
# ----------------------------------------------------------------
# Both login flows already throttle per-IP (8 attempts / 5 min) via
# includes/functions.php. Pinned here so it cannot silently regress.
$studentLoginSrc = Get-Content .\student\login.php -Raw
Assert-True "student login throttles before verifying credentials" ($studentLoginSrc -match 'isRateLimited\(\$pdo, ''student_login''\)' -and $studentLoginSrc -match 'recordAttempt\(\$pdo, ''student_login''\)') "student login unthrottled"
$adminLoginSrc = Get-Content .\admin\login.php -Raw
Assert-True "admin login throttles before verifying credentials" ($adminLoginSrc -match 'isRateLimited\(\$pdo, ''admin_login''\)' -and $adminLoginSrc -match 'recordAttempt\(\$pdo, ''admin_login''\)') "admin login unthrottled"
$functionsSrc = Get-Content .\includes\functions.php -Raw
Assert-True "throttle implementation exists in functions.php" ($functionsSrc -match 'function isRateLimitedKey\(' -and $functionsSrc -match 'function recordAttemptKey\(') "throttle functions missing"
# Dead code: the admin's drawPartyChart renders a chart into a card the
# markup never emits — verify it is gone or, if it must stay, that its
# container actually exists somewhere.
Assert-True "dead party-chart code removed" ($adminSrc -notmatch 'function drawPartyChart') "drawPartyChart still present"

# ----------------------------------------------------------------
# Section: 9.5 batch — branded 404 + credential hygiene
# ----------------------------------------------------------------
# The branded 404 is served two ways: Apache ErrorDocument (local) and a
# router.php wired into the Dockerfile's php -S CMD (Render). The .htaccess
# also stops shipping the commented-out Neon credential so it can be
# committed as the local XAMPP config.
$notFoundSrc = if (Test-Path .\public\404.php) { Get-Content .\public\404.php -Raw } else { '' }
Assert-True "branded 404 page exists with the brand headline" ($notFoundSrc -match "isn't on the ballot") "404.php missing or unbranded"
Assert-True "404 page uses the shared brand fonts" ($notFoundSrc -match 'assets/theme\.css' -and $notFoundSrc -match 'font-family:\s*var\(--font-body\)' -and $notFoundSrc -match 'font-family:\s*var\(--font-display\)') "404 is not using the shared type system"
$htaccessSrc = Get-Content .\.htaccess -Raw
Assert-True "htaccess ships an ErrorDocument 404" ($htaccessSrc -match 'ErrorDocument 404') "no ErrorDocument"
Assert-True "htaccess carries no database credentials" ($htaccessSrc -notmatch 'npg_|postgresql://[^\s]*:[^\s]*@') "credential still in .htaccess"
$gitignoreSrc = Get-Content .\.gitignore -Raw
Assert-True "htaccess is no longer gitignored" ($gitignoreSrc -notmatch '(?m)^\.htaccess\s*$') ".gitignore still excludes .htaccess"
$routerSrc = if (Test-Path .\config\router.php) { Get-Content .\config\router.php -Raw } else { '' }
Assert-True "php -S router exists and serves the branded 404" ($routerSrc -match '404\.php' -and $routerSrc -match 'http_response_code\(404\)') "router missing"
$dockerfileSrc = Get-Content .\Dockerfile -Raw
Assert-True "Dockerfile wires the router" ($dockerfileSrc -match 'router\.php') "Dockerfile not using router"
# Behavioral: an unknown path answers 404 with the branded page (Apache).
$r404 = Invoke-Get "$base/__no_such_page_9_5.php"
Assert-True "unknown path answers 404" ($r404.Code -eq '404') "got $($r404.Code)"
Assert-True "unknown path shows the branded page" ($r404.Text -match "isn't on the ballot") "default error page served"

# ----------------------------------------------------------------
# Section: 9.5 batch — CI workflow (static checks runnable anywhere)
# ----------------------------------------------------------------
# The full HTTP suite needs XAMPP + local MariaDB, so it stays local; CI
# carries the two checks that run cross-platform: php -l over every file
# and the inline-JS parse guard on both dashboards.
$ciSrc = if (Test-Path .\.github\workflows\ci.yml) { Get-Content .\.github\workflows\ci.yml -Raw } else { '' }
Assert-True "CI workflow exists" ($ciSrc -ne '') ".github/workflows/ci.yml missing"
Assert-True "CI lints every PHP file" ($ciSrc -match 'php -l') "no php -l step"
Assert-True "CI runs the JS parse guard" ($ciSrc -match 'extract_admin_js\.php' -and $ciSrc -match 'node --check') "parse guard not wired"
Assert-True "CI checks both dashboards" ($ciSrc -match 'dashboard\.php' -and $ciSrc -match 'admin/dashboard\.php') "a dashboard is unchecked"
Assert-True "CI pins PHP 8.3" ($ciSrc -match "8\.3") "php version not pinned"

# ----------------------------------------------------------------
# Section: admin quick actions removed + students panel boundary fix
# ----------------------------------------------------------------
# Overview guidance points to the existing panels instead of duplicating
# their actions with home-panel shortcuts.
Assert-True "quick actions strip no longer rendered" ($adminSrc -notmatch 'class="quick-actions"' -and $adminSrc -notmatch 'quickActions = !gettingStarted') "quick actions strip still present"
Assert-True "quick-actions css removed" ($adminSrc -notmatch '\.quick-actions\{') "dead .quick-actions css remains"
Assert-True "first-run guidance has no duplicate helper buttons" ($adminSrc -match '<section class="setup-banner">' -and $adminSrc -notmatch 'onclick="quick(?:CreateElection|RegisterStudent)\(\)"') "onboarding shortcuts remain"
Assert-True "obsolete quick helper functions are removed" ($adminSrc -notmatch 'function quick(?:CreateElection|RegisterStudent)\(') "unused helper remains"
# Boundary: .main-content is a flex item (flex:1 1 0%) whose auto
# min-width lets its min-content (the 9-column students table, ~1280px)
# push the whole panel past the viewport right edge where
# html/body overflow-x:hidden clips it. min-width:0 restores the bound.
Assert-True "main-content is bounded against min-content push" ($adminSrc -match '\.main-content\{[^}]*min-width:0') "min-width:0 missing from .main-content"

# ----------------------------------------------------------------
# Section: students table fits its width (no sideways scroll)
# ----------------------------------------------------------------
# The voter roll keeps all nine columns visible on desktop through fixed
# stylesheet widths, then becomes stacked record cards on narrow screens.
$studentTableCss = [regex]::Match($adminOverrideCss, '#appShell table\.students-table\s*\{[^}]*\}').Value
Assert-True "students table uses fixed layout, no forced base min-width" ($studentTableCss -match 'table-layout:\s*fixed' -and $studentTableCss -notmatch 'min-width\s*:') "table still forced wide"
$studentWrapCss = [regex]::Match($adminOverrideCss, '#appShell \.students-table-wrap\s*\{[^}]*\}').Value
Assert-True "students table wrapper contains horizontal overflow" ($studentWrapCss -match '(?:^|;)\s*width:\s*100%' -and $studentWrapCss -match 'max-width:\s*100%' -and $studentWrapCss -match 'overflow-x:\s*auto') "table wrapper does not own overflow"
$studentWidths = @(10, 15, 14, 16, 13, 8, 9, 9, 6)
for ($i = 0; $i -lt $studentWidths.Count; $i++) {
    $column = $i + 1
    $width = $studentWidths[$i]
    Assert-True "students table column $column uses proportional width $width%" ($adminOverrideCss -match "table\.students-table th:nth-child\($column\),\s*#appShell table\.students-table td:nth-child\($column\)\s*\{[^}]*width:\s*$width%") "column $column width missing"
}
Assert-True "students table omits individual ballot columns" ($adminSrc -notmatch '<th scope="col">Votes</th>' -and $adminSrc -notmatch '<th scope="col">Participation</th>' -and $adminSrc -notmatch 's\.vote_count') "individual ballot data still rendered"
Assert-True "student cells carry explicit mobile labels" ($adminSrc -match 'data-label="Student ID"' -and $adminSrc -match 'data-label="Program"' -and $adminSrc -match 'data-label="Faculty"' -and $adminSrc -match 'data-label="School year started"' -and $adminSrc -match 'data-label="Year level"' -and $adminSrc -match 'data-label="Access Status"' -and $adminSrc -match 'data-label="Student Status"' -and $adminSrc -match 'data-label="Actions"') "mobile field labels missing"
Assert-True "student roster uses the clarified school-year and year-level headers" ($adminSrc -match '<th scope="col">School year started</th>' -and $adminSrc -match '<th scope="col">Year level</th>' -and $adminSrc -notmatch '<th scope="col">School year</th>' -and $adminSrc -notmatch '<th scope="col">Year</th>') "student headers are not clarified"
Assert-True "student school-year filter is wired to stable record IDs and resets" ($adminSrc -match 'aria-label="Filter by school year started"' -and $adminSrc -match '<option value="">All school years</option>' -and $adminSrc -match 'studentFilters\.schoolYear && String\(s\.school_year_id\) !== String\(studentFilters\.schoolYear\)' -and [regex]::Matches($adminSrc, "schoolYear:''").Count -ge 2) "school-year filter is incomplete"
Assert-True "mobile student labels use field metadata" ($adminOverrideCss -match 'table\.students-table td::before\s*\{[^}]*content:\s*attr\(data-label\)' -and $adminOverrideCss -notmatch 'table\.students-table td:nth-child\(\d+\)::before\s*\{\s*content:') "mobile labels still depend on cell position"
$studentCellCss = [regex]::Match($adminOverrideCss, '#appShell table\.students-table td\s*\{[^}]*\}').Value
$studentHeaderCss = [regex]::Match($adminOverrideCss, '#appShell table\.students-table th\s*\{[^}]*\}').Value
Assert-True "student headers and cells share balanced padding" ($studentHeaderCss -match 'padding:\s*14px 16px' -and $studentCellCss -match 'padding:\s*14px 16px') "cell padding is inconsistent"
Assert-True "student headers fit their compact columns" ($studentHeaderCss -match 'font-size:\s*10px' -and $studentHeaderCss -match 'letter-spacing:\s*0\.02em') "compact headers still clip"
$studentActionHeaderCss = [regex]::Match($adminOverrideCss, '#appShell table\.students-table th\.student-actions\s*\{[^}]*\}').Value
Assert-True "student actions headers fit the requested narrow column" ($studentActionHeaderCss -match 'font-size:\s*9\.5px' -and $studentActionHeaderCss -match 'letter-spacing:\s*0\.01em') "actions header still clips"
$studentFacultyCss = [regex]::Match($adminOverrideCss, '#appShell \.students-table td:nth-child\(4\)\s*\{[^}]*\}').Value
Assert-True "student faculty names stay on one bounded line" ($studentFacultyCss -match 'white-space:\s*nowrap' -and $studentFacultyCss -match 'overflow:\s*hidden' -and $studentFacultyCss -match 'text-overflow:\s*ellipsis') "faculty names still wrap or overlap"
Assert-True "compact student fields and actions carry alignment classes" ($adminSrc -match 'data-label="Student ID" class="student-nowrap"' -and $adminSrc -match 'data-label="School year started" class="student-nowrap"' -and $adminSrc -match 'data-label="Year level" class="student-nowrap"' -and $adminSrc -notmatch 'data-label="Access Status" class="student-nowrap"' -and $adminSrc -notmatch 'data-label="Student Status" class="student-nowrap"' -and $adminSrc -match '<th scope="col" class="student-actions">Actions</th>' -and $adminSrc -match 'data-label="Actions" class="student-actions"') "table alignment classes missing"
Assert-True "student status cells omit badge markup" ($adminSrc -notmatch 'data-label="Access Status"[^\r\n]*status-pill' -and $adminSrc -notmatch 'data-label="Student Status"[^\r\n]*status-pill') "student statuses still render badge markup"
Assert-True "student status cells have no badge surface styling" ($adminOverrideCss -notmatch '#appShell \.students-table \.status-pill' -and $studentCellCss -match 'color:\s*var\(--ink\)') "student statuses still use colored badge surfaces"
Assert-True "student cells wrap long values instead of clipping" ($studentCellCss -match 'white-space:\s*normal' -and $studentCellCss -match 'overflow-wrap:\s*anywhere' -and $studentCellCss -notmatch 'text-overflow:\s*ellipsis' -and $studentCellCss -notmatch 'overflow:\s*hidden') "cells do not wrap cleanly"
$mobileStudentCellCss = [regex]::Match($adminOverrideCss, '#appShell table\.students-table td,\s*#appShell table\.students-table td:first-child\s*\{[^}]*\}').Value
Assert-True "mobile student cells restore visible wrapping" ($mobileStudentCellCss -match 'white-space:\s*normal' -and $mobileStudentCellCss -match 'overflow:\s*visible' -and $mobileStudentCellCss -match 'text-overflow:\s*clip') "mobile cells retain desktop clipping"
$mobileStudentFacultyCss = (([regex]::Matches($adminOverrideCss, '#appShell table\.students-table td:nth-child\(4\)\s*\{[^}]*\}') | Select-Object -Last 1).Value)
Assert-True "mobile faculty values wrap instead of retaining desktop ellipsis" ($mobileStudentFacultyCss -match 'white-space:\s*normal' -and $mobileStudentFacultyCss -match 'overflow:\s*visible' -and $mobileStudentFacultyCss -match 'text-overflow:\s*clip') "mobile faculty still truncates"
$narrowMobileStudentRowCss = (([regex]::Matches($adminOverrideCss, '#appShell table\.students-table tr\s*\{[^}]*\}') | Select-Object -Last 1).Value)
Assert-True "narrow mobile voter records preserve full status labels" ($narrowMobileStudentRowCss -match 'grid-template-columns:\s*minmax\(0,\s*1fr\)') "narrow mobile cards still force two cramped columns"
$studentNameCss = [regex]::Match($adminOverrideCss, '#appShell \.name-cell \.nm\s*\{[^}]*\}').Value
$studentSubCss = [regex]::Match($adminOverrideCss, '#appShell \.name-cell \.sub\s*\{[^}]*\}').Value
Assert-True "student names and programs explicitly override old ellipsis rules" ($studentNameCss -match 'overflow:\s*visible' -and $studentNameCss -match 'text-overflow:\s*clip' -and $studentSubCss -match 'overflow:\s*visible' -and $studentSubCss -match 'text-overflow:\s*clip') "legacy ellipsis override missing"
Assert-True "faculty cell carries a hover title" ($adminSrc -match 'td data-label="Faculty" title="\$\{escapeHtml\(s\.department\)\}"') "no tooltip on faculty"
Assert-True "name cell carries a hover title" ($adminSrc -match 'td data-label="Student" class="name-cell" title=') "no tooltip on name"

# ----------------------------------------------------------------
# Section: students pagination page numbers + search focus retention
# ----------------------------------------------------------------
Assert-True "pagination renders clickable page numbers" ($adminSrc -match 'class="page-btn' -and $adminSrc -match 'goToStudentPage\(\$\{n\}\)') "no clickable page numbers"
Assert-True "pagination keeps left/right arrows" ($adminSrc -match 'title="Previous page"' -and $adminSrc -match 'title="Next page"') "arrows lost"
Assert-True "current page is marked" ($adminSrc -match 'aria-current="page"') "no current-page marker"
Assert-True "search focus survives the re-render" ($adminSrc -match 'searchFocused' -and $adminSrc -match 'setSelectionRange\(searchCaret, searchCaret\)') "focus not restored after render"
Assert-True "students page size is 15" ($adminSrc -match 'STUDENTS_PER_PAGE = 15') "page size not 15"
Assert-True "pagination bar shows whenever there are rows" ($adminSrc -match 'const paginationBar = filtered\.length > 0 \?') "bar still hidden on a single page"

# ----------------------------------------------------------------
# Section: results view switch (Overview / Election Detail)
# ----------------------------------------------------------------
# These two switch the RESULTS VIEW, unlike the Elections status pills
# (sorters) - they get a segmented-control look: one joined track, the
# active view a filled segment.
Assert-True "results tabs use the segmented view switch" ($adminSrc -match 'function resultsTabBar\(\)\{[\s\S]{0,1600}?<div class="view-switch"') "resultsTabBar still on pill-toggle"
Assert-True "view-switch css exists" ($adminOverrideCss -match '\.view-switch\s*\{[^}]*display:\s*inline-flex') "no .view-switch rule"
Assert-True "view switch active state is a filled emerald segment" ($adminOverrideCss -match '(?s)\.view-switch button\.selected\s*\{[^}]*background:\s*var\(--brand-green-primary\)[^}]*color:\s*var\(--on-accent\)') "no emerald segment active style"
Assert-True "view-switch controls have keyboard focus styling" ($adminOverrideCss -match ':is\(button, a, input, select, textarea\):focus-visible') "focus missing"
Assert-True "view switch selected segment follows dark theme tokens" ($themeCss -match 'html\[data-theme="dark"\]' -and $themeCss -match '--surface:\s*#17201b') "dark-mode selected state missing"

# JS PARSE GUARD — a syntax error in a page's main inline script kills every
# function on it (the HTML still renders; nothing responds) and the regex
# checks above cannot see that. Extract the admin page's main script and
# hand it to `node --check`. This caught a real bug on 2026-10-09: a botched
# edit dropped a function body and the whole admin script died silently.
$node = (Get-Command node -ErrorAction SilentlyContinue).Source
if ($node) {
    $jsPath = & "C:\xampp\php\php.exe" tests\extract_admin_js.php admin\dashboard.php
    $nodeOut = & $node --check $jsPath 2>&1
    Assert-True "admin page main script parses as JavaScript" ($LASTEXITCODE -eq 0) ($nodeOut -join ' ')
}

# ----------------------------------------------------------------
# Section: perf core — gated prelude + guarded status sync (Task 10)
# ----------------------------------------------------------------
# (a) Guarded sync end-to-end: a scheduled election whose start has
#     already passed must flip to ongoing when a page running
#     syncElectionStatuses() loads. Capture/restore election 1's row so
#     the fixture is invisible to anything after this section.
$e1row = & $mysql -u root voting_app -N -e "SELECT status, start_date, end_date FROM elections WHERE id=1"
$e1 = @((($e1row -join "`n") -split "`t") | ForEach-Object { $_.Trim() })
& $mysql -u root voting_app -e "UPDATE elections SET status='scheduled', start_date=DATE_SUB(NOW(), INTERVAL 1 DAY), end_date=DATE_ADD(NOW(), INTERVAL 7 DAY) WHERE id=1" 2>&1 | Out-Null
$syncLoad = Invoke-Get "$base/public/landingpage.php"
$flipped = ((& $mysql -u root voting_app -N -e "SELECT status FROM elections WHERE id=1") -join '').Trim()
& $mysql -u root voting_app -e "UPDATE elections SET status='$($e1[0])', start_date='$($e1[1])', end_date='$($e1[2])' WHERE id=1" 2>&1 | Out-Null
Assert-True "landing load returns 200 during sync test" ($syncLoad.Code -eq '200') "got $($syncLoad.Code)"
Assert-True "past-scheduled election flips to ongoing on page load" ($flipped -eq 'ongoing') "got '$flipped' after landing load (code $($syncLoad.Code))"

# (b) Repeat load: no error, and the second load is not slower than the
#     first — guards against per-load work creeping back into the prelude.
$sw1 = [Diagnostics.Stopwatch]::StartNew(); $lb1 = Invoke-Get "$base/public/landingpage.php"; $sw1.Stop()
$sw2 = [Diagnostics.Stopwatch]::StartNew(); $lb2 = Invoke-Get "$base/public/landingpage.php"; $sw2.Stop()
Assert-True "repeat landing loads both 200" ($lb1.Code -eq '200' -and $lb2.Code -eq '200') "got $($lb1.Code)/$($lb2.Code)"
Assert-True "second landing load not slower than the first" ($sw2.ElapsedMilliseconds -le ($sw1.ElapsedMilliseconds * 2 + 500)) "t1=$($sw1.ElapsedMilliseconds)ms t2=$($sw2.ElapsedMilliseconds)ms"

# (c) SPA mode must serve the Branch B shell and never Branch A ballot
#     markup (data-panel marker keeps this from passing vacuously on a
#     redirect to the login page).
$spaFile = [System.IO.Path]::GetTempFileName()
$spaCode = (curl.exe -s -b $jar -o $spaFile -w "%{http_code}" "$base/student/dashboard.php") -join ''
$spaText = [System.Text.Encoding]::UTF8.GetString([System.IO.File]::ReadAllBytes($spaFile))
Remove-Item $spaFile -Force
Assert-True "student dashboard (no ?page) loads 200" ($spaCode -eq '200') "got $spaCode"
Assert-True "dashboard no-?page renders the SPA shell" ($spaText -match 'data-panel="home"') "SPA marker missing"
Assert-True "dashboard no ?page has no ballot-step markup" ($spaText -notmatch 'ballot-step') "ballot markup leaked into SPA shell"

# (d) Source: the heavy per-election data block must run AFTER page
#     detection and only inside the page=vote gate, so Branch B loads
#     keep only session/user/light queries.
$dashSrc = Get-Content .\student\dashboard.php -Raw
$pageDetectIdx = $dashSrc.IndexOf('$page = $_GET[')
$heavyGateIdx = $dashSrc.IndexOf("if (`$page === 'vote' && (`$selectedElectionId || `$isCombined)) {")
$heavyStartIdx = $dashSrc.IndexOf('$electionData = [];')
Assert-True "page detection precedes the heavy data block" ($pageDetectIdx -ge 0 -and $heavyStartIdx -gt $pageDetectIdx) "pageIdx=$pageDetectIdx heavyIdx=$heavyStartIdx"
Assert-True "heavy election-data block gated behind page=vote" ($heavyGateIdx -ge 0 -and $heavyGateIdx -lt $heavyStartIdx) "gateIdx=$heavyGateIdx heavyIdx=$heavyStartIdx"

# Results behavior smoke — use a temporary current-school-year election so
# historical public results stay hidden and the one-month expiry is exercised
# without touching the human's real election records.
$currentSyId = Get-CurrentSchoolYearId
Assert-True "results fixture has the current school year" ($currentSyId -match '^[1-9]\d*$') "got '$currentSyId'"
$expectedResultsName = 'SMOKE Public Results Current Year'
$resultsFixtureId = ''
if ($currentSyId -match '^[1-9]\d*$') {
    $resultsFixtureId = Invoke-MysqlOut @"
INSERT INTO elections (name,type,department,status,start_date,end_date,results_visibility,parties_enabled,parties,target_school_year_id)
VALUES ('$expectedResultsName','SSG',NULL,'ongoing',DATE_SUB(NOW(), INTERVAL 1 DAY),DATE_ADD(NOW(), INTERVAL 1 DAY),'always',0,'[]',$currentSyId);
SET @smoke_result_election_id=LAST_INSERT_ID();
INSERT INTO positions (title) VALUES ('President');
SET @smoke_result_position_id=LAST_INSERT_ID();
INSERT INTO election_positions (election_id,position_id,winner_count,candidate_limit,year_restriction)
VALUES (@smoke_result_election_id,@smoke_result_position_id,1,1,'');
INSERT INTO candidates (position_id,name,photo,candidate_year,department,platform,party)
VALUES (@smoke_result_position_id,'SMOKE Public Results Candidate',NULL,'',(SELECT code FROM departments ORDER BY sort_order,id LIMIT 1),'','No Party / Independent');
SELECT @smoke_result_election_id;
"@
    Assert-True "results fixture insert returns a numeric election ID" ($resultsFixtureId -match '^[1-9]\d*$') "got '$resultsFixtureId'"
    if ($resultsFixtureId -notmatch '^[1-9]\d*$') { throw 'Results fixture insert did not return a valid election ID.' }
    $landingFixture = Invoke-Get "$base/public/landingpage.php"
    Assert-True "landing shows a current-school-year ongoing election" ($landingFixture.Code -eq '200' -and $landingFixture.Text -match [regex]::Escape($expectedResultsName)) "current-year ongoing fixture missing"
    $closeFixtureOutput = Invoke-MysqlOut "UPDATE elections SET status='closed', end_date=DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id=$resultsFixtureId;"
    Assert-True "results fixture closes without a database error" ($closeFixtureOutput -eq '') $closeFixtureOutput
}
$r = Invoke-Get "$base/public/results.php"
Assert-True "results page loads 200" ($r.Code -eq '200') "got $($r.Code)"
Assert-True "results renders visible current-year election card" ($resultsFixtureId -ne '' -and $r.Text -match [regex]::Escape($expectedResultsName)) "visible current-year SSG card missing"
Assert-True "results renders turnout line" ($r.Text -match 'ballots cast') "turnout line missing"
if ($resultsFixtureId -ne '') {
    $expireFixtureOutput = Invoke-MysqlOut "UPDATE elections SET end_date=DATE_SUB(NOW(), INTERVAL 2 MONTH) WHERE id=$resultsFixtureId;"
    Assert-True "results fixture expires without a database error" ($expireFixtureOutput -eq '') $expireFixtureOutput
}
$expiredResults = Invoke-Get "$base/public/results.php"
Assert-True "results automatically hide the fixture after one calendar month" ($expiredResults.Code -eq '200' -and $expiredResults.Text -notmatch [regex]::Escape($expectedResultsName)) "expired current-year result still rendered"

# ----------------------------------------------------------------
# Section: ballot confirm + re-click unvote (partner follow-ups)
# ----------------------------------------------------------------
# The exit-confirm guard (ballotExitLinks / "will not be saved") was
# removed with the combined-ballot rework: there are no drafts or
# Save & Exit anymore, so one submit ends the whole ballot and there is
# no partial state to protect. Pin the current protection instead —
# confirm-before-cast plus the irreversible-submit warning. Re-click
# unvote: clicking an already-selected radio clears it (the no-vote
# option for single-choice positions).
$ballotSrc = Get-Content .\student\dashboard.php -Raw
Assert-True "ballot opens a confirm modal before casting" ($ballotSrc -match 'openBallotConfirm') "no confirm flow"
Assert-True "submit warns selections are final" ($ballotSrc -match "can't be changed afterward|nothing can be changed afterward") "finality warning missing"
Assert-True "selected radio can be unvoted by re-clicking it" ($ballotSrc -match 'prevCheckedByGroup') "no re-click unvote logic found"

# ----------------------------------------------------------------
# Section: ballot sticky header layout + centered submit (follow-up 2)
# ----------------------------------------------------------------
# The sticky election/progress bar must sit below the (also sticky) page
# header, span the full content width, and the submit button must center.
$ballotCss = Get-Content .\assets\dashboard-app.css -Raw
Assert-True "ballot sticky bar offsets below the page header dynamically" ($ballotSrc -match 'syncBallotStickyTop') "no sticky-top sync JS found"
Assert-True "ballot sticky bar spans the full content width" ($ballotCss -match '(?s)\.ballot-header \{[^}]*margin-left: -2rem') "no full-bleed margins on .ballot-header"
Assert-True "mobile keeps the ballot bar full-bleed" ($ballotCss -match '\.ballot-header \{ top: 0; margin-left: -1rem') "no mobile full-bleed rule"
Assert-True "submit vote button centers on all screen sizes" ($ballotCss -match '(?s)\.ballot-submit-block \.btn \{[^}]*inline-flex') "button is still block-level flex"

# Mobile ballot follow-up: page header full-bleed + scrolls away on the
# voting page; ballot bar pins at the very top. The mobile overrides MUST
# come after the base .ballot-header rule or the -2rem desktop bleed wins
# the cascade and overflows the phone screen (that bug shipped in d191f65).
Assert-True "ballot page header tagged for mobile opt-out" ($ballotSrc -match 'ballot-page-header') "class missing"

# The ballot screen's top header must speak the ballot's language, not the
# generic dashboard greeting.
Assert-True "ballot page header uses a ballot-appropriate title" ($ballotSrc -match '(?s)page-header ballot-page-header.{0,300}<h1>Make your vote count</h1>') "header title not updated"
Assert-True "ballot page header drops the dashboard greeting" ($ballotSrc -notmatch '(?s)page-header ballot-page-header.{0,300}Welcome') "header still greets the user"
Assert-True "mobile ballot overrides come after the base rule" ($ballotCss.IndexOf('margin-left: -2rem') -lt $ballotCss.IndexOf('.ballot-header { top: 0')) "mobile rule loses the cascade"
Assert-True "mobile page header spans full width" ($ballotCss -match 'margin-left: -1rem; margin-right: -1rem; border-radius: 0') "page header still inset"
Assert-True "dead pre-base mobile bleed rule removed" ($ballotCss -notmatch '\.ballot-header \{ margin-left: -1rem') "old rule still present"
Assert-True "no gap above the mobile page header" ($ballotCss -match '\.main-content \{ padding-top: 0; \}') "container top padding still shows above the header"

# Candidate modal on mobile: the whole profile must scroll as one page
# (photo + info + platform), not just the platform pane.
Assert-True "candidate modal scrolls as one page on mobile" ($ballotCss -match '(?s)\.cand-modal \{ flex-direction: column;[^}]*overflow-y: auto') "modal still overflow:hidden on mobile"
Assert-True "candidate modal panes don't scroll independently on mobile" ($ballotCss -match '(?s)\.cand-modal-left \{ flex: 0 0 auto;[^}]*overflow: visible') "left pane still self-scrolls"
Assert-True "candidate modal close button stays reachable when scrolled" ($ballotCss -match '(?s)@media \(max-width: 768px\) \{[^@]*?\.cand-modal-close \{ position: fixed') "close button scrolls away"

# ----------------------------------------------------------------
# Section: Batch A1+A2 - security headers + CI schema parity wiring
# ----------------------------------------------------------------
# php -S (Render production) never reads .htaccess, so the header block
# must exist in BOTH .htaccess (Apache) and router.php (production). The
# CSP must allow cdnjs (SheetJS + Chart.js on the student dashboard,
# SRI-pinned) and Google Fonts, or those break silently.
$r = Invoke-Get "$base/student/login.php"
Assert-True "Content-Security-Policy served on pages" ($r.Headers -match "Content-Security-Policy:") "CSP header missing"
Assert-True "CSP restricts framing to same origin" ($r.Headers -match "frame-ancestors 'self'") "frame-ancestors missing"
Assert-True "CSP allows the cdnjs chart/export libraries" ($r.Headers -match "cdnjs\.cloudflare\.com") "cdnjs not whitelisted"
Assert-True "X-Content-Type-Options nosniff served" ($r.Headers -match "X-Content-Type-Options:\s*nosniff") "nosniff missing"
Assert-True "X-Frame-Options SAMEORIGIN served" ($r.Headers -match "X-Frame-Options:\s*SAMEORIGIN") "XFO missing"
$routerSrc = Get-Content .\config\router.php -Raw
Assert-True "router.php sets the security headers (production php -S)" (($routerSrc -match 'X-Content-Type-Options') -and ($routerSrc -match 'Content-Security-Policy')) "router header block missing"
Assert-True "router.php gates HSTS behind HTTPS" (($routerSrc -match 'Strict-Transport-Security') -and ($routerSrc -match "HTTPS")) "router HSTS missing or ungated"
$htaccessSrc = Get-Content .\.htaccess -Raw
Assert-True ".htaccess sends HSTS only over HTTPS" ($htaccessSrc -match "expr=%\{HTTPS\}") "HSTS not HTTPS-gated"
Assert-True ".htaccess sets a Content-Security-Policy" ($htaccessSrc -match 'Header always set Content-Security-Policy') "CSP line missing"
$ciSrc = Get-Content .\.github\workflows\ci.yml -Raw
Assert-True "CI runs the schema parity check" ($ciSrc -match 'schema_parity\.php') "not wired into CI"

# ----------------------------------------------------------------
# Section: Batch A3 - admin throttle unlock (logs view)
# ----------------------------------------------------------------
# Fixture: one HOT student bucket (inside the 300s window), one STALE
# bucket (outside it - must NOT be listed), and a vote bucket, all for
# a documentation-only IP so the real login buckets stay untouched.
& $mysql -u root voting_app -e "DELETE FROM login_attempts; INSERT INTO login_attempts (identifier, attempted_at) VALUES ('student_login:203.0.113.9', NOW()), ('admin_login:203.0.113.9', NOW() - INTERVAL 2 HOUR), ('vote_submit:user:3', NOW());" 2>&1 | Out-Null

$ajar = [System.IO.Path]::GetTempFileName()
$adminLoginHtml = ((curl.exe -s -c $ajar "$base/admin/login.php") -join "`n")
$adminToken = [regex]::Match($adminLoginHtml, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$adminCode = curl.exe -s -b $ajar -c $ajar -o NUL -w "%{http_code}" -X POST "$base/admin/login.php" -d "csrf_token=$adminToken&username=admin&password=admin123"
Assert-True "admin login succeeds (302)" ($adminCode -eq "302") "got $adminCode"

$adminDash = ((curl.exe -s -b $ajar "$base/admin/dashboard.php") -join "`n")
$adminCsrf = [regex]::Match($adminDash, 'const CSRF_TOKEN = "([^"]+)"').Groups[1].Value
Assert-True "admin dashboard yields the API csrf token" ($adminCsrf -ne "") "not found"

$thJson = ((curl.exe -s -b $ajar "$base/admin/api/logs.php?throttled=1") -join "")
$th = $thJson | ConvertFrom-Json
$thIds = @($th | ForEach-Object { $_.identifier })
Assert-True "throttled list shows the hot student bucket" ($thIds -contains 'student_login:203.0.113.9') "missing hot id in: $thJson"
Assert-True "throttled list shows the vote bucket" ($thIds -contains 'vote_submit:user:3') "missing vote id"
Assert-True "throttled list ignores stale attempts" ($thIds -notcontains 'admin_login:203.0.113.9') "stale id leaked"

# JSON bodies via temp file: PowerShell strips embedded double quotes from
# native-command arguments (curl received `{ a: 1 }`), so -d '...' can never
# carry JSON on Windows. Writing the body to a file sidesteps the quoting.
$delFile = [System.IO.Path]::GetTempFileName()
[System.IO.File]::WriteAllText($delFile, '{ "csrf_token": "' + $adminCsrf + '", "identifier": "student_login:203.0.113.9" }')
$delJson = ((curl.exe -s -b $ajar -X DELETE "$base/admin/api/logs.php" --data-binary "@$delFile") -join "")
$delObj = $delJson | ConvertFrom-Json
Assert-True "unblock succeeds" ($delObj.success -eq $true) $delJson
$left = (& $mysql -u root voting_app -e "SELECT COUNT(*) FROM login_attempts WHERE identifier='student_login:203.0.113.9';" | Out-String)
Assert-True "throttle rows deleted" ($left -match '\b0\b') "still present: $left"
$logHit = (& $mysql -u root voting_app -e "SELECT COUNT(*) FROM activity_logs WHERE action LIKE 'Unblocked rate-limit bucket%';" | Out-String)
Assert-True "unblock writes an audit log line" ($logHit -match '[1-9]') "no audit row"

[System.IO.File]::WriteAllText($delFile, '{ "csrf_token": "bogus", "identifier": "student_login:203.0.113.9" }')
$badJson = ((curl.exe -s -b $ajar -X DELETE "$base/admin/api/logs.php" --data-binary "@$delFile") -join "")
Assert-True "unblock refuses a bogus csrf token" ($badJson -match 'expired') "accepted: $badJson"

[System.IO.File]::WriteAllText($delFile, '{ "csrf_token": "' + $token + '", "identifier": "vote_submit:user:3" }')
$sDelCode = curl.exe -s -b $jar -o NUL -w "%{http_code}" -X DELETE "$base/admin/api/logs.php" --data-binary "@$delFile"
Remove-Item $delFile -Force -ErrorAction SilentlyContinue
Assert-True "students cannot unblock (401 from api guard)" ($sDelCode -eq '401') "got $sDelCode"
$voteLeft = (& $mysql -u root voting_app -e "SELECT COUNT(*) FROM login_attempts WHERE identifier='vote_submit:user:3';" | Out-String)
Assert-True "student attempt left the vote bucket intact" ($voteLeft -match '[1-9]') "bucket was cleared"

# UI contract: the Logs view carries the throttle card + unblock handler.
Assert-True "logs view renders the throttle card" ($adminSrc -match 'throttle-card') "CSS/markup missing"
Assert-True "logs view fetches the throttled list" ($adminSrc -match 'throttled=1') "fetch missing"
Assert-True "unblock handler exists in the logs view" ($adminSrc -match 'function unblockThrottle') "handler missing"

& $mysql -u root voting_app -e "DELETE FROM login_attempts WHERE identifier LIKE '%203.0.113.9' OR identifier='vote_submit:user:3';" 2>&1 | Out-Null
Remove-Item $ajar -Force -ErrorAction SilentlyContinue

# ----------------------------------------------------------------
# Section: Batch A4 - automatic maintenance (web request + Settings view)
# ----------------------------------------------------------------
# Fixture: one stale + one live row of every prunable kind. CLOSED and
# legacy ENDED elections carry prunable drafts; ONGOING must survive.
# Fresh admin session (mjar): A3 deleted its own jar.
$maintenanceAuditBefore = Invoke-MysqlOut "SELECT COUNT(*) FROM activity_logs WHERE admin_username='system' AND action LIKE 'Automatic maintenance removed %';"
$ballotCountBefore = Invoke-MysqlOut "SELECT COUNT(*) FROM ballot_submissions;"
$voteCountBefore = Invoke-MysqlOut "SELECT COUNT(*) FROM votes;"
& $mysql -u root voting_app -e "DELETE FROM vote_drafts WHERE election_id IN (SELECT id FROM elections WHERE name LIKE 'PRUNE FIXTURE%'); DELETE FROM elections WHERE name LIKE 'PRUNE FIXTURE%'; DELETE FROM activity_logs WHERE admin_username='fixture'; DELETE FROM login_attempts; INSERT INTO login_attempts (identifier, attempted_at) VALUES ('old_prune:1', NOW() - INTERVAL 10 DAY), ('hot_prune:1', NOW()); INSERT INTO activity_logs (admin_username, action, created_at) VALUES ('fixture', 'old log line', NOW() - INTERVAL 400 DAY); INSERT INTO elections (name, type, status, start_date, end_date) VALUES ('PRUNE FIXTURE closed', 'SSG', 'closed', NOW() - INTERVAL 10 DAY, NOW() - INTERVAL 5 DAY), ('PRUNE FIXTURE legacy ended', 'SSG', 'ended', NOW() - INTERVAL 20 DAY, NOW() - INTERVAL 15 DAY), ('PRUNE FIXTURE ongoing', 'SSG', 'ongoing', NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 5 DAY); INSERT INTO vote_drafts (user_id, election_id, selections) SELECT $uidFix, id, '{}' FROM elections WHERE name LIKE 'PRUNE FIXTURE%'; INSERT INTO site_settings (setting_key,setting_value,updated_at) VALUES ('maintenance_last_run',DATE_FORMAT(NOW() - INTERVAL 1 DAY,'%Y-%m-%d'),NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at);" 2>&1 | Out-Null

$legacyEndedDrafts = Invoke-MysqlOut "SELECT COUNT(*) FROM vote_drafts vd JOIN elections e ON e.id=vd.election_id WHERE e.name='PRUNE FIXTURE legacy ended';"
Assert-True "maintenance fixture includes a legacy ended-election draft" ($legacyEndedDrafts -eq '1') "left: $legacyEndedDrafts"
$maintenanceResponse = Invoke-Get "$base/public/landingpage.php"
Assert-True "automatic maintenance runs on a normal web request" ($maintenanceResponse.Code -eq '200') "got $($maintenanceResponse.Code)"
$closedLeft = Invoke-MysqlOut "SELECT COUNT(*) FROM vote_drafts vd JOIN elections e ON e.id=vd.election_id WHERE e.name='PRUNE FIXTURE closed';"
Assert-True "automatic maintenance prunes closed-election drafts" ($closedLeft -eq '0') "left: $closedLeft"
$endedLeft = Invoke-MysqlOut "SELECT COUNT(*) FROM vote_drafts vd JOIN elections e ON e.id=vd.election_id WHERE e.name='PRUNE FIXTURE legacy ended';"
Assert-True "automatic maintenance prunes legacy ended-election drafts" ($endedLeft -eq '0') "left: $endedLeft"
$openLeft = Invoke-MysqlOut "SELECT COUNT(*) FROM vote_drafts vd JOIN elections e ON e.id=vd.election_id WHERE e.name='PRUNE FIXTURE ongoing';"
Assert-True "automatic maintenance protects ongoing-election drafts" ($openLeft -eq '1') "left: $openLeft"
$oldAttempts = Invoke-MysqlOut "SELECT COUNT(*) FROM login_attempts WHERE identifier='old_prune:1';"
$hotAttempts = Invoke-MysqlOut "SELECT COUNT(*) FROM login_attempts WHERE identifier='hot_prune:1';"
Assert-True "automatic maintenance prunes only expired login attempts" ($oldAttempts -eq '0' -and $hotAttempts -eq '1') "old=$oldAttempts hot=$hotAttempts"
$oldLogs = Invoke-MysqlOut "SELECT COUNT(*) FROM activity_logs WHERE admin_username='fixture' AND action='old log line';"
Assert-True "automatic maintenance prunes year-old activity lines" ($oldLogs -eq '0') "left: $oldLogs"
$maintenanceAuditAfter = Invoke-MysqlOut "SELECT COUNT(*) FROM activity_logs WHERE admin_username='system' AND action LIKE 'Automatic maintenance removed %';"
Assert-True "automatic maintenance audits actual deletions once" ([int]$maintenanceAuditAfter -eq ([int]$maintenanceAuditBefore + 1)) "before=$maintenanceAuditBefore after=$maintenanceAuditAfter"
Assert-True "automatic maintenance never changes ballots or votes" ((Invoke-MysqlOut "SELECT COUNT(*) FROM ballot_submissions;") -eq $ballotCountBefore -and (Invoke-MysqlOut "SELECT COUNT(*) FROM votes;") -eq $voteCountBefore) "ballot or vote counts drifted"

& $mysql -u root voting_app -e "INSERT INTO elections (name,type,status,start_date,end_date) VALUES ('PRUNE FIXTURE same day','SSG','closed',NOW() - INTERVAL 2 DAY,NOW() - INTERVAL 1 DAY); INSERT INTO vote_drafts (user_id,election_id,selections) SELECT $uidFix,id,'{}' FROM elections WHERE name='PRUNE FIXTURE same day';" 2>&1 | Out-Null
$secondMaintenanceResponse = Invoke-Get "$base/public/landingpage.php"
$sameDayDraft = Invoke-MysqlOut "SELECT COUNT(*) FROM vote_drafts vd JOIN elections e ON e.id=vd.election_id WHERE e.name='PRUNE FIXTURE same day';"
Assert-True "automatic maintenance runs at most once per day" ($secondMaintenanceResponse.Code -eq '200' -and $sameDayDraft -eq '1') "left: $sameDayDraft"

$mjar = [System.IO.Path]::GetTempFileName()
$mLoginHtml = ((curl.exe -s -c $mjar "$base/admin/login.php") -join "`n")
$mToken = [regex]::Match($mLoginHtml, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$mCode = curl.exe -s -b $mjar -c $mjar -o NUL -w "%{http_code}" -X POST "$base/admin/login.php" -d "csrf_token=$mToken&username=admin&password=admin123"
Assert-True "maintenance section: admin login succeeds (302)" ($mCode -eq "302") "got $mCode"
$mDash = ((curl.exe -s -b $mjar "$base/admin/dashboard.php") -join "`n")
$mCsrf = [regex]::Match($mDash, 'const CSRF_TOKEN = "([^"]+)"').Groups[1].Value

$mBody = [System.IO.Path]::GetTempFileName()
[System.IO.File]::WriteAllText($mBody, '{ "csrf_token": "' + $mCsrf + '", "type": "maintenance", "action": "prune_drafts" }')
$removedMaintenance = ((curl.exe -s -b $mjar -X POST "$base/admin/api/settings.php" --data-binary "@$mBody") -join "")
Assert-True "manual maintenance API is removed" ($removedMaintenance -match 'Invalid type') "got: $removedMaintenance"
Remove-Item $mBody -Force -ErrorAction SilentlyContinue

Assert-True "settings no longer renders manual maintenance controls" ($adminSrc -notmatch 'maintenance-row|pruneMaintenance|loadMaintenanceCounts|type=maintenance') "manual controls remain"

# Settings use a responsive grid, so spacing belongs to the shared stylesheet
# rather than five copies of an inline margin.
$settingsCards = ([regex]::Matches($adminSrc, 'class="settings-card')).Count
Assert-True "settings cards carry inter-card spacing" ($settingsCards -ge 5 -and $adminOverrideCss -match '(?s)\.settings-grid\s*\{[^}]*gap:\s*12px') "only $settingsCards cards or grid gap missing"

# UI contract: the organization card names the SSG workspace and mark.
Assert-True "settings organization card identifies the SSG mark" ($adminSrc -match '(?s)class="settings-card organization-card"[\s\S]{0,700}<h3>SSG</h3>[\s\S]{0,500}Supreme Student Government') "SSG mark identity missing"

# cleanup fixture; the suite epilogue restores the original maintenance tables and guard.
& $mysql -u root voting_app -e "DELETE FROM vote_drafts WHERE election_id IN (SELECT id FROM elections WHERE name LIKE 'PRUNE FIXTURE%'); DELETE FROM elections WHERE name LIKE 'PRUNE FIXTURE%'; DELETE FROM activity_logs WHERE admin_username='fixture'; DELETE FROM login_attempts WHERE identifier IN ('old_prune:1','hot_prune:1');" 2>&1 | Out-Null
Remove-Item $mjar -Force -ErrorAction SilentlyContinue

# ----------------------------------------------------------------
# Section: Batch B1 - admin account management (admins API + card)
# ----------------------------------------------------------------
# Fixture: a throwaway admin account (suitexadmin) created and removed
# through the API itself; the real admin/admin123 account is NEVER
# mutated (the wrong-current self-change is asserted as a refusal only,
# so a green run can never brick the fixture credentials).
& $mysql -u root voting_app -e "DELETE FROM login_attempts; DELETE FROM admins WHERE username='suitexadmin';" 2>&1 | Out-Null

$bjar = [System.IO.Path]::GetTempFileName()
$bLoginHtml = ((curl.exe -s -c $bjar "$base/admin/login.php") -join "`n")
$bToken = [regex]::Match($bLoginHtml, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$bCode = curl.exe -s -b $bjar -c $bjar -o NUL -w "%{http_code}" -X POST "$base/admin/login.php" -d "csrf_token=$bToken&username=admin&password=admin123"
Assert-True "B1 admin session login (302)" ($bCode -eq "302") "got $bCode"
$bDash = ((curl.exe -s -b $bjar "$base/admin/dashboard.php") -join "`n")
$bCsrf = [regex]::Match($bDash, 'const CSRF_TOKEN = "([^"]+)"').Groups[1].Value

# GET list
$listJson = ((curl.exe -s -b $bjar "$base/admin/api/admins.php") -join "")
Assert-True "admins list returns the real admin" ($listJson -match '"username":"admin"') "missing: $listJson"

$bBody = [System.IO.Path]::GetTempFileName()
$mkBody = { param($csrf, $json) [System.IO.File]::WriteAllText($bBody, $json.Replace('@@CSRF@@', $csrf)) }

# create
& $mkBody $bCsrf '{ "csrf_token": "@@CSRF@@", "username": "suitexadmin", "email": "suitex@acc.test", "password": "SuitePass1" }'
$mk1 = ((curl.exe -s -b $bjar -X POST "$base/admin/api/admins.php" --data-binary "@$bBody") -join "")
Assert-True "create admin succeeds" ($mk1 -match '"success":true') "got: $mk1"

# duplicate username refused
& $mkBody $bCsrf '{ "csrf_token": "@@CSRF@@", "username": "suitexadmin", "password": "SuitePass1" }'
$mk2 = ((curl.exe -s -b $bjar -X POST "$base/admin/api/admins.php" --data-binary "@$bBody") -join "")
Assert-True "duplicate username refused (409)" ($mk2 -match 'already exists') "got: $mk2"

# password policy
& $mkBody $bCsrf '{ "csrf_token": "@@CSRF@@", "username": "suitexadmin2", "password": "short" }'
$mk3 = ((curl.exe -s -b $bjar -X POST "$base/admin/api/admins.php" --data-binary "@$bBody") -join "")
Assert-True "short password refused by policy" ($mk3 -match 'at least 8') "got: $mk3"
& $mkBody $bCsrf '{ "csrf_token": "@@CSRF@@", "username": "suitexadmin2", "password": "onlyletters" }'
$mk4 = ((curl.exe -s -b $bjar -X POST "$base/admin/api/admins.php" --data-binary "@$bBody") -join "")
Assert-True "letters-only password refused by policy" ($mk4 -match 'letters and numbers') "got: $mk4"

# CSRF guard
& $mkBody 'bogus-token' '{ "csrf_token": "@@CSRF@@", "username": "suitexadmin3", "password": "SuitePass1" }'
$mk5 = ((curl.exe -s -b $bjar -X POST "$base/admin/api/admins.php" --data-binary "@$bBody") -join "")
Assert-True "create refuses bogus csrf" ($mk5 -match 'session expired') "got: $mk5"

# the new admin can log in
$sjar = [System.IO.Path]::GetTempFileName()
$sLoginHtml = ((curl.exe -s -c $sjar "$base/admin/login.php") -join "`n")
$sToken = [regex]::Match($sLoginHtml, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$sCode = curl.exe -s -b $sjar -c $sjar -o NUL -w "%{http_code}" -X POST "$base/admin/login.php" -d "csrf_token=$sToken&username=suitexadmin&password=SuitePass1"
Assert-True "new admin logs in (302)" ($sCode -eq "302") "got $sCode"
$sDash = ((curl.exe -s -b $sjar "$base/admin/dashboard.php") -join "`n")
$sCsrf = [regex]::Match($sDash, 'const CSRF_TOKEN = "([^"]+)"').Groups[1].Value
$sId = [regex]::Match($listJson + ((curl.exe -s -b $bjar "$base/admin/api/admins.php") -join ""), '"id":"?(\d+)"?,"username":"suitexadmin"').Groups[1].Value
Assert-True "new admin appears in list with an id" ($sId -ne "") "not found in: $listJson"

# admin resets the new admin's password (no current password needed for OTHERS)
& $mkBody $bCsrf ('{ "csrf_token": "@@CSRF@@", "id": ' + $sId + ', "password": "SuitePass2" }')
$pw1 = ((curl.exe -s -b $bjar -X PUT "$base/admin/api/admins.php" --data-binary "@$bBody") -join "")
Assert-True "admin resets another admin's password" ($pw1 -match '"success":true') "got: $pw1"

# old password no longer works, new one does. Each attempt uses a FRESH
# jar + token scraped from a fresh GET: a successful login unsets the
# pre-auth CSRF token (admin/login.php), and an already-authenticated
# jar would just 302 to the dashboard - masking the real check.
function New-AdminLoginProbe([string]$user, [string]$pass) {
    $j = [System.IO.Path]::GetTempFileName()
    $h = ((curl.exe -s -c $j "$base/admin/login.php") -join "`n")
    $t = [regex]::Match($h, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
    $code = curl.exe -s -b $j -c $j -o NUL -w "%{http_code}" -X POST "$base/admin/login.php" -d "csrf_token=$t&username=$user&password=$pass"
    Remove-Item $j -Force -ErrorAction SilentlyContinue
    return $code
}
$oCode = New-AdminLoginProbe 'suitexadmin' 'SuitePass1'
Assert-True "old password rejected after reset (not 302)" ($oCode -ne "302") "got $oCode"
$nCode = New-AdminLoginProbe 'suitexadmin' 'SuitePass2'
Assert-True "new password accepted after reset (302)" ($nCode -eq "302") "got $nCode"

# self-change requires the CORRECT current password - refused with wrong one
& $mkBody $sCsrf ('{ "csrf_token": "@@CSRF@@", "id": ' + $sId + ', "password": "SuitePass9", "current_password": "wrongpass" }')
$selfBad = ((curl.exe -s -b $sjar -X PUT "$base/admin/api/admins.php" --data-binary "@$bBody") -join "")
Assert-True "self-change with wrong current password refused" ($selfBad -match 'Current password is incorrect') "got: $selfBad"

# self-change with the correct current password succeeds (safe: suitexadmin only)
& $mkBody $sCsrf ('{ "csrf_token": "@@CSRF@@", "id": ' + $sId + ', "password": "SuitePass3", "current_password": "SuitePass2" }')
$selfOk = ((curl.exe -s -b $sjar -X PUT "$base/admin/api/admins.php" --data-binary "@$bBody") -join "")
Assert-True "self-change with correct current password succeeds" ($selfOk -match '"success":true') "got: $selfOk"
$cCode = New-AdminLoginProbe 'suitexadmin' 'SuitePass3'
Assert-True "self-changed password works (302)" ($cCode -eq "302") "got $cCode"

# deleting your OWN account is refused
$adminId = [regex]::Match(((curl.exe -s -b $bjar "$base/admin/api/admins.php") -join ""), '"id":"?(\d+)"?,"username":"admin"').Groups[1].Value
Assert-True "real admin id extracted from list" ($adminId -ne "") "regex missed (PDO stringifies ids as JSON strings)"
& $mkBody $bCsrf ('{ "csrf_token": "@@CSRF@@", "id": ' + $adminId + ' }')
$selfDel = ((curl.exe -s -b $bjar -X DELETE "$base/admin/api/admins.php" --data-binary "@$bBody") -join "")
Assert-True "cannot delete your own account" ($selfDel -match 'your own account') "got: $selfDel"

# deleting another admin works, and their login stops working
& $mkBody $bCsrf ('{ "csrf_token": "@@CSRF@@", "id": ' + $sId + ' }')
$del1 = ((curl.exe -s -b $bjar -X DELETE "$base/admin/api/admins.php" --data-binary "@$bBody") -join "")
Assert-True "delete admin succeeds" ($del1 -match '"success":true') "got: $del1"
$gCode = New-AdminLoginProbe 'suitexadmin' 'SuitePass3'
Assert-True "deleted admin cannot log in (not 302)" ($gCode -ne "302") "got $gCode"
$cntLeft = (& $mysql -u root voting_app -e "SELECT COUNT(*) FROM admins;" | Out-String)
Assert-True "at least the real admin remains" ($cntLeft -match '[1-9]') "admins table empty!"

# students are locked out of the admins API
$stuCode = curl.exe -s -b $jar -o NUL -w "%{http_code}" "$base/admin/api/admins.php"
Assert-True "students get 401 from admins API" ($stuCode -eq "401") "got $stuCode"

# audit lines
$audit = (& $mysql -u root voting_app -e "SELECT COUNT(*) FROM activity_logs WHERE action LIKE 'Created admin account%' OR action LIKE 'Removed admin account%' OR action LIKE 'Changed%password%' OR action LIKE 'Reset password%';" | Out-String)
Assert-True "admin account actions are audited" ($audit -match '[1-9]') "no audit rows"

# UI contract: Settings carries the Admin accounts card
Assert-True "settings renders the Admin accounts card" ($adminSrc -match 'Admin accounts') "card missing"
Assert-True "create admin handler exists" ($adminSrc -match 'function createAdmin') "handler missing"
Assert-True "delete admin handler exists" ($adminSrc -match 'function deleteAdmin') "handler missing"
Assert-True "password change handler exists" ($adminSrc -match 'function changeAdminPassword') "handler missing"

# UI contract: the add-admin row's email/password inputs must be covered by
# the shared .settings-add-row rules — a type=text-only selector leaves them
# at the browser default (white boxes that break the dark theme).
Assert-True "settings add-row styles type=email inputs" ($adminSrc -match '\.settings-add-row input\[type=email\]') "email input falls back to browser default"
Assert-True "settings add-row styles type=password inputs" ($adminSrc -match '\.settings-add-row input\[type=password\]') "password input falls back to browser default"
Assert-True "add-admin inputs use shared row sizing" ($adminSrc -notmatch 'id="newAdmin(User|Email|Pass)"[^>]*style=') "inline width caps bypass the shared flex sizing"

# cleanup
& $mysql -u root voting_app -e "DELETE FROM login_attempts; DELETE FROM activity_logs WHERE action LIKE '%suitexadmin%' OR action LIKE 'Created admin account%' OR action LIKE 'Removed admin account%' OR action LIKE 'Changed%password%' OR action LIKE 'Reset password for admin%';" 2>&1 | Out-Null
Remove-Item $bBody, $sjar -Force -ErrorAction SilentlyContinue

# ----------------------------------------------------------------
# Section: Batch B2 - student password recovery (temp password flow)
# ----------------------------------------------------------------
# Source pins: BOTH schema files must carry the flag column so fresh
# installs on either engine get it (schema_parity keeps them equal),
# and the gate page must exist.
Assert-True "mysql schema has password_reset_pending" ((Get-Content .\database\schema.mysql.sql -Raw) -match 'password_reset_pending') "missing"
Assert-True "pg schema has password_reset_pending" ((Get-Content .\database\schema.sql -Raw) -match 'password_reset_pending') "missing"
$ccSrc = Get-Content .\student\change-password.php -Raw -ErrorAction SilentlyContinue
Assert-True "change-password.php gate page exists" ($ccSrc -and $ccSrc -match 'pw-reset-gate') "missing"

# Save the fixture student's exact credentials for a byte-exact restore
# AFTER the flow - this account (987654321/password123) is the human's
# login, so a green run must never leave it changed.
# NOTE: the suite runs with $ErrorActionPreference='Stop', so a mysql
# stderr line through 2>&1 would be a TERMINATING error record. The
# helper drops to Continue around the call - RED runs (missing column)
# must fail assertions, not kill the script.
$fixTsv = Invoke-MysqlOut "SELECT id, password, IFNULL(password_reset_pending,0) FROM users WHERE student_id='987654321';"
$fixParts = $fixTsv -split "`t"
$fixId = $fixParts[0]; $fixHash = $fixParts[1]; $fixFlag = $fixParts[2]
Assert-True "fixture student + hash saved" (($fixId -ne '') -and ($fixHash -ne '') -and ($fixId -match '^\d+$')) "got: $fixTsv"

# Admin session for the reset call.
$ajar2 = [System.IO.Path]::GetTempFileName()
$a2h = ((curl.exe -s -c $ajar2 "$base/admin/login.php") -join "`n")
$a2t = [regex]::Match($a2h, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$a2code = curl.exe -s -b $ajar2 -c $ajar2 -o NUL -w "%{http_code}" -X POST "$base/admin/login.php" -d "csrf_token=$a2t&username=admin&password=admin123"
Assert-True "B2 admin session login (302)" ($a2code -eq "302") "got $a2code"
$a2dash = ((curl.exe -s -b $ajar2 "$base/admin/dashboard.php") -join "`n")
$a2csrf = [regex]::Match($a2dash, 'const CSRF_TOKEN = "([^"]+)"').Groups[1].Value

# Admin issues a temporary password through students.php.
$rBody = [System.IO.Path]::GetTempFileName()
[System.IO.File]::WriteAllText($rBody, '{ "csrf_token": "' + $a2csrf + '", "id": ' + $fixId + ', "resetPassword": true }')
$r1 = ((curl.exe -s -b $ajar2 -X PUT "$base/admin/api/students.php" --data-binary "@$rBody") -join "")
Assert-True "admin temp-password reset succeeds" ($r1 -match '"success":true') "got: $r1"
$tempPw = [regex]::Match($r1, '"temp_password":"([^"]+)"').Groups[1].Value
Assert-True "temp password meets policy (8+, letters+numbers)" (($tempPw.Length -ge 8) -and ($tempPw -match '[A-Za-z]') -and ($tempPw -match '\d')) "got: $tempPw"

# Fresh-jar student login probe (same reasoning as the admin probes:
# a success rotates the session and drops the pre-auth token).
function New-StudentLoginProbe([string]$sid, [string]$pw) {
    $j = [System.IO.Path]::GetTempFileName()
    $h = ((curl.exe -s -c $j "$base/student/login.php") -join "`n")
    $t = [regex]::Match($h, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
    $code = curl.exe -s -b $j -c $j -o NUL -w "%{http_code}" -X POST "$base/student/login.php" -d "csrf_token=$t&student_id=$sid&password=$pw"
    Remove-Item $j -Force -ErrorAction SilentlyContinue
    return $code
}

# Sticky session logged in WITH the temp password - used for the gate.
$pjar = [System.IO.Path]::GetTempFileName()
$ph = ((curl.exe -s -c $pjar "$base/student/login.php") -join "`n")
$pt = [regex]::Match($ph, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$pcode = curl.exe -s -b $pjar -c $pjar -o NUL -w "%{http_code}" -X POST "$base/student/login.php" -d "csrf_token=$pt&student_id=987654321&password=$tempPw"
Assert-True "student session with temp password (302)" ($pcode -eq "302") "got $pcode"

# Dashboard must bounce the pending student to the gate.
$gHdr = [System.IO.Path]::GetTempFileName()
$gCode = curl.exe -s -b $pjar -c $pjar -o NUL -D $gHdr -w "%{http_code}" "$base/student/dashboard.php"
$gLoc = ((Get-Content $gHdr) | Select-String '^Location:').ToString()
Remove-Item $gHdr -Force -ErrorAction SilentlyContinue
Assert-True "dashboard redirects pending student to the gate" (($gCode -eq "302") -and ($gLoc -match 'change-password\.php')) "got $gCode / $gLoc"

$gateHtml = ((curl.exe -s -b $pjar "$base/student/change-password.php") -join "`n")
Assert-True "gate page renders (pw-reset-gate)" ($gateHtml -match 'pw-reset-gate') "missing"
$gTok = [regex]::Match($gateHtml, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
Assert-True "gate form carries a csrf token" ($gTok -ne "") "not found"

# Weak password refused, flag untouched.
$wCode = curl.exe -s -b $pjar -c $pjar -o NUL -w "%{http_code}" -X POST "$base/student/change-password.php" -d "csrf_token=$gTok&password=short&confirm=short"
Assert-True "gate refuses weak password (200)" ($wCode -eq "200") "got $wCode"
$flagA = Invoke-MysqlOut "SELECT password_reset_pending FROM users WHERE student_id='987654321';"
Assert-True "flag still set after weak attempt" ($flagA -eq "1") "got '$flagA'"

# Bogus CSRF refused.
$bCode = curl.exe -s -b $pjar -o NUL -w "%{http_code}" -X POST "$base/student/change-password.php" -d "csrf_token=bogus&password=StudentNew1&confirm=StudentNew1"
Assert-True "gate refuses bad csrf (200)" ($bCode -eq "200") "got $bCode"

# Valid change succeeds and clears the flag.
$chHdr = [System.IO.Path]::GetTempFileName()
$cCode = curl.exe -s -b $pjar -c $pjar -o NUL -D $chHdr -w "%{http_code}" -X POST "$base/student/change-password.php" -d "csrf_token=$gTok&password=StudentNew1&confirm=StudentNew1"
Remove-Item $chHdr -Force -ErrorAction SilentlyContinue
Assert-True "password change succeeds (302)" ($cCode -eq "302") "got $cCode"
$flagB = Invoke-MysqlOut "SELECT password_reset_pending FROM users WHERE student_id='987654321';"
Assert-True "flag cleared after change" ($flagB -eq "0") "got '$flagB'"

# Gate no longer intercepts this session.
$ccNow = curl.exe -s -b $pjar -o NUL -w "%{http_code}" "$base/student/change-password.php"
Assert-True "change-password redirects when not pending (302)" ($ccNow -eq "302") "got $ccNow"
$dashNow = curl.exe -s -b $pjar -o NUL -w "%{http_code}" "$base/student/dashboard.php"
Assert-True "dashboard serves normally after change (200)" ($dashNow -eq "200") "got $dashNow"

# Old temp is dead; the new password works.
$oldCode = New-StudentLoginProbe '987654321' $tempPw
Assert-True "temp password dead after change (not 302)" ($oldCode -ne "302") "got $oldCode"
$newCode = New-StudentLoginProbe '987654321' 'StudentNew1'
Assert-True "new password works (302)" ($newCode -eq "302") "got $newCode"

# Enforcement + audit + UI source pins.
$voteSrc = Get-Content .\student\vote.php -Raw
Assert-True "vote.php blocks pending-password students" ($voteSrc -match 'password_reset_pending') "missing"
$audB2 = Invoke-MysqlOut "SELECT COUNT(*) FROM activity_logs WHERE action LIKE 'Reset password for student%';"
Assert-True "temp reset is audited" ($audB2 -match '^[1-9][0-9]*$') "got '$audB2'"
Assert-True "student form has Reset password handler" ($adminSrc -match 'function resetStudentPassword') "handler missing"
Assert-True "reset action sends the resetPassword flag" ($adminSrc -match 'resetPassword: true') "payload missing"

# RESTORE the fixture student byte-for-byte (saved hash + flag), then
# prove the human's original password works again.
$sqlFile = [System.IO.Path]::GetTempFileName()
[System.IO.File]::WriteAllText($sqlFile, "UPDATE users SET password='" + $fixHash + "', password_reset_pending=" + $fixFlag + " WHERE id=" + $fixId + ";")
$oldEap = $ErrorActionPreference
$ErrorActionPreference = 'Continue'
try { (Get-Content $sqlFile -Raw) | & $mysql -u root voting_app 2>&1 | Out-Null }
finally { $ErrorActionPreference = $oldEap }
Remove-Item $sqlFile -Force -ErrorAction SilentlyContinue
$restoreCode = New-StudentLoginProbe '987654321' 'password123'
Assert-True "fixture credentials restored (302)" ($restoreCode -eq "302") "got $restoreCode"

& $mysql -u root voting_app -e "DELETE FROM activity_logs WHERE action LIKE 'Reset password for student%'; DELETE FROM login_attempts;" 2>&1 | Out-Null
Remove-Item $rBody, $pjar, $ajar2 -Force -ErrorAction SilentlyContinue

# ----------------------------------------------------------------
# Section: Batch C1 - default election window and positions-only templates
# ----------------------------------------------------------------
$cjar = [System.IO.Path]::GetTempFileName()
$ch = ((curl.exe -s -c $cjar "$base/admin/login.php") -join "`n")
$ct = [regex]::Match($ch, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$cc = curl.exe -s -b $cjar -c $cjar -o NUL -w "%{http_code}" -X POST "$base/admin/login.php" -d "csrf_token=$ct&username=admin&password=admin123"
Assert-True "C1 admin session login (302)" ($cc -eq "302") "got $cc"
$cdash = ((curl.exe -s -b $cjar "$base/admin/dashboard.php") -join "`n")
$ccsrf = [regex]::Match($cdash, 'const CSRF_TOKEN = "([^"]+)"').Groups[1].Value

$dept = 'SMOKE-C1'
$currentSyId = Get-CurrentSchoolYearId
$electionDate = Get-SmokeElectionDate
& $mysql -u root voting_app -e "INSERT INTO departments (code,name,sort_order) VALUES ('$dept','Smoke C1 Faculty',9001) ON DUPLICATE KEY UPDATE name='Smoke C1 Faculty';" 2>&1 | Out-Null
Assert-True "C1 current school year fixture available" ($currentSyId -match '^[1-9]\d*$') "got '$currentSyId'"
& $mysql -u root voting_app -e "UPDATE elections SET status='closed' WHERE id IN (1,2);" 2>&1 | Out-Null
$c1OtherActive = Invoke-MysqlOut "SELECT COUNT(*) FROM elections WHERE id NOT IN (1,2) AND status IN ('scheduled','upcoming','ongoing','paused');"
Assert-True "C1 starts without unrelated active election fixtures" ($c1OtherActive -eq '0') "got $c1OtherActive"

$sourceBallots = New-SmokeElectionDayBatch 'SMOKE C1 SOURCE'
$sourcePayload = @{
    csrf_token = $ccsrf
    start_date = $electionDate
    target_school_year_id = [int]$currentSyId
    start = '1999-01-01 00:00:00'
    end = '1999-01-02 00:00:00'
    elections = $sourceBallots
}
$src1 = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $cjar $sourcePayload
Assert-True "C1 complete source election day created" (($src1.Code -eq '200') -and ($src1.Json.success -eq $true) -and (@($src1.Json.ids).Count -eq $sourceBallots.Count)) "code=$($src1.Code) got: $($src1.Text)"
$sourceIds = @($src1.Json.ids | Where-Object { $_ -match '^\d+$' -and [int]$_ -gt 0 } | ForEach-Object { [int]$_ })
$srcId = if ($sourceIds.Count -gt 0) { [string]$sourceIds[0] } else { '' }
Assert-True "C1 source id extracted" ($srcId -match '^[1-9]\d*$') "got: $($src1.Text)"
if ($srcId -match '^[1-9]\d*$') {
    $srcRow = Invoke-MysqlOut "SELECT CONCAT(status,'|',start_date,'|',end_date,'|',target_school_year_id) FROM elections WHERE id=$srcId;"
    Assert-True "C1 omitted times retain the default 8AM to 5PM window" ($srcRow -eq "scheduled|$electionDate 08:00:00|$electionDate 17:00:00|$currentSyId") "got '$srcRow'"
}
$directPayload = New-SmokeBallot 'SMOKE C1 DIRECT' 'DSG' $dept 'Direct Candidate'
$directPayload['csrf_token'] = $ccsrf
$directPayload['start_date'] = $electionDate
$directPayload['target_school_year_id'] = [int]$currentSyId
$directCreate = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $cjar $directPayload
Assert-True "C1 direct single-election creation is rejected" (($directCreate.Code -eq '400') -and ($directCreate.Text -match 'Use the election day setup')) "code=$($directCreate.Code) got: $($directCreate.Text)"

$dupPayload = @{ csrf_token = $ccsrf; duplicateOf = [int]$srcId; start_date = $electionDate; target_school_year_id = [int]$currentSyId }
$dupAuditBefore = Invoke-MysqlOut "SELECT COUNT(*) FROM activity_logs WHERE action LIKE 'Duplicated election%';"
$removedDup = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $cjar $dupPayload
Assert-True "C1 legacy whole-election duplicate payload is rejected" ($removedDup.Code -eq '400') "code=$($removedDup.Code) got: $($removedDup.Text)"
$copyCount = Invoke-MysqlOut "SELECT COUNT(*) FROM elections WHERE name='SMOKE C1 SOURCE (Copy)';"
Assert-True "C1 legacy duplicate payload creates no election" ($copyCount -eq '0') "got $copyCount"
$dupAuditAfter = Invoke-MysqlOut "SELECT COUNT(*) FROM activity_logs WHERE action LIKE 'Duplicated election%';"
Assert-True "C1 legacy duplicate payload writes no duplicate audit" ($dupAuditAfter -eq $dupAuditBefore) "before=$dupAuditBefore after=$dupAuditAfter"
$badCsrf = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $cjar @{ csrf_token='bogus'; duplicateOf=[int]$srcId; start_date=$electionDate }
Assert-True "C1 legacy duplicate payload still refuses bogus csrf" (($badCsrf.Code -eq '403') -and ($badCsrf.Text -match 'session expired')) "code=$($badCsrf.Code) got: $($badCsrf.Text)"
$stuDup = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $jar $dupPayload
Assert-True "C1 students get 401 from legacy duplicate payload" ($stuDup.Code -eq '401') "got $($stuDup.Code)"
Assert-True "C1 whole-election duplicate handler stays removed" ($adminSrc -notmatch 'function duplicateElection') "handler remains"
Assert-True "C1 election records expose no whole-election duplicate action" ($adminSrc -notmatch 'onclick="duplicateElection') "action remains"
Assert-True "C1 setup exposes unified past-election cloning" ($adminSrc -match 'Copy from past election' -and $adminSrc -match 'function applyElectionClone\(' -and $adminSrc -match 'function electionClonePickerHTML\(') "clone picker or handler missing"
$cloneHelper = [regex]::Match($adminSrc, '(?s)function clonedElectionPositions\([\s\S]*?\n\}').Value
Assert-True "C1 clone helper whitelists candidate identity and excludes ballot data" ($cloneHelper -match "name: String\(candidate\.name" -and $cloneHelper -match "photo: String\(candidate\.photo" -and $cloneHelper -match "candidate_year: String\(candidate\.candidate_year" -and $cloneHelper -match "department: String\(candidate\.department" -and $cloneHelper -match "platform: String\(candidate\.platform" -and $cloneHelper -match "party: String\(candidate\.party" -and $cloneHelper -notmatch 'vote_count') "candidate clone fields are unsafe"

foreach ($id in $sourceIds) {
    $del = Invoke-JsonRequest 'DELETE' "$base/admin/api/elections.php" $cjar @{ csrf_token=$ccsrf; id=[int]$id; confirm_delete=$true }
    Assert-True "C1 fixture $id deleted in cleanup" (($del.Code -eq '200') -and ($del.Json.success -eq $true)) "code=$($del.Code) got: $($del.Text)"
}
Remove-Item $cjar -Force -ErrorAction SilentlyContinue

# ----------------------------------------------------------------
# Section: Batch C2 - draft ballot preview (admin session, submit off)
# ----------------------------------------------------------------
$pvjar = [System.IO.Path]::GetTempFileName()
$pvh = ((curl.exe -s -c $pvjar "$base/admin/login.php") -join "`n")
$pvt = [regex]::Match($pvh, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$pvc = curl.exe -s -b $pvjar -c $pvjar -o NUL -w "%{http_code}" -X POST "$base/admin/login.php" -d "csrf_token=$pvt&username=admin&password=admin123"
Assert-True "C2 admin session login (302)" ($pvc -eq "302") "got $pvc"
$pvdash = ((curl.exe -s -b $pvjar "$base/admin/dashboard.php") -join "`n")
$pvcsrf = [regex]::Match($pvdash, 'const CSRF_TOKEN = "([^"]+)"').Groups[1].Value

$currentSyId = Get-CurrentSchoolYearId
$prevId = New-SmokeDraft 'SMOKE C2 PREVIEW' 'SMOKE-C2' 'Bob Santos' ([int]$currentSyId)
Assert-True "C2 draft fixture seeded" ($prevId -match '^[1-9]\d*$') "got '$prevId'"
if ($prevId -match '^[1-9]\d*$') {
    $pvDraft = ((curl.exe -s -b $pvjar "$base/student/dashboard.php?page=vote&election_id=$prevId&preview=1") -join "`n")
    Assert-True "C2 draft ballot previews before election day" (($pvDraft -match 'id="voteForm"') -and ($pvDraft -match 'preview-banner') -and ($pvDraft -notmatch 'not currently open')) "draft preview broken"
    Assert-True "C2 preview shows the fixture candidate" ($pvDraft -match 'Bob Santos') "roster missing"
    Assert-True "C2 submit disabled server-side in preview" ($pvDraft -match 'id="submitBtn"[^>]*disabled') "submit not disabled"
    Assert-True "C2 confirm-cast disabled too in preview" ($pvDraft -match 'id="confirmSubmitBtn"[^>]*disabled') "confirm not disabled"

    $pvNo = curl.exe -s -b $pvjar -o NUL -w "%{http_code}" "$base/student/dashboard.php?page=vote&election_id=$prevId"
    Assert-True "C2 no preview flag = no ballot for admin" ($pvNo -ne "200") "got $pvNo"
    $pvAnon = curl.exe -s -o NUL -w "%{http_code}" "$base/student/dashboard.php?page=vote&election_id=$prevId&preview=1"
    Assert-True "C2 anonymous preview refused" ($pvAnon -ne "200") "got $pvAnon"
    $pvVote = curl.exe -s -b $pvjar -o NUL -w "%{http_code}" -X POST "$base/student/vote.php" -d "election_id=$prevId"
    Assert-True "C2 preview session cannot submit votes (401)" ($pvVote -eq "401") "got $pvVote"
}

$stuEid = '2'
& $mysql -u root voting_app -e "UPDATE elections SET status='ongoing', start_date=DATE_SUB(NOW(),INTERVAL 1 DAY), end_date=DATE_ADD(NOW(),INTERVAL 7 DAY) WHERE id=2; DELETE FROM ballot_submissions WHERE user_id=(SELECT id FROM users WHERE student_id='987654321'); DELETE FROM votes WHERE user_id=(SELECT id FROM users WHERE student_id='987654321'); UPDATE users SET has_voted=0 WHERE student_id='987654321';" 2>&1 | Out-Null
$pvStu = ((curl.exe -s -b $jar "$base/student/dashboard.php?page=vote&election_id=$stuEid&preview=1") -join "`n")
Assert-True "C2 student ballot renders without the preview banner" (($pvStu -match 'id="voteForm"') -and ($pvStu -notmatch 'preview-banner')) "unexpected preview state"

$dashSrcC2 = Get-Content .\student\dashboard.php -Raw
Assert-True "C2 dashboard has preview mode" ($dashSrcC2 -match '\$isPreview') "missing"
Assert-True "C2 preview forces hasVoted off" ($dashSrcC2 -match 'isPreview \? false : userHasVotedInElection') "missing"

if ($prevId -match '^[1-9]\d*$') {
    $pvd = Invoke-JsonRequest 'DELETE' "$base/admin/api/elections.php" $pvjar @{ csrf_token=$pvcsrf; id=[int]$prevId; confirm_delete=$true }
    Assert-True "C2 draft fixture deleted in cleanup" (($pvd.Code -eq '200') -and ($pvd.Json.success -eq $true)) "code=$($pvd.Code) got: $($pvd.Text)"
}
Remove-Item $pvjar -Force -ErrorAction SilentlyContinue

# ----------------------------------------------------------------
# Section: Batch D1 - database backup tool + weekly workflow
# ----------------------------------------------------------------
# (Subprocess/missing-file paths are guarded so a RED run fails these
# assertions instead of terminating the suite on a native-command error.)
$d1Script = Test-Path .\tools\backup.ps1
Assert-True "D1 backup script exists" ($d1Script) "missing tools\backup.ps1"
Assert-True "D1 backup workflow exists" (Test-Path .\.github\workflows\db-backup.yml) "missing workflow"

# Refusal: no DATABASE_URL -> nonzero exit + a clear message, nothing dumped.
$envBackup = $env:DATABASE_URL
$env:DATABASE_URL = $null
# Child stderr lines become terminating records under the suite-wide
# $ErrorActionPreference=Stop - drop to Continue around the captures.
$oldEAP = $ErrorActionPreference
$ErrorActionPreference = 'Continue'
$refuse = if ($d1Script) { (& powershell -NoProfile -File .\tools\backup.ps1 2>&1 | Out-String) } else { 'missing script' }
$refuseCode = if ($d1Script) { $LASTEXITCODE } else { -1 }
$env:DATABASE_URL = $envBackup
$ErrorActionPreference = $oldEAP
Assert-True "D1 backup refuses without DATABASE_URL" (($refuseCode -ne 0) -and ($refuse -match 'DATABASE_URL')) "code $refuseCode out: $refuse"

# Dry-run: prints the pg_dump invocation WITHOUT the password.
$ErrorActionPreference = 'Continue'
$show = if ($d1Script) { (& powershell -NoProfile -File .\tools\backup.ps1 -ConnectionString 'postgres://backupuser:SECRETPW123@ep-example.neon.tech/neondb?sslmode=require' -ShowCommand 2>&1 | Out-String) } else { 'missing script' }
$ErrorActionPreference = $oldEAP
Assert-True "D1 show-command prints a pg_dump invocation" ($show -match 'pg_dump') "got: $show"
Assert-True "D1 show-command redacts the password" ($show -notmatch 'SECRETPW123') "password leaked!"
Assert-True "D1 show-command keeps host and db visible" ($show -match 'ep-example\.neon\.tech') "got: $show"

# Workflow + gitignore source pins.
$wfSrc = if (Test-Path .\.github\workflows\db-backup.yml) { Get-Content .\.github\workflows\db-backup.yml -Raw } else { '' }
Assert-True "D1 workflow is scheduled" ($wfSrc -match 'schedule:') "missing"
Assert-True "D1 workflow guards on the DATABASE_URL secret" ($wfSrc -match 'secrets\.DATABASE_URL') "missing"
Assert-True "D1 workflow dumps with pg_dump" ($wfSrc -match 'pg_dump') "missing"
Assert-True "D1 backups dir is gitignored" ((Get-Content .gitignore -Raw) -match '/backups/') "missing"

# ----------------------------------------------------------------
# Section: Batch D2 - health endpoint + uptime workflow
# ----------------------------------------------------------------
$d2Health = Test-Path .\public\health.php
Assert-True "D2 health endpoint exists" ($d2Health) "missing health.php"

# Live: DB up -> 200, ok/db-up JSON, nothing internal, nothing cached.
$healthCode = curl.exe -s -o NUL -w "%{http_code}" "$base/public/health.php"
$healthBody = ((curl.exe -s "$base/public/health.php") -join "`n")
Assert-True "D2 health endpoint is 200 when DB is up" ($healthCode -eq "200") "got $healthCode"
Assert-True "D2 health body reports ok" ($healthBody -match '"ok":true') "got: $healthBody"
Assert-True "D2 health body reports db up" ($healthBody -match '"db":"up"') "got: $healthBody"
Assert-True "D2 health body leaks no internals" ($healthBody -notmatch 'password|3306|root@|localhost|PDOException|voting_app') "got: $healthBody"
$healthHdr = ((curl.exe -s -D - -o NUL "$base/public/health.php") -join "`n")
Assert-True "D2 health response is not cacheable" ($healthHdr -match 'no-store') "got headers: $healthHdr"

# Source pins: 503 failure path, public probe stays stateless.
$healthSrc = if ($d2Health) { Get-Content .\public\health.php -Raw } else { '' }
Assert-True "D2 health answers 503 on failure" ($healthSrc -match '503') "missing"
Assert-True "D2 health never starts a session" ($healthSrc -notmatch 'session_start|startSecureSession') "sessions in health check"

# Workflow source pins.
$wf2Src = if (Test-Path .\.github\workflows\uptime.yml) { Get-Content .\.github\workflows\uptime.yml -Raw } else { '' }
Assert-True "D2 uptime workflow exists" (Test-Path .\.github\workflows\uptime.yml) "missing"
Assert-True "D2 uptime workflow is scheduled" ($wf2Src -match 'schedule:') "missing"
Assert-True "D2 uptime workflow guards on SITE_URL" ($wf2Src -match 'vars\.SITE_URL') "missing"
Assert-True "D2 uptime workflow probes health.php" ($wf2Src -match 'health\.php') "missing"
Assert-True "D2 uptime workflow files an issue on failure" ($wf2Src -match 'issues\.create') "missing"

# ================================================================
# Phase 2 sections: SY1 / INT1 / API1 / WF1 / RPT1
# ================================================================

# ----------------------------------------------------------------
# Section: SY1 - calendar school years + disabled archive-all
# ----------------------------------------------------------------
$syjar = [System.IO.Path]::GetTempFileName()
$syh = ((curl.exe -s -c $syjar "$base/admin/login.php") -join "`n")
$syt = [regex]::Match($syh, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$syc = curl.exe -s -b $syjar -c $syjar -o NUL -w "%{http_code}" -X POST "$base/admin/login.php" -d "csrf_token=$syt&username=admin&password=admin123"
Assert-True "SY1 admin session login (302)" ($syc -eq "302") "got $syc"
$sydash = ((curl.exe -s -b $syjar "$base/admin/dashboard.php") -join "`n")
$sycsrf = [regex]::Match($sydash, 'const CSRF_TOKEN = "([^"]+)"').Groups[1].Value
Assert-True "SY1 admin csrf token found" ($sycsrf -ne "") "not in dashboard"
& $mysql -u root voting_app -e "DELETE FROM login_attempts;" 2>&1 | Out-Null

$syGetCode = curl.exe -s -b $syjar -o NUL -w "%{http_code}" "$base/admin/api/next-school-year.php"
Assert-True "SY1 GET refused (405)" ($syGetCode -eq "405") "got $syGetCode"
$syStuCode = curl.exe -s -b $jar -o NUL -w "%{http_code}" -X POST "$base/admin/api/next-school-year.php" -d "{}"
Assert-True "SY1 student session refused (401)" ($syStuCode -eq "401") "got $syStuCode"
$syAnonCode = curl.exe -s -o NUL -w "%{http_code}" -X POST "$base/admin/api/next-school-year.php" -d "{}"
Assert-True "SY1 anonymous refused (401)" ($syAnonCode -eq "401") "got $syAnonCode"
$syBad = Invoke-JsonRequest 'POST' "$base/admin/api/next-school-year.php" $syjar @{ csrf_token='bogus' }
Assert-True "SY1 bogus csrf refused (403 body)" (($syBad.Code -eq '403') -and ($syBad.Text -match 'session expired')) "code=$($syBad.Code) got: $($syBad.Text)"

$curStartYear = (Get-ManilaNow).Year
$curLabel = "$curStartYear-$($curStartYear + 1)"
$futureBefore = Invoke-MysqlOut "SELECT COUNT(*) FROM school_years WHERE start_year=$($curStartYear + 1);"
$settingsText = ((curl.exe -s -b $syjar "$base/admin/api/settings.php") -join "")
$settingsObj = ConvertFrom-JsonSafe $settingsText
$futureAfter = Invoke-MysqlOut "SELECT COUNT(*) FROM school_years WHERE start_year=$($curStartYear + 1);"
Assert-True "SY1 settings loads" ($null -ne $settingsObj) "got: $settingsText"
Assert-True "SY1 does not auto-create the following calendar year" ($futureAfter -eq $futureBefore) "before=$futureBefore after=$futureAfter"
$activeOption = @($settingsObj.school_years) | Where-Object { $_.is_active -eq $true } | Select-Object -First 1
Assert-True "SY1 current school year follows the calendar year" (($activeOption.label -eq $curLabel) -and ([int]$activeOption.start_year -eq $curStartYear)) "got '$($activeOption.label)' want '$curLabel'"
Assert-True "SY1 current school year is the first dropdown option" ([string]$settingsObj.school_years[0].id -eq [string]$activeOption.id) "first=$($settingsObj.school_years[0].label) active=$($activeOption.label)"

& $mysql -u root voting_app -e "INSERT IGNORE INTO school_years (label,start_year,is_active,sort_order) VALUES ('SMOKE EMPTY PAST',1900,0,1900),('SMOKE EMPTY FUTURE',2100,0,2100);" 2>&1 | Out-Null
$pastYearId = Invoke-MysqlOut "SELECT id FROM school_years WHERE start_year=1900 LIMIT 1;"
$futureYearId = Invoke-MysqlOut "SELECT id FROM school_years WHERE start_year=2100 LIMIT 1;"
$pastElectionId = New-SmokeDraft 'SMOKE SY PAST ELECTION' 'SMOKE-SY' 'Past Year Candidate' ([int]$pastYearId) 'closed'
Assert-True "SY1 saved past-election fixture seeded" ($pastElectionId -match '^[1-9]\d*$') "got '$pastElectionId'"
$settingsText2 = ((curl.exe -s -b $syjar "$base/admin/api/settings.php") -join "")
$settingsObj2 = ConvertFrom-JsonSafe $settingsText2
$optionIds = @($settingsObj2.school_years | ForEach-Object { [string]$_.id } | Sort-Object)
$expectedIds = @((Invoke-MysqlOut "SELECT sy.id FROM school_years sy WHERE sy.start_year=$curStartYear OR EXISTS (SELECT 1 FROM elections e WHERE e.target_school_year_id=sy.id) ORDER BY sy.id;") -split "`r?`n" | Where-Object { $_ -ne '' } | ForEach-Object { [string]$_ } | Sort-Object)
Assert-True "SY1 dropdown includes only current and saved-election years" (($optionIds -join ',') -eq ($expectedIds -join ',')) "api[$($optionIds -join ',')] sql[$($expectedIds -join ',')]"
Assert-True "SY1 saved past year appears in the dropdown" ($optionIds -contains [string]$pastYearId) "past year $pastYearId missing"
Assert-True "SY1 empty future year stays out of the dropdown" ($optionIds -notcontains [string]$futureYearId) "empty year $futureYearId leaked"

& $mysql -u root voting_app -e "INSERT INTO school_years (label,start_year,is_active,sort_order) VALUES ('SMOKE SY MUTATION',2099,0,2099);" 2>&1 | Out-Null
$syMutationId = Invoke-MysqlOut "SELECT id FROM school_years WHERE start_year=2099;"
$syMutationBefore = Invoke-MysqlOut "SELECT id,label,start_year,is_active,sort_order,created_at FROM school_years ORDER BY id;"
$syCreateResp = Invoke-JsonRequest 'POST' "$base/admin/api/settings.php" $syjar @{ csrf_token=$sycsrf; type='school_year'; label='2098-2099'; start_year=2098; sort_order=2098 }
Assert-True "SY1 settings cannot create a client-managed school year" (($syCreateResp.Code -eq '405') -and ($syCreateResp.Text -match 'managed automatically')) "code=$($syCreateResp.Code) got: $($syCreateResp.Text)"
$syUpdateResp = Invoke-JsonRequest 'PUT' "$base/admin/api/settings.php" $syjar @{ csrf_token=$sycsrf; type='school_year'; id=[int]$syMutationId; label='SMOKE SY RELABELED'; start_year=2097; sort_order=2097 }
Assert-True "SY1 settings cannot relabel or move a school year" (($syUpdateResp.Code -eq '405') -and ($syUpdateResp.Text -match 'managed automatically')) "code=$($syUpdateResp.Code) got: $($syUpdateResp.Text)"
$syDeleteResp = Invoke-JsonRequest 'DELETE' "$base/admin/api/settings.php" $syjar @{ csrf_token=$sycsrf; type='school_year'; id=[int]$syMutationId }
Assert-True "SY1 settings cannot delete a system-managed school year" (($syDeleteResp.Code -eq '405') -and ($syDeleteResp.Text -match 'managed automatically')) "code=$($syDeleteResp.Code) got: $($syDeleteResp.Text)"
$syMutationAfter = Invoke-MysqlOut "SELECT id,label,start_year,is_active,sort_order,created_at FROM school_years ORDER BY id;"
Assert-True "SY1 rejected school-year writes leave every row unchanged" ($syMutationAfter -eq $syMutationBefore) "school years changed"

$syElec = Invoke-MysqlOut "SELECT id,status,start_date,end_date FROM elections ORDER BY id;"
$sySy = Invoke-MysqlOut "SELECT id,label,start_year,is_active,sort_order FROM school_years ORDER BY id;"
$syUsr = Invoke-MysqlOut "SELECT id,IFNULL(year_level,''),IFNULL(account_status,''),has_voted FROM users ORDER BY id;"
$syLogCount = Invoke-MysqlOut "SELECT COUNT(*) FROM activity_logs;"
$syResp = Invoke-JsonRequest 'POST' "$base/admin/api/next-school-year.php" $syjar @{ csrf_token=$sycsrf }
Assert-True "SY1 archive-all is retired with HTTP 410" (($syResp.Code -eq '410') -and ($syResp.Text -match 'no longer available')) "code=$($syResp.Code) got: $($syResp.Text)"
$syElecAfter = Invoke-MysqlOut "SELECT id,status,start_date,end_date FROM elections ORDER BY id;"
$sySyAfter = Invoke-MysqlOut "SELECT id,label,start_year,is_active,sort_order FROM school_years ORDER BY id;"
$syUsrAfter = Invoke-MysqlOut "SELECT id,IFNULL(year_level,''),IFNULL(account_status,''),has_voted FROM users ORDER BY id;"
$syLogAfter = Invoke-MysqlOut "SELECT COUNT(*) FROM activity_logs;"
Assert-True "SY1 retired endpoint leaves every election unchanged" ($syElecAfter -eq $syElec) "elections changed"
Assert-True "SY1 retired endpoint leaves school years unchanged" ($sySyAfter -eq $sySy) "school years changed"
Assert-True "SY1 retired endpoint leaves users unchanged" ($syUsrAfter -eq $syUsr) "users changed"
Assert-True "SY1 retired endpoint writes no audit line" ($syLogAfter -eq $syLogCount) "before=$syLogCount after=$syLogAfter"

if ($pastElectionId -match '^[1-9]\d*$') {
    $pastPos = Invoke-MysqlOut "SELECT IFNULL(GROUP_CONCAT(position_id),'') FROM election_positions WHERE election_id=$pastElectionId;"
    if ($pastPos -match '^\d+(,\d+)*$') { & $mysql -u root voting_app -e "DELETE FROM positions WHERE id IN ($pastPos);" 2>&1 | Out-Null }
    & $mysql -u root voting_app -e "DELETE FROM elections WHERE id=$pastElectionId;" 2>&1 | Out-Null
}
Remove-Item $syjar -Force -ErrorAction SilentlyContinue

# ----------------------------------------------------------------
# Section: INT1 - data-integrity invariants (read-only)
# ----------------------------------------------------------------
# Structural rules the whole vote/report pipeline assumes. All are
# evaluated straight against the DB, so a schema or cascade regression
# fails here even when every HTTP assertion still passes.
$iOrph = Invoke-MysqlOut "SELECT COUNT(*) FROM votes v LEFT JOIN candidates c ON c.id = v.candidate_id WHERE c.id IS NULL;"
Assert-True "INT1 no votes orphaned from candidates" ($iOrph -eq '0') "got $iOrph"
$iPosMis = Invoke-MysqlOut "SELECT COUNT(*) FROM votes v JOIN candidates c ON c.id = v.candidate_id WHERE v.position_id <> c.position_id;"
Assert-True "INT1 vote position matches its candidate's position" ($iPosMis -eq '0') "got $iPosMis"
$iEp = Invoke-MysqlOut "SELECT COUNT(*) FROM election_positions ep LEFT JOIN elections e ON e.id = ep.election_id WHERE e.id IS NULL;"
Assert-True "INT1 no election_positions orphaned from elections" ($iEp -eq '0') "got $iEp"
$iCu = Invoke-MysqlOut "SELECT COUNT(*) FROM candidates c LEFT JOIN election_positions ep ON ep.position_id = c.position_id WHERE ep.position_id IS NULL;"
Assert-True "INT1 every candidate is linked to an election" ($iCu -eq '0') "got $iCu"
$iShared = Invoke-MysqlOut "SELECT COUNT(*) FROM (SELECT position_id FROM election_positions GROUP BY position_id HAVING COUNT(*) > 1) t;"
Assert-True "INT1 no position shared across elections" ($iShared -eq '0') "got $iShared"
$iSharedC = Invoke-MysqlOut "SELECT COUNT(*) FROM (SELECT c.id FROM candidates c JOIN election_positions ep ON ep.position_id = c.position_id GROUP BY c.id HAVING COUNT(*) > 1) t;"
Assert-True "INT1 no candidate reachable from two elections" ($iSharedC -eq '0') "got $iSharedC"
$iWin = Invoke-MysqlOut "SELECT COUNT(*) FROM election_positions ep WHERE ep.winner_count < 1 OR ep.winner_count > (SELECT COUNT(*) FROM candidates c WHERE c.position_id = ep.position_id);"
Assert-True "INT1 winner_count within candidate count" ($iWin -eq '0') "got $iWin"
$iJoin = Invoke-MysqlOut "SELECT (SELECT COUNT(*) FROM votes) - (SELECT COUNT(*) FROM votes v JOIN election_positions ep ON ep.position_id = v.position_id);"
Assert-True "INT1 vote->election join covers every vote" ($iJoin -eq '0') "got $iJoin"
$iLock = Invoke-MysqlOut "SELECT COUNT(*) FROM ballot_submissions bs LEFT JOIN elections e ON e.id = bs.election_id LEFT JOIN users u ON u.id = bs.user_id WHERE e.id IS NULL OR u.id IS NULL;"
Assert-True "INT1 ballot locks reference live rows" ($iLock -eq '0') "got $iLock"
$iDup = Invoke-MysqlOut "SELECT COUNT(*) FROM (SELECT user_id, election_id FROM ballot_submissions GROUP BY user_id, election_id HAVING COUNT(*) > 1) t;"
Assert-True "INT1 no duplicate ballot locks" ($iDup -eq '0') "got $iDup"
$iSy = Invoke-MysqlOut "SELECT COUNT(*) FROM school_years WHERE is_active = 1;"
Assert-True "INT1 exactly one active school year" ($iSy -eq '1') "got $iSy"

# ----------------------------------------------------------------
# Section: API1 - admin API numbers must match the database
# ----------------------------------------------------------------
$apijar = [System.IO.Path]::GetTempFileName()
$apih = ((curl.exe -s -c $apijar "$base/admin/login.php") -join "`n")
$apit = [regex]::Match($apih, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$apic = curl.exe -s -b $apijar -c $apijar -o NUL -w "%{http_code}" -X POST "$base/admin/login.php" -d "csrf_token=$apit&username=admin&password=admin123"
Assert-True "API1 admin session login (302)" ($apic -eq "302") "got $apic"
$apidash = ((curl.exe -s -b $apijar "$base/admin/dashboard.php") -join "`n")
$apiCsrf = [regex]::Match($apidash, 'const CSRF_TOKEN = "([^"]+)"').Groups[1].Value
Assert-True "API1 admin csrf token found" ($apiCsrf -ne "") "not in dashboard"

# Election detail: vote_count / ballots / eligible / turnout must all be
# reproducible from raw SQL (same rows, same rounding as PHP round()).
foreach ($eid in @(1, 2)) {
    $gTxt = ((curl.exe -s -b $apijar "$base/admin/api/elections.php?id=$eid") -join "")
    $gObj = ConvertFrom-JsonSafe $gTxt
    Assert-True "API1 election $eid detail loads" (($null -ne $gObj) -and ("$gTxt" -match '"vote_count"')) "got: $gTxt"
    if ($null -eq $gObj) { continue }
    $eType = Invoke-MysqlOut "SELECT type FROM elections WHERE id=$eid;"
    $eDept = Invoke-MysqlOut "SELECT IFNULL(department,'') FROM elections WHERE id=$eid;"
    $expVotes = Invoke-MysqlOut "SELECT COUNT(*) FROM votes v JOIN election_positions ep ON ep.position_id = v.position_id WHERE ep.election_id=$eid;"
    $expBallots = Invoke-MysqlOut "SELECT COUNT(DISTINCT user_id) FROM ballot_submissions WHERE election_id=$eid;"
    if ($eType -eq 'DSG' -and $eDept -ne '') {
        $expElig = Invoke-MysqlOut "SELECT COUNT(*) FROM users WHERE registration_status = 'active' AND account_status NOT IN ('dropped','graduated') AND department = '$eDept';"
    } else {
        $expElig = Invoke-MysqlOut "SELECT COUNT(*) FROM users WHERE registration_status = 'active' AND account_status NOT IN ('dropped','graduated');"
    }
    $okSql = ($expVotes -match '^\d+$') -and ($expBallots -match '^\d+$') -and ($expElig -match '^\d+$')
    Assert-True "API1 election $eid SQL ground truth computed" $okSql "votes=$expVotes ballots=$expBallots elig=$expElig"
    if (-not $okSql) { continue }
    $expPct = 0.0
    if ([int]$expElig -gt 0) { $expPct = [math]::Round(([int]$expBallots / [int]$expElig) * 100, 1, [MidpointRounding]::AwayFromZero) }
    Assert-True "API1 election $eid vote_count matches SQL" ([int]$gObj.vote_count -eq [int]$expVotes) "api=$($gObj.vote_count) sql=$expVotes"
    Assert-True "API1 election $eid ballots_cast matches SQL" ([int]$gObj.ballots_cast -eq [int]$expBallots) "api=$($gObj.ballots_cast) sql=$expBallots"
    Assert-True "API1 election $eid eligible_voters matches SQL" ([int]$gObj.eligible_voters -eq [int]$expElig) "api=$($gObj.eligible_voters) sql=$expElig"
    Assert-True "API1 election $eid turnout_pct matches round(x,1)" ([double]$gObj.turnout_pct -eq [double]$expPct) "api=$($gObj.turnout_pct) want=$expPct"
}

# List endpoint: ids and statuses straight from the DB.
$apiListTxt = ((curl.exe -s -b $apijar "$base/admin/api/elections.php") -join "")
$apiList = ConvertFrom-JsonSafe $apiListTxt
$expElec = Invoke-MysqlOut "SELECT CONCAT(id,'|',status) FROM elections ORDER BY id;"
$expList = @(($expElec -split "`r?`n") | Where-Object { $_ -ne '' })
$gotList = @()
if ($null -ne $apiList) { $gotList = @($apiList | Sort-Object { [int]$_.id } | ForEach-Object { "$([int]$_.id)|$($_.status)" }) }
Assert-True "API1 elections list count matches DB" ($gotList.Count -eq $expList.Count) "api=$($gotList.Count) db=$($expList.Count)"
Assert-True "API1 elections list statuses match DB" (($gotList -join "`n") -eq ($expList -join "`n")) "api[$($gotList -join ' ; ')] db[$($expList -join ' ; ')]"

# Students: count + the fixture student's lock map from ballot_submissions.
$stuTxt = ((curl.exe -s -b $apijar "$base/admin/api/students.php") -join "")
$stuObj = ConvertFrom-JsonSafe $stuTxt
$expStuN = (Invoke-MysqlOut "SELECT COUNT(*) FROM users;") -as [int]
Assert-True "API1 students list loads as array" (($null -ne $stuObj) -and ("$stuTxt".Trim().StartsWith('['))) "got: $stuTxt"
Assert-True "API1 students count matches DB" (@($stuObj).Count -eq $expStuN) "api=$(@($stuObj).Count) db=$expStuN"
$expLocks = Invoke-MysqlOut "SELECT election_id FROM ballot_submissions WHERE user_id = (SELECT id FROM users WHERE student_id = '987654321') ORDER BY election_id;"
$expLocksStr = (@(($expLocks -split "`r?`n") | Where-Object { $_ -ne '' }) | ForEach-Object { [int]$_ }) -join ','
$fixRow = @($stuObj) | Where-Object { $_.student_id -eq '987654321' } | Select-Object -First 1
$gotLocksStr = (@($fixRow.voted_election_ids) | ForEach-Object { [int]$_ }) -join ','
Assert-True "API1 fixture student voted_election_ids matches DB" ($gotLocksStr -eq $expLocksStr) "api[$gotLocksStr] db[$expLocksStr]"

# Admins: count matches, no credential material leaves the endpoint.
$admTxt = ((curl.exe -s -b $apijar "$base/admin/api/admins.php") -join "")
$admObj = ConvertFrom-JsonSafe $admTxt
$expAdmN = (Invoke-MysqlOut "SELECT COUNT(*) FROM admins;") -as [int]
Assert-True "API1 admins list loads as array" (($null -ne $admObj) -and ("$admTxt".Trim().StartsWith('['))) "got: $admTxt"
Assert-True "API1 admins count matches DB" (@($admObj).Count -eq $expAdmN) "api=$(@($admObj).Count) db=$expAdmN"
Assert-True "API1 admins payload leaks no password field" ($admTxt -notmatch '"password"') "hash leaked"
Assert-True "API1 admins rows carry is_me" (([regex]::Matches($admTxt, '"is_me"')).Count -eq @($admObj).Count) "is_me badge missing on some rows"

# Logs: array shape, server-side cap, newest first, limit param honored.
$logTxt = ((curl.exe -s -b $apijar "$base/admin/api/logs.php") -join "")
$logObj = ConvertFrom-JsonSafe $logTxt
$logArr = @($logObj)
Assert-True "API1 logs list loads as array" (($null -ne $logObj) -and ("$logTxt".Trim().StartsWith('['))) "got: $logTxt"
Assert-True "API1 logs capped at 200 rows" ($logArr.Count -le 200) "got $($logArr.Count)"
Assert-True "API1 log rows expose id/user/action/time" (($logTxt -match '"admin_username"') -and ($logTxt -match '"created_at"')) "shape missing"
if ($logArr.Count -ge 2) {
    Assert-True "API1 logs newest first" ([string]$logArr[0].created_at -ge [string]$logArr[$logArr.Count - 1].created_at) "$($logArr[0].created_at) vs $($logArr[$logArr.Count - 1].created_at)"
}
if ($logArr.Count -ge 1) {
    $logTxt5 = ((curl.exe -s -b $apijar "$base/admin/api/logs.php?limit=5") -join "")
    $logObj5 = ConvertFrom-JsonSafe $logTxt5
    Assert-True "API1 logs limit=5 honored" (@($logObj5).Count -le 5) "got $(@($logObj5).Count)"
    $logTxtNeg = ((curl.exe -s -b $apijar "$base/admin/api/logs.php?limit=-5") -join "")
    $logObjNeg = ConvertFrom-JsonSafe $logTxtNeg
    Assert-True "API1 logs negative limit clamps to 1" (@($logObjNeg).Count -eq 1) "got $(@($logObjNeg).Count)"
}

# Settings: school years + the stored SSG logo served back verbatim.
$setTxt = ((curl.exe -s -b $apijar "$base/admin/api/settings.php") -join "")
$setObj = ConvertFrom-JsonSafe $setTxt
Assert-True "API1 settings loads" (($null -ne $setObj) -and ($null -ne $setObj.departments)) "got: $setTxt"
$curStartYear = (Get-ManilaNow).Year
$expSyIds = @((Invoke-MysqlOut "SELECT sy.id FROM school_years sy WHERE sy.start_year=$curStartYear OR EXISTS (SELECT 1 FROM elections e WHERE e.target_school_year_id=sy.id) ORDER BY sy.id;") -split "`r?`n" | Where-Object { $_ -ne '' } | ForEach-Object { [string]$_ } | Sort-Object)
$gotSyIds = @($setObj.school_years | ForEach-Object { [string]$_.id } | Sort-Object)
Assert-True "API1 settings school_years match current plus saved-election years" (($gotSyIds -join ',') -eq ($expSyIds -join ',')) "api[$($gotSyIds -join ',')] db[$($expSyIds -join ',')]"
$expLogo = Invoke-MysqlOut "SELECT IFNULL((SELECT setting_value FROM site_settings WHERE setting_key = 'ssg_logo'), '@@NULL@@');"
$apiLogo = if ($null -eq $setObj.site_settings.ssg_logo -or [string]$setObj.site_settings.ssg_logo -eq '') { '@@NULL@@' } else { [string]$setObj.site_settings.ssg_logo }
Assert-True "API1 settings serves the stored ssg_logo" ($apiLogo -eq $expLogo) "api[$($apiLogo.Substring(0, [Math]::Min(40, $apiLogo.Length)))] db[$($expLogo.Substring(0, [Math]::Min(40, $expLogo.Length)))]"

# Auth / csrf guards on sibling endpoints.
$apiStuCode = curl.exe -s -b $jar -o NUL -w "%{http_code}" "$base/admin/api/elections.php"
Assert-True "API1 student session refused (401)" ($apiStuCode -eq "401") "got $apiStuCode"
$setBadFile = [System.IO.Path]::GetTempFileName()
[System.IO.File]::WriteAllText($setBadFile, '{ "csrf_token": "bogus" }')
$setBadBody = ((curl.exe -s -b $apijar -X POST "$base/admin/api/settings.php" --data-binary "@$setBadFile") -join "")
Assert-True "API1 settings write refuses bogus csrf (403 body)" ($setBadBody -match 'session expired') "got: $setBadBody"
Remove-Item $setBadFile -Force -ErrorAction SilentlyContinue

# ----------------------------------------------------------------
# Section: ACT1 - preloaded student activation and bounded roster import
# ----------------------------------------------------------------
$actjar = [System.IO.Path]::GetTempFileName()
$acth = ((curl.exe -s -c $actjar "$base/student/register.php") -join "`n")
$actcsrf = [regex]::Match($acth, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
Assert-True "ACT1 registration form yields csrf token" ($actcsrf -ne "") "not found"
& $mysql -u root voting_app -e "DELETE FROM login_attempts WHERE identifier LIKE 'register:%';" 2>&1 | Out-Null

$actProgram = Invoke-MysqlOut "SELECT CONCAT(p.id,'|',d.code,'|',p.name) FROM programs p JOIN departments d ON d.id=p.department_id ORDER BY p.id LIMIT 1;"
$actProgramParts = $actProgram -split '\|'
Assert-True "ACT1 program and faculty fixture available" ($actProgramParts.Count -eq 3 -and $actProgramParts[0] -match '^\d+$') "got '$actProgram'"
if ($actProgramParts.Count -ne 3) { throw 'Could not resolve the activation program fixture.' }
$actProgramId = [int]$actProgramParts[0]
$actDepartment = $actProgramParts[1]
$actProgramName = $actProgramParts[2]
$actDepartmentSql = $actDepartment.Replace("'", "''")
$actSyId = Get-CurrentSchoolYearId
$actSyLabel = Invoke-MysqlOut "SELECT label FROM school_years WHERE id=$actSyId;"
$actLevels = @((Invoke-MysqlOut "SELECT name FROM year_levels ORDER BY sort_order,name;") -split "`r?`n" | Where-Object { $_ -ne '' })
Assert-True "ACT1 current school year fixture available" ($actSyId -match '^[1-9]\d*$' -and $actSyLabel -ne '') "id='$actSyId' label='$actSyLabel'"
Assert-True "ACT1 three year levels available for activation and import testing" ($actLevels.Count -ge 3) "got $($actLevels.Count)"
if ($actLevels.Count -lt 3) { throw 'Activation and import fixtures need three configured year levels.' }
$actOriginalLevel = $actLevels[0]
$actOverrideLevel = $actLevels[1]

& $mysql -u root voting_app -e @"
INSERT INTO users (student_id,name,department,program_id,school_year_id,year_level,password,registration_status,account_status,password_reset_pending,has_voted)
VALUES
('900000001','SMOKE Activation Same Level','$actDepartmentSql',$actProgramId,$actSyId,'$actOriginalLevel',NULL,'unregistered','normal',1,0),
('900000002','SMOKE Activation Override','$actDepartmentSql',$actProgramId,$actSyId,'$actOriginalLevel',NULL,'unregistered','normal',1,0);
"@ 2>&1 | Out-Null
$actSeedCount = Invoke-MysqlOut "SELECT COUNT(*) FROM users WHERE student_id IN ('900000001','900000002');"
Assert-True "ACT1 preloaded activation fixtures seeded" ($actSeedCount -eq '2') "got $actSeedCount"

$actOngoingId = New-SmokeDraft 'SMOKE ACTIVATION ONGOING' $actDepartment 'SMOKE Activation Ongoing Candidate' ([int]$actSyId) 'ongoing'
& $mysql -u root voting_app -e "UPDATE elections SET start_date=DATE_SUB(NOW(),INTERVAL 1 DAY), end_date=DATE_ADD(NOW(),INTERVAL 1 DAY) WHERE id=$actOngoingId;" 2>&1 | Out-Null
$actOngoingStatus = Invoke-MysqlOut "SELECT status FROM elections WHERE id=$actOngoingId;"
Assert-True "ACT1 activation runs with an ongoing election fixture" ($actOngoingStatus -eq 'ongoing') "got '$actOngoingStatus'"

$actBadCsrf = Invoke-FormRequest "$base/student/register.php" $actjar @{ csrf_token='bogus'; action='lookup'; student_id='900000009' }
Assert-True "ACT1 registration refuses a bogus csrf token" (($actBadCsrf.Code -eq '200') -and ($actBadCsrf.Text -match 'Session expired')) "code=$($actBadCsrf.Code)"
$actUnknown = Invoke-FormRequest "$base/student/register.php" $actjar @{ csrf_token=$actcsrf; action='lookup'; student_id='900000009' }
Assert-True "ACT1 unknown ID is rejected without creating an account" (($actUnknown.Code -eq '200') -and ($actUnknown.Text -match 'could not find an unregistered record')) "code=$($actUnknown.Code)"
$actUnknownCount = Invoke-MysqlOut "SELECT COUNT(*) FROM users WHERE student_id='900000009';"
Assert-True "ACT1 unknown ID leaves no student row" ($actUnknownCount -eq '0') "got $actUnknownCount"

$actLookup = Invoke-FormRequest "$base/student/register.php" $actjar @{ csrf_token=$actcsrf; action='lookup'; student_id='900000001' }
Assert-True "ACT1 valid ID reveals the official student record" (($actLookup.Code -eq '200') -and ($actLookup.Text -match 'SMOKE Activation Same Level') -and ($actLookup.Text -match [regex]::Escape($actProgramName)) -and ($actLookup.Text -match [regex]::Escape($actSyLabel)) -and ($actLookup.Text -match 'readonly')) "official details missing"
Assert-True "ACT1 official identity fields are read-only" (([regex]::Matches($actLookup.Text, 'aria-readonly="true"')).Count -eq 4) "readonly field count mismatch"

$actUnconfirmed = Invoke-FormRequest "$base/student/register.php" $actjar @{ csrf_token=$actcsrf; action='activate'; student_id='900000002'; year_level=$actOverrideLevel; password='StrongPass2'; confirm_password='StrongPass2'; confirm_year_level='0' }
Assert-True "ACT1 unconfirmed year-level override is rejected" (($actUnconfirmed.Code -eq '200') -and ($actUnconfirmed.Text -match 'confirm the year level change')) "code=$($actUnconfirmed.Code)"
$actUnconfirmedRow = Invoke-MysqlOut "SELECT CONCAT(registration_status,'|',password_reset_pending,'|',year_level,'|',account_status,'|',IF(password IS NULL,1,0)) FROM users WHERE student_id='900000002';"
Assert-True "ACT1 rejected override leaves the preloaded record unchanged" ($actUnconfirmedRow -eq "unregistered|1|$actOriginalLevel|normal|1") "row='$actUnconfirmedRow'"

$actConfirmed = Invoke-FormRequest "$base/student/register.php" $actjar @{ csrf_token=$actcsrf; action='activate'; student_id='900000002'; year_level=$actOverrideLevel; password='StrongPass2'; confirm_password='StrongPass2'; confirm_year_level='1' }
Assert-True "ACT1 confirmed override activates during an ongoing election" (($actConfirmed.Code -eq '200') -and ($actConfirmed.Text -match 'Account activated')) "code=$($actConfirmed.Code)"
$actConfirmedRow = Invoke-MysqlOut "SELECT CONCAT(registration_status,'|',password_reset_pending,'|',year_level,'|',account_status,'|',IF(password IS NULL,1,0),'|',IF(password='StrongPass2',1,0)) FROM users WHERE student_id='900000002';"
Assert-True "ACT1 confirmed override persists as repeating with a hashed password" ($actConfirmedRow -eq "active|0|$actOverrideLevel|repeating|0|0") "row='$actConfirmedRow'"
$actOngoingAfter = Invoke-MysqlOut "SELECT status FROM elections WHERE id=$actOngoingId;"
Assert-True "ACT1 activation does not alter the ongoing election" ($actOngoingAfter -eq 'ongoing') "got '$actOngoingAfter'"
if ($actOngoingId -match '^[1-9]\d*$') {
    $actOngoingPositions = Invoke-MysqlOut "SELECT IFNULL(GROUP_CONCAT(position_id),'') FROM election_positions WHERE election_id=$actOngoingId;"
    if ($actOngoingPositions -match '^\d+(,\d+)*$') { & $mysql -u root voting_app -e "DELETE FROM positions WHERE id IN ($actOngoingPositions);" 2>&1 | Out-Null }
    & $mysql -u root voting_app -e "DELETE FROM elections WHERE id=$actOngoingId;" 2>&1 | Out-Null
}
$actOngoingCleanup = Invoke-MysqlOut "SELECT COUNT(*) FROM elections WHERE id=$actOngoingId;"
Assert-True "ACT1 temporary ongoing election is removed before later workflow tests" ($actOngoingCleanup -eq '0') "got $actOngoingCleanup"

$actSameLevel = Invoke-FormRequest "$base/student/register.php" $actjar @{ csrf_token=$actcsrf; action='activate'; student_id='900000001'; year_level=$actOriginalLevel; password='StrongPass1'; confirm_password='StrongPass1'; confirm_year_level='0' }
Assert-True "ACT1 same-level activation succeeds" (($actSameLevel.Code -eq '200') -and ($actSameLevel.Text -match 'Account activated')) "code=$($actSameLevel.Code)"
$actSameLevelRow = Invoke-MysqlOut "SELECT CONCAT(registration_status,'|',password_reset_pending,'|',year_level,'|',account_status,'|',IF(password IS NULL,1,0),'|',IF(password='StrongPass1',1,0)) FROM users WHERE student_id='900000001';"
Assert-True "ACT1 same-level activation clears reset state without changing lifecycle" ($actSameLevelRow -eq "active|0|$actOriginalLevel|normal|0|0") "row='$actSameLevelRow'"

$actLoginJar1 = [System.IO.Path]::GetTempFileName()
$actLoginHtml1 = ((curl.exe -s -c $actLoginJar1 "$base/student/login.php") -join "`n")
$actLoginCsrf1 = [regex]::Match($actLoginHtml1, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$actLogin1 = Invoke-FormRequest "$base/student/login.php" $actLoginJar1 @{ csrf_token=$actLoginCsrf1; student_id='900000001'; password='StrongPass1' }
Assert-True "ACT1 activated password authenticates through the real login endpoint" ($actLogin1.Code -eq '302') "got $($actLogin1.Code)"
$actLoginJar2 = [System.IO.Path]::GetTempFileName()
$actLoginHtml2 = ((curl.exe -s -c $actLoginJar2 "$base/student/login.php") -join "`n")
$actLoginCsrf2 = [regex]::Match($actLoginHtml2, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$actLogin2 = Invoke-FormRequest "$base/student/login.php" $actLoginJar2 @{ csrf_token=$actLoginCsrf2; student_id='900000002'; password='StrongPass2' }
Assert-True "ACT1 override account authenticates without recomputing its level" ($actLogin2.Code -eq '302') "got $($actLogin2.Code)"

& $mysql -u root voting_app -e "DELETE FROM login_attempts WHERE identifier LIKE 'register:%';" 2>&1 | Out-Null
$actActiveLookup = Invoke-FormRequest "$base/student/register.php" $actjar @{ csrf_token=$actcsrf; action='lookup'; student_id='900000001' }
Assert-True "ACT1 an activated account cannot be claimed again" (($actActiveLookup.Code -eq '200') -and ($actActiveLookup.Text -match 'already activated')) "code=$($actActiveLookup.Code)"
& $mysql -u root voting_app -e "DELETE FROM login_attempts WHERE identifier LIKE 'register:%';" 2>&1 | Out-Null
$actRateBody = ''
for ($actAttempt = 1; $actAttempt -le 6; $actAttempt++) {
    $actRate = Invoke-FormRequest "$base/student/register.php" $actjar @{ csrf_token=$actcsrf; action='lookup'; student_id='900000009' }
    $actRateBody = $actRate.Text
}
Assert-True "ACT1 registration lookup keeps its five-attempt rate limit" ($actRateBody -match 'Too many attempts') "last response did not rate-limit"

$actOtherDepartment = Invoke-MysqlOut "SELECT code FROM departments WHERE code <> '$actDepartmentSql' ORDER BY id LIMIT 1;"
$importRows = @(
    @{ student_id='900000003'; fullName='SMOKE Imported Normal'; department=$actDepartment; programId=$actProgramId; schoolYearId=[int]$actSyId; yearLevel=''; email='smoke-normal@example.test'; accountStatus='normal' },
    @{ student_id='900000004'; fullName='SMOKE Imported Repeater'; department=$actDepartment; programId=$actProgramId; schoolYearId=[int]$actSyId; yearLevel=$actLevels[2]; email=''; accountStatus='repeating' },
    @{ student_id='900000004'; fullName='SMOKE Duplicate In File'; department=$actDepartment; programId=$actProgramId; schoolYearId=[int]$actSyId; yearLevel=$actLevels[2]; email=''; accountStatus='repeating' },
    @{ student_id='900000001'; fullName='SMOKE Existing Must Not Change'; department=$actDepartment; programId=$actProgramId; schoolYearId=[int]$actSyId; yearLevel=''; email='changed@example.test'; accountStatus='normal' },
    @{ student_id='900000005'; fullName='SMOKE Bad Email'; department=$actDepartment; programId=$actProgramId; schoolYearId=[int]$actSyId; yearLevel=''; email='not-an-email'; accountStatus='normal' },
    @{ student_id='900000006'; fullName='SMOKE Wrong Program'; department=$actOtherDepartment; programId=$actProgramId; schoolYearId=[int]$actSyId; yearLevel=''; email=''; accountStatus='normal' },
    @{ student_id='123'; fullName='SMOKE Bad ID'; department=$actDepartment; programId=$actProgramId; schoolYearId=[int]$actSyId; yearLevel=''; email=''; accountStatus='normal' },
    @{ student_id='900000008'; fullName='SMOKE Missing Repeater Level'; department=$actDepartment; programId=$actProgramId; schoolYearId=[int]$actSyId; yearLevel=''; email=''; accountStatus='repeating' }
)
$actExistingSnap = Invoke-MysqlOut "SELECT CONCAT(name,'|',department,'|',program_id,'|',school_year_id,'|',year_level,'|',registration_status,'|',account_status,'|',IFNULL(password,'@@NULL@@'),'|',password_reset_pending) FROM users WHERE student_id='900000001';"

$importAnonJar = [System.IO.Path]::GetTempFileName()
$importAnon = Invoke-JsonRequest 'POST' "$base/admin/api/students.php" $importAnonJar @{ bulkImport=$true; rows=$importRows }
Assert-True "ACT1 bulk import requires an admin session" ($importAnon.Code -eq '401') "got $($importAnon.Code)"
$importBadCsrf = Invoke-JsonRequest 'POST' "$base/admin/api/students.php" $apijar @{ csrf_token='bogus'; bulkImport=$true; rows=$importRows }
Assert-True "ACT1 bulk import refuses a bogus csrf token" (($importBadCsrf.Code -eq '403') -and ($importBadCsrf.Text -match 'session expired')) "code=$($importBadCsrf.Code) got: $($importBadCsrf.Text)"
$tooManyImportRows = @(1..2001 | ForEach-Object { @{ student_id='900000010'; fullName='SMOKE Row Cap'; department=$actDepartment; programId=$actProgramId; schoolYearId=[int]$actSyId; yearLevel=''; email=''; accountStatus='normal' } })
$importTooMany = Invoke-JsonRequest 'POST' "$base/admin/api/students.php" $apijar @{ csrf_token=$apiCsrf; bulkImport=$true; rows=$tooManyImportRows }
Assert-True "ACT1 bulk import enforces the 2,000-row server cap" (($importTooMany.Code -eq '400') -and ($importTooMany.Text -match '2,000 student rows')) "code=$($importTooMany.Code) got: $($importTooMany.Text)"
$importCapCount = Invoke-MysqlOut "SELECT COUNT(*) FROM users WHERE student_id='900000010';"
Assert-True "ACT1 an over-limit import writes no students" ($importCapCount -eq '0') "got $importCapCount"

$importResp = Invoke-JsonRequest 'POST' "$base/admin/api/students.php" $apijar @{ csrf_token=$apiCsrf; bulkImport=$true; rows=$importRows }
Assert-True "ACT1 bulk import keeps valid unique rows and skips invalid rows" (($importResp.Code -eq '200') -and ($importResp.Json.success -eq $true) -and ([int]$importResp.Json.imported -eq 2) -and ([int]$importResp.Json.skipped_count -eq 6)) "code=$($importResp.Code) got: $($importResp.Text)"
$importSkippedRows = (@($importResp.Json.skipped | ForEach-Object { [int]$_.row } | Sort-Object) -join ',')
Assert-True "ACT1 skipped rows retain their spreadsheet row numbers" ($importSkippedRows -eq '4,5,6,7,8,9') "got '$importSkippedRows'"
$importDuplicate = @($importResp.Json.skipped | Where-Object { $_.row -eq 4 -and $_.error -match 'already exists' })
Assert-True "ACT1 duplicate and existing IDs are reported without overwrite" ($importDuplicate.Count -eq 1) "duplicate reason missing"
$actExistingNow = Invoke-MysqlOut "SELECT CONCAT(name,'|',department,'|',program_id,'|',school_year_id,'|',year_level,'|',registration_status,'|',account_status,'|',IFNULL(password,'@@NULL@@'),'|',password_reset_pending) FROM users WHERE student_id='900000001';"
Assert-True "ACT1 existing student remains byte-identical after import" ($actExistingNow -eq $actExistingSnap) "existing record changed"
$importedRows = (Invoke-MysqlOut "SELECT CONCAT(student_id,'|',registration_status,'|',IFNULL(password,'@@NULL@@'),'|',year_level,'|',account_status) FROM users WHERE student_id IN ('900000003','900000004') ORDER BY student_id;") -replace "`r", ''
$importedExpected = "900000003|unregistered|@@NULL@@|$actOriginalLevel|normal`n900000004|unregistered|@@NULL@@|$($actLevels[2])|repeating"
Assert-True "ACT1 imported accounts are unregistered and passwordless" ($importedRows -eq $importedExpected) "rows='$importedRows'"
$importInvalidCount = Invoke-MysqlOut "SELECT COUNT(*) FROM users WHERE student_id IN ('900000005','900000006','900000007','900000008','900000009','900000010');"
Assert-True "ACT1 invalid, duplicate, unknown, and capped rows create no users" ($importInvalidCount -eq '0') "got $importInvalidCount"

Remove-Item $actjar,$actLoginJar1,$actLoginJar2,$importAnonJar -Force -ErrorAction SilentlyContinue

# ----------------------------------------------------------------
# Section: WF1 - shared election day, guards, adoption, and locked lifecycle
# ----------------------------------------------------------------
$wfjar = [System.IO.Path]::GetTempFileName()
$wfh = ((curl.exe -s -c $wfjar "$base/admin/login.php") -join "`n")
$wft = [regex]::Match($wfh, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
$wfc = curl.exe -s -b $wfjar -c $wfjar -o NUL -w "%{http_code}" -X POST "$base/admin/login.php" -d "csrf_token=$wft&username=admin&password=admin123"
Assert-True "WF1 admin session login (302)" ($wfc -eq "302") "got $wfc"
$wfdash = ((curl.exe -s -b $wfjar "$base/admin/dashboard.php") -join "`n")
$wfcsrf = [regex]::Match($wfdash, 'const CSRF_TOKEN = "([^"]+)"').Groups[1].Value
Assert-True "WF1 admin csrf token found" ($wfcsrf -ne "") "not in dashboard"
& $mysql -u root voting_app -e "DELETE FROM login_attempts WHERE identifier LIKE 'admin_write:%';" 2>&1 | Out-Null

$currentSyId = Get-CurrentSchoolYearId
$electionDate = Get-SmokeElectionDate
Assert-True "WF1 current school year fixture available" ($currentSyId -match '^[1-9]\d*$') "got '$currentSyId'"
$wfDepts = @('SMOKE-WF-A','SMOKE-WF-B','SMOKE-WF-LOCK','SMOKE-WF-P','SMOKE-WF-D','SMOKE-WF-E','SMOKE-WF-X','SMOKE-WF-LOCKPUT','SMOKE-WF-LOCKADOPT')
foreach ($code in $wfDepts) {
    & $mysql -u root voting_app -e "INSERT INTO departments (code,name,sort_order) VALUES ('$code','$code Faculty',9003) ON DUPLICATE KEY UPDATE name='$code Faculty';" 2>&1 | Out-Null
}

# Earlier voting-flow fixtures deliberately open elections 1-2; close them for batch isolation.
& $mysql -u root voting_app -e "UPDATE elections SET status='closed' WHERE id IN (1,2);" 2>&1 | Out-Null
$activePreflight = Invoke-MysqlOut "SELECT CONCAT(id,'|',name,'|',status) FROM elections WHERE status IN ('scheduled','ongoing','paused','upcoming') ORDER BY id;"
Assert-True "WF1 starts without active election fixtures" ($activePreflight -eq '') "got '$activePreflight'"
$lockedId = New-SmokeDraft 'SMOKE WF LOCKED EXISTING' 'SMOKE-WF-LOCK' 'Locked Candidate' ([int]$currentSyId) 'scheduled'
Assert-True "WF1 non-draft adoption fixture seeded" ($lockedId -match '^[1-9]\d*$') "got '$lockedId'"
$departmentCodes = @((Invoke-MysqlOut "SELECT code FROM departments ORDER BY id;") -split "`r?`n" | Where-Object { $_ -ne '' })
$rollbackElections = @(New-SmokeBallot 'SMOKE WF ROLLBACK SSG' 'SSG' 'SMOKE-WF-A' 'Rollback SSG')
foreach ($code in $departmentCodes) {
    $entry = New-SmokeBallot "SMOKE WF ROLLBACK $code" 'DSG' $code "Rollback $code"
    if ($code -eq 'SMOKE-WF-LOCK') { $entry['existing_id'] = [int]$lockedId }
    $rollbackElections += $entry
}
$rollbackResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar @{ csrf_token=$wfcsrf; start_date=$electionDate; target_school_year_id=[int]$currentSyId; elections=$rollbackElections }
Assert-True "WF1 complete batch rejects a non-draft adoption after an earlier valid entry" (($rollbackResp.Code -eq '409') -and ($rollbackResp.Text -match 'Only draft elections')) "code=$($rollbackResp.Code) got: $($rollbackResp.Text)"
$rollbackLeft = Invoke-MysqlOut "SELECT COUNT(*) FROM elections WHERE name='SMOKE WF ROLLBACK SSG';"
Assert-True "WF1 failed batch rolls back the earlier election insert" ($rollbackLeft -eq '0') "got $rollbackLeft"
$rollbackPos = Invoke-MysqlOut "SELECT COUNT(*) FROM positions p JOIN election_positions ep ON ep.position_id=p.id JOIN elections e ON e.id=ep.election_id WHERE e.name='SMOKE WF ROLLBACK SSG';"
Assert-True "WF1 failed batch leaves no roster rows" ($rollbackPos -eq '0') "got $rollbackPos"
& $mysql -u root voting_app -e "UPDATE elections SET status='closed' WHERE id=$lockedId;" 2>&1 | Out-Null

$duplicateA = New-SmokeBallot 'SMOKE WF DUPLICATE A' 'DSG' 'SMOKE-WF-A' 'Duplicate A'
$duplicateB = New-SmokeBallot 'SMOKE WF DUPLICATE B' 'DSG' 'SMOKE-WF-A' 'Duplicate B'
$duplicateResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar @{ csrf_token=$wfcsrf; start_date=$electionDate; target_school_year_id=[int]$currentSyId; elections=@($duplicateA,$duplicateB) }
Assert-True "WF1 batch rejects duplicate organizations" (($duplicateResp.Code -eq '400') -and ($duplicateResp.Text -match 'more than once')) "code=$($duplicateResp.Code) got: $($duplicateResp.Text)"

$emptyLockAdoptId = New-SmokeDraft 'SMOKE WF EMPTY LOCK ADOPT' 'SMOKE-WF-LOCKADOPT' 'Empty Lock Adopt Candidate' ([int]$currentSyId) 'draft'
$emptyLockAdoptPos = Invoke-MysqlOut "SELECT position_id FROM election_positions WHERE election_id=$emptyLockAdoptId;"
& $mysql -u root voting_app -e "INSERT INTO ballot_submissions (user_id,election_id,submitted_at) VALUES ($uidFix,$emptyLockAdoptId,NOW());" 2>&1 | Out-Null
$emptyLockElections = @(New-SmokeBallot 'SMOKE WF EMPTY BATCH SSG' 'SSG' 'SMOKE-WF-A' 'Empty Batch SSG')
foreach ($code in $departmentCodes) {
    $entry = New-SmokeBallot "SMOKE WF EMPTY BATCH $code" 'DSG' $code "Empty Batch $code"
    if ($code -eq 'SMOKE-WF-LOCKADOPT') { $entry['existing_id'] = [int]$emptyLockAdoptId }
    $emptyLockElections += $entry
}
$emptyLockAdoptResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar @{ csrf_token=$wfcsrf; start_date=$electionDate; target_school_year_id=[int]$currentSyId; elections=$emptyLockElections }
Assert-True "WF1 complete batch rejects a submitted empty-ballot draft" (($emptyLockAdoptResp.Code -eq '409') -and ($emptyLockAdoptResp.Text -match 'submitted ballot')) "code=$($emptyLockAdoptResp.Code) got: $($emptyLockAdoptResp.Text)"
$emptyBatchLeft = Invoke-MysqlOut "SELECT COUNT(*) FROM elections WHERE name='SMOKE WF EMPTY BATCH SSG';"
Assert-True "WF1 empty-ballot rejection rolls back earlier organizations" ($emptyBatchLeft -eq '0') "got $emptyBatchLeft"
$emptyLockAdoptAfter = Invoke-MysqlOut "SELECT CONCAT(name,'|',status,'|',(SELECT c.name FROM candidates c JOIN election_positions ep ON ep.position_id=c.position_id WHERE ep.election_id=$emptyLockAdoptId)) FROM elections WHERE id=$emptyLockAdoptId;"
$emptyLockAdoptPosAfter = Invoke-MysqlOut "SELECT position_id FROM election_positions WHERE election_id=$emptyLockAdoptId;"
Assert-True "WF1 rejected empty-ballot publication leaves the draft unchanged" ($emptyLockAdoptAfter -eq 'SMOKE WF EMPTY LOCK ADOPT|draft|Empty Lock Adopt Candidate' -and $emptyLockAdoptPosAfter -eq $emptyLockAdoptPos) "row='$emptyLockAdoptAfter' position=$emptyLockAdoptPosAfter"

$draftId = New-SmokeDraft 'SMOKE WF DRAFT TO ADOPT' 'SMOKE-WF-D' 'Old Draft Candidate' ([int]$currentSyId) 'draft'
$oldPosId = Invoke-MysqlOut "SELECT position_id FROM election_positions WHERE election_id=$draftId;"
$batchElections = @(New-SmokeBallot 'SMOKE WF BATCH SSG' 'SSG' 'SMOKE-WF-A' 'Batch SSG Candidate')
$batchNames = @('SMOKE WF BATCH SSG')
$batchEntries = @{}
foreach ($code in $departmentCodes) {
    $name = "SMOKE WF BATCH $code"
    $entry = New-SmokeBallot $name 'DSG' $code "Batch $code Candidate"
    if ($code -eq 'SMOKE-WF-D') { $entry['existing_id'] = [int]$draftId }
    $batchEntries[$code] = $entry
    $batchElections += $entry
    $batchNames += $name
}
$batchResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar @{ csrf_token=$wfcsrf; start_date=$electionDate; target_school_year_id=[int]$currentSyId; elections=$batchElections }
Assert-True "WF1 shared election day creates every configured organization" (($batchResp.Code -eq '200') -and ($batchResp.Json.success -eq $true) -and (@($batchResp.Json.ids).Count -eq $batchElections.Count)) "code=$($batchResp.Code) got: $($batchResp.Text)"
$batchIds = @($batchResp.Json.ids | ForEach-Object { [int]$_ })
foreach ($name in $batchNames) {
    $row = Invoke-MysqlOut "SELECT CONCAT(status,'|',start_date,'|',end_date,'|',target_school_year_id) FROM elections WHERE name='$name';"
    Assert-True "WF1 $name uses the shared fixed window" ($row -eq "scheduled|$electionDate 08:00:00|$electionDate 17:00:00|$currentSyId") "got '$row'"
    $roster = Invoke-MysqlOut "SELECT COUNT(*) FROM election_positions ep JOIN elections e ON e.id=ep.election_id WHERE e.name='$name';"
    Assert-True "WF1 $name has its configured ballot" ($roster -eq '1') "got $roster"
}
$electionDateDisplay = [datetime]::ParseExact($electionDate, 'yyyy-MM-dd', $null).ToString('MMMM d, yyyy', [System.Globalization.CultureInfo]::InvariantCulture)
$batchAudit = Invoke-MysqlOut "SELECT COUNT(*) FROM activity_logs WHERE action LIKE 'Started election day for $($batchElections.Count) organization(s) on $electionDateDisplay%';"
Assert-True "WF1 shared election day writes one audit entry" ([int]$batchAudit -ge 1) "got '$batchAudit'"
$adoptedRow = Invoke-MysqlOut "SELECT CONCAT(name,'|',status,'|',start_date,'|',end_date,'|',target_school_year_id) FROM elections WHERE id=$draftId;"
Assert-True "WF1 adopted draft keeps its ID and receives the shared schedule" ($adoptedRow -eq "SMOKE WF BATCH SMOKE-WF-D|scheduled|$electionDate 08:00:00|$electionDate 17:00:00|$currentSyId") "got '$adoptedRow'"
$newPosId = Invoke-MysqlOut "SELECT position_id FROM election_positions WHERE election_id=$draftId;"
Assert-True "WF1 adopted draft replaces its old position rows" (($newPosId -match '^\d+$') -and ($newPosId -ne $oldPosId)) "old=$oldPosId new=$newPosId"
$oldCandidate = Invoke-MysqlOut "SELECT COUNT(*) FROM candidates WHERE name='Old Draft Candidate';"
$newCandidate = Invoke-MysqlOut "SELECT COUNT(*) FROM candidates c JOIN election_positions ep ON ep.position_id=c.position_id WHERE ep.election_id=$draftId AND c.name='Batch SMOKE-WF-D Candidate';"
Assert-True "WF1 adopted draft replaces its candidate roster" ($oldCandidate -eq '0' -and $newCandidate -eq '1') "old=$oldCandidate new=$newCandidate"

$batchA = $batchEntries['SMOKE-WF-A']
$batchAId = Invoke-MysqlOut "SELECT id FROM elections WHERE name='SMOKE WF BATCH SMOKE-WF-A';"
Assert-True "WF1 shared election day produced the organization-lock fixture" ($batchAId -match '^[1-9]\d*$') "got '$batchAId'"
if ($batchAId -notmatch '^[1-9]\d*$') { throw 'WF1 cannot continue without the shared-election-day fixture.' }
$guardPayload = New-SmokeBallot 'SMOKE WF UPCOMING GUARD' 'DSG' 'SMOKE-WF-A' 'Guard Candidate'
$guardPayload['csrf_token'] = $wfcsrf
$guardPayload['start_date'] = $electionDate
$guardPayload['target_school_year_id'] = [int]$currentSyId
$guardResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar $guardPayload
Assert-True "WF1 direct single-election creation remains rejected" (($guardResp.Code -eq '400') -and ($guardResp.Text -match 'Use the election day setup')) "code=$($guardResp.Code) got: $($guardResp.Text)"
$guardBatch = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar @{ csrf_token=$wfcsrf; start_date=$electionDate; target_school_year_id=[int]$currentSyId; elections=@(New-SmokeElectionDayBatch 'SMOKE WF UPCOMING GUARD') }
Assert-True "WF1 upcoming election blocks another election for its organization" (($guardBatch.Code -eq '409') -and ($guardBatch.Text -match 'already upcoming or ongoing')) "code=$($guardBatch.Code) got: $($guardBatch.Text)"

& $mysql -u root voting_app -e "UPDATE elections SET status='ongoing', start_date=DATE_SUB(NOW(),INTERVAL 1 DAY), end_date=DATE_ADD(NOW(),INTERVAL 1 DAY) WHERE id=$batchAId;" 2>&1 | Out-Null
$ongoingGuard = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar @{ csrf_token=$wfcsrf; start_date=$electionDate; target_school_year_id=[int]$currentSyId; elections=@(New-SmokeElectionDayBatch 'SMOKE WF ONGOING GUARD') }
Assert-True "WF1 ongoing election blocks another election for its organization" (($ongoingGuard.Code -eq '409') -and ($ongoingGuard.Text -match 'already upcoming or ongoing')) "code=$($ongoingGuard.Code) got: $($ongoingGuard.Text)"
$fullEdit = $batchA.Clone()
$fullEdit['csrf_token'] = $wfcsrf
$fullEdit['id'] = [int]$batchAId
$fullEditResp = Invoke-JsonRequest 'PUT' "$base/admin/api/elections.php" $wfjar $fullEdit
Assert-True "WF1 ongoing ballot cannot be edited" (($fullEditResp.Code -eq '409') -and ($fullEditResp.Text -match 'active')) "code=$($fullEditResp.Code) got: $($fullEditResp.Text)"
$visibilityResp = Invoke-JsonRequest 'PUT' "$base/admin/api/elections.php" $wfjar @{ csrf_token=$wfcsrf; id=[int]$batchAId; results_visibility='always' }
Assert-True "WF1 results visibility remains editable while ongoing" (($visibilityResp.Code -eq '200') -and ($visibilityResp.Json.success -eq $true)) "code=$($visibilityResp.Code) got: $($visibilityResp.Text)"

foreach ($field in @('status','start','end','target_school_year_id')) {
    $value = switch ($field) { 'status' { 'closed' } 'start' { '2020-01-01 08:00:00' } 'end' { '2020-01-01 17:00:00' } default { 999999 } }
    $lockedPayload = @{ csrf_token=$wfcsrf; id=[int]$batchAId; results_visibility='never' }
    $lockedPayload[$field] = $value
    $lockedResp = Invoke-JsonRequest 'PUT' "$base/admin/api/elections.php" $wfjar $lockedPayload
    Assert-True "WF1 PUT rejects lifecycle field $field" (($lockedResp.Code -eq '400') -and ($lockedResp.Text -match 'cannot be edited')) "code=$($lockedResp.Code) got: $($lockedResp.Text)"
}
$lockedRow = Invoke-MysqlOut "SELECT CONCAT(status,'|',start_date,'|',end_date,'|',target_school_year_id,'|',results_visibility) FROM elections WHERE id=$batchAId;"
Assert-True "WF1 rejected PUTs leave schedule, status, year, and visibility unchanged" ($lockedRow -match "^ongoing\|.*\|.*\|$currentSyId\|always$") "got '$lockedRow'"

$emptyLockPutId = New-SmokeDraft 'SMOKE WF EMPTY LOCK PUT' 'SMOKE-WF-LOCKPUT' 'Empty Lock Put Candidate' ([int]$currentSyId) 'draft'
$emptyLockPutPos = Invoke-MysqlOut "SELECT position_id FROM election_positions WHERE election_id=$emptyLockPutId;"
& $mysql -u root voting_app -e "INSERT INTO ballot_submissions (user_id,election_id,submitted_at) VALUES ($uidFix,$emptyLockPutId,NOW());" 2>&1 | Out-Null
$emptyLockPutVotes = Invoke-MysqlOut "SELECT COUNT(*) FROM votes v JOIN election_positions ep ON ep.position_id=v.position_id WHERE ep.election_id=$emptyLockPutId;"
Assert-True "WF1 empty-ballot edit fixture has a submission but no votes" ($emptyLockPutVotes -eq '0') "votes=$emptyLockPutVotes"
$emptyLockPutPayload = New-SmokeBallot 'SMOKE WF EMPTY LOCK PUT CHANGED' 'DSG' 'SMOKE-WF-LOCKPUT' 'Changed Lock Put Candidate'
$emptyLockPutPayload['csrf_token'] = $wfcsrf
$emptyLockPutPayload['id'] = [int]$emptyLockPutId
$emptyLockPutResp = Invoke-JsonRequest 'PUT' "$base/admin/api/elections.php" $wfjar $emptyLockPutPayload
Assert-True "WF1 a submitted empty ballot locks full ballot edits" (($emptyLockPutResp.Code -eq '409') -and ($emptyLockPutResp.Text -match 'submitted ballot')) "code=$($emptyLockPutResp.Code) got: $($emptyLockPutResp.Text)"
$emptyLockPutAfter = Invoke-MysqlOut "SELECT CONCAT(name,'|',(SELECT c.name FROM candidates c JOIN election_positions ep ON ep.position_id=c.position_id WHERE ep.election_id=$emptyLockPutId)) FROM elections WHERE id=$emptyLockPutId;"
$emptyLockPutPosAfter = Invoke-MysqlOut "SELECT position_id FROM election_positions WHERE election_id=$emptyLockPutId;"
Assert-True "WF1 rejected empty-ballot edit leaves the ballot unchanged" ($emptyLockPutAfter -eq 'SMOKE WF EMPTY LOCK PUT|Empty Lock Put Candidate' -and $emptyLockPutPosAfter -eq $emptyLockPutPos) "row='$emptyLockPutAfter' position=$emptyLockPutPosAfter"

& $mysql -u root voting_app -e "UPDATE elections SET status='closed' WHERE id=$batchAId; UPDATE elections SET status='closed' WHERE name LIKE 'SMOKE WF BATCH %';" 2>&1 | Out-Null
$sameYearResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar @{ csrf_token=$wfcsrf; start_date=$electionDate; target_school_year_id=[int]$currentSyId; elections=@(New-SmokeElectionDayBatch 'SMOKE WF SAME YEAR AFTER ENDED') }
Assert-True "WF1 ended election does not block a new election in the same school year" (($sameYearResp.Code -eq '200') -and ($sameYearResp.Json.success -eq $true)) "code=$($sameYearResp.Code) got: $($sameYearResp.Text)"
& $mysql -u root voting_app -e "UPDATE elections SET status='closed' WHERE name LIKE 'SMOKE WF SAME YEAR AFTER ENDED%';" 2>&1 | Out-Null

& $mysql -u root voting_app -e "UPDATE elections SET status='closed' WHERE name='SMOKE WF BATCH SMOKE-WF-P';" 2>&1 | Out-Null
$pausedId = New-SmokeDraft 'SMOKE WF LEGACY PAUSED' 'SMOKE-WF-P' 'Paused Candidate' ([int]$currentSyId) 'paused'
$legacyPayload = @{ csrf_token=$wfcsrf; start_date=$electionDate; target_school_year_id=[int]$currentSyId; elections=@(New-SmokeElectionDayBatch 'SMOKE WF AFTER LEGACY') }
$pausedResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar $legacyPayload
Assert-True "WF1 legacy paused election still blocks its organization" (($pausedResp.Code -eq '409') -and ($pausedResp.Text -match 'already upcoming or ongoing')) "code=$($pausedResp.Code) got: $($pausedResp.Text)"
& $mysql -u root voting_app -e "UPDATE elections SET status='archived' WHERE id=$pausedId;" 2>&1 | Out-Null
$archivedResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar $legacyPayload
Assert-True "WF1 legacy archived election does not block its organization" (($archivedResp.Code -eq '200') -and ($archivedResp.Json.success -eq $true)) "code=$($archivedResp.Code) got: $($archivedResp.Text)"
$pausedStill = Invoke-MysqlOut "SELECT status FROM elections WHERE id=$pausedId;"
Assert-True "WF1 legacy archived row remains archived" ($pausedStill -eq 'archived') "got '$pausedStill'"
& $mysql -u root voting_app -e "UPDATE elections SET status='closed' WHERE name LIKE 'SMOKE WF AFTER LEGACY%';" 2>&1 | Out-Null

$directBallots = New-SmokeElectionDayBatch 'SMOKE WF DIRECT CUSTOM WINDOW'
$directPayload = @{
    csrf_token = $wfcsrf
    start_date = $electionDate
    start_time = '09:30'
    end_time = '18:45'
    target_school_year_id = [int]$currentSyId
    start = '1999-01-01 00:00:00'
    end = '1999-01-02 00:00:00'
    elections = $directBallots
}
$directResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar $directPayload
Assert-True "WF1 complete custom-window batch succeeds" (($directResp.Code -eq '200') -and ($directResp.Json.success -eq $true) -and (@($directResp.Json.ids).Count -eq $directBallots.Count)) "code=$($directResp.Code) got: $($directResp.Text)"
$directIds = @($directResp.Json.ids | Where-Object { $_ -match '^\d+$' -and [int]$_ -gt 0 } | ForEach-Object { [int]$_ })
if ($directIds.Count -eq 0) { throw 'WF1 cannot continue without the custom-window batch fixture.' }
$directId = [string]$directIds[0]
$directRow = Invoke-MysqlOut "SELECT CONCAT(status,'|',start_date,'|',end_date) FROM elections WHERE id=$directId;"
Assert-True "WF1 complete batch stores the selected custom voting window" ($directRow -eq "scheduled|$electionDate 09:30:00|$electionDate 18:45:00") "got '$directRow'"
$invalidTime = $directPayload.Clone(); $invalidTime['start_time']='9:30'
$invalidTimeResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar $invalidTime
Assert-True "WF1 complete batch rejects malformed voting times" (($invalidTimeResp.Code -eq '400') -and ($invalidTimeResp.Text -match 'valid voting start and end times')) "code=$($invalidTimeResp.Code) got: $($invalidTimeResp.Text)"
$reversedTime = $directPayload.Clone(); $reversedTime['start_time']='18:45'; $reversedTime['end_time']='09:30'
$reversedTimeResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar $reversedTime
Assert-True "WF1 complete batch rejects an end before its start" (($reversedTimeResp.Code -eq '400') -and ($reversedTimeResp.Text -match 'later than start time')) "code=$($reversedTimeResp.Code) got: $($reversedTimeResp.Text)"
$equalTime = $directPayload.Clone(); $equalTime['end_time']='09:30'
$equalTimeResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar $equalTime
Assert-True "WF1 complete batch rejects identical start and end times" (($equalTimeResp.Code -eq '400') -and ($equalTimeResp.Text -match 'later than start time')) "code=$($equalTimeResp.Code) got: $($equalTimeResp.Text)"
$endedToday = $directPayload.Clone(); $endedToday['start_date']=(Get-ManilaNow).ToString('yyyy-MM-dd'); $endedToday['start_time']='00:00'; $endedToday['end_time']='00:01'
$endedTodayResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar $endedToday
Assert-True "WF1 complete batch rejects a custom window that already ended" (($endedTodayResp.Code -eq '400') -and ($endedTodayResp.Text -match 'already ended')) "code=$($endedTodayResp.Code) got: $($endedTodayResp.Text)"
$missingDate = $directPayload.Clone(); $missingDate['start_date']=''
$missingResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar $missingDate
Assert-True "WF1 complete batch requires a date-only election day" (($missingResp.Code -eq '400') -and ($missingResp.Text -match 'election date')) "code=$($missingResp.Code) got: $($missingResp.Text)"
$pastDate = $directPayload.Clone(); $pastDate['start_date']=(Get-ManilaNow).AddDays(-1).ToString('yyyy-MM-dd')
$pastResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar $pastDate
Assert-True "WF1 complete batch rejects a past election day" (($pastResp.Code -eq '400') -and ($pastResp.Text -match 'past')) "code=$($pastResp.Code) got: $($pastResp.Text)"
$badYear = $directPayload.Clone(); $badYear['target_school_year_id']=999999
$badYearResp = Invoke-JsonRequest 'POST' "$base/admin/api/elections.php" $wfjar $badYear
Assert-True "WF1 election create rejects a year without saved elections" (($badYearResp.Code -eq '400') -and ($badYearResp.Text -match 'current school year or a year with saved elections')) "code=$($badYearResp.Code) got: $($badYearResp.Text)"

$noConfirm = Invoke-JsonRequest 'DELETE' "$base/admin/api/elections.php" $wfjar @{ csrf_token=$wfcsrf; id=[int]$directId }
Assert-True "WF1 delete without confirmation is refused" (($noConfirm.Code -eq '409') -and ($noConfirm.Text -match 'missing explicit confirmation')) "code=$($noConfirm.Code) got: $($noConfirm.Text)"
$stillThere = Invoke-MysqlOut "SELECT COUNT(*) FROM elections WHERE id=$directId;"
Assert-True "WF1 refused delete leaves the election intact" ($stillThere -eq '1') "got $stillThere"
$confirmedDelete = Invoke-JsonRequest 'DELETE' "$base/admin/api/elections.php" $wfjar @{ csrf_token=$wfcsrf; id=[int]$directId; confirm_delete=$true }
Assert-True "WF1 confirmed delete succeeds" (($confirmedDelete.Code -eq '200') -and ($confirmedDelete.Json.success -eq $true)) "code=$($confirmedDelete.Code) got: $($confirmedDelete.Text)"
$directGone = Invoke-MysqlOut "SELECT COUNT(*) FROM elections WHERE id=$directId;"
$directPosGone = Invoke-MysqlOut "SELECT COUNT(*) FROM election_positions WHERE election_id=$directId;"
Assert-True "WF1 confirmed delete removes the election and roster links" ($directGone -eq '0' -and $directPosGone -eq '0') "election=$directGone links=$directPosGone"

$wfApiSrc = Get-Content .\admin\api\elections.php -Raw
Assert-True "WF1 delete with votes is audited (source)" ($wfApiSrc -match 'recorded vote\(s\) — votes destroyed with the election') "missing"

& $mysql -u root voting_app -e @"
DELETE p FROM positions p INNER JOIN election_positions ep ON ep.position_id=p.id INNER JOIN elections e ON e.id=ep.election_id WHERE e.name LIKE 'SMOKE %';
DELETE FROM elections WHERE name LIKE 'SMOKE %';
DELETE FROM programs WHERE department_id IN (SELECT id FROM departments WHERE code LIKE 'SMOKE-%');
DELETE FROM departments WHERE code LIKE 'SMOKE-%';
"@ 2>&1 | Out-Null
Remove-Item $wfjar -Force -ErrorAction SilentlyContinue

# ----------------------------------------------------------------
# Section: RPT1 - report noVotes contract (zero-vote positions)
# ----------------------------------------------------------------
# Reports must distinguish "position exists, nobody voted" (noVotes)
# from "position has no candidates at all": computeWinners flags it,
# buildReportSections carries it, and both render sites (preview and
# print) branch on it.
$rptSrc = Get-Content .\admin\dashboard.php -Raw
Assert-True "RPT1 computeWinners flags noVotes on zero totals" ($rptSrc -match 'const noVotes = candidates.length > 0 && candidates.every' -and $rptSrc -match '(?m)^[ \t]*noVotes,[ \t]*\r?$') "missing"
Assert-True "RPT1 buildReportSections carries noVotes through" ($rptSrc -match 'winnerCount: position.winner_count \|\| 1, \.\.\.result') "missing"
$rptRender = ([regex]::Matches($rptSrc, [regex]::Escape("position.noVotes ? 'No votes cast for this position' : 'No candidates on this position'"))).Count
Assert-True "RPT1 preview and print both branch on noVotes" ($rptRender -eq 2) "got $rptRender render sites, want 2"
Assert-True "RPT1 zero-vote copy is 'No votes cast for this position'" ($rptSrc -match 'No votes cast for this position') "missing"

# ----------------------------------------------------------------
# Section: SUITE EPILOGUE - restore and verify the demo data
# (also invoked by the script-level trap on a terminating error)
# ----------------------------------------------------------------
Restore-SuiteFixtures
Remove-Item $maintenanceSnapshotFile -Force -ErrorAction SilentlyContinue

if ($failures -gt 0) { Write-Output "`n$failures assertion(s) failed"; exit 1 }
Write-Output "`nAll assertions passed"
exit 0

$ErrorActionPreference = 'Stop'
$base = 'http://localhost/voting-app3-qoder'
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$jar = [System.IO.Path]::GetTempFileName()
$facultyA = 'SMOKE-PROGRAM-A'
$facultyB = 'SMOKE-PROGRAM-B'
$failures = 0

function Assert-Condition([bool]$ok, [string]$name, [string]$detail = '') {
    if ($ok) { Write-Host "PASS: $name"; return }
    $script:failures++
    Write-Host "FAIL: $name $(if ($detail) { "- $detail" })"
}

function Invoke-Sql([string]$sql) {
    $output = & $mysql -u root voting_app --batch --skip-column-names -e $sql 2>&1
    if ($LASTEXITCODE -ne 0) { throw ($output | Out-String) }
    return ($output | Out-String).Trim()
}

function Clear-Fixtures {
    Invoke-Sql "DELETE FROM programs WHERE department_id IN (SELECT id FROM departments WHERE code IN ('$facultyA','$facultyB')); DELETE FROM departments WHERE code IN ('$facultyA','$facultyB');"
}

function Invoke-Api([string]$method, [string]$path, [hashtable]$body = $null) {
    $arguments = @('-s', '-b', $script:jar, '-c', $script:jar, '-X', $method, "$script:base$path", '-w', '%{http_code}')
    $bodyFile = $null
    if ($null -ne $body) {
        $bodyFile = [System.IO.Path]::GetTempFileName()
        [System.IO.File]::WriteAllText($bodyFile, ($body | ConvertTo-Json -Compress -Depth 8))
        $arguments += @('--data-binary', "@$bodyFile")
    }

    try {
        $raw = (& curl.exe @arguments) -join ''
    } finally {
        if ($bodyFile) { Remove-Item $bodyFile -Force -ErrorAction SilentlyContinue }
    }

    if ($raw.Length -lt 3) { throw "Empty HTTP response for $method $path" }
    $code = $raw.Substring($raw.Length - 3)
    $text = $raw.Substring(0, $raw.Length - 3)
    $json = $null
    if ($text.Trim() -ne '') {
        try { $json = $text | ConvertFrom-Json } catch { }
    }
    return [pscustomobject]@{ Code = $code; Text = $text; Json = $json }
}

try {
    Clear-Fixtures
    Invoke-Sql "INSERT INTO departments (code, name, sort_order) VALUES ('$facultyA', '$facultyA', 9991), ('$facultyB', '$facultyB', 9992);"

    $unauthRead = Invoke-Api 'GET' '/admin/api/settings.php'
    Assert-Condition ($unauthRead.Code -eq '401') 'settings API rejects unauthenticated reads' "got $($unauthRead.Code)"
    $unauthWrite = Invoke-Api 'POST' '/admin/api/settings.php' @{ type = 'program'; department_id = 1; name = 'Unauthorized Program' }
    Assert-Condition ($unauthWrite.Code -eq '401') 'settings API rejects unauthenticated writes' "got $($unauthWrite.Code): $($unauthWrite.Text)"

    $loginHtml = ((curl.exe -s -c $jar "$base/admin/login.php") -join "`n")
    $loginToken = [regex]::Match($loginHtml, 'name="csrf_token"\s+value="([^"]+)"').Groups[1].Value
    Assert-Condition ($loginToken -ne '') 'admin login exposes a CSRF token' 'token missing'
    $loginCode = curl.exe -s -b $jar -c $jar -o NUL -w '%{http_code}' -X POST "$base/admin/login.php" -d "csrf_token=$loginToken&username=admin&password=admin123"
    Assert-Condition ($loginCode -eq '302') 'admin login succeeds' "got $loginCode"

    $dashboard = ((curl.exe -s -b $jar "$base/admin/dashboard.php") -join "`n")
    $script:csrf = [regex]::Match($dashboard, 'const CSRF_TOKEN = "([^"]+)"').Groups[1].Value
    Assert-Condition ($script:csrf -ne '') 'admin dashboard exposes an API CSRF token' 'token missing'

    $facultyAId = Invoke-Sql "SELECT id FROM departments WHERE code='$facultyA';"
    $facultyBId = Invoke-Sql "SELECT id FROM departments WHERE code='$facultyB';"
    Assert-Condition ($facultyAId -match '^[1-9]\d*$' -and $facultyBId -match '^[1-9]\d*$') 'temporary faculty fixtures exist' "A=$facultyAId B=$facultyBId"

    $settings = Invoke-Api 'GET' '/admin/api/settings.php'
    Assert-Condition ($settings.Code -eq '200' -and $null -ne $settings.Json.programs) 'settings API returns the program catalog' "got $($settings.Code): $($settings.Text)"

    $badCsrf = Invoke-Api 'POST' '/admin/api/settings.php' @{ csrf_token = 'bogus'; type = 'program'; department_id = [int]$facultyAId; name = 'CSRF Program' }
    Assert-Condition ($badCsrf.Code -eq '403' -and $badCsrf.Text -match 'session expired') 'program creation refuses an invalid CSRF token' "got $($badCsrf.Code): $($badCsrf.Text)"

    $invalidFaculty = Invoke-Api 'POST' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; department_id = '1oops'; name = 'Invalid Faculty Program' }
    Assert-Condition ($invalidFaculty.Code -eq '400' -and $invalidFaculty.Text -match 'Select a faculty') 'program creation rejects a non-integer faculty ID' "got $($invalidFaculty.Code): $($invalidFaculty.Text)"
    $missingFaculty = Invoke-Api 'POST' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; department_id = 999999999; name = 'Missing Faculty Program' }
    Assert-Condition ($missingFaculty.Code -eq '404' -and $missingFaculty.Text -match 'Faculty not found') 'program creation rejects a missing faculty' "got $($missingFaculty.Code): $($missingFaculty.Text)"
    $blankName = Invoke-Api 'POST' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; department_id = [int]$facultyAId; name = '   ' }
    Assert-Condition ($blankName.Code -eq '400' -and $blankName.Text -match 'required') 'program creation rejects a blank name' "got $($blankName.Code): $($blankName.Text)"
    $longName = Invoke-Api 'POST' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; department_id = [int]$facultyAId; name = ('P' * 151) }
    Assert-Condition ($longName.Code -eq '400' -and $longName.Text -match 'too long') 'program creation enforces the 150-character limit' "got $($longName.Code): $($longName.Text)"

    $createA = Invoke-Api 'POST' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; department_id = [int]$facultyAId; name = 'Shared Program' }
    Assert-Condition ($createA.Code -eq '200' -and $createA.Json.success -eq $true) 'program creation succeeds' "got $($createA.Code): $($createA.Text)"
    $programAId = Invoke-Sql "SELECT id FROM programs WHERE department_id=$facultyAId AND name='Shared Program';"
    Assert-Condition ($programAId -match '^[1-9]\d*$') 'created program is stored under the selected faculty' "id=$programAId"

    $duplicateA = Invoke-Api 'POST' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; department_id = [int]$facultyAId; name = 'shared program' }
    Assert-Condition ($duplicateA.Code -eq '409' -and $duplicateA.Text -match 'already exists') 'duplicate program names are rejected case-insensitively within a faculty' "got $($duplicateA.Code): $($duplicateA.Text)"
    $createB = Invoke-Api 'POST' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; department_id = [int]$facultyBId; name = 'SHARED PROGRAM' }
    Assert-Condition ($createB.Code -eq '200' -and $createB.Json.success -eq $true) 'the same program name is allowed under another faculty' "got $($createB.Code): $($createB.Text)"
    $programBId = Invoke-Sql "SELECT id FROM programs WHERE department_id=$facultyBId AND name='SHARED PROGRAM';"
    Assert-Condition ($programBId -match '^[1-9]\d*$') 'second faculty program is stored independently' "id=$programBId"

    $deleteFacultyA = Invoke-Api 'DELETE' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'department'; code = $facultyA }
    Assert-Condition ($deleteFacultyA.Code -eq '409' -and $deleteFacultyA.Text -match '1 program') 'faculty deletion is blocked while a program references it' "got $($deleteFacultyA.Code): $($deleteFacultyA.Text)"
    $facultyStillThere = Invoke-Sql "SELECT COUNT(*) FROM departments WHERE code='$facultyA';"
    Assert-Condition ($facultyStillThere -eq '1') 'blocked faculty deletion leaves the faculty intact' "count=$facultyStillThere"

    $renameProgram = Invoke-Api 'PUT' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; id = [int]$programAId; department_id = [int]$facultyAId; name = 'Shared Program Revised' }
    Assert-Condition ($renameProgram.Code -eq '200' -and $renameProgram.Json.success -eq $true) 'program editing updates the name' "got $($renameProgram.Code): $($renameProgram.Text)"
    $updatedName = Invoke-Sql "SELECT name FROM programs WHERE id=$programAId;"
    Assert-Condition ($updatedName -eq 'Shared Program Revised') 'edited program name is persisted' "name=$updatedName"

    $reassignProgram = Invoke-Api 'PUT' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; id = [int]$programAId; department_id = [int]$facultyBId; name = 'Shared Program Revised' }
    Assert-Condition ($reassignProgram.Code -eq '200' -and $reassignProgram.Json.success -eq $true) 'program editing can reassign the faculty' "got $($reassignProgram.Code): $($reassignProgram.Text)"
    $settingsAfterEdit = Invoke-Api 'GET' '/admin/api/settings.php'
    $editedProgram = @($settingsAfterEdit.Json.programs | Where-Object { [int]$_.id -eq [int]$programAId })
    Assert-Condition ($editedProgram.Count -eq 1 -and [int]$editedProgram[0].department_id -eq [int]$facultyBId -and $editedProgram[0].faculty_name -eq $facultyB) 'settings GET reports the edited program and faculty name' "payload=$($settingsAfterEdit.Text)"

    $invalidProgram = Invoke-Api 'PUT' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; id = '9oops'; department_id = [int]$facultyBId; name = 'Invalid Program' }
    Assert-Condition ($invalidProgram.Code -eq '400' -and $invalidProgram.Text -match 'Invalid program') 'program update rejects a non-integer program ID' "got $($invalidProgram.Code): $($invalidProgram.Text)"
    $missingProgram = Invoke-Api 'PUT' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; id = 999999999; department_id = [int]$facultyBId; name = 'Missing Program' }
    Assert-Condition ($missingProgram.Code -eq '404' -and $missingProgram.Text -match 'Program not found') 'program update rejects a missing program' "got $($missingProgram.Code): $($missingProgram.Text)"
    $missingUpdateFaculty = Invoke-Api 'PUT' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; id = [int]$programAId; department_id = 999999999; name = 'Shared Program Revised' }
    Assert-Condition ($missingUpdateFaculty.Code -eq '404' -and $missingUpdateFaculty.Text -match 'Faculty not found') 'program update rejects a missing target faculty' "got $($missingUpdateFaculty.Code): $($missingUpdateFaculty.Text)"
    $duplicateUpdate = Invoke-Api 'PUT' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; id = [int]$programAId; department_id = [int]$facultyBId; name = 'shared program' }
    Assert-Condition ($duplicateUpdate.Code -eq '409' -and $duplicateUpdate.Text -match 'already exists') 'program update prevents a duplicate in the target faculty' "got $($duplicateUpdate.Code): $($duplicateUpdate.Text)"

    $deleteFacultyAfterMove = Invoke-Api 'DELETE' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'department'; code = $facultyA }
    Assert-Condition ($deleteFacultyAfterMove.Code -eq '200' -and $deleteFacultyAfterMove.Json.success -eq $true) 'faculty deletion succeeds after its programs move away' "got $($deleteFacultyAfterMove.Code): $($deleteFacultyAfterMove.Text)"
    $deleteFacultyB = Invoke-Api 'DELETE' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'department'; code = $facultyB }
    Assert-Condition ($deleteFacultyB.Code -eq '409' -and $deleteFacultyB.Text -match '2 programs') 'faculty deletion reports all remaining program references' "got $($deleteFacultyB.Code): $($deleteFacultyB.Text)"

    $invalidDelete = Invoke-Api 'DELETE' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; id = 'bad' }
    Assert-Condition ($invalidDelete.Code -eq '400' -and $invalidDelete.Text -match 'Invalid program') 'program deletion rejects a non-integer ID' "got $($invalidDelete.Code): $($invalidDelete.Text)"
    $missingDelete = Invoke-Api 'DELETE' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; id = 999999999 }
    Assert-Condition ($missingDelete.Code -eq '404' -and $missingDelete.Text -match 'Program not found') 'program deletion rejects a missing program' "got $($missingDelete.Code): $($missingDelete.Text)"

    $deleteA = Invoke-Api 'DELETE' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; id = [int]$programAId }
    Assert-Condition ($deleteA.Code -eq '200' -and $deleteA.Json.success -eq $true) 'program deletion succeeds' "got $($deleteA.Code): $($deleteA.Text)"
    $deleteB = Invoke-Api 'DELETE' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'program'; id = [int]$programBId }
    Assert-Condition ($deleteB.Code -eq '200' -and $deleteB.Json.success -eq $true) 'second program deletion succeeds' "got $($deleteB.Code): $($deleteB.Text)"
    $deleteFacultyBAfterPrograms = Invoke-Api 'DELETE' '/admin/api/settings.php' @{ csrf_token = $script:csrf; type = 'department'; code = $facultyB }
    Assert-Condition ($deleteFacultyBAfterPrograms.Code -eq '200' -and $deleteFacultyBAfterPrograms.Json.success -eq $true) 'faculty deletion succeeds after its programs are deleted' "got $($deleteFacultyBAfterPrograms.Code): $($deleteFacultyBAfterPrograms.Text)"
} finally {
    Clear-Fixtures
    Remove-Item $jar -Force -ErrorAction SilentlyContinue
}

$remainingPrograms = Invoke-Sql "SELECT COUNT(*) FROM programs p JOIN departments d ON d.id=p.department_id WHERE d.code IN ('$facultyA','$facultyB');"
$remainingFaculties = Invoke-Sql "SELECT COUNT(*) FROM departments WHERE code IN ('$facultyA','$facultyB');"
Assert-Condition ($remainingPrograms -eq '0' -and $remainingFaculties -eq '0') 'all API test fixtures are removed' "programs=$remainingPrograms faculties=$remainingFaculties"

if ($failures -gt 0) {
    Write-Host "$failures program API assertion(s) failed"
    exit 1
}
Write-Host 'All program API assertions passed'

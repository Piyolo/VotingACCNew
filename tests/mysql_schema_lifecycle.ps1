$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$db = 'voting_schema_test_' + [guid]::NewGuid().ToString('N').Substring(0, 12)
$schemaCopy = [System.IO.Path]::GetTempFileName()
$failures = 0

function Assert-Schema([bool]$ok, [string]$name, [string]$detail = '') {
    if ($ok) { Write-Host "PASS: $name"; return }
    $script:failures++
    Write-Host "FAIL: $name" $(if ($detail) { " - $detail" })
}

function Invoke-SqlFile([string]$file) {
    $ErrorActionPreference = 'Continue'
    $command = '"' + $mysql + '" -u root ' + $db + ' < "' + $file + '"'
    $output = & cmd.exe /c $command 2>&1
    return @{ Code = $LASTEXITCODE; Text = ($output | Out-String) }
}

try {
    $source = [System.IO.File]::ReadAllText((Join-Path $root 'database\schema.mysql.sql'))
    $source = [regex]::Replace($source, '(?im)^CREATE DATABASE IF NOT EXISTS voting_app[^;]*;', "CREATE DATABASE IF NOT EXISTS $db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;")
    $source = [regex]::Replace($source, '(?im)^USE voting_app;', "USE $db;")
    [System.IO.File]::WriteAllText($schemaCopy, $source)

    & $mysql -u root -e "CREATE DATABASE $db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>&1 | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Could not create temporary schema database.' }

    $import = Invoke-SqlFile $schemaCopy
    Assert-Schema ($import.Code -eq 0) 'fresh MariaDB schema and demo seed import' $import.Text

    $orphans = (& $mysql -u root $db --batch --skip-column-names -e "SELECT CONCAT(c.id, ':', c.department) FROM candidates c LEFT JOIN departments d ON d.code=c.department WHERE c.department IS NOT NULL AND d.code IS NULL; SELECT CONCAT(e.id, ':', e.department) FROM elections e LEFT JOIN departments d ON d.code=e.department WHERE e.department IS NOT NULL AND d.code IS NULL;" 2>&1 | Out-String).Trim()
    Assert-Schema ($LASTEXITCODE -eq 0 -and [string]::IsNullOrWhiteSpace($orphans)) 'all seeded candidate and election departments exist' $orphans

    foreach ($migration in @('migration_schoolyear.mysql.sql', 'migration_election_target_schoolyear.mysql.sql', 'migration_programs.mysql.sql')) {
        foreach ($run in 1..2) {
            $result = Invoke-SqlFile (Join-Path $root "database\$migration")
            Assert-Schema ($result.Code -eq 0) "$migration run $run succeeds" $result.Text
        }
    }
} finally {
    & $mysql -u root -e "DROP DATABASE IF EXISTS $db;" 2>&1 | Out-Null
    Remove-Item $schemaCopy -Force -ErrorAction SilentlyContinue
}

if ($failures) {
    Write-Host "$failures MariaDB schema lifecycle assertion(s) failed"
    exit 1
}
Write-Host 'All MariaDB schema lifecycle assertions passed'

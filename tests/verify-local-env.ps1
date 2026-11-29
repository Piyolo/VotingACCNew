# Local verification: the current app is reachable and its database schema is present.
$ErrorActionPreference = "Stop"
$base = if ($env:VOTING_APP_BASE_URL) { $env:VOTING_APP_BASE_URL.TrimEnd('/') } else { "http://localhost/voting-app3-qoder" }
$code = (curl.exe -o NUL -s -w "%{http_code}" "$base/public/landingpage.php")
$tables = (& "C:\xampp\mysql\bin\mysql.exe" -u root voting_app -N -e "SHOW TABLES" | Measure-Object -Line).Lines
$required = & "C:\xampp\mysql\bin\mysql.exe" -u root voting_app -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='voting_app' AND table_name IN ('programs','ballot_submissions','school_years');"
if ($code -eq "200" -and $tables -ge 15 -and $required.Trim() -eq '3') {
    Write-Output "PASS: landingpage 200, voting_app tables=$tables, required schema present"
    exit 0
}
Write-Output "FAIL: code=$code tables=$tables requiredTables=$required"
exit 1

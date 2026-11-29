<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/../includes/maintenance.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function scalar(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL, updated_at TEXT NOT NULL)');
$pdo->exec('CREATE TABLE elections (id INTEGER PRIMARY KEY, status TEXT NOT NULL)');
$pdo->exec('CREATE TABLE vote_drafts (id INTEGER PRIMARY KEY, election_id INTEGER NOT NULL)');
$pdo->exec('CREATE TABLE login_attempts (id INTEGER PRIMARY KEY, identifier TEXT NOT NULL, attempted_at TEXT NOT NULL)');
$pdo->exec('CREATE TABLE activity_logs (id INTEGER PRIMARY KEY, admin_username TEXT, action TEXT NOT NULL, created_at TEXT NOT NULL)');

$terminalStatuses = ['closed', 'ended', 'archived'];
$activeStatuses = ['draft', 'scheduled', 'ongoing', 'paused'];
$id = 1;
foreach (array_merge($terminalStatuses, $activeStatuses) as $status) {
    $pdo->prepare('INSERT INTO elections (id, status) VALUES (?, ?)')->execute([$id, $status]);
    $pdo->prepare('INSERT INTO vote_drafts (id, election_id) VALUES (?, ?)')->execute([$id, $id]);
    $id++;
}
$pdo->prepare('INSERT INTO login_attempts (id, identifier, attempted_at) VALUES (1, ?, ?), (2, ?, ?)')->execute([
    'old-attempt', date('Y-m-d H:i:s', time() - 8 * 86400),
    'recent-attempt', date('Y-m-d H:i:s', time() - 6 * 86400),
]);
$pdo->prepare('INSERT INTO activity_logs (id, admin_username, action, created_at) VALUES (1, ?, ?, ?), (2, ?, ?, ?)')->execute([
    'fixture', 'old log', date('Y-m-d H:i:s', time() - 366 * 86400),
    'fixture', 'recent log', date('Y-m-d H:i:s', time() - 364 * 86400),
]);

$result = runAutomaticMaintenance($pdo, 'pgsql');
check($result['ran'] === true, 'first automatic maintenance run did not run');
check($result['removed'] === ['drafts' => 3, 'attempts' => 1, 'logs' => 1], 'automatic maintenance removed the wrong counts');
check(scalar($pdo, 'SELECT COUNT(*) FROM vote_drafts WHERE election_id <= 3') === 0, 'terminal-election drafts survived');
check(scalar($pdo, 'SELECT COUNT(*) FROM vote_drafts WHERE election_id > 3') === 4, 'active-election drafts were removed');
check(scalar($pdo, "SELECT COUNT(*) FROM login_attempts WHERE identifier='recent-attempt'") === 1, 'recent login attempt was removed');
check(scalar($pdo, "SELECT COUNT(*) FROM activity_logs WHERE action='recent log'") === 1, 'recent activity log was removed');
check(scalar($pdo, "SELECT COUNT(*) FROM activity_logs WHERE action LIKE 'Automatic maintenance removed %'") === 1, 'actual deletions were not audited once');
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
check(scalar($pdo, "SELECT COUNT(*) FROM site_settings WHERE setting_key='maintenance_last_run' AND setting_value=:today", ['today' => $today]) === 1, 'daily guard was not stored');

$logCount = scalar($pdo, 'SELECT COUNT(*) FROM activity_logs');
$second = runAutomaticMaintenance($pdo, 'pgsql');
check($second['ran'] === false, 'daily guard allowed a second run on the same day');
check(scalar($pdo, 'SELECT COUNT(*) FROM activity_logs') === $logCount, 'a no-op run wrote an audit entry');

$yesterday = (new DateTimeImmutable('yesterday', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$pdo->prepare("UPDATE site_settings SET setting_value=:day WHERE setting_key='maintenance_last_run'")->execute(['day' => $yesterday]);
$pdo->exec('INSERT INTO vote_drafts (id, election_id) VALUES (99, 1)');
$nextDay = runAutomaticMaintenance($pdo, 'pgsql');
check($nextDay['ran'] === true && $nextDay['removed']['drafts'] === 1, 'next-day maintenance did not prune the new terminal draft');
check(scalar($pdo, 'SELECT COUNT(*) FROM vote_drafts WHERE id=99') === 0, 'next-day terminal draft survived');

$pdo->prepare("UPDATE site_settings SET setting_value=:day WHERE setting_key='maintenance_last_run'")->execute(['day' => $yesterday]);
$pdo->exec('INSERT INTO vote_drafts (id, election_id) VALUES (100, 1)');
$pdo->exec("CREATE TRIGGER reject_maintenance_audit BEFORE INSERT ON activity_logs WHEN NEW.action LIKE 'Automatic maintenance removed %' BEGIN SELECT RAISE(ABORT, 'audit failed'); END");
$rolledBack = false;
try {
    runAutomaticMaintenance($pdo, 'pgsql');
} catch (RuntimeException $error) {
    $rolledBack = true;
}
check($rolledBack, 'audit failure did not abort automatic maintenance');
check(scalar($pdo, 'SELECT COUNT(*) FROM vote_drafts WHERE id=100') === 1, 'failed maintenance did not roll back its deletion');
check(scalar($pdo, "SELECT COUNT(*) FROM site_settings WHERE setting_key='maintenance_last_run' AND setting_value=:day", ['day' => $yesterday]) === 1, 'failed maintenance advanced the daily guard');

$dashboard = file_get_contents(__DIR__ . '/../admin/dashboard.php');
$settingsApi = file_get_contents(__DIR__ . '/../admin/api/settings.php');
$db = file_get_contents(__DIR__ . '/../config/db.php');
check(!str_contains($dashboard, 'Data maintenance') && !str_contains($dashboard, 'pruneMaintenance') && !str_contains($dashboard, 'loadMaintenanceCounts'), 'manual maintenance UI remains');
check(!str_contains($settingsApi, "'maintenance'") && !str_contains($settingsApi, 'prune_drafts'), 'manual maintenance API remains');
check(str_contains($db, 'runAutomaticMaintenance($pdo, dbDriver())') && str_contains($db, "PHP_SAPI !== 'cli'"), 'web requests do not invoke guarded automatic maintenance');
check(!str_contains(file_get_contents(__DIR__ . '/../includes/maintenance.php'), 'DELETE FROM ballot_submissions'), 'maintenance can delete ballot submissions');

$annotations = file_get_contents(__DIR__ . '/../guide/data/annotations.php');
$systemGuide = file_get_contents(__DIR__ . '/../guide/data/system.php');
$smoke = file_get_contents(__DIR__ . '/../tests/http_smoke.ps1');
check(!str_contains($annotations, 'admin-settings-maintenance') && !str_contains($annotations, 'pruneMaintenance'), 'guide still documents a manual maintenance control');
check(str_contains($systemGuide, 'Automatic daily maintenance') && !str_contains($systemGuide, 'settings maintenance action'), 'system guide does not describe automatic maintenance');
check(!str_contains($smoke, 'settings.php?type=maintenance') && !str_contains($smoke, 'function pruneMaintenance'), 'HTTP smoke still calls the removed manual maintenance API');
check(str_contains($smoke, '$maintenanceSnapshotFile') && str_contains($smoke, 'maintenance_last_run'), 'HTTP smoke does not snapshot and restore automatic maintenance state');

echo "PASS: automatic maintenance is daily, transactional, audited, documented, and protects active or recent records\n";

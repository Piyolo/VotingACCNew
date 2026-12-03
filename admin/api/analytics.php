<?php

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/admin_analytics.php';
require_once __DIR__ . '/../../config/db.php';

startSecureSession();
requireAdminLogin();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

$scope = (string) ($_GET['scope'] ?? '');
if (!in_array($scope, ['overview', 'students', 'election'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid analytics scope.']);
    exit;
}

$pdo = getDbConnection();
if ($scope === 'overview') {
    $schoolYearId = isset($_GET['school_year_id']) ? (int) $_GET['school_year_id'] : null;
    if ($schoolYearId !== null && $schoolYearId < 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid school year.']);
        exit;
    }
    echo json_encode(adminAnalyticsOverview($pdo, $schoolYearId));
    exit;
}

if ($scope === 'students') {
    echo json_encode(adminAnalyticsStudents($pdo));
    exit;
}

$electionId = (int) ($_GET['id'] ?? 0);
if ($electionId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'A valid election ID is required.']);
    exit;
}
$analytics = adminAnalyticsElection($pdo, $electionId);
if ($analytics === null) {
    http_response_code(404);
    echo json_encode(['error' => 'Election not found.']);
    exit;
}
echo json_encode($analytics);

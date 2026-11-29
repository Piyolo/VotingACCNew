<?php

require_once __DIR__ . '/../../includes/functions.php';

startSecureSession();
requireAdminLogin();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid request body.']);
    exit;
}
if (!verifyCsrfToken($input['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['error' => 'Your session expired. Please refresh and try again.']);
    exit;
}

http_response_code(410);
echo json_encode(['error' => 'Archive all is no longer available. Use the Elections register to review past school years.']);

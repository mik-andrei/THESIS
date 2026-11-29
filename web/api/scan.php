<?php
declare(strict_types=1);

define('APP_INIT', true);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/AttendanceService.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed. Use POST.']);
    exit;
}

$actor = requireHardwareOrStaffAuth(['admin', 'teacher', 'gate']);

$rawBody = file_get_contents('php://input') ?: '';
$json = json_decode($rawBody, true);
$payload = is_array($json) ? $json : $_POST;

$identifier = (string) ($payload['rfid_uid'] ?? $payload['identifier'] ?? '');
$scanMode   = (string) ($payload['scan_mode'] ?? 'GATE');
$subjectId  = !empty($payload['subject_id']) ? (int) $payload['subject_id'] : null;
$deviceId   = (string) ($payload['device_id'] ?? 'GATE-01');

// Enforce RBAC: Gate operators can only submit GATE scans
if (($actor['role'] ?? '') === 'gate' && strtoupper($scanMode) !== 'GATE') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Gate operators are restricted to GATE scan mode.']);
    exit;
}

try {
    $pdo = getDb();
    $actorId = isset($actor['id']) ? (int) $actor['id'] : null;
    $result = AttendanceService::recordRfidScan($pdo, $identifier, $scanMode, $subjectId, $deviceId, $actorId);
    http_response_code($result['ok'] ? 200 : 422);
    echo json_encode($result);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database error while recording scan.', 'detail' => $e->getMessage()]);
}

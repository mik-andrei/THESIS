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

$actor = requireHardwareOrStaffAuth(['admin', 'teacher']);

$rawBody = file_get_contents('php://input') ?: '';
$json = json_decode($rawBody, true);
$payload = is_array($json) ? $json : $_POST;

$mode       = strtolower(trim((string) ($payload['mode'] ?? 'all')));
$targetDate = trim((string) ($payload['date'] ?? date('Y-m-d')));
$subjectId  = !empty($payload['subject_id']) ? (int) $payload['subject_id'] : null;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid date format. Expected YYYY-MM-DD.']);
    exit;
}

try {
    $pdo = getDb();
    $actorId = isset($actor['id']) ? (int) $actor['id'] : null;
    $actorLabel = (string) ($actor['username'] ?? 'system');

    if ($mode === 'subject') {
        if (!$subjectId) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'subject_id is required when mode=subject.']);
            exit;
        }
        $res = AttendanceService::evaluateSubjectAbsences($pdo, $subjectId, $targetDate, $actorId);
        logAudit($actorId, $actorLabel, "Evaluated subject absences (subject_id={$subjectId}, date={$targetDate})", 'Attendance');
        echo json_encode($res);
        exit;
    }

    if ($mode === 'consecutive') {
        $res = AttendanceService::evaluateConsecutiveAbsences($pdo, $targetDate);
        logAudit($actorId, $actorLabel, "Evaluated consecutive absences (date={$targetDate})", 'Analytics');
        echo json_encode($res);
        exit;
    }

    // mode === 'all': evaluate any specified subject + consecutive daily check
    $subjectRes = $subjectId
        ? AttendanceService::evaluateSubjectAbsences($pdo, $subjectId, $targetDate, $actorId)
        : null;
    $consecRes = AttendanceService::evaluateConsecutiveAbsences($pdo, $targetDate);

    logAudit($actorId, $actorLabel, "Ran full absence & SMS alert check ({$targetDate})", 'Analytics');
    echo json_encode([
        'ok'          => true,
        'date'        => $targetDate,
        'subject_run' => $subjectRes,
        'consecutive' => $consecRes,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Evaluation failed.', 'detail' => $e->getMessage()]);
}

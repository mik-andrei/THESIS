<?php
declare(strict_types=1);

define('APP_INIT', true);
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

$user = currentUser();
if ($user === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Authentication required.']);
    exit;
}

try {
    $pdo = getDb();
    $today = date('Y-m-d');

    $totalStudents = (int) $pdo->query('SELECT COUNT(*) FROM students WHERE status = "Active"')->fetchColumn();

    $presentStmt = $pdo->prepare('SELECT COUNT(DISTINCT student_id) FROM gate_logs WHERE attendance_date = ?');
    $presentStmt->execute([$today]);
    $gatePresentToday = (int) $presentStmt->fetchColumn();

    $lateStmt = $pdo->prepare('SELECT COUNT(DISTINCT student_id) FROM gate_logs WHERE attendance_date = ? AND entry_status = "Late"');
    $lateStmt->execute([$today]);
    $lateToday = (int) $lateStmt->fetchColumn();

    $openAlerts = (int) $pdo->query('SELECT COUNT(*) FROM attendance_alerts WHERE is_resolved = 0')->fetchColumn();

    $smsStats = $pdo->query(
        'SELECT
            SUM(CASE WHEN status = "Queued" OR status = "Sending" THEN 1 ELSE 0 END) AS queued,
            SUM(CASE WHEN status = "Sent" THEN 1 ELSE 0 END) AS sent,
            SUM(CASE WHEN status = "Failed" THEN 1 ELSE 0 END) AS failed
         FROM sms_logs'
    )->fetch();

    $recentScans = $pdo->query(
        'SELECT g.id, g.attendance_date, TIME_FORMAT(g.scan_time, "%h:%i %p") AS time_fmt,
                g.entry_status, g.tardy_minutes, g.device_id,
                s.student_number, s.rfid_uid, CONCAT(s.first_name, " ", s.last_name) AS student_name,
                c.classroom_code
         FROM gate_logs g
         JOIN students s ON s.id = g.student_id
         JOIN classrooms c ON c.id = s.classroom_id
         ORDER BY g.id DESC
         LIMIT 8'
    )->fetchAll();

    $recentAlerts = $pdo->query(
        'SELECT a.id, a.alert_date, a.alert_type, a.severity, a.title, a.description, a.is_resolved,
                CONCAT(s.first_name, " ", s.last_name) AS student_name, c.classroom_code
         FROM attendance_alerts a
         JOIN students s ON s.id = a.student_id
         JOIN classrooms c ON c.id = s.classroom_id
         ORDER BY a.id DESC
         LIMIT 6'
    )->fetchAll();

    echo json_encode([
        'ok'          => true,
        'server_time' => date('h:i:s A'),
        'stats'       => [
            'total_students' => $totalStudents,
            'present_today'  => $gatePresentToday,
            'late_today'     => $lateToday,
            'open_alerts'    => $openAlerts,
            'sms_queued'     => (int) ($smsStats['queued'] ?? 0),
            'sms_sent'       => (int) ($smsStats['sent'] ?? 0),
            'sms_failed'     => (int) ($smsStats['failed'] ?? 0),
        ],
        'recent_scans'  => $recentScans,
        'recent_alerts' => $recentAlerts,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}

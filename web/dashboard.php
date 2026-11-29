<?php
declare(strict_types=1);

define('APP_INIT', true);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/AttendanceService.php';

$user = requireLogin();
$role = $user['role'];
$isAdmin = ($role === 'admin');
$isAdminOrTeacher = in_array($role, ['admin', 'teacher'], true);

$pdo = getDb();
$flashSuccess = '';
$flashError = '';

// ============================================================================
// SERVER-SIDE RBAC POST ACTIONS
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formAction = (string) ($_POST['form_action'] ?? '');

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Security token expired. Please submit again.';
    } else {
        try {
            // 1. Add Student + Primary Guardian (Admin only)
            if ($formAction === 'add_student') {
                requireRole(['admin']);
                $studentNumber = strtoupper(trim((string) ($_POST['student_number'] ?? '')));
                $rfidUid       = strtoupper(trim((string) ($_POST['rfid_uid'] ?? '')));
                $firstName     = trim((string) ($_POST['first_name'] ?? ''));
                $lastName      = trim((string) ($_POST['last_name'] ?? ''));
                $classroomId   = (int) ($_POST['classroom_id'] ?? 0);
                $guardianName  = trim((string) ($_POST['guardian_name'] ?? ''));
                $relationship  = trim((string) ($_POST['relationship'] ?? 'Parent/Guardian'));
                $guardianPhone = AttendanceService::normalizePhone((string) ($_POST['guardian_phone'] ?? ''));

                if ($studentNumber === '' || $rfidUid === '' || $firstName === '' || $lastName === '' || $classroomId <= 0 || $guardianName === '' || $guardianPhone === '') {
                    throw new RuntimeException('All student, RFID UID, and parent phone fields are required.');
                }

                $pdo->beginTransaction();
                $insSt = $pdo->prepare(
                    'INSERT INTO students (student_number, rfid_uid, first_name, last_name, classroom_id, status)
                     VALUES (?, ?, ?, ?, ?, "Active")'
                );
                $insSt->execute([$studentNumber, $rfidUid, $firstName, $lastName, $classroomId]);
                $newStudentId = (int) $pdo->lastInsertId();

                $insGd = $pdo->prepare(
                    'INSERT INTO guardians (student_id, full_name, relationship, mobile_number, is_primary, sms_enabled)
                     VALUES (?, ?, ?, ?, 1, 1)'
                );
                $insGd->execute([$newStudentId, $guardianName, $relationship, $guardianPhone]);
                $pdo->commit();

                logAudit($user['id'], $user['username'], "Registered student {$studentNumber} (RFID {$rfidUid})", 'Students');
                $flashSuccess = "Student {$firstName} {$lastName} and guardian SMS contact ({$guardianPhone}) saved.";
            }

            // 2. Add Subject / Class Schedule (Admin only)
            elseif ($formAction === 'add_subject') {
                requireRole(['admin']);
                $subjectCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
                $subjectName = trim((string) ($_POST['subject_name'] ?? ''));
                $classroomId = (int) ($_POST['classroom_id'] ?? 0);
                $teacherId   = !empty($_POST['teacher_user_id']) ? (int) $_POST['teacher_user_id'] : null;
                $startTime   = trim((string) ($_POST['start_time'] ?? '08:00'));
                $endTime     = trim((string) ($_POST['end_time'] ?? '09:00'));
                $grace       = max(0, min(60, (int) ($_POST['late_grace_minutes'] ?? 15)));

                if ($subjectCode === '' || $subjectName === '' || $classroomId <= 0) {
                    throw new RuntimeException('Subject code, name, and classroom are required.');
                }

                $insSub = $pdo->prepare(
                    'INSERT INTO subjects (subject_code, subject_name, classroom_id, teacher_user_id, start_time, end_time, late_grace_minutes)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $insSub->execute([$subjectCode, $subjectName, $classroomId, $teacherId, $startTime, $endTime, $grace]);
                logAudit($user['id'], $user['username'], "Created subject {$subjectCode}", 'Subjects');
                $flashSuccess = "Subject {$subjectCode} ({$subjectName}) added.";
            }

            // 3. Resolve Attendance Alert (Admin or Teacher)
            elseif ($formAction === 'resolve_alert') {
                requireRole(['admin', 'teacher']);
                $alertId = (int) ($_POST['alert_id'] ?? 0);
                $pdo->prepare('UPDATE attendance_alerts SET is_resolved = 1 WHERE id = ?')->execute([$alertId]);
                logAudit($user['id'], $user['username'], "Resolved alert #{$alertId}", 'Alerts');
                $flashSuccess = "Alert #{$alertId} marked as resolved.";
            }

            // 4. Update Guardian Phone / SMS Toggle (Admin only)
            elseif ($formAction === 'update_guardian') {
                requireRole(['admin']);
                $guardianId = (int) ($_POST['guardian_id'] ?? 0);
                $phone      = AttendanceService::normalizePhone((string) ($_POST['mobile_number'] ?? ''));
                $smsEnabled = isset($_POST['sms_enabled']) ? 1 : 0;

                $pdo->prepare('UPDATE guardians SET mobile_number = ?, sms_enabled = ? WHERE id = ?')
                    ->execute([$phone, $smsEnabled, $guardianId]);
                logAudit($user['id'], $user['username'], "Updated guardian #{$guardianId} contact", 'Guardians');
                $flashSuccess = 'Guardian contact updated.';
            }

            // 5. Update User Role / Active Status (Admin only)
            elseif ($formAction === 'update_user_role') {
                requireRole(['admin']);
                $targetUserId = (int) ($_POST['target_user_id'] ?? 0);
                $newRole      = trim((string) ($_POST['new_role'] ?? 'teacher'));
                $isActive     = isset($_POST['is_active']) ? 1 : 0;

                if ($targetUserId === $user['id'] && (!$isActive || $newRole !== 'admin')) {
                    throw new RuntimeException('You cannot demote or deactivate your own active Administrator account.');
                }
                if (in_array($newRole, ['admin', 'teacher', 'gate'], true)) {
                    $pdo->prepare('UPDATE users SET role = ?, is_active = ? WHERE id = ?')
                        ->execute([$newRole, $isActive, $targetUserId]);
                    logAudit($user['id'], $user['username'], "Updated user #{$targetUserId} -> role={$newRole}, active={$isActive}", 'RBAC');
                    $flashSuccess = 'Staff account role and status updated.';
                }
            }

            // 6. Save System Settings & Thresholds (Admin only)
            elseif ($formAction === 'save_settings') {
                requireRole(['admin']);
                $pairs = [
                    'school_name'                   => trim((string) ($_POST['school_name'] ?? 'National High School')),
                    'gate_cutoff_time'              => trim((string) ($_POST['gate_cutoff_time'] ?? '07:30:00')),
                    'consecutive_absence_threshold' => (string) max(2, min(10, (int) ($_POST['consecutive_absence_threshold'] ?? 3))),
                    'send_absence_sms'              => isset($_POST['send_absence_sms']) ? '1' : '0',
                    'send_gate_arrival_sms'         => isset($_POST['send_gate_arrival_sms']) ? '1' : '0',
                ];
                $stmt = $pdo->prepare(
                    'INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
                );
                foreach ($pairs as $k => $v) {
                    $stmt->execute([$k, $v]);
                }
                logAudit($user['id'], $user['username'], 'Updated system thresholds & SMS settings', 'Settings');
                $flashSuccess = 'System thresholds and SMS preferences saved.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $flashError = $e->getMessage();
        }
    }
}

// ============================================================================
// READ QUERIES FOR DASHBOARD VIEWS
// ============================================================================
$today = date('Y-m-d');
$settings = AttendanceService::getSettings($pdo);

$totalStudents = (int) $pdo->query('SELECT COUNT(*) FROM students WHERE status = "Active"')->fetchColumn();

$presentStmt = $pdo->prepare('SELECT COUNT(DISTINCT student_id) FROM gate_logs WHERE attendance_date = ?');
$presentStmt->execute([$today]);
$presentToday = (int) $presentStmt->fetchColumn();

$lateStmt = $pdo->prepare('SELECT COUNT(DISTINCT student_id) FROM gate_logs WHERE attendance_date = ? AND entry_status = "Late"');
$lateStmt->execute([$today]);
$lateToday = (int) $lateStmt->fetchColumn();

$openAlertsCount = (int) $pdo->query('SELECT COUNT(*) FROM attendance_alerts WHERE is_resolved = 0')->fetchColumn();

$smsCounts = $pdo->query(
    'SELECT
        SUM(CASE WHEN status IN ("Queued", "Sending") THEN 1 ELSE 0 END) AS queued,
        SUM(CASE WHEN status = "Sent" THEN 1 ELSE 0 END) AS sent,
        SUM(CASE WHEN status = "Failed" THEN 1 ELSE 0 END) AS failed
     FROM sms_logs'
)->fetch();

$recentGateLogs = $pdo->query(
    'SELECT g.*, TIME_FORMAT(g.scan_time, "%h:%i %p") AS time_fmt,
            s.student_number, s.rfid_uid, CONCAT(s.first_name, " ", s.last_name) AS student_name,
            c.classroom_code
     FROM gate_logs g
     JOIN students s ON s.id = g.student_id
     JOIN classrooms c ON c.id = s.classroom_id
     ORDER BY g.id DESC LIMIT 20'
)->fetchAll();

$classrooms = $pdo->query('SELECT * FROM classrooms ORDER BY grade_level, section')->fetchAll();

$subjects = $pdo->query(
    'SELECT sub.*, c.classroom_code, u.full_name AS teacher_name
     FROM subjects sub
     JOIN classrooms c ON c.id = sub.classroom_id
     LEFT JOIN users u ON u.id = sub.teacher_user_id
     WHERE sub.status = "Active"
     ORDER BY sub.start_time ASC'
)->fetchAll();

$subjectLogs = [];
$alertsList = [];
$studentsList = [];
$guardiansList = [];
$smsLogsList = [];

if ($isAdminOrTeacher) {
    $subjectLogs = $pdo->query(
        'SELECT sa.*, TIME_FORMAT(sa.scan_time, "%h:%i %p") AS time_fmt,
                s.student_number, CONCAT(s.first_name, " ", s.last_name) AS student_name,
                sub.subject_code, sub.subject_name, c.classroom_code
         FROM subject_attendance sa
         JOIN students s ON s.id = sa.student_id
         JOIN subjects sub ON sub.id = sa.subject_id
         JOIN classrooms c ON c.id = s.classroom_id
         ORDER BY sa.id DESC LIMIT 40'
    )->fetchAll();

    $alertsList = $pdo->query(
        'SELECT a.*, s.student_number, CONCAT(s.first_name, " ", s.last_name) AS student_name,
                c.classroom_code, sub.subject_code
         FROM attendance_alerts a
         JOIN students s ON s.id = a.student_id
         JOIN classrooms c ON c.id = s.classroom_id
         LEFT JOIN subjects sub ON sub.id = a.subject_id
         ORDER BY a.is_resolved ASC, a.id DESC LIMIT 50'
    )->fetchAll();

    $studentsList = $pdo->query(
        'SELECT s.*, c.classroom_code, c.grade_level, c.section,
                g.full_name AS guardian_name, g.mobile_number AS guardian_phone
         FROM students s
         JOIN classrooms c ON c.id = s.classroom_id
         LEFT JOIN guardians g ON g.student_id = s.id AND g.is_primary = 1
         ORDER BY c.classroom_code, s.last_name'
    )->fetchAll();

    $guardiansList = $pdo->query(
        'SELECT g.*, s.student_number, CONCAT(s.first_name, " ", s.last_name) AS student_name, c.classroom_code
         FROM guardians g
         JOIN students s ON s.id = g.student_id
         JOIN classrooms c ON c.id = s.classroom_id
         ORDER BY g.id DESC'
    )->fetchAll();

    $smsLogsList = $pdo->query(
        'SELECT m.*, s.student_number, CONCAT(s.first_name, " ", s.last_name) AS student_name
         FROM sms_logs m
         JOIN students s ON s.id = m.student_id
         ORDER BY m.id DESC LIMIT 50'
    )->fetchAll();
}

$usersList = [];
$auditLogsList = [];
$teachersOnly = [];
if ($isAdmin) {
    $usersList = $pdo->query('SELECT id, username, email, full_name, role, is_active, last_login_at, created_at FROM users ORDER BY id ASC')->fetchAll();
    $teachersOnly = array_values(array_filter($usersList, static fn(array $u): bool => in_array($u['role'], ['teacher', 'admin'], true)));
    $auditLogsList = $pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 40')->fetchAll();
}

$defaultView = ($role === 'gate') ? 'gate' : 'overview';
$csrf = csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($settings['school_name'], ENT_QUOTES, 'UTF-8') ?> — Attendance Portal</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app-shell">

    <!-- ==================================================================
         SIDEBAR (RBAC Filtered)
    =================================================================== -->
    <aside class="sidebar">
        <div class="sidebar-brand">
            <div class="sidebar-mark">DLSU-D</div>
            <div>
                <strong>Attendance System</strong>
                <small>RFID &amp; SMS Cloud Portal</small>
            </div>
        </div>

        <div class="nav-section-label">Monitoring</div>

        <?php if ($isAdminOrTeacher): ?>
            <button class="nav-btn <?= $defaultView === 'overview' ? 'active' : '' ?>" data-view="overview" onclick="switchView('overview')">
                <span>Dashboard</span>
            </button>
        <?php endif; ?>

        <button class="nav-btn <?= $defaultView === 'gate' ? 'active' : '' ?>" data-view="gate" onclick="switchView('gate')">
            <span>Gate RFID Scanner</span>
        </button>

        <?php if ($isAdminOrTeacher): ?>
            <button class="nav-btn" data-view="subjects" onclick="switchView('subjects')">
                <span>Subject Attendance</span>
            </button>
            <button class="nav-btn" data-view="alerts" onclick="switchView('alerts')">
                <span>Absence Alerts</span>
                <?php if ($openAlertsCount > 0): ?>
                    <span class="nav-pill"><?= $openAlertsCount ?></span>
                <?php endif; ?>
            </button>

            <div class="nav-section-label">Records &amp; Hardware SMS</div>
            <button class="nav-btn" data-view="students" onclick="switchView('students')">
                <span>Students &amp; RFID</span>
            </button>
            <button class="nav-btn" data-view="guardians" onclick="switchView('guardians')">
                <span>Parents / Guardians</span>
            </button>
            <button class="nav-btn" data-view="sms" onclick="switchView('sms')">
                <span>USB SMS Queue</span>
            </button>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
            <div class="nav-section-label">Administration</div>
            <button class="nav-btn" data-view="rbac" onclick="switchView('rbac')">
                <span>Staff &amp; RBAC Roles</span>
            </button>
            <button class="nav-btn" data-view="settings" onclick="switchView('settings')">
                <span>Settings &amp; Audit</span>
            </button>
        <?php endif; ?>

        <div class="sidebar-footer">
            <div class="user-chip">
                <div class="user-avatar"><?= htmlspecialchars(strtoupper(substr($user['full_name'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></div>
                <div>
                    <strong><?= htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <small><?= htmlspecialchars(roleLabel($role), ENT_QUOTES, 'UTF-8') ?></small>
                </div>
            </div>
            <a href="logout.php" class="logout-link">Sign Out</a>
        </div>
    </aside>

    <!-- ==================================================================
         MAIN WORKSPACE
    =================================================================== -->
    <div class="workspace">
        <header class="topbar">
            <div class="topbar-left">
                <strong><?= htmlspecialchars($settings['school_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                <span>/</span>
                <span class="role-tag"><?= htmlspecialchars(roleLabel($role), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="topbar-right">
                <span class="live-indicator"><span class="live-dot"></span> Cloud MySQL Connected</span>
                <span id="liveServerClock" class="mono"><?= date('h:i:s A') ?></span>
            </div>
        </header>

        <main class="page-container">

            <?php if ($flashSuccess !== ''): ?>
                <div class="alert alert-success"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if ($flashError !== ''): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <?php if ($isAdminOrTeacher): ?>
            <!-- ==========================================================
                 1. OVERVIEW DASHBOARD
            =========================================================== -->
            <section id="view-overview" class="view-section <?= $defaultView === 'overview' ? 'active' : '' ?>">
                <div class="section-header">
                    <div>
                        <h1>Attendance Overview</h1>
                        <p>Live RFID gate arrivals, subject verification, pattern alerts, and parent SMS status.</p>
                    </div>
                    <div class="header-actions">
                        <button class="btn btn-outline" onclick="switchView('subjects')">Check Subject Class</button>
                        <button class="btn btn-primary" onclick="switchView('alerts')">Review Absence Alerts</button>
                    </div>
                </div>

                <div class="metrics-grid">
                    <div class="metric-card">
                        <div class="metric-label">Active Students</div>
                        <div class="metric-value" id="statTotalStudents"><?= $totalStudents ?></div>
                        <div class="metric-sub">Enrolled with RFID tags</div>
                    </div>
                    <div class="metric-card">
                        <div class="metric-label">Gate Present Today</div>
                        <div class="metric-value" id="statPresentToday"><?= $presentToday ?></div>
                        <div class="metric-sub"><?= htmlspecialchars($today) ?></div>
                    </div>
                    <div class="metric-card">
                        <div class="metric-label">Late Arrivals Today</div>
                        <div class="metric-value" id="statLateToday"><?= $lateToday ?></div>
                        <div class="metric-sub">Cutoff: <?= htmlspecialchars(substr($settings['gate_cutoff_time'], 0, 5)) ?></div>
                    </div>
                    <div class="metric-card">
                        <div class="metric-label">Open Absence Alerts</div>
                        <div class="metric-value" id="statOpenAlerts"><?= $openAlertsCount ?></div>
                        <div class="metric-sub">3-consecutive &amp; skipped subjects</div>
                    </div>
                </div>

                <div class="split-grid">
                    <div class="card">
                        <div class="card-head">
                            <div>
                                <h2>Recent RFID Gate Scans</h2>
                                <p>Updates automatically every 5 seconds when hardware taps</p>
                            </div>
                            <button class="btn btn-outline btn-sm" onclick="switchView('gate')">Open Scanner</button>
                        </div>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>RFID UID</th>
                                        <th>Section</th>
                                        <th>Timestamp</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="liveGateTableBody">
                                    <?php if (empty($recentGateLogs)): ?>
                                        <tr><td colspan="5">No gate RFID scans recorded yet.</td></tr>
                                    <?php else: foreach (array_slice($recentGateLogs, 0, 8) as $log): ?>
                                        <tr>
                                            <td>
                                                <strong><?= htmlspecialchars($log['student_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                                <span class="subtext"><?= htmlspecialchars($log['student_number'], ENT_QUOTES, 'UTF-8') ?></span>
                                            </td>
                                            <td class="mono"><?= htmlspecialchars($log['rfid_uid'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($log['classroom_code'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($log['attendance_date'] . ' ' . $log['time_fmt'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td>
                                                <span class="badge <?= $log['entry_status'] === 'Late' ? 'badge-warn' : 'badge-success' ?>">
                                                    <?= htmlspecialchars($log['entry_status'], ENT_QUOTES, 'UTF-8') ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-head">
                            <div>
                                <h2>Latest Pattern &amp; Subject Alerts</h2>
                                <p>3 consecutive absences &amp; missed classes</p>
                            </div>
                            <button class="btn btn-outline btn-sm" onclick="switchView('alerts')">View All</button>
                        </div>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Alert</th>
                                        <th>Severity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($alertsList)): ?>
                                        <tr><td colspan="2">No unresolved attendance alerts.</td></tr>
                                    <?php else: foreach (array_slice($alertsList, 0, 5) as $al): ?>
                                        <tr>
                                            <td>
                                                <strong><?= htmlspecialchars($al['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                                                <span class="subtext"><?= htmlspecialchars($al['alert_date'], ENT_QUOTES, 'UTF-8') ?></span>
                                            </td>
                                            <td>
                                                <span class="badge <?= $al['severity'] === 'Critical' ? 'badge-danger' : 'badge-warn' ?>">
                                                    <?= htmlspecialchars($al['severity'], ENT_QUOTES, 'UTF-8') ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>
            <?php endif; ?>

            <!-- ==========================================================
                 2. GATE RFID SCANNER (Accessible to Admin, Teacher, Gate)
            =========================================================== -->
            <section id="view-gate" class="view-section <?= $defaultView === 'gate' ? 'active' : '' ?>">
                <div class="section-header">
                    <div>
                        <h1>Gate RFID Monitoring</h1>
                        <p>Accepts live RFID taps from the Python Hardware Bridge, ESP32 RFID reader, or direct USB HID RFID reader.</p>
                    </div>
                </div>

                <div class="card">
                    <div class="card-head">
                        <div>
                            <h2>Live Gate RFID Terminal</h2>
                            <p>Focus the input box below to scan with a USB HID RFID reader (or test with e.g. <span class="mono">04A1B2C301</span>).</p>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="rfid-terminal">
                            <form onsubmit="submitRfidScan(event, 'GATE')">
                                <input type="hidden" name="device_id" value="GATE-CONSOLE-01">
                                <label for="gateRfidInput"><strong>Tap Student RFID Card (or enter RFID UID / Student No.)</strong></label>
                                <div class="rfid-input-row">
                                    <input type="text" id="gateRfidInput" name="rfid_uid" placeholder="Scan RFID tag e.g. 04A1B2C301" autocomplete="off" required>
                                    <button type="submit" class="btn btn-primary">Record Gate Tap</button>
                                </div>
                            </form>
                            <div class="scan-feedback"></div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-head">
                        <h2>Recent Gate Entry Log</h2>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>RFID UID</th>
                                    <th>Section</th>
                                    <th>Date &amp; Time</th>
                                    <th>Tardy</th>
                                    <th>Device</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recentGateLogs)): ?>
                                    <tr><td colspan="7">No gate entries recorded yet.</td></tr>
                                <?php else: foreach ($recentGateLogs as $g): ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($g['student_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <span class="subtext"><?= htmlspecialchars($g['student_number'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td class="mono"><?= htmlspecialchars($g['rfid_uid'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($g['classroom_code'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($g['attendance_date'] . ' ' . $g['time_fmt'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= (int) $g['tardy_minutes'] ?> min</td>
                                        <td class="mono"><?= htmlspecialchars($g['device_id'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <span class="badge <?= $g['entry_status'] === 'Late' ? 'badge-warn' : 'badge-success' ?>">
                                                <?= htmlspecialchars($g['entry_status'], ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <?php if ($isAdminOrTeacher): ?>
            <!-- ==========================================================
                 3. SUBJECT / CLASS ATTENDANCE & SPECIFIC SUBJECT ABSENCES
            =========================================================== -->
            <section id="view-subjects" class="view-section">
                <div class="section-header">
                    <div>
                        <h1>Subject &amp; Classroom Attendance</h1>
                        <p>Scan RFID per subject class, or finalize class attendance to log subject absences / class-cutting and notify parents via USB SMS.</p>
                    </div>
                    <?php if ($isAdmin): ?>
                        <button class="btn btn-primary" onclick="openModal('modalAddSubject')">+ Add Subject</button>
                    <?php endif; ?>
                </div>

                <div id="subjectEvalBanner" style="display:none;"></div>

                <div class="split-grid">
                    <div class="card">
                        <div class="card-head">
                            <div>
                                <h2>Classroom RFID Subject Scan</h2>
                                <p>Verify student presence in a specific scheduled subject</p>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="rfid-terminal">
                                <form onsubmit="submitRfidScan(event, 'SUBJECT')">
                                    <input type="hidden" name="device_id" value="ROOM-READER-01">
                                    <div class="field" style="margin-bottom:10px;">
                                        <label for="scanSubjectSelect">Select Active Subject / Class</label>
                                        <select id="scanSubjectSelect" name="subject_id" required>
                                            <?php foreach ($subjects as $sub): ?>
                                                <option value="<?= (int) $sub['id'] ?>">
                                                    <?= htmlspecialchars($sub['subject_code'] . ' — ' . $sub['subject_name'] . ' (' . $sub['classroom_code'] . ', ' . substr($sub['start_time'], 0, 5) . ')', ENT_QUOTES, 'UTF-8') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="rfid-input-row">
                                        <input type="text" name="rfid_uid" placeholder="Tap student RFID tag for this class..." autocomplete="off" required>
                                        <button type="submit" class="btn btn-primary">Verify Class Attendance</button>
                                    </div>
                                </form>
                                <div class="scan-feedback"></div>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-head">
                            <div>
                                <h2>Finalize Subject &amp; Notify Parents</h2>
                                <p>Detects students who skipped/missed this specific subject</p>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="stack-form">
                                <div class="field">
                                    <label for="evalSubjectId">Subject Class</label>
                                    <select id="evalSubjectId">
                                        <?php foreach ($subjects as $sub): ?>
                                            <option value="<?= (int) $sub['id'] ?>">
                                                <?= htmlspecialchars($sub['subject_code'] . ' — ' . $sub['subject_name'] . ' (' . $sub['classroom_code'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="field">
                                    <label for="evalSubjectDate">Class Date</label>
                                    <input type="date" id="evalSubjectDate" value="<?= htmlspecialchars($today) ?>">
                                </div>
                                <button type="button" class="btn btn-warn btn-block" onclick="triggerEvaluation('subject', 'evalSubjectId', 'evalSubjectDate', 'subjectEvalBanner')">
                                    Check Missing Students &amp; Queue Parent SMS
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-head">
                        <h2>Subject Attendance Log</h2>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Subject</th>
                                    <th>Section</th>
                                    <th>Student</th>
                                    <th>Scan Time</th>
                                    <th>Status</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($subjectLogs)): ?>
                                    <tr><td colspan="7">No subject attendance records yet.</td></tr>
                                <?php else: foreach ($subjectLogs as $sl): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($sl['attendance_date'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($sl['subject_code'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <span class="subtext"><?= htmlspecialchars($sl['subject_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td><?= htmlspecialchars($sl['classroom_code'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($sl['student_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <span class="subtext"><?= htmlspecialchars($sl['student_number'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td><?= htmlspecialchars($sl['time_fmt'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <?php if ((int) $sl['is_cutting'] === 1): ?>
                                                <span class="badge badge-danger">Cutting Class</span>
                                            <?php elseif ($sl['status'] === 'Absent'): ?>
                                                <span class="badge badge-danger">Absent</span>
                                            <?php elseif ($sl['status'] === 'Late'): ?>
                                                <span class="badge badge-warn">Late</span>
                                            <?php else: ?>
                                                <span class="badge badge-success"><?= htmlspecialchars($sl['status'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars((string) ($sl['remarks'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- ==========================================================
                 4. ABSENCE ALERTS & 3-CONSECUTIVE ABSENCE ENGINE
            =========================================================== -->
            <section id="view-alerts" class="view-section">
                <div class="section-header">
                    <div>
                        <h1>Attendance Pattern Alerts</h1>
                        <p>Automatically logs <strong><?= (int) $settings['consecutive_absence_threshold'] ?>+ Consecutive Absences</strong> and <strong>Missed Specific Subjects</strong>, and queues SMS notifications to parents.</p>
                    </div>
                    <div class="header-actions">
                        <input type="date" id="consecCheckDate" value="<?= htmlspecialchars($today) ?>" style="width:155px;">
                        <button class="btn btn-primary" onclick="triggerEvaluation('consecutive', null, 'consecCheckDate', 'consecEvalBanner')">
                            Run <?= (int) $settings['consecutive_absence_threshold'] ?>-Consecutive Absence Check
                        </button>
                    </div>
                </div>

                <div id="consecEvalBanner" style="display:none;"></div>

                <div class="card">
                    <div class="card-head">
                        <h2>Logged Website Alerts (Stored in Cloud MySQL)</h2>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Student</th>
                                    <th>Section</th>
                                    <th>Type</th>
                                    <th>Details</th>
                                    <th>Severity</th>
                                    <th>State</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($alertsList)): ?>
                                    <tr><td colspan="7">No attendance alerts triggered yet.</td></tr>
                                <?php else: foreach ($alertsList as $al): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($al['alert_date'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($al['student_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <span class="subtext"><?= htmlspecialchars($al['student_number'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td><?= htmlspecialchars($al['classroom_code'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="badge badge-info"><?= htmlspecialchars($al['alert_type'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td>
                                            <strong><?= htmlspecialchars($al['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <span class="subtext"><?= htmlspecialchars($al['description'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td>
                                            <span class="badge <?= $al['severity'] === 'Critical' ? 'badge-danger' : 'badge-warn' ?>">
                                                <?= htmlspecialchars($al['severity'], ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ((int) $al['is_resolved'] === 1): ?>
                                                <span class="badge badge-neutral">Resolved</span>
                                            <?php else: ?>
                                                <form method="POST" action="dashboard.php#alerts" style="display:inline;">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="form_action" value="resolve_alert">
                                                    <input type="hidden" name="alert_id" value="<?= (int) $al['id'] ?>">
                                                    <button type="submit" class="btn btn-outline btn-sm">Resolve</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- ==========================================================
                 5. STUDENTS & RFID DIRECTORY
            =========================================================== -->
            <section id="view-students" class="view-section">
                <div class="section-header">
                    <div>
                        <h1>Students &amp; RFID Cards</h1>
                        <p>Each student's RFID UID is linked to their section and primary parent/guardian SMS number.</p>
                    </div>
                    <?php if ($isAdmin): ?>
                        <button class="btn btn-primary" onclick="openModal('modalAddStudent')">+ Register Student &amp; Guardian</button>
                    <?php endif; ?>
                </div>

                <div class="card">
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Student No.</th>
                                    <th>Full Name</th>
                                    <th>RFID Card UID</th>
                                    <th>Section</th>
                                    <th>Primary Parent &amp; Phone</th>
                                    <th>Consecutive Absences</th>
                                    <th>Risk Classification</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($studentsList as $st): ?>
                                    <tr>
                                        <td class="mono"><?= htmlspecialchars($st['student_number'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><strong><?= htmlspecialchars($st['first_name'] . ' ' . $st['last_name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td class="mono"><?= htmlspecialchars($st['rfid_uid'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($st['classroom_code'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <?= htmlspecialchars((string) ($st['guardian_name'] ?? '—'), ENT_QUOTES, 'UTF-8') ?>
                                            <span class="subtext mono"><?= htmlspecialchars((string) ($st['guardian_phone'] ?? 'No number'), ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td><strong><?= (int) $st['consecutive_absences'] ?></strong> day(s)</td>
                                        <td>
                                            <?php
                                            $rBadge = match ($st['risk_level']) {
                                                'At-Risk'   => 'badge-danger',
                                                'Watchlist' => 'badge-warn',
                                                default     => 'badge-success',
                                            };
                                            ?>
                                            <span class="badge <?= $rBadge ?>"><?= htmlspecialchars($st['risk_level'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- ==========================================================
                 6. PARENTS / GUARDIANS (SMS Contacts in DB)
            =========================================================== -->
            <section id="view-guardians" class="view-section">
                <div class="section-header">
                    <div>
                        <h1>Parent &amp; Guardian Contacts</h1>
                        <p>Phone numbers stored in Cloud MySQL used by the USB SMS Hardware Module (<span class="mono">SIM7600G-H</span>).</p>
                    </div>
                </div>

                <div class="card">
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Parent / Guardian</th>
                                    <th>Relationship</th>
                                    <th>Student</th>
                                    <th>Section</th>
                                    <th>Mobile Number</th>
                                    <th>SMS Alerts</th>
                                    <?php if ($isAdmin): ?><th>Action</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($guardiansList as $gd): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($gd['full_name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars($gd['relationship'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <?= htmlspecialchars($gd['student_name'], ENT_QUOTES, 'UTF-8') ?>
                                            <span class="subtext"><?= htmlspecialchars($gd['student_number'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td><?= htmlspecialchars($gd['classroom_code'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <?php if ($isAdmin): ?>
                                            <td colspan="3">
                                                <form method="POST" action="dashboard.php#guardians" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="form_action" value="update_guardian">
                                                    <input type="hidden" name="guardian_id" value="<?= (int) $gd['id'] ?>">
                                                    <input type="text" name="mobile_number" value="<?= htmlspecialchars($gd['mobile_number'], ENT_QUOTES, 'UTF-8') ?>" class="mono" style="width:165px;">
                                                    <label style="display:inline-flex; align-items:center; gap:5px; font-size:12.5px;">
                                                        <input type="checkbox" name="sms_enabled" value="1" <?= (int) $gd['sms_enabled'] === 1 ? 'checked' : '' ?>>
                                                        Enabled
                                                    </label>
                                                    <button type="submit" class="btn btn-outline btn-sm">Save</button>
                                                </form>
                                            </td>
                                        <?php else: ?>
                                            <td class="mono"><?= htmlspecialchars($gd['mobile_number'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td>
                                                <span class="badge <?= (int) $gd['sms_enabled'] === 1 ? 'badge-success' : 'badge-neutral' ?>">
                                                    <?= (int) $gd['sms_enabled'] === 1 ? 'Enabled' : 'Paused' ?>
                                                </span>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- ==========================================================
                 7. USB SMS HARDWARE QUEUE & DELIVERY LOGS
            =========================================================== -->
            <section id="view-sms" class="view-section">
                <div class="section-header">
                    <div>
                        <h1>USB SMS Hardware Queue &amp; Logs</h1>
                        <p>Queued messages are automatically fetched and sent by <span class="mono">hardware/laptop_bridge/bridge.py</span> over the laptop's USB GSM/LTE modem.</p>
                    </div>
                </div>

                <div class="metrics-grid">
                    <div class="metric-card">
                        <div class="metric-label">Queued / Sending</div>
                        <div class="metric-value" id="statSmsQueued"><?= (int) ($smsCounts['queued'] ?? 0) ?></div>
                        <div class="metric-sub">Awaiting USB modem pickup</div>
                    </div>
                    <div class="metric-card">
                        <div class="metric-label">Sent via Hardware</div>
                        <div class="metric-value" id="statSmsSent"><?= (int) ($smsCounts['sent'] ?? 0) ?></div>
                        <div class="metric-sub">AT+CMGS confirmed</div>
                    </div>
                    <div class="metric-card">
                        <div class="metric-label">Failed</div>
                        <div class="metric-value" id="statSmsFailed"><?= (int) ($smsCounts['failed'] ?? 0) ?></div>
                        <div class="metric-sub">Can be retried</div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-head">
                        <h2>Outbound Parent SMS Log</h2>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Queued At</th>
                                    <th>Parent &amp; Phone</th>
                                    <th>Student</th>
                                    <th>Trigger</th>
                                    <th>Message Content</th>
                                    <th>Status</th>
                                    <th>Modem Response</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($smsLogsList)): ?>
                                    <tr><td colspan="7">No SMS messages queued yet.</td></tr>
                                <?php else: foreach ($smsLogsList as $sms): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($sms['queued_at'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($sms['recipient_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <span class="subtext mono"><?= htmlspecialchars($sms['recipient_phone'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td><?= htmlspecialchars($sms['student_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="badge badge-info"><?= htmlspecialchars($sms['notification_type'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td style="max-width:340px;"><?= htmlspecialchars($sms['message_content'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <?php
                                            $sBadge = match ($sms['status']) {
                                                'Sent'   => 'badge-success',
                                                'Failed' => 'badge-danger',
                                                default  => 'badge-warn',
                                            };
                                            ?>
                                            <span class="badge <?= $sBadge ?>"><?= htmlspecialchars($sms['status'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php if ($sms['status'] === 'Failed'): ?>
                                                <button class="btn btn-outline btn-sm" onclick="retrySms(<?= (int) $sms['id'] ?>)">Retry</button>
                                            <?php endif; ?>
                                        </td>
                                        <td class="mono"><?= htmlspecialchars((string) ($sms['modem_response'] ?? 'Pending pickup'), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
            <!-- ==========================================================
                 8. RBAC STAFF MANAGEMENT (Admin Only)
            =========================================================== -->
            <section id="view-rbac" class="view-section">
                <div class="section-header">
                    <div>
                        <h1>Role-Based Access Control (RBAC)</h1>
                        <p>Manage Administrator, Teacher/Adviser, and Gate Operator permissions.</p>
                    </div>
                </div>

                <div class="card">
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Full Name</th>
                                    <th>Username &amp; Email</th>
                                    <th>Last Sign In</th>
                                    <th>Role &amp; Access</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($usersList as $u): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($u['full_name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td>
                                            <span class="mono"><?= htmlspecialchars($u['username'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="subtext"><?= htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td><?= htmlspecialchars((string) ($u['last_login_at'] ?? 'Never'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <form method="POST" action="dashboard.php#rbac" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="form_action" value="update_user_role">
                                                <input type="hidden" name="target_user_id" value="<?= (int) $u['id'] ?>">
                                                <select name="new_role" style="width:170px;">
                                                    <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Administrator</option>
                                                    <option value="teacher" <?= $u['role'] === 'teacher' ? 'selected' : '' ?>>Teacher / Adviser</option>
                                                    <option value="gate" <?= $u['role'] === 'gate' ? 'selected' : '' ?>>Gate Operator</option>
                                                </select>
                                                <label style="display:inline-flex; align-items:center; gap:5px; font-size:12.5px;">
                                                    <input type="checkbox" name="is_active" value="1" <?= (int) $u['is_active'] === 1 ? 'checked' : '' ?>>
                                                    Active
                                                </label>
                                                <button type="submit" class="btn btn-outline btn-sm">Update</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- ==========================================================
                 9. SYSTEM THRESHOLDS & SECURITY AUDIT LOG (Admin Only)
            =========================================================== -->
            <section id="view-settings" class="view-section">
                <div class="section-header">
                    <div>
                        <h1>System Thresholds &amp; Audit Log</h1>
                        <p>Configure gate cutoff times, consecutive absence threshold, SMS triggers, and review audit events.</p>
                    </div>
                </div>

                <div class="split-grid">
                    <div class="card">
                        <div class="card-head">
                            <h2>Attendance &amp; SMS Rules</h2>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="dashboard.php#settings" class="stack-form">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="form_action" value="save_settings">

                                <div class="field">
                                    <label for="school_name">School / Header Name</label>
                                    <input type="text" id="school_name" name="school_name" value="<?= htmlspecialchars($settings['school_name'], ENT_QUOTES, 'UTF-8') ?>" required>
                                </div>

                                <div class="grid-2">
                                    <div class="field">
                                        <label for="gate_cutoff_time">Gate Late Cutoff Time</label>
                                        <input type="time" id="gate_cutoff_time" name="gate_cutoff_time" step="1" value="<?= htmlspecialchars($settings['gate_cutoff_time'], ENT_QUOTES, 'UTF-8') ?>" required>
                                    </div>
                                    <div class="field">
                                        <label for="consecutive_absence_threshold">Consecutive Absence Alert Threshold</label>
                                        <input type="number" id="consecutive_absence_threshold" name="consecutive_absence_threshold" min="2" max="10" value="<?= (int) $settings['consecutive_absence_threshold'] ?>" required>
                                    </div>
                                </div>

                                <label style="display:flex; align-items:center; gap:8px;">
                                    <input type="checkbox" name="send_absence_sms" value="1" <?= ($settings['send_absence_sms'] ?? '1') === '1' ? 'checked' : '' ?>>
                                    <span>Queue Parent SMS on 3+ Consecutive Absences &amp; Missed Specific Subjects</span>
                                </label>

                                <label style="display:flex; align-items:center; gap:8px;">
                                    <input type="checkbox" name="send_gate_arrival_sms" value="1" <?= ($settings['send_gate_arrival_sms'] ?? '0') === '1' ? 'checked' : '' ?>>
                                    <span>Also Queue Parent SMS on Daily Gate Arrival</span>
                                </label>

                                <button type="submit" class="btn btn-primary">Save Configuration</button>
                            </form>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-head">
                            <h2>Recent Security Audit Log</h2>
                        </div>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Time</th>
                                        <th>Actor</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (array_slice($auditLogsList, 0, 10) as $au): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($au['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="mono"><?= htmlspecialchars($au['actor_label'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($au['action'], ENT_QUOTES, 'UTF-8') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>
            <?php endif; ?>

        </main>
    </div>
</div>

<?php if ($isAdmin): ?>
<!-- ======================================================================
     MODAL: REGISTER STUDENT + RFID + PRIMARY GUARDIAN
======================================================================= -->
<div id="modalAddStudent" class="modal-backdrop">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3>Register Student &amp; Guardian SMS</h3>
            <button class="modal-close" onclick="closeModal('modalAddStudent')">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="dashboard.php#students" class="stack-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="form_action" value="add_student">

                <div class="grid-2">
                    <div class="field">
                        <label>Student Number</label>
                        <input type="text" name="student_number" placeholder="20260006" required>
                    </div>
                    <div class="field">
                        <label>RFID Card UID</label>
                        <input type="text" name="rfid_uid" placeholder="Scan or type UID" class="mono" required>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="field">
                        <label>First Name</label>
                        <input type="text" name="first_name" required>
                    </div>
                    <div class="field">
                        <label>Last Name</label>
                        <input type="text" name="last_name" required>
                    </div>
                </div>

                <div class="field">
                    <label>Assigned Classroom / Section</label>
                    <select name="classroom_id" required>
                        <?php foreach ($classrooms as $c): ?>
                            <option value="<?= (int) $c['id'] ?>">
                                <?= htmlspecialchars($c['classroom_code'] . ' — ' . $c['room_name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="divider" style="margin:6px 0;"></div>

                <div class="grid-2">
                    <div class="field">
                        <label>Parent / Guardian Name</label>
                        <input type="text" name="guardian_name" placeholder="Full Name" required>
                    </div>
                    <div class="field">
                        <label>Relationship</label>
                        <input type="text" name="relationship" value="Parent/Guardian" required>
                    </div>
                </div>

                <div class="field">
                    <label>Parent Mobile Number (for USB SMS Module)</label>
                    <input type="text" name="guardian_phone" placeholder="+639171234567 or 09171234567" class="mono" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Save Student &amp; Parent Contact</button>
            </form>
        </div>
    </div>
</div>

<!-- ======================================================================
     MODAL: ADD SUBJECT / SCHEDULE
======================================================================= -->
<div id="modalAddSubject" class="modal-backdrop">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3>Add Scheduled Subject</h3>
            <button class="modal-close" onclick="closeModal('modalAddSubject')">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="dashboard.php#subjects" class="stack-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="form_action" value="add_subject">

                <div class="grid-2">
                    <div class="field">
                        <label>Subject Code</label>
                        <input type="text" name="subject_code" placeholder="FIL-7A" required>
                    </div>
                    <div class="field">
                        <label>Classroom / Section</label>
                        <select name="classroom_id" required>
                            <?php foreach ($classrooms as $c): ?>
                                <option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['classroom_code'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="field">
                    <label>Subject Name</label>
                    <input type="text" name="subject_name" placeholder="Filipino 7" required>
                </div>

                <div class="field">
                    <label>Subject Teacher</label>
                    <select name="teacher_user_id">
                        <?php foreach ($teachersOnly as $t): ?>
                            <option value="<?= (int) $t['id'] ?>"><?= htmlspecialchars($t['full_name'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid-3">
                    <div class="field">
                        <label>Start Time</label>
                        <input type="time" name="start_time" value="08:00" required>
                    </div>
                    <div class="field">
                        <label>End Time</label>
                        <input type="time" name="end_time" value="09:00" required>
                    </div>
                    <div class="field">
                        <label>Grace (min)</label>
                        <input type="number" name="late_grace_minutes" value="15" min="0" max="60" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Create Subject</button>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="assets/js/app.js"></script>
</body>
</html>

<?php
declare(strict_types=1);

if (!defined('APP_INIT')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/db.php';

class AttendanceService
{
    public static function getSettings(PDO $pdo): array
    {
        $defaults = [
            'school_name'                   => 'DLSU-D National High School Partner',
            'gate_cutoff_time'              => '07:30:00',
            'consecutive_absence_threshold' => '3',
            'send_gate_arrival_sms'         => '0',
            'send_absence_sms'              => '1',
        ];
        $rows = $pdo->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
        foreach ($rows as $r) {
            $defaults[$r['setting_key']] = $r['setting_value'];
        }
        return $defaults;
    }

    public static function normalizePhone(string $phone): string
    {
        $clean = preg_replace('/[^\d+]/', '', trim($phone)) ?? '';
        if (str_starts_with($clean, '09') && strlen($clean) === 11) {
            return '+63' . substr($clean, 1);
        }
        if (str_starts_with($clean, '9') && strlen($clean) === 10) {
            return '+63' . $clean;
        }
        if (str_starts_with($clean, '639') && strlen($clean) === 12) {
            return '+' . $clean;
        }
        return $clean;
    }

    /**
     * Queues an SMS to the student's primary SMS-enabled guardian in sms_logs
     * so the Laptop USB SMS Module (SIM7600G-H) immediately picks it up and transmits it.
     */
    public static function queueGuardianSms(
        PDO $pdo,
        int $studentId,
        string $notificationType,
        string $message,
        ?int $alertId = null
    ): ?int {
        $stmt = $pdo->prepare(
            'SELECT id, full_name, mobile_number
             FROM guardians
             WHERE student_id = ? AND sms_enabled = 1 AND mobile_number <> ""
             ORDER BY is_primary DESC, id ASC
             LIMIT 1'
        );
        $stmt->execute([$studentId]);
        $guardian = $stmt->fetch();
        if (!$guardian) {
            return null;
        }

        $phone = self::normalizePhone((string) $guardian['mobile_number']);
        if ($phone === '') {
            return null;
        }

        $ins = $pdo->prepare(
            'INSERT INTO sms_logs
             (student_id, guardian_id, alert_id, recipient_name, recipient_phone, notification_type, message_content, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, "Queued")'
        );
        $ins->execute([
            $studentId,
            (int) $guardian['id'],
            $alertId,
            (string) $guardian['full_name'],
            $phone,
            $notificationType,
            mb_substr($message, 0, 300),
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Processes a live RFID card tap (from USB RFID reader, ESP32 RFID reader, or operator console).
     * Supports scan_mode = 'GATE' or 'SUBJECT'.
     */
    public static function recordRfidScan(
        PDO $pdo,
        string $rawIdentifier,
        string $scanMode = 'GATE',
        ?int $subjectId = null,
        string $deviceId = 'GATE-01',
        ?int $recordedByUserId = null
    ): array {
        $identifier = strtoupper(trim($rawIdentifier));
        $scanMode = strtoupper(trim($scanMode)) === 'SUBJECT' ? 'SUBJECT' : 'GATE';
        if ($identifier === '') {
            return ['ok' => false, 'code' => 'EMPTY_UID', 'message' => 'RFID UID or Student Number is required.'];
        }

        $stmt = $pdo->prepare(
            'SELECT s.*, c.classroom_code, c.room_name
             FROM students s
             JOIN classrooms c ON c.id = s.classroom_id
             WHERE (UPPER(s.rfid_uid) = ? OR UPPER(s.student_number) = ?) AND s.status = "Active"
             LIMIT 1'
        );
        $stmt->execute([$identifier, $identifier]);
        $student = $stmt->fetch();

        if (!$student) {
            $unrec = $pdo->prepare(
                'INSERT INTO unrecognized_scans (rfid_uid, device_id, scan_mode) VALUES (?, ?, ?)'
            );
            $unrec->execute([substr($identifier, 0, 64), substr($deviceId, 0, 64), $scanMode]);
            return [
                'ok'      => false,
                'code'    => 'UNREGISTERED_RFID',
                'message' => "Unregistered RFID tag ({$identifier}). Logged for admin review.",
            ];
        }

        $studentId = (int) $student['id'];
        $fullName = $student['first_name'] . ' ' . $student['last_name'];
        $today = date('Y-m-d');
        $nowTime = date('H:i:s');
        $settings = self::getSettings($pdo);

        if ($scanMode === 'GATE') {
            // Prevent accidental double-tap within 60 seconds
            $dupStmt = $pdo->prepare(
                'SELECT id, scan_time, entry_status FROM gate_logs
                 WHERE student_id = ? AND attendance_date = ? AND TIMESTAMPDIFF(SECOND, created_at, NOW()) < 60
                 ORDER BY id DESC LIMIT 1'
            );
            $dupStmt->execute([$studentId, $today]);
            $dup = $dupStmt->fetch();
            if ($dup) {
                return [
                    'ok'        => true,
                    'duplicate' => true,
                    'mode'      => 'GATE',
                    'student'   => $fullName,
                    'student_number' => $student['student_number'],
                    'classroom' => $student['classroom_code'],
                    'status'    => $dup['entry_status'],
                    'scan_time' => date('h:i A', strtotime((string) $dup['scan_time'])),
                    'message'   => "Duplicate tap ignored ({$fullName} already scanned within 60s).",
                ];
            }

            $cutoffTs = strtotime($today . ' ' . $settings['gate_cutoff_time']);
            $nowTs = strtotime($today . ' ' . $nowTime);
            $tardyMinutes = $nowTs > $cutoffTs ? (int) floor(($nowTs - $cutoffTs) / 60) : 0;
            $entryStatus = $tardyMinutes > 0 ? 'Late' : 'On-Time';
            $dailyStatus = $tardyMinutes > 0 ? 'Late' : 'Present';

            $pdo->beginTransaction();
            try {
                $ins = $pdo->prepare(
                    'INSERT INTO gate_logs (student_id, attendance_date, scan_time, direction, entry_status, tardy_minutes, device_id)
                     VALUES (?, ?, ?, "IN", ?, ?, ?)'
                );
                $ins->execute([$studentId, $today, $nowTime, $entryStatus, $tardyMinutes, substr($deviceId, 0, 64)]);

                $upDaily = $pdo->prepare(
                    'INSERT INTO daily_attendance (student_id, attendance_date, gate_in_time, daily_status)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       gate_in_time = COALESCE(gate_in_time, VALUES(gate_in_time)),
                       daily_status = CASE WHEN daily_status = "Absent" THEN VALUES(daily_status) ELSE daily_status END'
                );
                $upDaily->execute([$studentId, $today, $nowTime, $dailyStatus]);

                // Student arrived: reset active consecutive-absence streak
                $pdo->prepare('UPDATE students SET consecutive_absences = 0, risk_level = "Normal" WHERE id = ?')
                    ->execute([$studentId]);

                $smsId = null;
                if (($settings['send_gate_arrival_sms'] ?? '0') === '1') {
                    $formattedTime = date('h:i A', $nowTs);
                    $msg = "[Attendance] {$fullName} ({$student['classroom_code']}) arrived at school gate at {$formattedTime} ({$entryStatus}).";
                    $smsId = self::queueGuardianSms($pdo, $studentId, 'GATE_ARRIVAL', $msg);
                }

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }

            return [
                'ok'             => true,
                'duplicate'      => false,
                'mode'           => 'GATE',
                'student'        => $fullName,
                'student_number' => $student['student_number'],
                'rfid_uid'       => $student['rfid_uid'],
                'classroom'      => $student['classroom_code'],
                'status'         => $entryStatus,
                'tardy_minutes'  => $tardyMinutes,
                'scan_time'      => date('h:i A', $nowTs),
                'sms_queued'     => $smsId !== null,
                'message'        => "{$fullName} recorded at Gate ({$entryStatus}).",
            ];
        }

        // SUBJECT / CLASSROOM RFID SCAN
        if (!$subjectId) {
            return ['ok' => false, 'code' => 'MISSING_SUBJECT', 'message' => 'subject_id is required for SUBJECT scan mode.'];
        }

        $subStmt = $pdo->prepare('SELECT * FROM subjects WHERE id = ? AND status = "Active" LIMIT 1');
        $subStmt->execute([$subjectId]);
        $subject = $subStmt->fetch();
        if (!$subject) {
            return ['ok' => false, 'code' => 'INVALID_SUBJECT', 'message' => 'Selected subject does not exist or is inactive.'];
        }

        if ((int) $subject['classroom_id'] !== (int) $student['classroom_id']) {
            return [
                'ok'      => false,
                'code'    => 'WRONG_SECTION',
                'message' => "{$fullName} belongs to {$student['classroom_code']}, not this subject's section.",
            ];
        }

        $graceSec = ((int) $subject['late_grace_minutes']) * 60;
        $startTs = strtotime($today . ' ' . $subject['start_time']) + $graceSec;
        $nowTs = strtotime($today . ' ' . $nowTime);
        $subjStatus = $nowTs > $startTs ? 'Late' : 'Present';

        $pdo->beginTransaction();
        try {
            $upSubj = $pdo->prepare(
                'INSERT INTO subject_attendance
                 (student_id, subject_id, attendance_date, scan_time, status, is_cutting, device_id, recorded_by_user_id, remarks)
                 VALUES (?, ?, ?, ?, ?, 0, ?, ?, "RFID Verified")
                 ON DUPLICATE KEY UPDATE
                   scan_time = COALESCE(scan_time, VALUES(scan_time)),
                   status = VALUES(status),
                   is_cutting = 0,
                   device_id = VALUES(device_id),
                   remarks = "RFID Verified"'
            );
            $upSubj->execute([
                $studentId,
                $subjectId,
                $today,
                $nowTime,
                $subjStatus,
                substr($deviceId, 0, 64),
                $recordedByUserId,
            ]);

            self::refreshDailySummaryForStudent($pdo, $studentId, $today);
            $pdo->prepare('UPDATE students SET consecutive_absences = 0, risk_level = "Normal" WHERE id = ?')
                ->execute([$studentId]);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return [
            'ok'             => true,
            'duplicate'      => false,
            'mode'           => 'SUBJECT',
            'student'        => $fullName,
            'student_number' => $student['student_number'],
            'rfid_uid'       => $student['rfid_uid'],
            'classroom'      => $student['classroom_code'],
            'subject'        => $subject['subject_code'] . ' - ' . $subject['subject_name'],
            'status'         => $subjStatus,
            'scan_time'      => date('h:i A', $nowTs),
            'message'        => "{$fullName} verified in {$subject['subject_name']} ({$subjStatus}).",
        ];
    }

    /**
     * Evaluates a specific subject/class session on $targetDate:
     * Any student in that subject's section who did NOT attend gets logged as Absent (or Cutting if on campus),
     * creates a website alert in `attendance_alerts`, and queues a Parent SMS via the USB SMS Module!
     */
    public static function evaluateSubjectAbsences(
        PDO $pdo,
        int $subjectId,
        string $targetDate,
        ?int $actorUserId = null
    ): array {
        $subStmt = $pdo->prepare(
            'SELECT sub.*, c.classroom_code
             FROM subjects sub
             JOIN classrooms c ON c.id = sub.classroom_id
             WHERE sub.id = ? LIMIT 1'
        );
        $subStmt->execute([$subjectId]);
        $subject = $subStmt->fetch();
        if (!$subject) {
            return ['ok' => false, 'message' => 'Subject not found.'];
        }

        $settings = self::getSettings($pdo);
        $sendSms = ($settings['send_absence_sms'] ?? '1') === '1';

        $studentsStmt = $pdo->prepare(
            'SELECT id, student_number, first_name, last_name
             FROM students
             WHERE classroom_id = ? AND status = "Active"'
        );
        $studentsStmt->execute([(int) $subject['classroom_id']]);
        $students = $studentsStmt->fetchAll();

        $absentMarked = 0;
        $cuttingDetected = 0;
        $alertsCreated = 0;
        $smsQueued = 0;

        foreach ($students as $st) {
            $sid = (int) $st['id'];
            $fullName = $st['first_name'] . ' ' . $st['last_name'];

            $chk = $pdo->prepare(
                'SELECT id, status FROM subject_attendance
                 WHERE student_id = ? AND subject_id = ? AND attendance_date = ? LIMIT 1'
            );
            $chk->execute([$sid, $subjectId, $targetDate]);
            $existing = $chk->fetch();

            if ($existing && in_array($existing['status'], ['Present', 'Late', 'Excused'], true)) {
                continue;
            }

            // Did the student tap in at the Gate or attend another subject on the same date?
            $gateChk = $pdo->prepare('SELECT id FROM gate_logs WHERE student_id = ? AND attendance_date = ? LIMIT 1');
            $gateChk->execute([$sid, $targetDate]);
            $onCampus = (bool) $gateChk->fetch();

            if (!$onCampus) {
                $otherSubjChk = $pdo->prepare(
                    'SELECT id FROM subject_attendance
                     WHERE student_id = ? AND attendance_date = ? AND status IN ("Present", "Late") LIMIT 1'
                );
                $otherSubjChk->execute([$sid, $targetDate]);
                $onCampus = (bool) $otherSubjChk->fetch();
            }

            $isCutting = $onCampus ? 1 : 0;
            $remarks = $isCutting
                ? 'Skipped subject (present on campus/other class)'
                : 'No RFID scan recorded for subject';

            $pdo->beginTransaction();
            try {
                if (!$existing) {
                    $insAtt = $pdo->prepare(
                        'INSERT INTO subject_attendance
                         (student_id, subject_id, attendance_date, scan_time, status, is_cutting, recorded_by_user_id, remarks)
                         VALUES (?, ?, ?, NULL, "Absent", ?, ?, ?)'
                    );
                    $insAtt->execute([$sid, $subjectId, $targetDate, $isCutting, $actorUserId, $remarks]);
                } else {
                    $updAtt = $pdo->prepare(
                        'UPDATE subject_attendance SET is_cutting = ?, remarks = ? WHERE id = ?'
                    );
                    $updAtt->execute([$isCutting, $remarks, (int) $existing['id']]);
                }

                $absentMarked++;
                if ($isCutting) {
                    $cuttingDetected++;
                }

                self::refreshDailySummaryForStudent($pdo, $sid, $targetDate);

                // Log alert on website (deduplicated per student + subject + date)
                $alertKey = "SUBJ_ABS_{$sid}_{$subjectId}_{$targetDate}";
                $alertChk = $pdo->prepare('SELECT id FROM attendance_alerts WHERE alert_key = ? LIMIT 1');
                $alertChk->execute([$alertKey]);

                if (!$alertChk->fetch()) {
                    $alertType = $isCutting ? 'CLASS_CUTTING' : 'SUBJECT_ABSENCE';
                    $severity = $isCutting ? 'Critical' : 'Warning';
                    $title = $isCutting
                        ? "Skipped Class: {$subject['subject_name']} ({$subject['classroom_code']})"
                        : "Missed Subject: {$subject['subject_name']} ({$subject['classroom_code']})";
                    $desc = $isCutting
                        ? "{$fullName} ({$st['student_number']}) entered campus on {$targetDate} but did not attend {$subject['subject_name']} ({$subject['subject_code']})."
                        : "{$fullName} ({$st['student_number']}) was absent from {$subject['subject_name']} ({$subject['subject_code']}) on {$targetDate}.";

                    $insAlert = $pdo->prepare(
                        'INSERT INTO attendance_alerts
                         (student_id, subject_id, alert_date, alert_type, severity, consecutive_count, title, description, alert_key)
                         VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?)'
                    );
                    $insAlert->execute([
                        $sid,
                        $subjectId,
                        $targetDate,
                        $alertType,
                        $severity,
                        $title,
                        $desc,
                        $alertKey,
                    ]);
                    $alertId = (int) $pdo->lastInsertId();
                    $alertsCreated++;

                    if ($sendSms) {
                        $dateHuman = date('M d, Y', strtotime($targetDate));
                        $smsMsg = $isCutting
                            ? "[School Alert] {$fullName} was recorded on campus today ({$dateHuman}) but missed {$subject['subject_name']} ({$subject['classroom_code']}). Please coordinate with the adviser."
                            : "[School Alert] {$fullName} did not attend {$subject['subject_name']} ({$subject['classroom_code']}) on {$dateHuman}. Please notify the school if excused.";
                        $queuedId = self::queueGuardianSms($pdo, $sid, $alertType, $smsMsg, $alertId);
                        if ($queuedId !== null) {
                            $smsQueued++;
                        }
                    }
                }

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        }

        return [
            'ok'               => true,
            'subject'          => $subject['subject_code'] . ' - ' . $subject['subject_name'],
            'date'             => $targetDate,
            'absent_marked'    => $absentMarked,
            'cutting_detected' => $cuttingDetected,
            'alerts_created'   => $alertsCreated,
            'sms_queued'       => $smsQueued,
        ];
    }

    /**
     * Evaluates End-of-Day school attendance for $targetDate and checks for
     * N (default 3) CONSECUTIVE ABSENCES across recorded school days.
     * Logs critical alerts to the website & queues Parent SMS via the USB SMS Module!
     */
    public static function evaluateConsecutiveAbsences(PDO $pdo, string $targetDate): array
    {
        $settings = self::getSettings($pdo);
        $threshold = max(2, (int) ($settings['consecutive_absence_threshold'] ?? 3));
        $sendSms = ($settings['send_absence_sms'] ?? '1') === '1';

        $students = $pdo->query(
            'SELECT s.id, s.student_number, s.first_name, s.last_name, c.classroom_code
             FROM students s
             JOIN classrooms c ON c.id = s.classroom_id
             WHERE s.status = "Active"'
        )->fetchAll();

        $dailyAbsents = 0;
        $flaggedThreeConsecutive = 0;
        $smsQueued = 0;

        foreach ($students as $st) {
            $sid = (int) $st['id'];
            $fullName = $st['first_name'] . ' ' . $st['last_name'];

            self::refreshDailySummaryForStudent($pdo, $sid, $targetDate, true);

            // Calculate consecutive 'Absent' streak from most recent daily_attendance rows
            $histStmt = $pdo->prepare(
                'SELECT attendance_date, daily_status
                 FROM daily_attendance
                 WHERE student_id = ? AND attendance_date <= ?
                 ORDER BY attendance_date DESC
                 LIMIT 15'
            );
            $histStmt->execute([$sid, $targetDate]);
            $history = $histStmt->fetchAll();

            if (!empty($history) && $history[0]['attendance_date'] === $targetDate && $history[0]['daily_status'] === 'Absent') {
                $dailyAbsents++;
            }

            $streak = 0;
            foreach ($history as $day) {
                if ($day['daily_status'] === 'Absent') {
                    $streak++;
                } elseif ($day['daily_status'] === 'Excused') {
                    continue;
                } else {
                    break;
                }
            }

            $risk = 'Normal';
            if ($streak >= $threshold) {
                $risk = 'At-Risk';
            } elseif ($streak === $threshold - 1) {
                $risk = 'Watchlist';
            }

            $pdo->prepare('UPDATE students SET consecutive_absences = ?, risk_level = ? WHERE id = ?')
                ->execute([$streak, $risk, $sid]);

            if ($streak >= $threshold) {
                $alertKey = "CONSEC_ABS_{$sid}_{$targetDate}_{$streak}";
                $chk = $pdo->prepare('SELECT id FROM attendance_alerts WHERE alert_key = ? LIMIT 1');
                $chk->execute([$alertKey]);

                if (!$chk->fetch()) {
                    $dateHuman = date('M d, Y', strtotime($targetDate));
                    $title = "{$streak} Consecutive Absences: {$fullName}";
                    $desc = "{$fullName} ({$st['student_number']}, {$st['classroom_code']}) has recorded {$streak} consecutive school absences as of {$dateHuman}. Parent SMS notification triggered.";

                    $ins = $pdo->prepare(
                        'INSERT INTO attendance_alerts
                         (student_id, subject_id, alert_date, alert_type, severity, consecutive_count, title, description, alert_key)
                         VALUES (?, NULL, ?, "CONSECUTIVE_ABSENCES", "Critical", ?, ?, ?, ?)'
                    );
                    $ins->execute([$sid, $targetDate, $streak, $title, $desc, $alertKey]);
                    $alertId = (int) $pdo->lastInsertId();
                    $flaggedThreeConsecutive++;

                    if ($sendSms) {
                        $smsMsg = "[URGENT School Notice] {$fullName} ({$st['classroom_code']}) has been absent for {$streak} consecutive school days as of {$dateHuman}. Please contact the class adviser immediately.";
                        $qid = self::queueGuardianSms($pdo, $sid, 'CONSECUTIVE_ABSENCES', $smsMsg, $alertId);
                        if ($qid !== null) {
                            $smsQueued++;
                        }
                    }
                }
            }
        }

        return [
            'ok'                      => true,
            'date'                    => $targetDate,
            'threshold'               => $threshold,
            'daily_absents'           => $dailyAbsents,
            'consecutive_alerts_new'  => $flaggedThreeConsecutive,
            'sms_queued'              => $smsQueued,
        ];
    }

    public static function refreshDailySummaryForStudent(
        PDO $pdo,
        int $studentId,
        string $targetDate,
        bool $markAbsentIfNoActivity = false
    ): void {
        $gateStmt = $pdo->prepare(
            'SELECT scan_time, entry_status FROM gate_logs
             WHERE student_id = ? AND attendance_date = ?
             ORDER BY scan_time ASC LIMIT 1'
        );
        $gateStmt->execute([$studentId, $targetDate]);
        $gate = $gateStmt->fetch();

        $subjStmt = $pdo->prepare(
            'SELECT
                SUM(CASE WHEN status IN ("Present", "Late") THEN 1 ELSE 0 END) AS present_cnt,
                SUM(CASE WHEN status = "Absent" THEN 1 ELSE 0 END) AS absent_cnt,
                MAX(is_cutting) AS any_cutting
             FROM subject_attendance
             WHERE student_id = ? AND attendance_date = ?'
        );
        $subjStmt->execute([$studentId, $targetDate]);
        $sub = $subjStmt->fetch();

        $presentCnt = (int) ($sub['present_cnt'] ?? 0);
        $absentCnt = (int) ($sub['absent_cnt'] ?? 0);
        $anyCutting = (int) ($sub['any_cutting'] ?? 0);
        $gateTime = $gate ? (string) $gate['scan_time'] : null;

        if ($anyCutting > 0 || ($gate !== false && $absentCnt > 0)) {
            $dailyStatus = 'Cutting';
        } elseif ($gate !== false || $presentCnt > 0) {
            $dailyStatus = ($gate && $gate['entry_status'] === 'Late') ? 'Late' : 'Present';
        } elseif ($markAbsentIfNoActivity || $absentCnt > 0) {
            $dailyStatus = 'Absent';
        } else {
            return;
        }

        $up = $pdo->prepare(
            'INSERT INTO daily_attendance (student_id, attendance_date, gate_in_time, subjects_present, subjects_absent, daily_status)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               gate_in_time = COALESCE(VALUES(gate_in_time), gate_in_time),
               subjects_present = VALUES(subjects_present),
               subjects_absent = VALUES(subjects_absent),
               daily_status = VALUES(daily_status)'
        );
        $up->execute([$studentId, $targetDate, $gateTime, $presentCnt, $absentCnt, $dailyStatus]);
    }
}

-- ============================================================================
-- STANDALONE / CLOUD ATTENDANCE MONITORING & PATTERN ANALYSIS SYSTEM
-- Target Engine: Azure Database for MySQL 8.0+ (Flexible Server) / MySQL 8.0+
-- Charset: utf8mb4
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+08:00';

CREATE DATABASE IF NOT EXISTS `thesis_attendance`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `thesis_attendance`;

-- 1. System Users (RBAC: admin, teacher, gate)
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(64) NOT NULL UNIQUE,
    `email` VARCHAR(120) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(150) NOT NULL,
    `role` ENUM('admin', 'teacher', 'gate') NOT NULL DEFAULT 'teacher',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Classrooms / Sections
CREATE TABLE IF NOT EXISTS `classrooms` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `classroom_code` VARCHAR(32) NOT NULL UNIQUE,
    `grade_level` TINYINT UNSIGNED NOT NULL,
    `section` VARCHAR(50) NOT NULL,
    `room_name` VARCHAR(100) NOT NULL,
    `device_id` VARCHAR(64) NULL,
    `adviser_user_id` INT UNSIGNED NULL,
    `status` ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_classrooms_adviser`
        FOREIGN KEY (`adviser_user_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Subjects / Scheduled Classes (Per-Subject Attendance Tracking)
CREATE TABLE IF NOT EXISTS `subjects` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `subject_code` VARCHAR(32) NOT NULL UNIQUE,
    `subject_name` VARCHAR(120) NOT NULL,
    `classroom_id` INT UNSIGNED NOT NULL,
    `teacher_user_id` INT UNSIGNED NULL,
    `schedule_days` VARCHAR(64) NOT NULL DEFAULT 'Mon,Tue,Wed,Thu,Fri',
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `late_grace_minutes` INT UNSIGNED NOT NULL DEFAULT 15,
    `status` ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_subjects_classroom`
        FOREIGN KEY (`classroom_id`) REFERENCES `classrooms`(`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_subjects_teacher`
        FOREIGN KEY (`teacher_user_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Students (Linked to RFID UID + Classroom)
CREATE TABLE IF NOT EXISTS `students` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_number` VARCHAR(32) NOT NULL UNIQUE,
    `rfid_uid` VARCHAR(64) NOT NULL UNIQUE,
    `first_name` VARCHAR(80) NOT NULL,
    `last_name` VARCHAR(80) NOT NULL,
    `classroom_id` INT UNSIGNED NOT NULL,
    `status` ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
    `consecutive_absences` INT UNSIGNED NOT NULL DEFAULT 0,
    `risk_level` ENUM('Normal', 'Watchlist', 'At-Risk') NOT NULL DEFAULT 'Normal',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_students_classroom` (`classroom_id`),
    CONSTRAINT `fk_students_classroom`
        FOREIGN KEY (`classroom_id`) REFERENCES `classrooms`(`id`)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Parents / Guardians (Phone numbers stored in DB for USB SMS hardware)
CREATE TABLE IF NOT EXISTS `guardians` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `full_name` VARCHAR(150) NOT NULL,
    `relationship` VARCHAR(50) NOT NULL DEFAULT 'Parent/Guardian',
    `mobile_number` VARCHAR(30) NOT NULL,
    `email` VARCHAR(120) NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 1,
    `sms_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_guardians_student` (`student_id`),
    CONSTRAINT `fk_guardians_student`
        FOREIGN KEY (`student_id`) REFERENCES `students`(`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Gate RFID Entry / Exit Logs
CREATE TABLE IF NOT EXISTS `gate_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `attendance_date` DATE NOT NULL,
    `scan_time` TIME NOT NULL,
    `direction` ENUM('IN', 'OUT') NOT NULL DEFAULT 'IN',
    `entry_status` ENUM('On-Time', 'Late') NOT NULL DEFAULT 'On-Time',
    `tardy_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `device_id` VARCHAR(64) NOT NULL DEFAULT 'GATE-01',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_gate_date_student` (`attendance_date`, `student_id`),
    CONSTRAINT `fk_gate_student`
        FOREIGN KEY (`student_id`) REFERENCES `students`(`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Subject / Class Attendance Logs (RFID tap in class OR teacher evaluation)
CREATE TABLE IF NOT EXISTS `subject_attendance` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `subject_id` INT UNSIGNED NOT NULL,
    `attendance_date` DATE NOT NULL,
    `scan_time` TIME NULL,
    `status` ENUM('Present', 'Late', 'Absent', 'Excused') NOT NULL DEFAULT 'Present',
    `is_cutting` TINYINT(1) NOT NULL DEFAULT 0,
    `device_id` VARCHAR(64) NULL,
    `recorded_by_user_id` INT UNSIGNED NULL,
    `remarks` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_subject_student_date` (`student_id`, `subject_id`, `attendance_date`),
    INDEX `idx_subj_att_date` (`attendance_date`, `subject_id`),
    CONSTRAINT `fk_subj_att_student`
        FOREIGN KEY (`student_id`) REFERENCES `students`(`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_subj_att_subject`
        FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_subj_att_user`
        FOREIGN KEY (`recorded_by_user_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Daily Reconciled Attendance (Drives 3-Consecutive-Absence Pattern Analysis)
CREATE TABLE IF NOT EXISTS `daily_attendance` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `attendance_date` DATE NOT NULL,
    `gate_in_time` TIME NULL,
    `subjects_present` INT UNSIGNED NOT NULL DEFAULT 0,
    `subjects_absent` INT UNSIGNED NOT NULL DEFAULT 0,
    `daily_status` ENUM('Present', 'Late', 'Cutting', 'Absent', 'Excused') NOT NULL DEFAULT 'Present',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_daily_student_date` (`student_id`, `attendance_date`),
    INDEX `idx_daily_date` (`attendance_date`),
    CONSTRAINT `fk_daily_student`
        FOREIGN KEY (`student_id`) REFERENCES `students`(`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Attendance Pattern Alerts (3 Consecutive Absences & Specific Subject Absences)
CREATE TABLE IF NOT EXISTS `attendance_alerts` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `subject_id` INT UNSIGNED NULL,
    `alert_date` DATE NOT NULL,
    `alert_type` ENUM('CONSECUTIVE_ABSENCES', 'SUBJECT_ABSENCE', 'CLASS_CUTTING') NOT NULL,
    `severity` ENUM('Warning', 'Critical') NOT NULL DEFAULT 'Warning',
    `consecutive_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `title` VARCHAR(180) NOT NULL,
    `description` VARCHAR(500) NOT NULL,
    `alert_key` VARCHAR(140) NOT NULL UNIQUE,
    `is_resolved` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_alerts_date_type` (`alert_date`, `alert_type`),
    CONSTRAINT `fk_alerts_student`
        FOREIGN KEY (`student_id`) REFERENCES `students`(`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_alerts_subject`
        FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. SMS Queue & Hardware Modem Logs (Polled by Laptop USB SMS Dongle)
CREATE TABLE IF NOT EXISTS `sms_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `guardian_id` INT UNSIGNED NULL,
    `alert_id` BIGINT UNSIGNED NULL,
    `recipient_name` VARCHAR(150) NOT NULL,
    `recipient_phone` VARCHAR(30) NOT NULL,
    `notification_type` ENUM('GATE_ARRIVAL', 'SUBJECT_ABSENCE', 'CLASS_CUTTING', 'CONSECUTIVE_ABSENCES', 'MANUAL') NOT NULL,
    `message_content` VARCHAR(320) NOT NULL,
    `status` ENUM('Queued', 'Sending', 'Sent', 'Failed') NOT NULL DEFAULT 'Queued',
    `modem_response` VARCHAR(255) NULL,
    `retry_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `queued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `sent_at` DATETIME NULL,
    INDEX `idx_sms_status_queued` (`status`, `queued_at`),
    CONSTRAINT `fk_sms_student`
        FOREIGN KEY (`student_id`) REFERENCES `students`(`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_sms_guardian`
        FOREIGN KEY (`guardian_id`) REFERENCES `guardians`(`id`)
        ON DELETE SET NULL,
    CONSTRAINT `fk_sms_alert`
        FOREIGN KEY (`alert_id`) REFERENCES `attendance_alerts`(`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Unrecognized RFID Tag Scans
CREATE TABLE IF NOT EXISTS `unrecognized_scans` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `rfid_uid` VARCHAR(64) NOT NULL,
    `device_id` VARCHAR(64) NOT NULL DEFAULT 'UNKNOWN',
    `scan_mode` VARCHAR(32) NOT NULL DEFAULT 'GATE',
    `scanned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. System Settings (Thresholds & Cutoffs)
CREATE TABLE IF NOT EXISTS `system_settings` (
    `setting_key` VARCHAR(64) PRIMARY KEY,
    `setting_value` VARCHAR(255) NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Security & RBAC Audit Logs
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `actor_label` VARCHAR(120) NOT NULL,
    `action` VARCHAR(200) NOT NULL,
    `module` VARCHAR(64) NOT NULL,
    `ip_address` VARCHAR(64) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_audit_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

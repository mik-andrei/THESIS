-- ============================================================================
-- SEED DATA FOR THESIS_ATTENDANCE (RBAC Accounts, Students, Guardians, Subjects)
-- Default Demo Credentials:
--   Admin:   admin   / admin123
--   Teacher: teacher / teacher123
--   Gate:    gate    / gate123
-- ============================================================================

USE `thesis_attendance`;

INSERT INTO `system_settings` (`setting_key`, `setting_value`) VALUES
  ('school_name', 'DLSU-D National High School Partner'),
  ('gate_cutoff_time', '07:30:00'),
  ('consecutive_absence_threshold', '3'),
  ('send_gate_arrival_sms', '0'),
  ('send_absence_sms', '1')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

INSERT INTO `users` (`id`, `username`, `email`, `password_hash`, `full_name`, `role`, `is_active`) VALUES
  (1, 'admin', 'admin@school.edu.ph', '$2y$10$zLDd.0HVR9zGU72WvHBrLujfeAm5a6rfA62WnAwA/unnNFL0ynGZm', 'Mikhail Andrei Cometa', 'admin', 1),
  (2, 'teacher', 'adviser.g7a@school.edu.ph', '$2y$10$H83xIx44cgb2FS3zh8d.F.Oksfc.BGlN4USH/MfYdYdxt57CqIf0e', 'Prof. Franz Obcena', 'teacher', 1),
  (3, 'gate', 'gate.main@school.edu.ph', '$2y$10$tecIMRGbeq8sN2WBsgkHSOsXIRDe5dz9o5xO.BjTgPX1mJWCxu2Ha', 'Hamm Ikie Acero (Gate)', 'gate', 1)
ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`);

INSERT INTO `classrooms` (`id`, `classroom_code`, `grade_level`, `section`, `room_name`, `device_id`, `adviser_user_id`, `status`) VALUES
  (1, 'G7-A', 7, 'A', 'Room 101 - St. La Salle', 'RFID-ROOM-7A', 2, 'Active'),
  (2, 'G7-B', 7, 'B', 'Room 102 - St. Benilde', 'RFID-ROOM-7B', 2, 'Active'),
  (3, 'G8-A', 8, 'A', 'Room 201 - St. Mutien', 'RFID-ROOM-8A', 2, 'Active')
ON DUPLICATE KEY UPDATE `room_name` = VALUES(`room_name`);

INSERT INTO `subjects` (`id`, `subject_code`, `subject_name`, `classroom_id`, `teacher_user_id`, `schedule_days`, `start_time`, `end_time`, `late_grace_minutes`) VALUES
  (1, 'MATH-7A', 'Mathematics 7', 1, 2, 'Mon,Tue,Wed,Thu,Fri', '07:30:00', '08:30:00', 15),
  (2, 'SCI-7A', 'Science & Technology 7', 1, 2, 'Mon,Tue,Wed,Thu,Fri', '08:30:00', '09:30:00', 15),
  (3, 'ENG-7A', 'English Communication 7', 1, 2, 'Mon,Tue,Wed,Thu,Fri', '09:45:00', '10:45:00', 15),
  (4, 'MATH-7B', 'Mathematics 7', 2, 2, 'Mon,Tue,Wed,Thu,Fri', '10:45:00', '11:45:00', 15),
  (5, 'SCI-8A', 'Science & Technology 8', 3, 2, 'Mon,Tue,Wed,Thu,Fri', '13:00:00', '14:00:00', 15)
ON DUPLICATE KEY UPDATE `subject_name` = VALUES(`subject_name`);

INSERT INTO `students` (`id`, `student_number`, `rfid_uid`, `first_name`, `last_name`, `classroom_id`, `status`, `consecutive_absences`, `risk_level`) VALUES
  (1, '20260001', '04A1B2C301', 'Juan', 'Dela Cruz', 1, 'Active', 0, 'Normal'),
  (2, '20260002', '04A1B2C302', 'Maria', 'Santos', 1, 'Active', 0, 'Normal'),
  (3, '20260003', '04A1B2C303', 'Carlos', 'Mendoza', 1, 'Active', 0, 'Normal'),
  (4, '20260004', '04A1B2C304', 'John', 'Reyes', 2, 'Active', 0, 'Normal'),
  (5, '20260005', '04A1B2C305', 'Angela', 'Garcia', 3, 'Active', 0, 'Normal')
ON DUPLICATE KEY UPDATE `rfid_uid` = VALUES(`rfid_uid`);

INSERT INTO `guardians` (`id`, `student_id`, `full_name`, `relationship`, `mobile_number`, `email`, `is_primary`, `sms_enabled`) VALUES
  (1, 1, 'Roberto Dela Cruz', 'Father', '+639171000001', 'roberto.delacruz@example.com', 1, 1),
  (2, 2, 'Elena Santos', 'Mother', '+639171000002', 'elena.santos@example.com', 1, 1),
  (3, 3, 'Lourdes Mendoza', 'Mother', '+639171000003', 'lourdes.mendoza@example.com', 1, 1),
  (4, 4, 'Marco Reyes', 'Father', '+639171000004', 'marco.reyes@example.com', 1, 1),
  (5, 5, 'Patricia Garcia', 'Guardian', '+639171000005', 'patricia.garcia@example.com', 1, 1)
ON DUPLICATE KEY UPDATE `mobile_number` = VALUES(`mobile_number`);

-- Seed historical daily attendance so Carlos Mendoza (student_id = 3) already has 2 prior consecutive absences
-- (One more absent day triggers the 3-consecutive-absence alert + Parent USB SMS!)
INSERT INTO `daily_attendance` (`student_id`, `attendance_date`, `gate_in_time`, `subjects_present`, `subjects_absent`, `daily_status`) VALUES
  (1, DATE_SUB(CURDATE(), INTERVAL 2 DAY), '07:14:00', 3, 0, 'Present'),
  (1, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '07:18:00', 3, 0, 'Present'),
  (2, DATE_SUB(CURDATE(), INTERVAL 2 DAY), '07:21:00', 3, 0, 'Present'),
  (2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '07:36:00', 3, 0, 'Late'),
  (3, DATE_SUB(CURDATE(), INTERVAL 2 DAY), NULL, 0, 3, 'Absent'),
  (3, DATE_SUB(CURDATE(), INTERVAL 1 DAY), NULL, 0, 3, 'Absent')
ON DUPLICATE KEY UPDATE `daily_status` = VALUES(`daily_status`);

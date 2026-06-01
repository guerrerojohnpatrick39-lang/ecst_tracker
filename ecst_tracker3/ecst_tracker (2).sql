SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";
CREATE DATABASE IF NOT EXISTS `ecst_tracker` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `ecst_tracker`;

CREATE TABLE `assessments` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `student_id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `curriculum_id` int(11) NOT NULL,
  `course_assessment_id` int(11) DEFAULT NULL,
  `result` varchar(32) NOT NULL,
  `status` enum('Competent','Assess','Absent','NYC','Pending') NOT NULL DEFAULT 'Pending',
  `updated_by` int(11) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB AUTO_INCREMENT=45 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `assessment_results` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `assessment_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `curriculum_id` int(11) NOT NULL,
  `course_assessment_id` int(11) DEFAULT NULL,
  `result` varchar(64) NOT NULL,
  `status` enum('Competent','Assess','Absent','NYC','Pending') DEFAULT NULL,
  `recorded_by` int(11) NOT NULL,
  `recorded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB AUTO_INCREMENT=54 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `courses` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` varchar(128) NOT NULL,
  `code` varchar(32) NOT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `courses` (`id`, `name`, `code`, `description`) VALUES
(1, 'OAT-Office Administration Technology', 'OAT', 'Office Administration Technology course'),
(2, 'TTM-Tourism and Travel Management', 'TTM', 'Tourism and Travel Management course'),
(3, 'CET-Computer Engineering Technology', 'CET', 'Computer Engineering Technology course'),
(4, 'HRT-Hotel and Restaurant Technology', 'HRT', 'Hotel and Restaurant Technology course'),
(5, 'IT-Information Technology', 'IT', 'Information Technology course');

CREATE TABLE `course_assessments` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `course_id` int(11) NOT NULL,
  `assessment_name` varchar(128) NOT NULL,
  `certificate` varchar(64) DEFAULT NULL
) ENGINE=InnoDB AUTO_INCREMENT=36 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `course_assessments` (`id`, `course_id`, `assessment_name`, `certificate`) VALUES
(11, 1, 'Bookkeeping', ''),
(12, 1, 'Secretarial Services', ''),
(13, 1, 'Stenography', ''),
(14, 1, 'Computer Systems Servicing', ''),
(15, 1, 'Front Office Services', ''),
(16, 5, 'Game Programming', ''),
(17, 5, 'Visual Graphic Design', ''),
(18, 5, 'Web Development', ''),
(19, 5, 'Computer Systems Servicing', ''),
(20, 5, '2D Animation', ''),
(21, 2, 'Tourism Promotion Services', ''),
(22, 2, 'Travel Services', ''),
(23, 2, 'Events Management Services', ''),
(24, 2, 'Front Office Services', ''),
(25, 2, 'Housekeeping', ''),
(26, 4, 'Food and Beverage Services', ''),
(27, 4, 'Cookery', ''),
(28, 4, 'Bread and Pastry Production', ''),
(29, 4, 'Bartending', ''),
(30, 4, 'Housekeeping', ''),
(31, 3, 'Computer Systems Servicing', 'NCIII'),
(32, 3, 'Electrical Installation and Maintenance', ''),
(33, 3, 'Programming', ''),
(34, 3, 'Visual Graphic Design', ''),
(35, 3, 'Technical Drafting', '');

CREATE TABLE `curriculums` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `course_id` int(11) NOT NULL,
  `name` varchar(128) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `curriculums` (`id`, `course_id`, `name`, `start_date`, `end_date`) VALUES
(1, 1, 'Cur23-26', '2023-09-01', '2026-08-31'),
(2, 3, 'Cur24-27', '2024-01-10', '2027-01-09'),
(3, 2, 'Cur25-28', '2025-03-05', '2028-03-04'),
(4, 5, 'Cur23-26', '2023-01-28', '2026-06-28'),
(5, 4, 'Curri23-26', '2026-12-14', '2026-02-12');

CREATE TABLE `documents` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `student_id` int(11) NOT NULL,
  `focal_id` int(11) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `documents` (`id`, `student_id`, `focal_id`, `file_name`, `description`, `uploaded_at`) VALUES
(1, 1, 4, 'larry_result.pdf', 'OAT result sheet', '2026-05-23 14:21:12'),
(2, 2, 4, 'maria_it.pdf', 'IT assessment verification', '2026-05-23 14:21:12'),
(3, 3, 5, 'jose_cet.pdf', 'CET assessment documents', '2026-05-23 14:21:12');

CREATE TABLE `email_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `sender_id` int(11) DEFAULT NULL,
  `recipients` text NOT NULL,
  `subject` varchar(255) NOT NULL,
  `body` text DEFAULT NULL,
  `attachments` text DEFAULT NULL,
  `status` enum('sent','failed') NOT NULL DEFAULT 'sent',
  `error_message` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `sender_id` int(11) DEFAULT NULL,
  `recipient_id` int(11) NOT NULL,
  `external_sender` varchar(255) DEFAULT NULL,
  `subject` varchar(255) NOT NULL,
  `body` text NOT NULL,
  `message_notification` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `email_tracking` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `sender_id` int(11) NOT NULL,
  `recipient_email` varchar(255) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `gmail_id` varchar(255) DEFAULT NULL,
  `status` enum('sent','replied') NOT NULL DEFAULT 'sent',
  `last_checked` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `student_id` int(11) NOT NULL,
  `coordinator_id` int(11) NOT NULL,
  `focal_id` int(11) NOT NULL,
  `curriculum_id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `course_assessment_id` int(11) NOT NULL,
  `status` enum('Pending','Approved','Rejected','Completed') NOT NULL DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `coordinator_notification` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB AUTO_INCREMENT=38 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` varchar(32) NOT NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `roles` (`id`, `name`) VALUES
(1, 'admin'),
(3, 'coordinator'),
(2, 'focal');

CREATE TABLE `schedules` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `assessment_id` int(11) NOT NULL,
  `scheduled_date` date NOT NULL,
  `location` varchar(128) NOT NULL,
  `status` enum('Scheduled','Completed','Cancelled') NOT NULL DEFAULT 'Scheduled',
  `approval_status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `focal_notification` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `students` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `student_no` varchar(32) NOT NULL,
  `name` varchar(128) NOT NULL,
  `section` varchar(64) DEFAULT NULL,
  `curriculum_id` int(11) NOT NULL,
  `scholar` enum('Yes','No') NOT NULL DEFAULT 'No',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `students` (`id`, `student_no`, `name`, `section`, `curriculum_id`, `scholar`, `created_at`) VALUES
(1, '23-0430', 'Joelyner Bonane', 'IT-302', 4, 'Yes', '2026-05-27 19:16:57'),
(2, '23-0434', 'Mikka-Ella Tamayo', 'IT-302', 4, 'Yes', '2026-05-27 19:24:33'),
(3, '23-0435', 'Sean Zedrick Carlos', 'IT-302', 4, 'Yes', '2026-05-27 19:24:54'),
(4, '23-0436', 'Larry Andaya', 'IT-301', 4, 'Yes', '2026-05-27 19:25:13'),
(5, '23-0440', 'Charles Manalili', 'IT-302', 4, 'Yes', '2026-05-27 19:45:24'),
(6, '23-0425', 'Johnmico Villafuerte', 'IT-301', 4, 'Yes', '2026-05-27 19:45:49'),
(7, '23-0460', 'Alyssa Cruz', 'OAT-301', 1, 'No', '2026-05-28 02:00:00'),
(8, '23-0461', 'Brandon Reyes', 'OAT-301', 1, 'No', '2026-05-28 02:00:00'),
(9, '23-0462', 'Carla Santos', 'TTM-301', 3, 'No', '2026-05-28 02:00:00'),
(10, '23-0463', 'Daniel Lim', 'TTM-301', 3, 'Yes', '2026-05-28 02:00:00'),
(11, '23-0464', 'Ethan Navarro', 'TTM-302', 3, 'No', '2026-05-28 02:00:00'),
(12, '23-0465', 'Faith Uy', 'CET-301', 2, 'No', '2026-05-28 02:00:00'),
(13, '23-0466', 'George Valdez', 'CET-302', 2, 'Yes', '2026-05-28 02:00:00'),
(14, '23-0467', 'Hannah dela Cruz', 'HRT-301', 5, 'No', '2026-05-28 02:00:00'),
(15, '23-0468', 'Ivan Mercado', 'HRT-301', 5, 'No', '2026-05-28 02:00:00'),
(16, '23-0469', 'Janice Ortiz', 'HRT-302', 5, 'Yes', '2026-05-28 02:00:00');

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(64) NOT NULL,
  `password` varchar(128) NOT NULL,
  `full_name` varchar(128) NOT NULL,
  `role_id` int(11) NOT NULL,
  `email` varchar(128) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` (`id`, `username`, `password`, `full_name`, `role_id`, `email`, `created_at`) VALUES
(1, 'admin', 'admin123', 'Admin One', 1, 'admin@example.com', '2026-05-23 14:21:12'),
(4, 'focal', 'focal123', 'Focal One', 2, 'focal@example.com', '2026-05-23 14:21:12'),
(7, 'coordinator', 'coordinator123', 'Coordinator One', 3, 'coord@example.com', '2026-05-23 14:21:12');


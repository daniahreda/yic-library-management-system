-- =====================================================================
-- Library Management System - Database + Seed Data (Phase 3)
-- Import in phpMyAdmin (Import tab) or MySQL CLI:  SOURCE library_system.sql;
-- WARNING: drops and recreates the 4 tables in `library_system`.
--
-- Logins (all passwords are hashed with password_hash):
--   Admin:    admin@library.local   / admin123
--   Students: <email below>         / student123
--
-- Loan dates are relative to the import day (CURDATE()), so the
-- active / overdue examples stay correct whenever you import the file.
-- =====================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+03:00";

CREATE DATABASE IF NOT EXISTS `library_system`
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `library_system`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `fines`;
DROP TABLE IF EXISTS `loans`;
DROP TABLE IF EXISTS `books`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- users
-- ---------------------------------------------------------------------
CREATE TABLE `users` (
  `user_id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('student','admin') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'student',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- books
-- ---------------------------------------------------------------------
CREATE TABLE `books` (
  `book_id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `isbn` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `author` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_copies` int UNSIGNED NOT NULL DEFAULT '1',
  `available_copies` int UNSIGNED NOT NULL DEFAULT '1',
  PRIMARY KEY (`book_id`),
  UNIQUE KEY `isbn` (`isbn`),
  CONSTRAINT `chk_copies` CHECK (`available_copies` <= `total_copies`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- loans
-- ---------------------------------------------------------------------
CREATE TABLE `loans` (
  `loan_id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int UNSIGNED NOT NULL,
  `book_id` int UNSIGNED NOT NULL,
  `borrow_date` date NOT NULL,
  `due_date` date NOT NULL,
  `return_date` date DEFAULT NULL,
  `status` enum('active','returned','overdue') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  PRIMARY KEY (`loan_id`),
  KEY `idx_loans_user` (`user_id`),
  KEY `idx_loans_book` (`book_id`),
  KEY `idx_loans_status_due` (`status`, `due_date`),
  CONSTRAINT `fk_loans_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`book_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loans_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- fines  (one fine per late loan -> UNIQUE loan_id)
-- ---------------------------------------------------------------------
CREATE TABLE `fines` (
  `fine_id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `loan_id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` enum('unpaid','paid') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unpaid',
  `issued_date` date NOT NULL,
  PRIMARY KEY (`fine_id`),
  UNIQUE KEY `loan_id` (`loan_id`),
  KEY `idx_fines_user` (`user_id`),
  KEY `idx_fines_status` (`status`),
  CONSTRAINT `fk_fines_loan` FOREIGN KEY (`loan_id`) REFERENCES `loans` (`loan_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_fines_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- Seed data
-- =====================================================================

-- 1 admin + 11 students (12 users)
INSERT INTO `users` (`user_id`, `name`, `email`, `password_hash`, `role`) VALUES
(1,  'Library Administrator', 'admin@library.local',     '$2y$10$WdDMWgaK.bvIWRE4PUfr5OqzQjPzaDWNxPxH19VfoH26RXeaMhwsO', 'admin'),
(2,  'Sara Alharbi',          'sara.alharbi@yic.edu.sa', '$2y$10$ld/7r72SiXol6vcvQebwkeBFn7VHCHbhFTDUUqUrsp3ubghr89Qsq', 'student'),
(3,  'Noura Aljohani',        'noura.aljohani@yic.edu.sa','$2y$10$ld/7r72SiXol6vcvQebwkeBFn7VHCHbhFTDUUqUrsp3ubghr89Qsq', 'student'),
(4,  'Reem Alzahrani',        'reem.alzahrani@yic.edu.sa','$2y$10$ld/7r72SiXol6vcvQebwkeBFn7VHCHbhFTDUUqUrsp3ubghr89Qsq', 'student'),
(5,  'Lama Alghamdi',         'lama.alghamdi@yic.edu.sa', '$2y$10$ld/7r72SiXol6vcvQebwkeBFn7VHCHbhFTDUUqUrsp3ubghr89Qsq', 'student'),
(6,  'Hind Almutairi',        'hind.almutairi@yic.edu.sa','$2y$10$ld/7r72SiXol6vcvQebwkeBFn7VHCHbhFTDUUqUrsp3ubghr89Qsq', 'student'),
(7,  'Ahmed Alharthi',        'ahmed.alharthi@yic.edu.sa','$2y$10$ld/7r72SiXol6vcvQebwkeBFn7VHCHbhFTDUUqUrsp3ubghr89Qsq', 'student'),
(8,  'Omar Alqahtani',        'omar.alqahtani@yic.edu.sa','$2y$10$ld/7r72SiXol6vcvQebwkeBFn7VHCHbhFTDUUqUrsp3ubghr89Qsq', 'student'),
(9,  'Khalid Alshehri',       'khalid.alshehri@yic.edu.sa','$2y$10$ld/7r72SiXol6vcvQebwkeBFn7VHCHbhFTDUUqUrsp3ubghr89Qsq', 'student'),
(10, 'Faisal Aldosari',       'faisal.aldosari@yic.edu.sa','$2y$10$ld/7r72SiXol6vcvQebwkeBFn7VHCHbhFTDUUqUrsp3ubghr89Qsq', 'student'),
(11, 'Maha Alsubaie',         'maha.alsubaie@yic.edu.sa', '$2y$10$ld/7r72SiXol6vcvQebwkeBFn7VHCHbhFTDUUqUrsp3ubghr89Qsq', 'student'),
(12, 'Yousef Alanazi',        'yousef.alanazi@yic.edu.sa','$2y$10$ld/7r72SiXol6vcvQebwkeBFn7VHCHbhFTDUUqUrsp3ubghr89Qsq', 'student');

-- 10 books (available_copies already reduces the 7 open loans below)
INSERT INTO `books` (`book_id`, `isbn`, `title`, `author`, `category`, `total_copies`, `available_copies`) VALUES
(1,  '978-0131103627', 'Introduction to Computer Science', 'John Smith',       'Technology',  4, 3),
(2,  '978-0321558237', 'Fundamentals of Science',          'Sarah Johnson',    'Science',     3, 2),
(3,  '978-0143105954', 'Modern Literature',                'William Brown',    'Literature',  2, 1),
(4,  '978-0132943260', 'Database Systems',                 'Thomas Connolly',  'Technology',  5, 4),
(5,  '978-0132126953', 'Computer Networks',                'Andrew Tanenbaum', 'Technology',  3, 1),
(6,  '978-1119000001', 'The Art of Writing',               'Helen Morris',     'Literature',  2, 2),
(7,  '978-1119000002', 'Basic Mathematics',                'David Green',      'Mathematics', 4, 4),
(8,  '978-1119000003', 'Environmental Studies',            'Laura White',      'Science',     3, 3),
(9,  '978-1119000004', 'Web Development Basics',           'Michael Scott',    'Technology',  4, 3),
(10, '978-1119000005', 'World History',                    'Emily Davis',      'History',     2, 2);

-- 16 loans: 4 active, 3 overdue, 9 returned (7 of them late)
INSERT INTO `loans` (`loan_id`, `user_id`, `book_id`, `borrow_date`, `due_date`, `return_date`, `status`) VALUES
-- active (due in the future)
(1,  2,  1,  DATE_SUB(CURDATE(), INTERVAL 5 DAY),  DATE_ADD(CURDATE(), INTERVAL 9 DAY),  NULL, 'active'),
(2,  3,  4,  DATE_SUB(CURDATE(), INTERVAL 3 DAY),  DATE_ADD(CURDATE(), INTERVAL 11 DAY), NULL, 'active'),
(3,  4,  9,  DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_ADD(CURDATE(), INTERVAL 4 DAY),  NULL, 'active'),
(16, 8,  5,  DATE_SUB(CURDATE(), INTERVAL 2 DAY),  DATE_ADD(CURDATE(), INTERVAL 12 DAY), NULL, 'active'),
-- overdue (due date passed, not returned)
(4,  5,  2,  DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_SUB(CURDATE(), INTERVAL 6 DAY),  NULL, 'overdue'),
(5,  6,  5,  DATE_SUB(CURDATE(), INTERVAL 25 DAY), DATE_SUB(CURDATE(), INTERVAL 11 DAY), NULL, 'overdue'),
(6,  2,  3,  DATE_SUB(CURDATE(), INTERVAL 18 DAY), DATE_SUB(CURDATE(), INTERVAL 4 DAY),  NULL, 'overdue'),
-- returned late
(7,  7,  7,  DATE_SUB(CURDATE(), INTERVAL 40 DAY), DATE_SUB(CURDATE(), INTERVAL 26 DAY), DATE_SUB(CURDATE(), INTERVAL 20 DAY), 'returned'),
(8,  8,  1,  DATE_SUB(CURDATE(), INTERVAL 45 DAY), DATE_SUB(CURDATE(), INTERVAL 31 DAY), DATE_SUB(CURDATE(), INTERVAL 28 DAY), 'returned'),
(9,  9,  6,  DATE_SUB(CURDATE(), INTERVAL 50 DAY), DATE_SUB(CURDATE(), INTERVAL 36 DAY), DATE_SUB(CURDATE(), INTERVAL 30 DAY), 'returned'),
(10, 10, 8,  DATE_SUB(CURDATE(), INTERVAL 35 DAY), DATE_SUB(CURDATE(), INTERVAL 21 DAY), DATE_SUB(CURDATE(), INTERVAL 19 DAY), 'returned'),
(11, 11, 10, DATE_SUB(CURDATE(), INTERVAL 60 DAY), DATE_SUB(CURDATE(), INTERVAL 46 DAY), DATE_SUB(CURDATE(), INTERVAL 40 DAY), 'returned'),
(12, 12, 4,  DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_SUB(CURDATE(), INTERVAL 16 DAY), DATE_SUB(CURDATE(), INTERVAL 10 DAY), 'returned'),
(13, 3,  9,  DATE_SUB(CURDATE(), INTERVAL 70 DAY), DATE_SUB(CURDATE(), INTERVAL 56 DAY), DATE_SUB(CURDATE(), INTERVAL 50 DAY), 'returned'),
-- returned on time
(14, 4,  2,  DATE_SUB(CURDATE(), INTERVAL 28 DAY), DATE_SUB(CURDATE(), INTERVAL 14 DAY), DATE_SUB(CURDATE(), INTERVAL 15 DAY), 'returned'),
(15, 5,  7,  DATE_SUB(CURDATE(), INTERVAL 33 DAY), DATE_SUB(CURDATE(), INTERVAL 19 DAY), DATE_SUB(CURDATE(), INTERVAL 22 DAY), 'returned');

-- 10 fines (5 SAR per late day)
INSERT INTO `fines` (`fine_id`, `loan_id`, `user_id`, `amount`, `status`, `issued_date`) VALUES
(1,  4,  5,  30.00, 'unpaid', DATE_SUB(CURDATE(), INTERVAL 5 DAY)),
(2,  5,  6,  55.00, 'unpaid', DATE_SUB(CURDATE(), INTERVAL 10 DAY)),
(3,  6,  2,  20.00, 'unpaid', DATE_SUB(CURDATE(), INTERVAL 3 DAY)),
(4,  7,  7,  30.00, 'paid',   DATE_SUB(CURDATE(), INTERVAL 20 DAY)),
(5,  8,  8,  15.00, 'unpaid', DATE_SUB(CURDATE(), INTERVAL 28 DAY)),
(6,  9,  9,  30.00, 'paid',   DATE_SUB(CURDATE(), INTERVAL 30 DAY)),
(7,  10, 10, 10.00, 'unpaid', DATE_SUB(CURDATE(), INTERVAL 19 DAY)),
(8,  11, 11, 30.00, 'paid',   DATE_SUB(CURDATE(), INTERVAL 40 DAY)),
(9,  12, 12, 30.00, 'unpaid', DATE_SUB(CURDATE(), INTERVAL 10 DAY)),
(10, 13, 3,  30.00, 'paid',   DATE_SUB(CURDATE(), INTERVAL 50 DAY));

ALTER TABLE `users` AUTO_INCREMENT = 13;
ALTER TABLE `books` AUTO_INCREMENT = 11;
ALTER TABLE `loans` AUTO_INCREMENT = 17;
ALTER TABLE `fines` AUTO_INCREMENT = 11;

-- ============================================================
-- CPSC Voting System - Base Database Schema (MySQL / MariaDB)
-- Includes security constraints & indexes from migration_001.
-- ============================================================

CREATE DATABASE IF NOT EXISTS `votingsystem`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `votingsystem`;

CREATE TABLE IF NOT EXISTS `user` (
  `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'staff') NOT NULL DEFAULT 'staff',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_user_username` (`username`),
  UNIQUE KEY `uq_user_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `institute` (
  `institute_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `institute_name` VARCHAR(150) NOT NULL,
  `program_name` VARCHAR(150) NOT NULL,
  PRIMARY KEY (`institute_id`),
  UNIQUE KEY `uq_institute_program` (`institute_name`, `program_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student` (
  `student_id` VARCHAR(20) NOT NULL,
  `first_name` VARCHAR(100) NOT NULL,
  `middle_name` VARCHAR(100) DEFAULT '',
  `last_name` VARCHAR(100) NOT NULL,
  `institute_name` VARCHAR(150) NOT NULL,
  `program_name` VARCHAR(150) NOT NULL,
  `year_level` TINYINT UNSIGNED NOT NULL,
  `school_year` VARCHAR(20) NOT NULL,
  `semester` VARCHAR(20) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `status` ENUM('active', 'inactive', 'pending') NOT NULL DEFAULT 'pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`student_id`),
  KEY `idx_student_term_status` (`school_year`, `semester`, `status`),
  KEY `idx_student_institute` (`institute_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `election` (
  `election_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(200) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `start_at` DATETIME NOT NULL,
  `end_at` DATETIME NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'inactive',
  `user_id` INT UNSIGNED DEFAULT NULL,
  `school_year` VARCHAR(20) NOT NULL,
  `semester` VARCHAR(20) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`election_id`),
  KEY `idx_election_window` (`start_at`, `end_at`),
  KEY `idx_election_sy_sem` (`school_year`, `semester`),
  CONSTRAINT `fk_election_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `positions` (
  `position_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `position_name` VARCHAR(100) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `seats` INT UNSIGNED NOT NULL DEFAULT 1,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 99,
  PRIMARY KEY (`position_id`),
  UNIQUE KEY `uq_position_name` (`position_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `party` (
  `party_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `party_name` VARCHAR(150) NOT NULL,
  `acronym` VARCHAR(20) NOT NULL,
  `platform_text` TEXT DEFAULT NULL,
  PRIMARY KEY (`party_id`),
  UNIQUE KEY `uq_party_name` (`party_name`),
  UNIQUE KEY `uq_party_acronym` (`acronym`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `candidate` (
  `candidate_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` VARCHAR(20) NOT NULL,
  `position_id` INT UNSIGNED NOT NULL,
  `party_id` INT UNSIGNED DEFAULT NULL,
  `election_id` INT UNSIGNED NOT NULL,
  `platform_text` TEXT DEFAULT NULL,
  `photo_url` VARCHAR(255) DEFAULT 'uploads/default.png',
  `approved` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`candidate_id`),
  UNIQUE KEY `uq_candidate_student_election` (`student_id`, `election_id`),
  KEY `idx_candidate_validation` (`election_id`, `position_id`, `approved`),
  CONSTRAINT `fk_candidate_student` FOREIGN KEY (`student_id`) REFERENCES `student` (`student_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_candidate_position` FOREIGN KEY (`position_id`) REFERENCES `positions` (`position_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_candidate_party` FOREIGN KEY (`party_id`) REFERENCES `party` (`party_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_candidate_election` FOREIGN KEY (`election_id`) REFERENCES `election` (`election_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ballot` (
  `ballot_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `election_id` INT UNSIGNED NOT NULL,
  `student_id` VARCHAR(20) NOT NULL,
  `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `signature_hash` VARCHAR(128) NOT NULL,
  PRIMARY KEY (`ballot_id`),
  UNIQUE KEY `uq_ballot_election_student` (`election_id`, `student_id`),
  CONSTRAINT `fk_ballot_election` FOREIGN KEY (`election_id`) REFERENCES `election` (`election_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ballot_student` FOREIGN KEY (`student_id`) REFERENCES `student` (`student_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `vote` (
  `vote_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ballot_id` INT UNSIGNED NOT NULL,
  `position_id` INT UNSIGNED NOT NULL,
  `candidate_id` INT UNSIGNED NOT NULL,
  `cast_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`vote_id`),
  UNIQUE KEY `uq_vote_ballot_position` (`ballot_id`, `position_id`),
  KEY `idx_vote_candidate` (`candidate_id`),
  CONSTRAINT `fk_vote_ballot` FOREIGN KEY (`ballot_id`) REFERENCES `ballot` (`ballot_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vote_position` FOREIGN KEY (`position_id`) REFERENCES `positions` (`position_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vote_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `candidate` (`candidate_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pending_requests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `action_type` ENUM('create', 'update', 'delete') NOT NULL,
  `target_table` VARCHAR(64) NOT NULL,
  `target_id` VARCHAR(64) DEFAULT NULL,
  `request_data` LONGTEXT NOT NULL,
  `requested_by` INT UNSIGNED NOT NULL,
  `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pending_status` (`status`, `created_at`),
  CONSTRAINT `fk_pending_requester` FOREIGN KEY (`requested_by`) REFERENCES `user` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pending_approver` FOREIGN KEY (`approved_by`) REFERENCES `user` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `user_type` ENUM('admin', 'staff') NOT NULL,
  `title` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `type` VARCHAR(32) NOT NULL DEFAULT 'info',
  `related_id` INT UNSIGNED DEFAULT NULL,
  `related_type` VARCHAR(64) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user` (`user_type`, `user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default core positions
INSERT IGNORE INTO `positions` (`position_name`, `seats`, `sort_order`) VALUES
  ('President', 1, 1),
  ('Vice President', 1, 2),
  ('Senator', 1, 3),
  ('Governor', 1, 4),
  ('Vice Governor', 1, 5);

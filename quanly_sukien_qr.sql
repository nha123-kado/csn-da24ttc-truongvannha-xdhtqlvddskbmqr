-- ============================================================
-- SQL SCRIPT: QUAN LY SU KIEN BANG MA QR
-- Database: quanly_sukien_qr
-- MySQL 8.x
-- Tao cau truc 10 bang, khoa chinh, unique va khoa ngoai.
-- Khong xoa database cu va khong chen du lieu mau.
-- ============================================================

CREATE DATABASE IF NOT EXISTS `quanly_sukien_qr`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `quanly_sukien_qr`;

-- 1. BANG users
CREATE TABLE IF NOT EXISTS `users` (
    `user_id` INT NOT NULL AUTO_INCREMENT,
    `full_name` VARCHAR(150) NOT NULL,
    `username` VARCHAR(100) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `email` VARCHAR(150) DEFAULT NULL,
    `phone` VARCHAR(20) DEFAULT NULL,
    `status` VARCHAR(30) DEFAULT 'ACTIVE',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`),
    UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. BANG roles
CREATE TABLE IF NOT EXISTS `roles` (
    `role_id` INT NOT NULL AUTO_INCREMENT,
    `role_name` VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (`role_id`),
    UNIQUE KEY `role_name` (`role_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. BANG event_types
CREATE TABLE IF NOT EXISTS `event_types` (
    `event_type_id` INT NOT NULL AUTO_INCREMENT,
    `type_name` VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (`event_type_id`),
    UNIQUE KEY `type_name` (`type_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. BANG participants
CREATE TABLE IF NOT EXISTS `participants` (
    `participant_id` INT NOT NULL AUTO_INCREMENT,
    `full_name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(150) DEFAULT NULL,
    `phone` VARCHAR(20) DEFAULT NULL,
    `student_id` VARCHAR(50) DEFAULT NULL,
    `organization` VARCHAR(150) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`participant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. BANG events
CREATE TABLE IF NOT EXISTS `events` (
    `event_id` INT NOT NULL AUTO_INCREMENT,
    `event_type_id` INT NOT NULL,
    `created_by` INT NOT NULL,
    `event_name` VARCHAR(200) NOT NULL,
    `description` TEXT DEFAULT NULL,
    `location` VARCHAR(255) DEFAULT NULL,
    `start_time` DATETIME NOT NULL,
    `end_time` DATETIME NOT NULL,
    `registration_deadline` DATETIME DEFAULT NULL,
    `max_participants` INT DEFAULT NULL,
    `status` VARCHAR(30) DEFAULT 'UPCOMING',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`event_id`),
    KEY `fk_events_type` (`event_type_id`),
    KEY `fk_events_user` (`created_by`),
    CONSTRAINT `fk_events_type`
        FOREIGN KEY (`event_type_id`) REFERENCES `event_types` (`event_type_id`),
    CONSTRAINT `fk_events_user`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. BANG registrations
CREATE TABLE IF NOT EXISTS `registrations` (
    `registration_id` INT NOT NULL AUTO_INCREMENT,
    `event_id` INT NOT NULL,
    `participant_id` INT NOT NULL,
    `registration_time` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `registration_status` VARCHAR(30) DEFAULT 'REGISTERED',
    PRIMARY KEY (`registration_id`),
    UNIQUE KEY `uq_event_participant` (`event_id`, `participant_id`),
    KEY `fk_registrations_participant` (`participant_id`),
    CONSTRAINT `fk_registrations_event`
        FOREIGN KEY (`event_id`) REFERENCES `events` (`event_id`),
    CONSTRAINT `fk_registrations_participant`
        FOREIGN KEY (`participant_id`) REFERENCES `participants` (`participant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. BANG event_sessions
CREATE TABLE IF NOT EXISTS `event_sessions` (
    `session_id` INT NOT NULL AUTO_INCREMENT,
    `event_id` INT NOT NULL,
    `session_name` VARCHAR(150) NOT NULL,
    `start_time` DATETIME NOT NULL,
    `end_time` DATETIME NOT NULL,
    `location` VARCHAR(255) DEFAULT NULL,
    `status` VARCHAR(30) DEFAULT 'ACTIVE',
    PRIMARY KEY (`session_id`),
    KEY `fk_sessions_event` (`event_id`),
    CONSTRAINT `fk_sessions_event`
        FOREIGN KEY (`event_id`) REFERENCES `events` (`event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. BANG qr_codes
CREATE TABLE IF NOT EXISTS `qr_codes` (
    `qr_id` INT NOT NULL AUTO_INCREMENT,
    `registration_id` INT NOT NULL,
    `qr_token` VARCHAR(255) NOT NULL,
    `valid_from` DATETIME NOT NULL,
    `valid_until` DATETIME NOT NULL,
    `qr_status` VARCHAR(30) DEFAULT 'ACTIVE',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `revoked_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`qr_id`),
    UNIQUE KEY `qr_token` (`qr_token`),
    KEY `fk_qr_registration` (`registration_id`),
    CONSTRAINT `fk_qr_registration`
        FOREIGN KEY (`registration_id`) REFERENCES `registrations` (`registration_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. BANG user_roles
CREATE TABLE IF NOT EXISTS `user_roles` (
    `user_id` INT NOT NULL,
    `role_id` INT NOT NULL,
    PRIMARY KEY (`user_id`, `role_id`),
    KEY `fk_user_roles_role` (`role_id`),
    CONSTRAINT `fk_user_roles_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`),
    CONSTRAINT `fk_user_roles_role`
        FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. BANG attendances
CREATE TABLE IF NOT EXISTS `attendances` (
    `attendance_id` INT NOT NULL AUTO_INCREMENT,
    `registration_id` INT NOT NULL,
    `session_id` INT NOT NULL,
    `qr_id` INT DEFAULT NULL,
    `checked_by` INT NOT NULL,
    `checkin_time` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `attendance_method` VARCHAR(30) DEFAULT 'QR',
    `attendance_status` VARCHAR(30) DEFAULT 'PRESENT',
    `note` VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (`attendance_id`),
    UNIQUE KEY `uq_registration_session` (`registration_id`, `session_id`),
    KEY `fk_attendance_session` (`session_id`),
    KEY `fk_attendance_qr` (`qr_id`),
    KEY `fk_attendance_user` (`checked_by`),
    CONSTRAINT `fk_attendance_qr`
        FOREIGN KEY (`qr_id`) REFERENCES `qr_codes` (`qr_id`),
    CONSTRAINT `fk_attendance_registration`
        FOREIGN KEY (`registration_id`) REFERENCES `registrations` (`registration_id`),
    CONSTRAINT `fk_attendance_session`
        FOREIGN KEY (`session_id`) REFERENCES `event_sessions` (`session_id`),
    CONSTRAINT `fk_attendance_user`
        FOREIGN KEY (`checked_by`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- KET THUC SCRIPT TAO CAU TRUC DATABASE

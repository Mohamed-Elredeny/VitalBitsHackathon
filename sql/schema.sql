-- VitalBits Hackathon — MySQL schema
-- Import in phpMyAdmin: create database `aiu_health` first, then run this file.

CREATE DATABASE IF NOT EXISTS `aiu_health`
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `aiu_health`;

DROP TABLE IF EXISTS `team_members`;
DROP TABLE IF EXISTS `team_professors`;
DROP TABLE IF EXISTS `teams`;
DROP TABLE IF EXISTS `staff`;

CREATE TABLE `staff` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `full_name`     VARCHAR(150) NOT NULL,
  `email`         VARCHAR(190) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role`          ENUM('professor','admin') NOT NULL DEFAULT 'professor',
  `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE `teams` (
  `id`                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `team_name`             VARCHAR(150) NOT NULL,
  `description`           TEXT NOT NULL,
  `video_url`             VARCHAR(500) DEFAULT NULL,
  `template_url`          VARCHAR(500) DEFAULT NULL,
  `status`                ENUM('pending','reviewing','needs_info','approved','rejected') NOT NULL DEFAULT 'pending',
  `feedback`              TEXT DEFAULT NULL,
  `password_hash`         VARCHAR(255) NOT NULL,
  `assigned_professor_id` INT UNSIGNED DEFAULT NULL,
  `created_at`            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `reviewed_at`           TIMESTAMP NULL DEFAULT NULL,
  FOREIGN KEY (`assigned_professor_id`) REFERENCES `staff`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `team_professors` (
  `team_id`      INT UNSIGNED NOT NULL,
  `professor_id` INT UNSIGNED NOT NULL,
  `assigned_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`team_id`, `professor_id`),
  FOREIGN KEY (`team_id`)      REFERENCES `teams`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`professor_id`) REFERENCES `staff`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `team_members` (
  `id`        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `team_id`   INT UNSIGNED NOT NULL,
  `code`      VARCHAR(50)  NOT NULL UNIQUE,
  `full_name` VARCHAR(150) NOT NULL,
  `email`     VARCHAR(190) NOT NULL,
  `program`   ENUM('CS','CE','AIS','AIE') NOT NULL,
  FOREIGN KEY (`team_id`) REFERENCES `teams`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `team_messages` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `team_id`     INT UNSIGNED NOT NULL,
  `sender_type` ENUM('student','professor','admin') NOT NULL,
  `sender_name` VARCHAR(150) NOT NULL,
  `body`        TEXT NOT NULL,
  `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`team_id`) REFERENCES `teams`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `message_files` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `message_id`    INT UNSIGNED NOT NULL,
  `original_name` VARCHAR(255) NOT NULL,
  `stored_name`   VARCHAR(255) NOT NULL,
  `mime_type`     VARCHAR(120) DEFAULT NULL,
  `size_bytes`    INT UNSIGNED DEFAULT NULL,
  FOREIGN KEY (`message_id`) REFERENCES `team_messages`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `team_activity` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `team_id`    INT UNSIGNED NOT NULL,
  `actor_type` ENUM('system','student','professor','admin') NOT NULL,
  `actor_name` VARCHAR(150) DEFAULT NULL,
  `action`     VARCHAR(80) NOT NULL,
  `details`    TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`team_id`) REFERENCES `teams`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Migration: add template_url to existing installs (safe to re-run on MySQL 8+).
ALTER TABLE `teams` ADD COLUMN IF NOT EXISTS `template_url` VARCHAR(500) DEFAULT NULL AFTER `video_url`;

-- Migration: introduce many-to-many team↔professor relation (safe to re-run).
CREATE TABLE IF NOT EXISTS `team_professors` (
  `team_id`      INT UNSIGNED NOT NULL,
  `professor_id` INT UNSIGNED NOT NULL,
  `assigned_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`team_id`, `professor_id`),
  FOREIGN KEY (`team_id`)      REFERENCES `teams`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`professor_id`) REFERENCES `staff`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Copy any existing single-professor assignment into the new join table.
INSERT IGNORE INTO `team_professors` (`team_id`, `professor_id`)
SELECT `id`, `assigned_professor_id` FROM `teams` WHERE `assigned_professor_id` IS NOT NULL;

-- Default admin (email: admin@aiu.edu.eg, password: admin123)
-- Change this immediately after first login!
INSERT INTO `staff` (`full_name`, `email`, `password_hash`, `role`) VALUES
('AIU Admin', 'admin@aiu.edu.eg',
 '$2y$10$pSPjRZ5TlC3f1M0cIxVQm.XkRPKuVN5/OcX17m1PIYhG7gHBF.lo2',
 'admin');

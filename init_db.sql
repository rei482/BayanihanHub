-- ============================================================
--  BayanihanHub v3 — MySQL/MariaDB Schema
--  IMPORTANT: After importing this SQL, run setup_admin.php
--  to create the admin account with a correct password hash.
-- ============================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS bayanihanhub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bayanihanhub;

DROP TABLE IF EXISTS `messages`;
DROP TABLE IF EXISTS `donations`;
DROP TABLE IF EXISTS `documents`;
DROP TABLE IF EXISTS `campaigns`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
  `id`                  INT           NOT NULL AUTO_INCREMENT,
  `first_name`          VARCHAR(80)   NOT NULL,
  `middle_name`         VARCHAR(80)   DEFAULT '',
  `suffix`              VARCHAR(20)   NOT NULL DEFAULT '',
  `last_name`           VARCHAR(80)   NOT NULL,
  `full_name`           VARCHAR(255)  NOT NULL,
  `email`               VARCHAR(160)  NOT NULL UNIQUE,
  `phone`               VARCHAR(20)   NOT NULL DEFAULT '',
  `address`             VARCHAR(500)  NOT NULL DEFAULT '',
  `barangay`            VARCHAR(100)  NOT NULL DEFAULT '',
  `city`                VARCHAR(100)  NOT NULL DEFAULT 'Quezon City',
  `password_hash`       VARCHAR(255)  NOT NULL,
  `role`                ENUM('resident','donor','admin') NOT NULL DEFAULT 'donor',
  `verification_status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `id_type`             ENUM('student_id','birth_cert','national_id','drivers_license') DEFAULT NULL,
  `id_image_path`       VARCHAR(255)  DEFAULT NULL,
  `face_image_path`     VARCHAR(255)  DEFAULT NULL,
  `face_encoding`       TEXT          DEFAULT NULL,
  `email_verified`      TINYINT(1)    NOT NULL DEFAULT 0,
  `otp_code`            VARCHAR(10)   DEFAULT NULL,
  `otp_expiry`          DATETIME      DEFAULT NULL,
  `otp_attempts`        TINYINT(1)    NOT NULL DEFAULT 0,
  `reset_token_hash`   VARCHAR(255)  DEFAULT NULL,
  `reset_token_expiry` DATETIME      DEFAULT NULL,
  `created_at`          TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `campaigns` (
  `id`            INT           NOT NULL AUTO_INCREMENT,
  `user_id`       INT           NOT NULL,
  `title`         VARCHAR(180)  NOT NULL,
  `category`      ENUM('Education Support','Fire Relief','Homeless Support','Emergency Medical','Housing Support','Livelihood') NOT NULL,
  `description`   TEXT          NOT NULL,
  `goal_amount`   DECIMAL(12,2) NOT NULL,
  `raised_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status`        ENUM('Pending','Approved','Rejected','Completed') NOT NULL DEFAULT 'Pending',
  `completed_at`  DATETIME      DEFAULT NULL,
  `created_at`    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `documents` (
  `id`                  INT          NOT NULL AUTO_INCREMENT,
  `campaign_id`         INT          NOT NULL,
  `file_path`           VARCHAR(255) NOT NULL,
  `original_name`       VARCHAR(255) NOT NULL,
  `doc_type`            VARCHAR(80)  NOT NULL,
  `verification_status` ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `created_at`          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`campaign_id`) REFERENCES `campaigns`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `donations` (
  `id`           INT           NOT NULL AUTO_INCREMENT,
  `donor_id`     INT           NOT NULL,
  `campaign_id`  INT           NOT NULL,
  `amount`       DECIMAL(12,2) NOT NULL,
  `message`      TEXT          DEFAULT NULL,
  `pay_method`   VARCHAR(40)   NOT NULL DEFAULT 'instant',
  `is_anonymous` TINYINT(1)    NOT NULL DEFAULT 0,
  `created_at`   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`donor_id`)    REFERENCES `users`(`id`)     ON DELETE CASCADE,
  FOREIGN KEY (`campaign_id`) REFERENCES `campaigns`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `messages` (
  `id`          INT        NOT NULL AUTO_INCREMENT,
  `sender_id`   INT        NOT NULL,
  `receiver_id` INT        NOT NULL,
  `campaign_id` INT        DEFAULT NULL,
  `message`     TEXT       NOT NULL,
  `attachment_path` VARCHAR(255) DEFAULT NULL,
  `attachment_name` VARCHAR(255) DEFAULT NULL,
  `attachment_type` VARCHAR(40) DEFAULT NULL,
  `is_read`     TINYINT(1) NOT NULL DEFAULT 0,
  `created_at`  TIMESTAMP  NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_msg_receiver` (`receiver_id`),
  FOREIGN KEY (`sender_id`)   REFERENCES `users`(`id`)     ON DELETE CASCADE,
  FOREIGN KEY (`receiver_id`) REFERENCES `users`(`id`)     ON DELETE CASCADE,
  FOREIGN KEY (`campaign_id`) REFERENCES `campaigns`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notifications` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `type` VARCHAR(60) NOT NULL DEFAULT 'info',
  `title` VARCHAR(160) NOT NULL,
  `body` TEXT DEFAULT NULL,
  `link` VARCHAR(255) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_notifications_user_read` (`user_id`, `is_read`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `moderation_logs` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `admin_id` INT DEFAULT NULL,
  `user_id` INT DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_moderation_user` (`user_id`),
  FOREIGN KEY (`admin_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `verification_history` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `admin_id` INT DEFAULT NULL,
  `status` VARCHAR(30) NOT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_verification_user` (`user_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`admin_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
--  After running this SQL:
--  1. Open your browser and visit: /bayanihanHub/setup_admin.php
--  2. This creates admin@gmail.com / Admin.123 with a correct hash
--  3. DELETE setup_admin.php after use!
-- ============================================================

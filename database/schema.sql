-- ============================================================
--  PCA Complaints System - database schema (fresh install)
--  MySQL 5.7+/8 or MariaDB 10.3+.   Import with:
--      mysql -u root -p < database/schema.sql
--  Then create the first super admin:  php database/create_first_admin.php
--
--  NOTE: this is the cleaned schema for the hardened code. It was
--  checked against the original development database structure
--  (database/original_schema_structure_only.sql); running migrate.php on
--  that original structure produces every column this code needs.
--  If you already have a working database with real data, DO NOT import this - run
--      php database/migrate.php
--  instead, which only ADDS what is missing and changes no data
--  except trimming stray spaces in complaint types.
-- ============================================================
CREATE DATABASE IF NOT EXISTS `policedb` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `policedb`;

CREATE TABLE IF NOT EXISTS `users` (
  `id`                    INT AUTO_INCREMENT PRIMARY KEY,
  `username`              VARCHAR(100) NULL,
  `full_name`             VARCHAR(150) NULL,
  `id_number`             VARCHAR(20)  NULL DEFAULT NULL,
  `id_type`               VARCHAR(20)  NOT NULL DEFAULT 'national_id',
  `email`                 VARCHAR(150) NOT NULL,
  `phone`                 VARCHAR(30)  NULL,
  `password`              VARCHAR(255) NOT NULL,
  `role`                  VARCHAR(30)  NOT NULL DEFAULT 'complainant',
  `status`                VARCHAR(20)  NOT NULL DEFAULT 'active',
  `reset_token`           VARCHAR(64)  NULL DEFAULT NULL,
  `reset_token_expires`   DATETIME     NULL DEFAULT NULL,
  `email_verified_at`     DATETIME     NULL DEFAULT NULL,
  `verification_token`    VARCHAR(64)  NULL DEFAULT NULL,
  `failed_login_attempts` INT          NOT NULL DEFAULT 0,
  `lockout_until`         DATETIME     NULL DEFAULT NULL,
  `created_at`            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_id_number` (`id_number`),
  KEY `idx_users_reset` (`reset_token`),
  KEY `idx_users_verify` (`verification_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `admins` (
  `id`                    INT AUTO_INCREMENT PRIMARY KEY,
  `username`              VARCHAR(100) NOT NULL,
  `password`              VARCHAR(255) NOT NULL,
  `fullname`              VARCHAR(150) NULL,
  `email`                 VARCHAR(150) NULL,
  `phone`                 VARCHAR(30)  NULL,
  `role`                  VARCHAR(30)  NOT NULL,      -- super_admin | reviewer | investigator | viewer
  `region`                VARCHAR(100) NULL,
  `must_change_password`  TINYINT(1)   NOT NULL DEFAULT 1,
  `email_verified_at`     DATETIME     NULL DEFAULT NULL,
  `verification_token`    VARCHAR(64)  NULL DEFAULT NULL,
  `failed_login_attempts` INT          NOT NULL DEFAULT 0,
  `lockout_until`         DATETIME     NULL DEFAULT NULL,
  `created_at`            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_admins_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `complaints` (
  `id`                  INT AUTO_INCREMENT PRIMARY KEY,
  `GCR Number`          VARCHAR(50)  NOT NULL,
  `Region`              VARCHAR(150) NULL,
  `Full Name`           VARCHAR(150) NULL,
  `Gender`              VARCHAR(20)  NULL,
  `Contact Info`        VARCHAR(150) NULL,
  `Contact Type`        VARCHAR(20)  NOT NULL DEFAULT 'phone',
  `ID Number`           VARCHAR(50)  NULL,
  `ID Type`             VARCHAR(20)  NOT NULL DEFAULT 'national_id',
  `user_id`             INT          NULL DEFAULT NULL,
  `Type of Complaint`   VARCHAR(150) NULL,
  `DATE`                DATETIME     NULL,
  `Location`            VARCHAR(255) NULL,
  `Current Location`    VARCHAR(255) NULL,
  `Description`         TEXT         NULL,
  `Evidence`            LONGBLOB     NULL,
  `ID Photo`            LONGBLOB     NULL,
  `Officers Involved`   TEXT         NULL,
  `Witness Name`        VARCHAR(150) NULL,
  `Witness Contacts`    VARCHAR(150) NULL,
  `Next of Kin Name`    VARCHAR(150) NULL,
  `Next of Kin Address` VARCHAR(255) NULL,
  `Status`              VARCHAR(50)  NOT NULL DEFAULT 'Pending',
  `Assigned To`         VARCHAR(150) NULL,
  `update_log`          TEXT         NULL,
  `Progress Updates`    TEXT         NULL,
  `Reviewer_Note`       TEXT         NULL,
  `internal_remarks`    TEXT         NULL,
  `Resolution`          TEXT         NULL,
  `expected_completion` DATE         NULL,
  `submitted_date`      DATETIME     NULL,
  `Oath Accepted`       TINYINT(1)   NOT NULL DEFAULT 0,
  UNIQUE KEY `uq_complaints_gcr` (`GCR Number`),
  KEY `idx_complaints_user` (`user_id`),
  KEY `idx_complaints_status` (`Status`),
  KEY `idx_complaints_assigned` (`Assigned To`),
  CONSTRAINT `fk_complaints_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `complaint_evidence` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `complaint_id` INT NOT NULL,
  `file_data`    LONGBLOB NOT NULL,
  `file_name`    VARCHAR(255) NULL,
  `mime_type`    VARCHAR(100) NULL,
  `uploaded_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_evidence_complaint` (`complaint_id`),
  CONSTRAINT `fk_evidence_complaint` FOREIGN KEY (`complaint_id`) REFERENCES `complaints`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `complaint_logs` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `GCR_Number`   VARCHAR(50) NOT NULL,
  `complaint_id` INT NULL,
  `log_text`     TEXT NULL,
  `update_log`   TEXT NULL,
  `created_by`   VARCHAR(150) NULL,
  `visibility`   VARCHAR(30) NULL,
  `Status`       VARCHAR(50) NULL,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_logs_gcr` (`GCR_Number`),
  KEY `idx_logs_complaint` (`complaint_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `investigation_reports` (
  `id`                     INT AUTO_INCREMENT PRIMARY KEY,
  `gcr_number`             VARCHAR(50)  NULL,
  `complainant`            VARCHAR(150) NULL,
  `report_date`            VARCHAR(30)  NULL,
  `introduction`           MEDIUMTEXT NULL,
  `complaint_details`      MEDIUMTEXT NULL,
  `pca_investigation`      MEDIUMTEXT NULL,
  `evidence`               MEDIUMTEXT NULL,
  `police_response`        MEDIUMTEXT NULL,
  `pca_findings`           MEDIUMTEXT NULL,
  `pca_recommendations`    MEDIUMTEXT NULL,
  `conclusion`             MEDIUMTEXT NULL,
  `investigator_name`      VARCHAR(150) NULL,
  `principal_investigator` VARCHAR(150) NULL,
  `supervised_by`          VARCHAR(150) NULL,
  `chief_investigator`     VARCHAR(150) NULL,
  `director_investigation` VARCHAR(150) NULL,
  `created_by_admin_id`    INT NULL,
  `created_at`             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_reports_gcr` (`gcr_number`),
  KEY `idx_reports_owner` (`created_by_admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `audit_log` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `admin_id`   INT NULL,
  `action`     VARCHAR(100) NOT NULL,
  `details`    TEXT NULL,
  `ip_address` VARCHAR(45) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_audit_admin` (`admin_id`),
  KEY `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `rate_limits` (
  `id`         BIGINT AUTO_INCREMENT PRIMARY KEY,
  `bucket`     VARCHAR(60) NOT NULL,
  `ip`         VARCHAR(45) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_rl` (`bucket`, `ip`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

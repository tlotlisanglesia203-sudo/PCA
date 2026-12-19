-- ============================================================
-- db_migrations.sql
-- Run this against the `policedb` database BEFORE using the
-- updated complaint_form.php, registration.php, track.php,
-- forgot_password.php and reset_password.php.
--
-- Safe to run once. If a column already exists, remove that
-- line before re-running (MySQL will error on duplicate columns).
-- ============================================================

-- 1. Let a complainant identify with a National ID OR a Passport
--    (complaint form + registration form).
ALTER TABLE complaints
    ADD COLUMN `ID Type` VARCHAR(20) NOT NULL DEFAULT 'national_id' AFTER `ID Number`;

ALTER TABLE users
    ADD COLUMN `id_type` VARCHAR(20) NOT NULL DEFAULT 'national_id' AFTER `id_number`;

-- 2. Let a complainant give a phone number OR an email as contact info
--    (complaint form only — the account/login form already uses email).
ALTER TABLE complaints
    ADD COLUMN `Contact Type` VARCHAR(20) NOT NULL DEFAULT 'phone' AFTER `Contact Info`;

-- 3. "Reset Password" feature — short-lived token stored on the user record.
--    The raw token is emailed to the user; only its SHA-256 hash is stored.
ALTER TABLE users
    ADD COLUMN `reset_token` VARCHAR(64) NULL DEFAULT NULL,
    ADD COLUMN `reset_token_expires` DATETIME NULL DEFAULT NULL;

-- Notes:
-- - `ID Type` / `id_type` values used by the app: 'national_id' or 'passport'.
-- - `Contact Type` values used by the app: 'phone' or 'email'.
-- - Existing rows get sensible defaults ('national_id' / 'phone') so nothing
--   currently in the database is left in a broken state.
-- - The `District` column already exists and already accepts free text, so
--   no migration is needed for the new "Other" district option — the app
--   just sends whatever the user typed instead of one of the fixed names.


-- ============================================================
-- Added: ID optional at registration, one account -> many complaints,
-- and "add more evidence anytime" on Track Complaint.
-- ============================================================

-- 4. National ID / Passport is now OPTIONAL when registering an account.
--    IMPORTANT: adjust the VARCHAR length below if your existing
--    `id_number` column uses a different length - this MODIFY must repeat
--    the full column definition, just switching NOT NULL to NULL.
ALTER TABLE users
    MODIFY `id_number` VARCHAR(20) NULL DEFAULT NULL;
--    If `id_number` currently has a UNIQUE index, multiple blank
--    registrations are still fine: the app stores NULL (not '') for a
--    skipped ID, and MySQL's UNIQUE indexes allow any number of NULLs.

-- 5. Reliable "my complaints" linkage that doesn't depend on ID Number.
--    Every complaint filed while logged in now also records which account
--    filed it, so track.php still finds all of a user's complaints even if
--    they registered without an ID, or used a different ID on a given
--    complaint than the one on their account.
ALTER TABLE complaints
    ADD COLUMN `user_id` INT NULL DEFAULT NULL AFTER `ID Number`,
    ADD CONSTRAINT `fk_complaints_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL;
-- Existing complaints will have `user_id` = NULL - track.php still finds
-- those the old way, by matching `ID Number` to the logged-in user's ID.

-- 6. Support adding more than one piece of evidence to a complaint over
--    time (the original `complaints.Evidence` column only ever held one
--    file, from the initial submission). New uploads via track.php go
--    into this table instead; the original Evidence column is untouched.
CREATE TABLE IF NOT EXISTS `complaint_evidence` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `complaint_id` INT NOT NULL,
    `file_data` LONGBLOB NOT NULL,
    `file_name` VARCHAR(255) NULL,
    `mime_type` VARCHAR(100) NULL,
    `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_evidence_complaint`
        FOREIGN KEY (`complaint_id`) REFERENCES `complaints`(`id`)
        ON DELETE CASCADE
);


-- ============================================================
-- Added: forced password change for new admins, and email
-- verification for both admin and public accounts.
-- ============================================================

-- 7. Admin accounts: new admins must change their password on first
--    login, and must verify their email before they can log in at all.
ALTER TABLE admins
    ADD COLUMN `must_change_password` TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN `email_verified_at` DATETIME NULL DEFAULT NULL,
    ADD COLUMN `verification_token` VARCHAR(64) NULL DEFAULT NULL;

-- Grandfather in every admin account that already exists today, so none
-- of your current staff get locked out - only admins created from now
-- on go through the new verify + change-password flow.
UPDATE admins SET must_change_password = 0, email_verified_at = NOW()
    WHERE email_verified_at IS NULL;

-- 8. Public user accounts: must verify their email before they can log in.
ALTER TABLE users
    ADD COLUMN `email_verified_at` DATETIME NULL DEFAULT NULL,
    ADD COLUMN `verification_token` VARCHAR(64) NULL DEFAULT NULL;

-- Same grandfathering for existing public accounts.
UPDATE users SET email_verified_at = NOW() WHERE email_verified_at IS NULL;

-- ============================================================
-- Added: login rate-limiting/lockout and an admin action audit log.
-- ============================================================

-- 9. Login rate-limiting / lockout for both account types.
ALTER TABLE users
    ADD COLUMN `failed_login_attempts` INT NOT NULL DEFAULT 0,
    ADD COLUMN `lockout_until` DATETIME NULL DEFAULT NULL;

ALTER TABLE admins
    ADD COLUMN `failed_login_attempts` INT NOT NULL DEFAULT 0,
    ADD COLUMN `lockout_until` DATETIME NULL DEFAULT NULL;

-- 10. Audit log for admin actions (account creation, password changes,
--     and anywhere else pca_log_admin_action() is called from - see
--     security.php).
CREATE TABLE IF NOT EXISTS `audit_log` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `admin_id` INT NULL,
    `action` VARCHAR(100) NOT NULL,
    `details` TEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================
--  BayanihanHub v3 — Migration script
--  Run this if you already have a v2/v3 database installed
--  and just need to add the new columns.
-- ============================================================
USE bayanihanhub;

-- Add otp_attempts column (for max attempt lockout)
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `otp_attempts` TINYINT(1) NOT NULL DEFAULT 0
  AFTER `otp_expiry`;

-- Rename old otp fields if coming from v2 schema
-- (safe to run even if columns already have the right names)
-- ALTER TABLE `users` CHANGE `email_otp` `otp_code` VARCHAR(10) DEFAULT NULL;
-- ALTER TABLE `users` CHANGE `email_otp_expires` `otp_expiry` DATETIME DEFAULT NULL;

-- Make sure verification_status exists
ALTER TABLE `users`
  MODIFY COLUMN `role` ENUM('resident','donor','admin') NOT NULL DEFAULT 'donor';

SELECT 'Migration complete.' AS status;

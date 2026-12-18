-- Run this ONCE on your existing lms_db (phpMyAdmin > lms_db > Import, or the SQL tab).
-- It only adds columns. Your existing records are kept.
ALTER TABLE `materials`
  ADD COLUMN `link_url`    varchar(500) DEFAULT NULL,
  ADD COLUMN `file_name`   varchar(255) DEFAULT NULL,
  ADD COLUMN `stored_name` varchar(80)  DEFAULT NULL;

ALTER TABLE `assignments`
  ADD COLUMN `instructions` text DEFAULT NULL,
  ADD COLUMN `file_name`    varchar(255) DEFAULT NULL,
  ADD COLUMN `stored_name`  varchar(80)  DEFAULT NULL;

ALTER TABLE `submissions`
  ADD COLUMN `file_name`   varchar(255) DEFAULT NULL,
  ADD COLUMN `stored_name` varchar(80)  DEFAULT NULL;

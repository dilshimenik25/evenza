-- School-student fee waiver (recommendation letter). Run AFTER upgrade_multi_seat.sql.
-- phpMyAdmin: select the `evenza` database, then Import. Safe to run twice.
USE evenza;

SET @s := (SELECT IF(COUNT(*)=0,'ALTER TABLE registrations ADD COLUMN waiver_status ENUM(\'None\',\'Pending\',\'Approved\',\'Rejected\') NOT NULL DEFAULT \'None\'','SELECT 1')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND COLUMN_NAME='waiver_status');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @s := (SELECT IF(COUNT(*)=0,'ALTER TABLE registrations ADD COLUMN waiver_file VARCHAR(255) NULL','SELECT 1')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND COLUMN_NAME='waiver_file');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @s := (SELECT IF(COUNT(*)=0,'ALTER TABLE registrations ADD COLUMN waiver_note VARCHAR(255) NULL','SELECT 1')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND COLUMN_NAME='waiver_note');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @s := (SELECT IF(COUNT(*)=0,'ALTER TABLE registrations ADD COLUMN waiver_reviewed_at DATETIME NULL','SELECT 1')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND COLUMN_NAME='waiver_reviewed_at');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SELECT 'Student letters are ready.' AS result;

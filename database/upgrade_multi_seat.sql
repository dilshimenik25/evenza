-- Multi-seat bookings: one person can book up to 10 seats for one event.
-- Run once in phpMyAdmin with the `evenza` database selected. Safe to run twice. Keeps all existing data.
USE evenza;

-- booking_ref: seats bought together share one reference (so they are paid together)
SET @s := (SELECT IF(COUNT(*)=0,'ALTER TABLE registrations ADD COLUMN booking_ref VARCHAR(12) NULL AFTER ticket_code','SELECT 1')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND COLUMN_NAME='booking_ref');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- guest_name: who the seat is for (NULL = the account holder)
SET @s := (SELECT IF(COUNT(*)=0,'ALTER TABLE registrations ADD COLUMN guest_name VARCHAR(100) NULL AFTER booking_ref','SELECT 1')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND COLUMN_NAME='guest_name');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- existing single-seat registrations become their own booking
UPDATE registrations SET booking_ref = ticket_code WHERE booking_ref IS NULL;

-- normal indexes first (the foreign key on event_id needs one before the unique key can go)
SET @s := (SELECT IF(COUNT(*)=0,'ALTER TABLE registrations ADD INDEX idx_event_user (event_id, user_id)','SELECT 1')
  FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND INDEX_NAME='idx_event_user');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @s := (SELECT IF(COUNT(*)=0,'ALTER TABLE registrations ADD INDEX idx_booking_ref (booking_ref)','SELECT 1')
  FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND INDEX_NAME='idx_booking_ref');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- the old rule "one registration per person per event" must go
SET @s := (SELECT IF(COUNT(*)>0,'ALTER TABLE registrations DROP INDEX uq_one_per_event','SELECT 1')
  FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND INDEX_NAME='uq_one_per_event');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SELECT 'Multi-seat bookings are ready.' AS result;

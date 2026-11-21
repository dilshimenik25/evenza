-- Run once in phpMyAdmin with the `evenza` database selected. Safe to run twice.
USE evenza;
ALTER TABLE events MODIFY description TEXT NOT NULL;

CREATE TABLE IF NOT EXISTS event_tickets (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id   INT UNSIGNED NOT NULL,
  name       VARCHAR(80)  NOT NULL,
  price      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_ticket_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SET @s := (SELECT IF(COUNT(*)=0,'ALTER TABLE registrations ADD COLUMN ticket_name VARCHAR(80) NULL','SELECT 1')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND COLUMN_NAME='ticket_name');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := (SELECT IF(COUNT(*)=0,'ALTER TABLE registrations ADD COLUMN amount_due DECIMAL(10,2) NOT NULL DEFAULT 0.00','SELECT 1')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND COLUMN_NAME='amount_due');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SELECT 'Ticket types are ready.' AS result;

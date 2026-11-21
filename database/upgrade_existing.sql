-- SAFE UPGRADE for an existing EvenzA database.
-- Select/run this file in phpMyAdmin after selecting the `evenza` database.
-- It adds only missing columns and does NOT drop tables or delete registrations.
USE evenza;

-- registrations.payment_status
SET @s := (SELECT IF(COUNT(*)=0,
  'ALTER TABLE registrations ADD COLUMN payment_status ENUM(\'Unpaid\',\'Paid\',\'Refunded\') NOT NULL DEFAULT \'Unpaid\'',
  'SELECT "registrations.payment_status already exists" AS info')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND COLUMN_NAME='payment_status');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- registrations.payment_amount
SET @s := (SELECT IF(COUNT(*)=0,
  'ALTER TABLE registrations ADD COLUMN payment_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00',
  'SELECT "registrations.payment_amount already exists" AS info')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND COLUMN_NAME='payment_amount');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- registrations.payment_reference
SET @s := (SELECT IF(COUNT(*)=0,
  'ALTER TABLE registrations ADD COLUMN payment_reference VARCHAR(40) NULL',
  'SELECT "registrations.payment_reference already exists" AS info')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND COLUMN_NAME='payment_reference');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- registrations.certificate_issued_at
SET @s := (SELECT IF(COUNT(*)=0,
  'ALTER TABLE registrations ADD COLUMN certificate_issued_at DATETIME NULL',
  'SELECT "registrations.certificate_issued_at already exists" AS info')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registrations' AND COLUMN_NAME='certificate_issued_at');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- users.profile_picture
SET @s := (SELECT IF(COUNT(*)=0,
  'ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) NULL',
  'SELECT "users.profile_picture already exists" AS info')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='profile_picture');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SELECT 'EvenzA database upgrade finished. Existing rows were preserved.' AS result;


-- Password reset tokens table (safe to run more than once)
CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_password_resets_user (user_id),
  CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Password reset support is ready.' AS result;

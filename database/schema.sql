-- EvenzA database: structure only (tables, indexes, category list).
-- 1) Import this file first.   2) Then import database/sample_data.sql for demo accounts and events.
-- WARNING: it drops and recreates the tables, so do not run it on a database that holds real data.

CREATE DATABASE IF NOT EXISTS evenza CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE evenza;

-- Turn off foreign-key checks while old tables are dropped (avoids error #1451), then turn them back on.
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS remember_tokens;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS attendance;
DROP TABLE IF EXISTS event_tickets;
DROP TABLE IF EXISTS registrations;
DROP TABLE IF EXISTS event_categories;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- 1) Users: administrators and participants (event seekers)
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name     VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('Administrator','Participant') NOT NULL DEFAULT 'Participant',
  phone         VARCHAR(30) NULL,
  profile_picture VARCHAR(255) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2) Events created by administrators
CREATE TABLE events (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title       VARCHAR(150) NOT NULL,
  description TEXT NOT NULL,
  category    VARCHAR(255) NOT NULL,           -- one or many, e.g. 'Workshop, Career'
  venue       VARCHAR(150) NOT NULL,
  map_url     VARCHAR(500) NULL,                  -- optional Google Maps link
  event_date  DATE NOT NULL,                  -- first day
  end_date    DATE NULL,                      -- last day (NULL = one-day event)
  start_time  TIME NOT NULL,
  end_time    TIME NULL,
  capacity    INT UNSIGNED NOT NULL,
  status      ENUM('Draft','Published') NOT NULL DEFAULT 'Draft',  -- Published = locked, nobody can edit
  student_event TINYINT(1) NOT NULL DEFAULT 0,                    -- 1 = open to school students (free with a letter)
  deleted_at  DATETIME NULL DEFAULT NULL,                          -- soft delete: hidden, never removed
  created_by  INT UNSIGNED NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_event_date (event_date),
  CONSTRAINT fk_event_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 2a) Category list used by the check boxes in Manage Events
CREATE TABLE event_categories (
  id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(40) NOT NULL UNIQUE
) ENGINE=InnoDB;
INSERT INTO event_categories (name) VALUES ('Career'),('Technology'),('Workshop'),('Networking'),('Other');

-- 2b) Ticket types per event (e.g. Early Bird, Table of 10), each with its own price
CREATE TABLE event_tickets (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id   INT UNSIGNED NOT NULL,
  name       VARCHAR(80)  NOT NULL,
  price      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_ticket_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3) A participant's registration for an event (also holds the QR ticket code)
CREATE TABLE registrations (
  id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id              INT UNSIGNED NOT NULL,
  user_id               INT UNSIGNED NOT NULL,
  status                ENUM('Pending','Approved') NOT NULL DEFAULT 'Pending',
  payment_status        ENUM('Unpaid','Paid','Refunded') NOT NULL DEFAULT 'Unpaid',
  ticket_name           VARCHAR(80) NULL,
  amount_due            DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  payment_amount        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  payment_reference     VARCHAR(40) NULL,
  ticket_code           VARCHAR(12) NOT NULL UNIQUE,   -- one per SEAT (each seat has its own QR)
  booking_ref           VARCHAR(12) NULL,              -- seats bought together share this
  guest_name            VARCHAR(100) NULL,             -- 'Seat 2 of 4' for extra seats, NULL = seat 1
  waiver_status         ENUM('None','Pending','Approved','Rejected') NOT NULL DEFAULT 'None', -- school-student letter
  waiver_file           VARCHAR(255) NULL,
  waiver_note           VARCHAR(255) NULL,
  waiver_reviewed_at    DATETIME NULL,
  registered_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  certificate_issued_at DATETIME NULL,
  INDEX idx_event_user (event_id, user_id),          -- a person may hold up to MAX_SEATS_PER_BOOKING seats per event
  INDEX idx_booking_ref (booking_ref),
  INDEX idx_reg_date (registered_at),
  CONSTRAINT fk_reg_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
  CONSTRAINT fk_reg_user  FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4) Check-in record created when a ticket is scanned at the door
CREATE TABLE attendance (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  registration_id INT UNSIGNED NOT NULL UNIQUE,      -- one check-in per ticket
  checked_in_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status          ENUM('Present','Late') NOT NULL DEFAULT 'Present',
  CONSTRAINT fk_att_reg FOREIGN KEY (registration_id) REFERENCES registrations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Password reset requests (one-time hashed tokens with expiry)
CREATE TABLE password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_password_resets_user (user_id),
  CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Failed sign-in counter per email: 5 wrong passwords lock the account for 30 minutes (used by auth/login.php)
CREATE TABLE login_attempts (
  email        VARCHAR(150) NOT NULL PRIMARY KEY,
  attempts     INT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- "Remember me" sign-in tokens: public selector + hashed secret, one-time use (used by includes/auth.php)
CREATE TABLE remember_tokens (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  selector   CHAR(24) NOT NULL UNIQUE,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_remember_user (user_id),
  CONSTRAINT fk_remember_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

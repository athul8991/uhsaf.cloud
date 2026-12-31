-- Run once on the UHSAF MySQL database (select the prefixed DB first).
-- The API also tolerates missing optional columns; this migration adds them.

CREATE TABLE IF NOT EXISTS api_tokens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  account_table VARCHAR(40) NOT NULL DEFAULT 'users',
  token_hash CHAR(64) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  last_used_at TIMESTAMP NULL DEFAULT NULL,
  revoked_at TIMESTAMP NULL DEFAULT NULL,
  revoked_reason VARCHAR(40) DEFAULT NULL,
  UNIQUE KEY uniq_api_token_hash (token_hash),
  KEY idx_api_token_user (account_table, user_id)
) ENGINE=InnoDB;

ALTER TABLE api_tokens ADD COLUMN IF NOT EXISTS revoked_reason VARCHAR(40) DEFAULT NULL;

CREATE TABLE IF NOT EXISTS crash_reports (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) DEFAULT NULL,
  email VARCHAR(190) DEFAULT NULL,
  issue TEXT NOT NULL,
  employee_record_id INT DEFAULT NULL,
  employee_id VARCHAR(60) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

ALTER TABLE visits ADD COLUMN IF NOT EXISTS gps_lat DECIMAL(10,7) DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS gps_lng DECIMAL(10,7) DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS gps_accuracy DECIMAL(10,2) DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS distance_from_previous_km DECIMAL(10,3) DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS minutes_since_previous_visit INT DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS conductor VARCHAR(160) DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS coordinator_designation VARCHAR(120) DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS favourite_date_1 VARCHAR(60) DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS favourite_date_2 VARCHAR(60) DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS favourite_date_3 VARCHAR(60) DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS remarks TEXT DEFAULT NULL;
UPDATE visits SET remarks = outcome WHERE (remarks IS NULL OR remarks = '') AND outcome IS NOT NULL AND outcome <> '';

ALTER TABLE attendance ADD COLUMN IF NOT EXISTS gps_lat DECIMAL(10,7) DEFAULT NULL;
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS gps_lng DECIMAL(10,7) DEFAULT NULL;
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS gps_accuracy DECIMAL(10,2) DEFAULT NULL;

-- Events schedule (also in create_events_table.sql)
CREATE TABLE IF NOT EXISTS events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  event_name VARCHAR(200) NOT NULL,
  event_date DATE DEFAULT NULL,
  event_time TIME DEFAULT NULL,
  location VARCHAR(200) DEFAULT NULL,
  hall_ticket_date DATE DEFAULT NULL,
  host_name VARCHAR(200) DEFAULT NULL,
  employee_record_id INT DEFAULT NULL,
  employee_id VARCHAR(60) DEFAULT NULL,
  employee_name VARCHAR(160) DEFAULT NULL,
  coordinator_name VARCHAR(160) DEFAULT NULL,
  coordinator_number VARCHAR(60) DEFAULT NULL,
  feedback TEXT DEFAULT NULL,
  feedback_by VARCHAR(160) DEFAULT NULL,
  feedback_at DATETIME DEFAULT NULL,
  event_items JSON DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Grievances (employee submits, admin/super admin replies with remarks)
CREATE TABLE IF NOT EXISTS grievances (
  id INT AUTO_INCREMENT PRIMARY KEY,
  employee_record_id INT DEFAULT NULL,
  employee_id VARCHAR(60) DEFAULT NULL,
  employee_name VARCHAR(160) DEFAULT NULL,
  subject VARCHAR(200) NOT NULL,
  message TEXT NOT NULL,
  status VARCHAR(40) DEFAULT 'Open',
  admin_remarks TEXT DEFAULT NULL,
  remarked_by VARCHAR(160) DEFAULT NULL,
  remarked_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Device tokens for FCM push notifications (optional; polling remains fallback)
CREATE TABLE IF NOT EXISTS device_tokens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  employee_record_id INT DEFAULT NULL,
  employee_id VARCHAR(60) DEFAULT NULL,
  token VARCHAR(512) NOT NULL,
  platform VARCHAR(40) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_device_token (token)
) ENGINE=InnoDB;
-- Employee document uploads / verification (additive)
ALTER TABLE employees ADD COLUMN IF NOT EXISTS aadhaar_file VARCHAR(255) DEFAULT NULL;
ALTER TABLE employees ADD COLUMN IF NOT EXISTS pan_file VARCHAR(255) DEFAULT NULL;
ALTER TABLE employees ADD COLUMN IF NOT EXISTS certificate_file TEXT DEFAULT NULL;
ALTER TABLE employees ADD COLUMN IF NOT EXISTS background_verification VARCHAR(120) DEFAULT NULL;
ALTER TABLE employees ADD COLUMN IF NOT EXISTS background_verification_notes TEXT DEFAULT NULL;
ALTER TABLE employees ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) DEFAULT NULL;
ALTER TABLE admins ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) DEFAULT NULL;
ALTER TABLE super_admins ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) DEFAULT NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) DEFAULT NULL;

-- Student registrations (additive; safe on existing installs)
ALTER TABLE registrations ADD COLUMN IF NOT EXISTS event_name VARCHAR(200) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN IF NOT EXISTS event_item VARCHAR(200) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN IF NOT EXISTS class VARCHAR(20) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN IF NOT EXISTS district VARCHAR(120) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN IF NOT EXISTS area VARCHAR(120) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN IF NOT EXISTS phone_number VARCHAR(40) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN IF NOT EXISTS amount DECIMAL(10,2) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN IF NOT EXISTS school_name VARCHAR(200) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN IF NOT EXISTS school_id VARCHAR(64) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN IF NOT EXISTS status VARCHAR(40) DEFAULT NULL;
ALTER TABLE registrations ADD COLUMN IF NOT EXISTS event_items JSON DEFAULT NULL;

-- Link Our Event items to a parent Event
ALTER TABLE our_events ADD COLUMN IF NOT EXISTS event_id INT DEFAULT NULL;

-- Event items selected in Add/Edit Event form (JSON array of our_events.id values)
ALTER TABLE events ADD COLUMN IF NOT EXISTS event_items JSON DEFAULT NULL;

-- Hall ticket distribution date on Events (replaces location in the form; location column kept for existing data)
ALTER TABLE events ADD COLUMN IF NOT EXISTS hall_ticket_date DATE DEFAULT NULL;

-- Optional school coordinator details on Events, Visits and Schools (independent of employee reference)
ALTER TABLE events ADD COLUMN IF NOT EXISTS coordinator_name VARCHAR(160) DEFAULT NULL;
ALTER TABLE events ADD COLUMN IF NOT EXISTS coordinator_number VARCHAR(60) DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS coordinator_name VARCHAR(160) DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS coordinator_number VARCHAR(60) DEFAULT NULL;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS coordinator_name VARCHAR(160) DEFAULT NULL;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS coordinator_number VARCHAR(60) DEFAULT NULL;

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
  host_name VARCHAR(200) DEFAULT NULL,
  employee_record_id INT DEFAULT NULL,
  employee_id VARCHAR(60) DEFAULT NULL,
  employee_name VARCHAR(160) DEFAULT NULL,
  feedback TEXT DEFAULT NULL,
  feedback_by VARCHAR(160) DEFAULT NULL,
  feedback_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Departments / Designations (portal)
CREATE TABLE IF NOT EXISTS departments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  created_by VARCHAR(160) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS designations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  department_id INT NOT NULL,
  name VARCHAR(160) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_designations_department (department_id)
) ENGINE=InnoDB;

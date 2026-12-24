-- Run once on the UHSAF MySQL database (select your prefixed DB first).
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

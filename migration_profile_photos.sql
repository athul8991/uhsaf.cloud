-- Run on u245114243_uhsaf_portal in phpMyAdmin (additive / non-destructive).
-- Profile photo is used for EMPLOYEES only.
ALTER TABLE employees ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) DEFAULT NULL;

-- Verify:
-- SHOW COLUMNS FROM employees LIKE 'profile_image';

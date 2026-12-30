-- Run on u245114243_uhsaf_portal in phpMyAdmin (additive / non-destructive).
-- 1) Employee certificates now support multiple titled files stored as a JSON array,
--    so certificate_file must be TEXT instead of VARCHAR(255). Existing single-path values remain valid.
ALTER TABLE employees MODIFY COLUMN certificate_file TEXT DEFAULT NULL;

-- 2) Optional coordinator details on school visits and the schools master
--    (independent of employee reference; kept in sync from Add/Edit Event when provided).
ALTER TABLE visits ADD COLUMN IF NOT EXISTS coordinator_name VARCHAR(160) DEFAULT NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS coordinator_number VARCHAR(60) DEFAULT NULL;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS coordinator_name VARCHAR(160) DEFAULT NULL;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS coordinator_number VARCHAR(60) DEFAULT NULL;

-- Verify:
-- SELECT id, full_name, employee_id, certificate_file FROM employees ORDER BY id DESC LIMIT 10;
-- SELECT id, school_name, coordinator_name, coordinator_number FROM visits ORDER BY id DESC LIMIT 10;
-- SELECT id, school_name, coordinator_name, coordinator_number FROM schools ORDER BY id DESC LIMIT 10;

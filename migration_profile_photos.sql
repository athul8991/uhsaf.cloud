-- Run on u245114243_uhsaf_portal in phpMyAdmin (additive / non-destructive).
-- employees.profile_image already exists; add the same optional column to account tables
-- so Admin / Super Admin accounts can also change their profile photo from Profile.
ALTER TABLE admins ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) DEFAULT NULL;
ALTER TABLE super_admins ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) DEFAULT NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) DEFAULT NULL;

-- Verify:
-- SELECT id, name, email, profile_image FROM admins LIMIT 5;
-- SELECT id, name, email, profile_image FROM super_admins LIMIT 5;

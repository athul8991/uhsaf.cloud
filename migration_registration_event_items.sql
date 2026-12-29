-- Migration: support multiple event items per student registration.
-- Target database: u245114243_uhsaf_portal (select your prefixed database in phpMyAdmin first).
-- Additive and non-destructive: keeps event_item and preserves every existing registration row.

ALTER TABLE registrations ADD COLUMN IF NOT EXISTS event_items JSON DEFAULT NULL;

-- Notes:
-- 1) event_items stores a JSON array of our_events.id values, e.g. [3, 4, 6].
-- 2) event_item (VARCHAR) is intentionally kept for compatibility with existing data/reports and
--    is saved with the first selected item name; NULL rows fall back to event_item on display.
-- 3) If your MySQL build rejects "ADD COLUMN IF NOT EXISTS" with a syntax error (1064), run instead:
--      ALTER TABLE registrations ADD COLUMN event_items JSON DEFAULT NULL;

-- Verify migration and existing data:
SELECT id, student_name, event_name, event_item, event_items, status, amount, school_name
FROM registrations
ORDER BY id DESC
LIMIT 25;

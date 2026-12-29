-- Run on database u245114243_uhsaf_portal in phpMyAdmin.
-- Adds JSON column to store selected our_events.id values for an Event, e.g. [3,4,6].
-- Additive only: existing columns and rows are not modified.

ALTER TABLE events ADD COLUMN IF NOT EXISTS event_items JSON DEFAULT NULL;

-- Verify:
-- SELECT id, event_name, host_name, event_items FROM events ORDER BY id DESC LIMIT 25;

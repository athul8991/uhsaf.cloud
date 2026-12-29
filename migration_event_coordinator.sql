-- Optional coordinator details on Events (independent of employee reference).
-- Run on u245114243_uhsaf_portal before using coordinator fields in Add/Edit Event.
ALTER TABLE events ADD COLUMN IF NOT EXISTS coordinator_name VARCHAR(160) DEFAULT NULL;
ALTER TABLE events ADD COLUMN IF NOT EXISTS coordinator_number VARCHAR(60) DEFAULT NULL;

-- Add hall ticket distribution date to Events (safe, additive; existing columns and rows are untouched)
ALTER TABLE events ADD COLUMN IF NOT EXISTS hall_ticket_date DATE DEFAULT NULL;

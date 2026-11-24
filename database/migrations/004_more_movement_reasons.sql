-- ------------------------------------------------------------
-- Migration 004 - extra reasons on the Stock movement page:
-- Resupply and Other out (taking out), Donation and Other in (putting in).
-- Only needed for a database that was created BEFORE this change.
-- INSERT IGNORE: safe to run again.
-- ------------------------------------------------------------

INSERT IGNORE INTO movement_types (code) VALUES
    ('resupply'),
    ('otherout'),
    ('donation'),
    ('otherin');

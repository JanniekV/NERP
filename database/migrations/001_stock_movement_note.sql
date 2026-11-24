-- ------------------------------------------------------------
-- Migration 001 - optional note on a stock movement
-- Only needed for a database that was created BEFORE this change.
-- A fresh install from schema.sql already has the column.
-- ------------------------------------------------------------

ALTER TABLE stock_movements
    ADD COLUMN note VARCHAR(255) NULL AFTER user_id;

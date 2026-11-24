-- ------------------------------------------------------------
-- Migration 003 - stocktake items are saved when the stocktake STARTS,
-- the counted quantity is filled in when it is completed.
-- Only needed for a database that was created BEFORE this change.
-- ------------------------------------------------------------

ALTER TABLE stocktake_items
    MODIFY counted_quantity INT UNSIGNED NULL;

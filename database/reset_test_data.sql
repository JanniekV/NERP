-- ------------------------------------------------------------
-- Remove all test data, keep the setup.
--
-- KEPT:    ranks, users (incl. passwords and who is logged in), categories,
--          purchase_limits, purchase_groups, products (incl. prices, min/max stock),
--          recipes, recipe_ingredients, movement_types
-- REMOVED: everything that happened while testing (see below).
--          All stock becomes 0 and the ledger balance becomes $0.00.
--
-- Make a backup first (phpMyAdmin > Export). This cannot be undone.
-- ------------------------------------------------------------

START TRANSACTION;

-- Stocktakes (counts first, then the stocktakes themselves)
DELETE FROM stocktake_items;
DELETE FROM stocktakes;

-- Crafts and sales (both point to a stock movement)
DELETE FROM crafts;
DELETE FROM sales;

-- All stock movements and their lines (this is the whole stock ledger)
DELETE FROM stock_movement_items;
DELETE FROM stock_movements;

-- Ledger: withdrawals and deposits
DELETE FROM cash_withdrawals;
DELETE FROM cash_deposits;

-- Account history in the log (the accounts themselves stay)
DELETE FROM user_rank_changes;
DELETE FROM user_status_changes;
DELETE FROM user_account_changes;

-- Civilians (test customers)
DELETE FROM civilians;

COMMIT;

-- Start the numbering of the emptied tables at 1 again (optional, purely cosmetic).
ALTER TABLE stocktakes           AUTO_INCREMENT = 1;
ALTER TABLE stock_movements      AUTO_INCREMENT = 1;
ALTER TABLE cash_withdrawals     AUTO_INCREMENT = 1;
ALTER TABLE cash_deposits        AUTO_INCREMENT = 1;
ALTER TABLE user_rank_changes    AUTO_INCREMENT = 1;
ALTER TABLE user_status_changes  AUTO_INCREMENT = 1;
ALTER TABLE user_account_changes AUTO_INCREMENT = 1;
ALTER TABLE civilians            AUTO_INCREMENT = 1;

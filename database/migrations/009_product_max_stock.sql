-- ------------------------------------------------------------
-- Migration 009 - optional maximum stock per product.
-- NULL = no maximum. Shown on the Stock page; crafting warns when you go over it.
-- ------------------------------------------------------------

ALTER TABLE products
    ADD COLUMN max_stock INT UNSIGNED NULL AFTER min_stock;

-- ------------------------------------------------------------
-- Migration 011 - a fixed display order for products.
-- Products with a sort_order come first, in that order; the rest (NULL) stay alphabetical.
-- Only the Sellables get a number. To change the order later, change the numbers.
-- ------------------------------------------------------------

ALTER TABLE products
    ADD COLUMN sort_order INT UNSIGNED NULL AFTER name;

UPDATE products SET sort_order = 1  WHERE name = 'Anti venom';
UPDATE products SET sort_order = 2  WHERE name = 'Herbal bandage';
UPDATE products SET sort_order = 3  WHERE name = 'Tourniquet';
UPDATE products SET sort_order = 4  WHERE name = 'Splint';
UPDATE products SET sort_order = 5  WHERE name = 'Strawberry salts';
UPDATE products SET sort_order = 6  WHERE name = 'Mint salts';
UPDATE products SET sort_order = 7  WHERE name = 'Lavender Tea';
UPDATE products SET sort_order = 8  WHERE name = 'Ginseng tea';
UPDATE products SET sort_order = 9  WHERE name = 'Honey lemon tea';
UPDATE products SET sort_order = 10 WHERE name = 'Condoms';
UPDATE products SET sort_order = 11 WHERE name = 'Pet Tonic';

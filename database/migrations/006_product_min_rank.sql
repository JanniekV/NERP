-- ------------------------------------------------------------
-- Migration 006 - some products may only be crafted and sold from a certain rank.
-- Condoms: Managing Doctor and up.
-- Only needed for a database that was created BEFORE this change.
-- ------------------------------------------------------------

ALTER TABLE products
    ADD COLUMN min_rank_id TINYINT UNSIGNED NULL AFTER min_stock,
    ADD CONSTRAINT fk_products_min_rank FOREIGN KEY (min_rank_id) REFERENCES ranks (id);

UPDATE products
SET min_rank_id = (SELECT id FROM ranks WHERE name = 'Managing Doctor')
WHERE name = 'Condoms';

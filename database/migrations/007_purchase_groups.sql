-- ------------------------------------------------------------
-- Migration 007 - purchase groups: products in one group share their
-- wait time and their max per sale. Strawberry salts + Mint salts = 'Salts'.
-- Only needed for a database that was created BEFORE this change.
-- ------------------------------------------------------------

CREATE TABLE purchase_groups (
    id   TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(50)      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_purchase_groups_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE products
    ADD COLUMN purchase_group_id TINYINT UNSIGNED NULL AFTER min_rank_id,
    ADD CONSTRAINT fk_products_purchase_group FOREIGN KEY (purchase_group_id) REFERENCES purchase_groups (id);

INSERT INTO purchase_groups (name) VALUES ('Salts');

UPDATE products
SET purchase_group_id = (SELECT id FROM purchase_groups WHERE name = 'Salts')
WHERE name IN ('Strawberry salts', 'Mint salts');

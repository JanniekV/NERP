-- ------------------------------------------------------------
-- NERP Stocklog - fixed data (import after schema.sql)
-- Sale prices: fill them in at the bottom of this file (or later on the Products page).
-- Minimum stock starts at 0: Managing Doctor+ sets it on the Products page.
-- ------------------------------------------------------------

SET NAMES utf8mb4;
SET time_zone = '+00:00';
START TRANSACTION;

-- Ranks (level 6 = highest)
INSERT INTO ranks (name, level) VALUES
    ('Medical Chief', 6),
    ('Medical Director', 5),
    ('Chief of Staff', 4),
    ('Managing Doctor', 3),
    ('Senior Doctor', 2),
    ('Doctor', 1);

-- Categories
INSERT INTO categories (name, is_sellable) VALUES
    ('Sellable', 1),
    ('Medications', 0),
    ('Medical Use', 0),
    ('Base ingredients', 0);

-- Purchase limits: wait time is a warning, max per sale is a hard lock
INSERT INTO purchase_limits (name, wait_hours, max_per_sale) VALUES
    ('daily', 24, 5),
    ('weekly', 168, 2);

-- Movement types
INSERT INTO movement_types (code) VALUES
    ('treatment'),
    ('purchased'),
    ('returned'),
    ('sale'),
    ('craft'),
    ('stocktake'),
    ('resupply'),
    ('otherout'),
    ('donation'),
    ('otherin');

-- Products: Sellable
INSERT INTO products (category_id, name, purchase_limit_id)
SELECT c.id, v.name, pl.id
FROM (
    SELECT 'Strawberry salts' AS name, 'weekly' AS limit_name
    UNION ALL
    SELECT 'Mint salts', 'weekly'
    UNION ALL
    SELECT 'Pet Tonic', 'daily'
    UNION ALL
    SELECT 'Condoms', 'weekly'
    UNION ALL
    SELECT 'Herbal bandage', 'daily'
    UNION ALL
    SELECT 'Tourniquet', 'daily'
    UNION ALL
    SELECT 'Splint', 'daily'
    UNION ALL
    SELECT 'Anti venom', 'daily'
    UNION ALL
    SELECT 'Lavender Tea', 'daily'
    UNION ALL
    SELECT 'Honey lemon tea', 'daily'
    UNION ALL
    SELECT 'Ginseng tea', 'daily'
) AS v
JOIN categories c ON c.name = 'Sellable'
JOIN purchase_limits pl ON pl.name = v.limit_name;

-- Products: Medications
INSERT INTO products (category_id, name)
SELECT c.id, v.name
FROM (
    SELECT 'Phenacetin' AS name
    UNION ALL
    SELECT 'Quinine'
    UNION ALL
    SELECT 'Quinine powder'
    UNION ALL
    SELECT 'Laudanum'
    UNION ALL
    SELECT 'Cocaine'
    UNION ALL
    SELECT 'Morphine'
    UNION ALL
    SELECT 'Jar of maggots and leeches'
) AS v
JOIN categories c ON c.name = 'Medications';

-- Products: Medical Use
INSERT INTO products (category_id, name)
SELECT c.id, v.name
FROM (
    SELECT 'Healers Satchel' AS name
    UNION ALL
    SELECT 'Medical record'
    UNION ALL
    SELECT 'Badges'
) AS v
JOIN categories c ON c.name = 'Medical Use';

-- Products: Base ingredients
INSERT INTO products (category_id, name)
SELECT c.id, v.name
FROM (
    SELECT 'Aloe' AS name
    UNION ALL
    SELECT 'Animal hooves'
    UNION ALL
    SELECT 'American ginseng'
    UNION ALL
    SELECT 'Bandage'
    UNION ALL
    SELECT 'Bee jar'
    UNION ALL
    SELECT 'Bee venom'
    UNION ALL
    SELECT 'Burdock root'
    UNION ALL
    SELECT 'Cloth'
    UNION ALL
    SELECT 'Coca leaf'
    UNION ALL
    SELECT 'Echinacea'
    UNION ALL
    SELECT 'Animal fat'
    UNION ALL
    SELECT 'Wild feverfew'
    UNION ALL
    SELECT 'Glass vial'
    UNION ALL
    SELECT 'Jar of honey'
    UNION ALL
    SELECT 'Leather'
    UNION ALL
    SELECT 'Lemon'
    UNION ALL
    SELECT 'Leech'
    UNION ALL
    SELECT 'Lavender'
    UNION ALL
    SELECT 'Maggot'
    UNION ALL
    SELECT 'Milkweed'
    UNION ALL
    SELECT 'Wild mint'
    UNION ALL
    SELECT 'Prairie poppy'
    UNION ALL
    SELECT 'Rum bottle'
    UNION ALL
    SELECT 'Desert sage'
    UNION ALL
    SELECT 'Salt chunk'
    UNION ALL
    SELECT 'Snake venom'
    UNION ALL
    SELECT 'Sticks'
    UNION ALL
    SELECT 'Strawberry'
    UNION ALL
    SELECT 'Sugar'
    UNION ALL
    SELECT 'Tea leaves'
    UNION ALL
    SELECT 'Wool'
    UNION ALL
    SELECT 'Water'
    UNION ALL
    SELECT 'Yarrow'
    UNION ALL
    SELECT 'Cotton'
) AS v
JOIN categories c ON c.name = 'Base ingredients';

-- Recipes (yield = items made by one craft)
INSERT INTO recipes (product_id, yield)
SELECT p.id, v.yield
FROM (
    SELECT 'Strawberry salts' AS name, 1 AS yield
    UNION ALL
    SELECT 'Mint salts', 1
    UNION ALL
    SELECT 'Condoms', 1
    UNION ALL
    SELECT 'Pet Tonic', 1
    UNION ALL
    SELECT 'Herbal bandage', 1
    UNION ALL
    SELECT 'Tourniquet', 1
    UNION ALL
    SELECT 'Splint', 1
    UNION ALL
    SELECT 'Anti venom', 3
    UNION ALL
    SELECT 'Lavender Tea', 2
    UNION ALL
    SELECT 'Honey lemon tea', 2
    UNION ALL
    SELECT 'Ginseng tea', 2
    UNION ALL
    SELECT 'Phenacetin', 2
    UNION ALL
    SELECT 'Quinine', 1
    UNION ALL
    SELECT 'Quinine powder', 1
    UNION ALL
    SELECT 'Laudanum', 1
    UNION ALL
    SELECT 'Cocaine', 1
    UNION ALL
    SELECT 'Morphine', 1
    UNION ALL
    SELECT 'Jar of maggots and leeches', 1
    UNION ALL
    SELECT 'Healers Satchel', 1
    UNION ALL
    SELECT 'Bandage', 3
) AS v
JOIN products p ON p.name = v.name;

-- Recipe ingredients (quantity per craft)
INSERT INTO recipe_ingredients (recipe_product_id, ingredient_product_id, quantity)
SELECT r.id, i.id, v.quantity
FROM (
    SELECT 'Strawberry salts' AS recipe, 'Strawberry' AS ingredient, 2 AS quantity
    UNION ALL
    SELECT 'Strawberry salts', 'Salt chunk', 1
    UNION ALL
    SELECT 'Strawberry salts', 'Water', 1
    UNION ALL
    SELECT 'Strawberry salts', 'Sugar', 1
    UNION ALL
    SELECT 'Strawberry salts', 'Glass vial', 1
    UNION ALL
    SELECT 'Mint salts', 'Wild mint', 2
    UNION ALL
    SELECT 'Mint salts', 'Salt chunk', 1
    UNION ALL
    SELECT 'Mint salts', 'Water', 1
    UNION ALL
    SELECT 'Mint salts', 'Sugar', 1
    UNION ALL
    SELECT 'Mint salts', 'Glass vial', 1
    UNION ALL
    SELECT 'Condoms', 'Milkweed', 3
    UNION ALL
    SELECT 'Condoms', 'Animal hooves', 2
    UNION ALL
    SELECT 'Condoms', 'Animal fat', 2
    UNION ALL
    SELECT 'Condoms', 'Water', 2
    UNION ALL
    SELECT 'Pet Tonic', 'Animal hooves', 1
    UNION ALL
    SELECT 'Pet Tonic', 'Glass vial', 1
    UNION ALL
    SELECT 'Pet Tonic', 'American ginseng', 2
    UNION ALL
    SELECT 'Pet Tonic', 'Echinacea', 2
    UNION ALL
    SELECT 'Pet Tonic', 'Yarrow', 1
    UNION ALL
    SELECT 'Herbal bandage', 'Bandage', 1
    UNION ALL
    SELECT 'Herbal bandage', 'Echinacea', 1
    UNION ALL
    SELECT 'Herbal bandage', 'Wild mint', 1
    UNION ALL
    SELECT 'Herbal bandage', 'Aloe', 1
    UNION ALL
    SELECT 'Tourniquet', 'Bandage', 1
    UNION ALL
    SELECT 'Tourniquet', 'Leather', 1
    UNION ALL
    SELECT 'Tourniquet', 'Desert sage', 1
    UNION ALL
    SELECT 'Tourniquet', 'Sticks', 2
    UNION ALL
    SELECT 'Splint', 'Bandage', 2
    UNION ALL
    SELECT 'Splint', 'Sticks', 2
    UNION ALL
    SELECT 'Anti venom', 'Bee venom', 1
    UNION ALL
    SELECT 'Anti venom', 'Snake venom', 1
    UNION ALL
    SELECT 'Anti venom', 'Echinacea', 1
    UNION ALL
    SELECT 'Anti venom', 'Water', 1
    UNION ALL
    SELECT 'Anti venom', 'Burdock root', 1
    UNION ALL
    SELECT 'Lavender Tea', 'Lavender', 2
    UNION ALL
    SELECT 'Lavender Tea', 'Tea leaves', 2
    UNION ALL
    SELECT 'Lavender Tea', 'Water', 2
    UNION ALL
    SELECT 'Honey lemon tea', 'Jar of honey', 1
    UNION ALL
    SELECT 'Honey lemon tea', 'Lemon', 1
    UNION ALL
    SELECT 'Honey lemon tea', 'Tea leaves', 2
    UNION ALL
    SELECT 'Honey lemon tea', 'Water', 2
    UNION ALL
    SELECT 'Ginseng tea', 'American ginseng', 2
    UNION ALL
    SELECT 'Ginseng tea', 'Tea leaves', 2
    UNION ALL
    SELECT 'Ginseng tea', 'Water', 2
    UNION ALL
    SELECT 'Phenacetin', 'Echinacea', 2
    UNION ALL
    SELECT 'Phenacetin', 'Wild mint', 1
    UNION ALL
    SELECT 'Phenacetin', 'Milkweed', 1
    UNION ALL
    SELECT 'Phenacetin', 'Water', 1
    UNION ALL
    SELECT 'Quinine', 'Wild feverfew', 1
    UNION ALL
    SELECT 'Quinine', 'Echinacea', 1
    UNION ALL
    SELECT 'Quinine', 'Water', 1
    UNION ALL
    SELECT 'Quinine powder', 'Quinine', 1
    UNION ALL
    SELECT 'Quinine powder', 'Salt chunk', 1
    UNION ALL
    SELECT 'Laudanum', 'Wild feverfew', 2
    UNION ALL
    SELECT 'Laudanum', 'Rum bottle', 1
    UNION ALL
    SELECT 'Laudanum', 'Water', 1
    UNION ALL
    SELECT 'Laudanum', 'Prairie poppy', 3
    UNION ALL
    SELECT 'Laudanum', 'Glass vial', 1
    UNION ALL
    SELECT 'Cocaine', 'Coca leaf', 3
    UNION ALL
    SELECT 'Cocaine', 'Sugar', 3
    UNION ALL
    SELECT 'Cocaine', 'Glass vial', 1
    UNION ALL
    SELECT 'Morphine', 'Wild mint', 3
    UNION ALL
    SELECT 'Morphine', 'Prairie poppy', 3
    UNION ALL
    SELECT 'Morphine', 'Lavender', 2
    UNION ALL
    SELECT 'Morphine', 'Water', 1
    UNION ALL
    SELECT 'Morphine', 'Sugar', 1
    UNION ALL
    SELECT 'Morphine', 'Glass vial', 1
    UNION ALL
    SELECT 'Jar of maggots and leeches', 'Bee jar', 1
    UNION ALL
    SELECT 'Jar of maggots and leeches', 'Maggot', 4
    UNION ALL
    SELECT 'Jar of maggots and leeches', 'Leech', 4
    UNION ALL
    SELECT 'Healers Satchel', 'Bandage', 1
    UNION ALL
    SELECT 'Healers Satchel', 'Herbal bandage', 1
    UNION ALL
    SELECT 'Healers Satchel', 'Tourniquet', 1
    UNION ALL
    SELECT 'Healers Satchel', 'Strawberry salts', 1
    UNION ALL
    SELECT 'Healers Satchel', 'Mint salts', 1
    UNION ALL
    SELECT 'Healers Satchel', 'Leather', 3
    UNION ALL
    SELECT 'Bandage', 'Cloth', 5
) AS v
JOIN products r ON r.name = v.recipe
JOIN products i ON i.name = v.ingredient;

-- ------------------------------------------------------------
-- SALE PRICES (Sellables only)
-- Fill in the prices here before you import this file:
-- replace NULL with the price in dollars, e.g. price = 4.50
-- A product left on NULL has no price yet and cannot be sold;
-- you can still set it later on the Products page (Medical Director+).
-- ------------------------------------------------------------
UPDATE products SET price = 15 WHERE name = 'Anti venom';
UPDATE products SET price = 30 WHERE name = 'Condoms';
UPDATE products SET price = 25 WHERE name = 'Ginseng tea';
UPDATE products SET price = 10 WHERE name = 'Herbal bandage';
UPDATE products SET price = 25 WHERE name = 'Honey lemon tea';
UPDATE products SET price = 25 WHERE name = 'Lavender Tea';
UPDATE products SET price = 25 WHERE name = 'Mint salts';
UPDATE products SET price = NULL WHERE name = 'Pet Tonic';
UPDATE products SET price = 10 WHERE name = 'Splint';
UPDATE products SET price = 25 WHERE name = 'Strawberry salts';
UPDATE products SET price = 15 WHERE name = 'Tourniquet';

-- ------------------------------------------------------------
-- DISPLAY ORDER: the Sellables in a fixed order, the rest stays alphabetical
-- ------------------------------------------------------------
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

-- ------------------------------------------------------------
-- PURCHASE GROUPS: products in one group share the wait time and the max per sale
-- ------------------------------------------------------------
INSERT INTO purchase_groups (name) VALUES ('Salts');
UPDATE products SET purchase_group_id = (SELECT id FROM purchase_groups WHERE name = 'Salts')
WHERE name IN ('Strawberry salts', 'Mint salts');

-- ------------------------------------------------------------
-- RESTRICTED PRODUCTS: only this rank and up may craft and sell them
-- ------------------------------------------------------------
UPDATE products SET min_rank_id = (SELECT id FROM ranks WHERE name = 'Managing Doctor') WHERE name = 'Condoms';
UPDATE products SET min_rank_id = (SELECT id FROM ranks WHERE name = 'Managing Doctor')
WHERE category_id = (SELECT id FROM categories WHERE name = 'Medications');

COMMIT;

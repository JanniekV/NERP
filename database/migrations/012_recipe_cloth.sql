-- ------------------------------------------------------------
-- Migration 012 - new recipe: 1 Wool makes 1 Cloth.
-- Safe to run again (it skips what is already there).
-- ------------------------------------------------------------

INSERT IGNORE INTO recipes (product_id, yield)
SELECT id, 1 FROM products WHERE name = 'Cloth';

INSERT IGNORE INTO recipe_ingredients (recipe_product_id, ingredient_product_id, quantity)
SELECT c.id, w.id, 1
FROM products c
JOIN products w ON w.name = 'Wool'
WHERE c.name = 'Cloth';

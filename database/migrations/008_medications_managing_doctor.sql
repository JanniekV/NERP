-- ------------------------------------------------------------
-- Migration 008 - all Medications can only be crafted from Managing Doctor and up.
-- Needs migration 006 (the min_rank_id column).
-- Safe to run again.
-- ------------------------------------------------------------

UPDATE products
SET min_rank_id = (SELECT id FROM ranks WHERE name = 'Managing Doctor')
WHERE category_id = (SELECT id FROM categories WHERE name = 'Medications');

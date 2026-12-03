-- Minimum and maximum stock per product (from Min_max_stocklog.xlsx).
-- Max NULL = no maximum. Min 0 = no minimum.
START TRANSACTION;

-- Sellable
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Anti venom';
UPDATE products SET min_stock = 0, max_stock = NULL WHERE name = 'Condoms';
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Ginseng tea';
UPDATE products SET min_stock = 200, max_stock = 400 WHERE name = 'Herbal bandage';
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Honey lemon tea';
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Lavender Tea';
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Mint salts';
UPDATE products SET min_stock = 0, max_stock = NULL WHERE name = 'Pet Tonic';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Splint';
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Strawberry salts';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Tourniquet';
-- Medications
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Cocaine';
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Jar of maggots and leeches';
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Laudanum';
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Morphine';
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Phenacetin';
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Quinine';
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Quinine powder';
-- Medical Use
UPDATE products SET min_stock = 13, max_stock = 25 WHERE name = 'Badges';
UPDATE products SET min_stock = 50, max_stock = 100 WHERE name = 'Healers Satchel';
UPDATE products SET min_stock = 13, max_stock = 25 WHERE name = 'Medical record';
-- Base ingredients
UPDATE products SET min_stock = 400, max_stock = 800 WHERE name = 'Aloe';
UPDATE products SET min_stock = 250, max_stock = 500 WHERE name = 'American ginseng';
UPDATE products SET min_stock = 250, max_stock = 500 WHERE name = 'Animal fat';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Animal hooves';
UPDATE products SET min_stock = 375, max_stock = 750 WHERE name = 'Bandage';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Bee jar';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Bee venom';
UPDATE products SET min_stock = 250, max_stock = 500 WHERE name = 'Burdock root';
UPDATE products SET min_stock = 500, max_stock = 1000 WHERE name = 'Cloth';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Coca leaf';
UPDATE products SET min_stock = 250, max_stock = 500 WHERE name = 'Cotton';
UPDATE products SET min_stock = 200, max_stock = 400 WHERE name = 'Desert sage';
UPDATE products SET min_stock = 400, max_stock = 800 WHERE name = 'Echinacea';
UPDATE products SET min_stock = 250, max_stock = 500 WHERE name = 'Glass vial';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Jar of honey';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Lavender';
UPDATE products SET min_stock = 250, max_stock = 500 WHERE name = 'Leather';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Leech';
UPDATE products SET min_stock = 200, max_stock = 400 WHERE name = 'Lemon';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Maggot';
UPDATE products SET min_stock = 250, max_stock = 500 WHERE name = 'Milkweed';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Prairie poppy';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Rum bottle';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Salt chunk';
UPDATE products SET min_stock = 100, max_stock = 200 WHERE name = 'Snake venom';
UPDATE products SET min_stock = 200, max_stock = 400 WHERE name = 'Sticks';
UPDATE products SET min_stock = 150, max_stock = 300 WHERE name = 'Strawberry';
UPDATE products SET min_stock = 200, max_stock = 400 WHERE name = 'Sugar';
UPDATE products SET min_stock = 200, max_stock = 400 WHERE name = 'Tea leaves';
UPDATE products SET min_stock = 200, max_stock = 400 WHERE name = 'Water';
UPDATE products SET min_stock = 200, max_stock = 400 WHERE name = 'Wild feverfew';
UPDATE products SET min_stock = 400, max_stock = 800 WHERE name = 'Wild mint';
UPDATE products SET min_stock = 1000, max_stock = 2000 WHERE name = 'Wool';
UPDATE products SET min_stock = 200, max_stock = 400 WHERE name = 'Yarrow';

COMMIT;

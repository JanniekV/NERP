-- ------------------------------------------------------------
-- NERP Stocklog - first Medical Chief account
--
-- 1. Copy this file to database/medical_chief.sql
--    (that file is in .gitignore, so it never goes to GitHub).
-- 2. Replace CHANGE_ME_INGAME_NAME with the in-game name.
-- 3. Create a password hash in a terminal (MAMP: use MAMP's php):
--       php -r "echo password_hash('your-password', PASSWORD_DEFAULT), PHP_EOL;"
--    and replace CHANGE_ME_PASSWORD_HASH with the output (starts with $2y$).
-- 4. Import it after schema.sql and seed.sql.
-- password: nBhKnQ4EbaBmorIt
-- ------------------------------------------------------------

SET NAMES utf8mb4;
SET time_zone = '+00:00';

INSERT INTO users (ingame_name, password_hash, rank_id, created_by)
SELECT 'Alfred Armintage', '$2y$10$i.thH7kHRALKo4Xm0XopqOZ8F9G5UIsKlCngRjXnDTlECdBJ8gIhC', r.id, NULL 
FROM ranks r
WHERE r.level = 6;

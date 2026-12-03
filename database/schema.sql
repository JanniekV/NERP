-- ------------------------------------------------------------
-- NERP Stocklog - database schema (3rd normal form)
-- MySQL 8.0+ / InnoDB / utf8mb4
--
-- Import order:
--   1. schema.sql          (this file: tables and views)
--   2. seed.sql            (fixed data: ranks, categories, products, recipes ...)
--   3. medical_chief.sql   (your own copy of medical_chief.example.sql)
--
-- All DATETIME values are UTC. The PHP connection must run
--   SET time_zone = '+00:00'
-- so that DEFAULT CURRENT_TIMESTAMP is stored in UTC as well.
--
-- Nothing is ever deleted: rows are deactivated or logged instead,
-- so all foreign keys use the default RESTRICT behaviour.
-- ------------------------------------------------------------

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ------------------------------------------------------------
-- Users and ranks
-- ------------------------------------------------------------

CREATE TABLE ranks (
    id    TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name  VARCHAR(50)      NOT NULL,
    level TINYINT UNSIGNED NOT NULL,          -- 1 = Doctor ... 6 = Medical Chief
    PRIMARY KEY (id),
    UNIQUE KEY uq_ranks_name (name),
    UNIQUE KEY uq_ranks_level (level),
    CONSTRAINT chk_ranks_level CHECK (level BETWEEN 1 AND 6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    ingame_name   VARCHAR(100)     NOT NULL,
    password_hash VARCHAR(255)     NOT NULL,
    rank_id       TINYINT UNSIGNED NOT NULL,
    is_active     TINYINT(1)       NOT NULL DEFAULT 1,
    created_by    INT UNSIGNED     NULL,       -- NULL only for the first Medical Chief
    created_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_ingame_name (ingame_name),
    CONSTRAINT fk_users_rank       FOREIGN KEY (rank_id)    REFERENCES ranks (id),
    CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_rank_changes (
    id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED     NOT NULL,
    old_rank_id TINYINT UNSIGNED NOT NULL,
    new_rank_id TINYINT UNSIGNED NOT NULL,
    changed_by  INT UNSIGNED     NOT NULL,
    created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_user_rank_changes_created_at (created_at),
    CONSTRAINT fk_urc_user       FOREIGN KEY (user_id)     REFERENCES users (id),
    CONSTRAINT fk_urc_old_rank   FOREIGN KEY (old_rank_id) REFERENCES ranks (id),
    CONSTRAINT fk_urc_new_rank   FOREIGN KEY (new_rank_id) REFERENCES ranks (id),
    CONSTRAINT fk_urc_changed_by FOREIGN KEY (changed_by)  REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_status_changes (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    is_active  TINYINT(1)   NOT NULL,          -- the new status: 1 = reactivated, 0 = deactivated
    changed_by INT UNSIGNED NOT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_user_status_changes_created_at (created_at),
    CONSTRAINT fk_usc_user       FOREIGN KEY (user_id)    REFERENCES users (id),
    CONSTRAINT fk_usc_changed_by FOREIGN KEY (changed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Renames and password resets done by a higher rank (for the log).
-- old_name / new_name are only filled in for a rename.
CREATE TABLE user_account_changes (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    change_type ENUM('rename', 'password_reset') NOT NULL,
    old_name    VARCHAR(100) NULL,
    new_name    VARCHAR(100) NULL,
    changed_by  INT UNSIGNED NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_user_account_changes_created_at (created_at),
    CONSTRAINT fk_uac_user       FOREIGN KEY (user_id)    REFERENCES users (id),
    CONSTRAINT fk_uac_changed_by FOREIGN KEY (changed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Stay logged in: one row per browser. The cookie holds "selector:validator",
-- only a SHA-256 hash of the validator is stored. Removed on logout and on deactivation.
CREATE TABLE user_login_tokens (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       INT UNSIGNED NOT NULL,
    selector      CHAR(24)     NOT NULL,
    token_hash    CHAR(64)     NOT NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_login_tokens_selector (selector),
    CONSTRAINT fk_ult_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Products and recipes
-- ------------------------------------------------------------

CREATE TABLE categories (
    id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(50)      NOT NULL,
    is_sellable TINYINT(1)       NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_limits (
    id           TINYINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    name         VARCHAR(20)       NOT NULL,   -- daily, weekly
    wait_hours   SMALLINT UNSIGNED NOT NULL,   -- 24, 168 (warning only, not a hard lock)
    max_per_sale TINYINT UNSIGNED  NOT NULL,   -- 5, 2   (hard lock)
    PRIMARY KEY (id),
    UNIQUE KEY uq_purchase_limits_name (name),
    CONSTRAINT chk_purchase_limits_max CHECK (max_per_sale > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Products in the same group share their wait time and their max per sale
-- (e.g. Strawberry salts + Mint salts: together max 2 per sale, one wait time).
CREATE TABLE purchase_groups (
    id   TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(50)      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_purchase_groups_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
    id                INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    category_id       TINYINT UNSIGNED NOT NULL,
    name              VARCHAR(100)     NOT NULL,
    sort_order        INT UNSIGNED     NULL,      -- fixed display order; NULL = alphabetical after the numbered ones
    price             DECIMAL(10,2)    NULL,      -- Sellables only, set by Medical Director+
    purchase_limit_id TINYINT UNSIGNED NULL,      -- Sellables only
    min_stock         INT UNSIGNED     NOT NULL DEFAULT 0,
    max_stock         INT UNSIGNED     NULL,      -- NULL = no maximum; crafting warns above it
    min_rank_id       TINYINT UNSIGNED NULL,      -- lowest rank that may craft and sell it (NULL = everyone allowed)
    purchase_group_id TINYINT UNSIGNED NULL,      -- shares wait time and max per sale with its group
    PRIMARY KEY (id),
    UNIQUE KEY uq_products_name (name),
    CONSTRAINT fk_products_category       FOREIGN KEY (category_id)       REFERENCES categories (id),
    CONSTRAINT fk_products_min_rank       FOREIGN KEY (min_rank_id)       REFERENCES ranks (id),
    CONSTRAINT fk_products_purchase_group FOREIGN KEY (purchase_group_id) REFERENCES purchase_groups (id),
    CONSTRAINT fk_products_purchase_limit FOREIGN KEY (purchase_limit_id) REFERENCES purchase_limits (id),
    CONSTRAINT chk_products_price CHECK (price IS NULL OR price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE recipes (
    product_id INT UNSIGNED      NOT NULL,     -- the item this recipe makes (one recipe per item)
    yield      SMALLINT UNSIGNED NOT NULL,     -- items produced by one craft
    PRIMARY KEY (product_id),
    CONSTRAINT fk_recipes_product FOREIGN KEY (product_id) REFERENCES products (id),
    CONSTRAINT chk_recipes_yield CHECK (yield > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE recipe_ingredients (
    recipe_product_id     INT UNSIGNED      NOT NULL,
    ingredient_product_id INT UNSIGNED      NOT NULL,
    quantity              SMALLINT UNSIGNED NOT NULL,   -- per craft
    PRIMARY KEY (recipe_product_id, ingredient_product_id),
    CONSTRAINT fk_ri_recipe     FOREIGN KEY (recipe_product_id)     REFERENCES recipes (product_id),
    CONSTRAINT fk_ri_ingredient FOREIGN KEY (ingredient_product_id) REFERENCES products (id),
    CONSTRAINT chk_ri_quantity CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Civilians
-- ------------------------------------------------------------

CREATE TABLE civilians (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(100) NOT NULL,
    is_active  TINYINT(1)   NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_civilians_name (name),
    CONSTRAINT fk_civilians_created_by FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Stock ledger: every stock change is one movement with items
-- ------------------------------------------------------------

CREATE TABLE movement_types (
    id   TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(20)      NOT NULL,   -- treatment, purchased, returned, sale, craft, stocktake
    PRIMARY KEY (id),
    UNIQUE KEY uq_movement_types_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_movements (
    id               INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    movement_type_id TINYINT UNSIGNED NOT NULL,
    user_id          INT UNSIGNED     NOT NULL,
    note             VARCHAR(255)     NULL,     -- optional note from the doctor
    created_at       DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_stock_movements_created_at (created_at),
    CONSTRAINT fk_sm_type FOREIGN KEY (movement_type_id) REFERENCES movement_types (id),
    CONSTRAINT fk_sm_user FOREIGN KEY (user_id)          REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_movement_items (
    stock_movement_id INT UNSIGNED  NOT NULL,
    product_id        INT UNSIGNED  NOT NULL,
    quantity          INT           NOT NULL,   -- positive = in, negative = out
    unit_price        DECIMAL(10,2) NULL,       -- sales only: the price at the moment of sale
    PRIMARY KEY (stock_movement_id, product_id),
    KEY idx_smi_product (product_id),
    CONSTRAINT fk_smi_movement FOREIGN KEY (stock_movement_id) REFERENCES stock_movements (id),
    CONSTRAINT fk_smi_product  FOREIGN KEY (product_id)        REFERENCES products (id),
    CONSTRAINT chk_smi_quantity   CHECK (quantity <> 0),
    CONSTRAINT chk_smi_unit_price CHECK (unit_price IS NULL OR unit_price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sales (
    stock_movement_id INT UNSIGNED NOT NULL,
    civilian_id       INT UNSIGNED NOT NULL,
    PRIMARY KEY (stock_movement_id),
    KEY idx_sales_civilian (civilian_id),
    CONSTRAINT fk_sales_movement FOREIGN KEY (stock_movement_id) REFERENCES stock_movements (id),
    CONSTRAINT fk_sales_civilian FOREIGN KEY (civilian_id)       REFERENCES civilians (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crafts (
    stock_movement_id INT UNSIGNED      NOT NULL,
    recipe_product_id INT UNSIGNED      NOT NULL,
    craft_count       SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (stock_movement_id),
    CONSTRAINT fk_crafts_movement FOREIGN KEY (stock_movement_id) REFERENCES stock_movements (id),
    CONSTRAINT fk_crafts_recipe   FOREIGN KEY (recipe_product_id) REFERENCES recipes (product_id),
    CONSTRAINT chk_crafts_count CHECK (craft_count > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Status is derived, not stored:
--   completed   = stock_movement_id IS NOT NULL
--   cancelled   = cancelled_at IS NOT NULL
--   in progress = both NULL (only one at a time; checked in PHP)
CREATE TABLE stocktakes (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    started_by        INT UNSIGNED NOT NULL,
    started_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    comment           VARCHAR(500) NULL,        -- required when completing (checked in PHP)
    stock_movement_id INT UNSIGNED NULL,        -- set when completed
    cancelled_by      INT UNSIGNED NULL,
    cancelled_at      DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_stocktakes_movement (stock_movement_id),
    KEY idx_stocktakes_started_at (started_at),
    CONSTRAINT fk_stocktakes_started_by   FOREIGN KEY (started_by)        REFERENCES users (id),
    CONSTRAINT fk_stocktakes_movement     FOREIGN KEY (stock_movement_id) REFERENCES stock_movements (id),
    CONSTRAINT fk_stocktakes_cancelled_by FOREIGN KEY (cancelled_by)      REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stocktake_items (
    stocktake_id      INT UNSIGNED NOT NULL,
    product_id        INT UNSIGNED NOT NULL,
    quantity_at_start INT          NOT NULL,   -- stock when the stocktake started
    counted_quantity  INT UNSIGNED NULL,       -- filled in when the stocktake is completed
    PRIMARY KEY (stocktake_id, product_id),
    CONSTRAINT fk_sti_stocktake FOREIGN KEY (stocktake_id) REFERENCES stocktakes (id),
    CONSTRAINT fk_sti_product   FOREIGN KEY (product_id)   REFERENCES products (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Cash
-- ------------------------------------------------------------

CREATE TABLE cash_withdrawals (
    id         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED  NOT NULL,
    amount     DECIMAL(10,2) NOT NULL,
    reason     VARCHAR(255)  NOT NULL,
    created_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_cash_withdrawals_created_at (created_at),
    CONSTRAINT fk_cw_user FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT chk_cw_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cash_deposits (
    id         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED  NOT NULL,
    amount     DECIMAL(10,2) NOT NULL,
    reason     VARCHAR(255)  NOT NULL,
    created_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_cash_deposits_created_at (created_at),
    CONSTRAINT fk_cd_user FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT chk_cd_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Views for values that are calculated, not stored
-- ------------------------------------------------------------

-- Current stock per product
CREATE VIEW product_stock AS
SELECT p.id AS product_id,
       COALESCE(SUM(smi.quantity), 0) AS quantity
FROM products p
LEFT JOIN stock_movement_items smi ON smi.product_id = p.id
GROUP BY p.id;

-- Total per sale
CREATE VIEW sale_totals AS
SELECT s.stock_movement_id,
       SUM(-smi.quantity * smi.unit_price) AS total
FROM sales s
JOIN stock_movement_items smi ON smi.stock_movement_id = s.stock_movement_id
GROUP BY s.stock_movement_id;

-- Cash balance = all sales + all deposits - all withdrawals
CREATE VIEW cash_balance AS
SELECT (SELECT COALESCE(SUM(total), 0)  FROM sale_totals)
     + (SELECT COALESCE(SUM(amount), 0) FROM cash_deposits)
     - (SELECT COALESCE(SUM(amount), 0) FROM cash_withdrawals) AS balance;

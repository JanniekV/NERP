-- ------------------------------------------------------------
-- Migration 002 - putting money into the cash
-- Only needed for a database that was created BEFORE this change.
-- A fresh install from schema.sql already has this.
-- ------------------------------------------------------------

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

-- Cash balance = all sales + all deposits - all withdrawals
CREATE OR REPLACE VIEW cash_balance AS
SELECT (SELECT COALESCE(SUM(total), 0)  FROM sale_totals)
     + (SELECT COALESCE(SUM(amount), 0) FROM cash_deposits)
     - (SELECT COALESCE(SUM(amount), 0) FROM cash_withdrawals) AS balance;

-- ------------------------------------------------------------
-- Migration 010 - stay logged in.
-- One row per browser where someone is logged in. The browser keeps a cookie with
-- "selector:validator"; only a SHA-256 hash of the validator is stored here,
-- so a database leak does not give anyone a working login.
-- Rows are removed on logout and when the account is deactivated.
-- ------------------------------------------------------------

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

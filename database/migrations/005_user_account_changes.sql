-- ------------------------------------------------------------
-- Migration 005 - log renames and password resets of doctors.
-- Only needed for a database that was created BEFORE this change.
-- ------------------------------------------------------------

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

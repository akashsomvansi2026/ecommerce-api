USE ecommerce_db;

CREATE TABLE IF NOT EXISTS auth_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id BIGINT UNSIGNED NOT NULL,

    device_id VARCHAR(150) NOT NULL,

    device_name VARCHAR(150) DEFAULT NULL,

    platform VARCHAR(30) DEFAULT NULL,

    ip_address VARCHAR(45) DEFAULT NULL,

    user_agent VARCHAR(500) DEFAULT NULL,

    expires_at DATETIME NOT NULL,

    last_used_at DATETIME DEFAULT NULL,

    revoked_at DATETIME DEFAULT NULL,

    created_at DATETIME NOT NULL,

    INDEX idx_session_user (user_id),

    INDEX idx_session_expiry (expires_at),

    CONSTRAINT fk_session_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS refresh_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    session_id BIGINT UNSIGNED NOT NULL,

    token_hash CHAR(64) NOT NULL UNIQUE,

    expires_at DATETIME NOT NULL,

    used_at DATETIME DEFAULT NULL,

    revoked_at DATETIME DEFAULT NULL,

    replaced_by BIGINT UNSIGNED DEFAULT NULL,

    created_at DATETIME NOT NULL,

    INDEX idx_refresh_session (session_id),

    INDEX idx_refresh_expiry (expires_at),

    CONSTRAINT fk_refresh_session
        FOREIGN KEY (session_id)
        REFERENCES auth_sessions(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_refresh_replacement
        FOREIGN KEY (replaced_by)
        REFERENCES refresh_tokens(id)
        ON DELETE SET NULL
);
ALTER TABLE access_tokens

ADD COLUMN session_id BIGINT UNSIGNED
    DEFAULT NULL AFTER user_id,

ADD COLUMN revoked_at DATETIME
    DEFAULT NULL AFTER expires_at,

ADD INDEX idx_access_session (session_id),

ADD CONSTRAINT fk_access_session
    FOREIGN KEY (session_id)
    REFERENCES auth_sessions(id)
    ON DELETE CASCADE;
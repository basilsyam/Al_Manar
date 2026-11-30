-- Migration 002: Harden login_limits (32-byte SHA-256 bucket), add search_limits and schema_migrations.
-- Safe to run on an existing DB where 001_login_limits.sql was previously imported.

CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('001_login_limits');

DROP TABLE IF EXISTS login_limits;

CREATE TABLE login_limits (
    bucket BINARY(32) NOT NULL PRIMARY KEY,
    started BIGINT UNSIGNED NOT NULL,
    attempts SMALLINT UNSIGNED NOT NULL,
    KEY idx_login_limits_started (started)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS search_limits (
    bucket BINARY(32) NOT NULL PRIMARY KEY,
    started BIGINT UNSIGNED NOT NULL,
    hits SMALLINT UNSIGNED NOT NULL,
    KEY idx_search_limits_started (started)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO schema_migrations (version) VALUES ('002_security_and_limits');

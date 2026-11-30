-- 1. The platform administrator
CREATE TABLE admin_account (
    id TINYINT UNSIGNED NOT NULL,
    username VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,

    PRIMARY KEY (id),
    CONSTRAINT chk_single_admin
        CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 2. Category groups and values managed by the administrator
CREATE TABLE category_groups (
    slug VARCHAR(64) NOT NULL PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    is_hidden TINYINT(1) NOT NULL DEFAULT 0,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 100,

    UNIQUE KEY uq_category_group_label (label),

    CONSTRAINT chk_category_group_label
        CHECK (CHAR_LENGTH(TRIM(label)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO category_groups (slug, label, sort_order) VALUES
('country', 'الدولة', 1),
('degree', 'الدرجة الدراسية', 2),
('funding', 'نوع التمويل', 3),
('specialty', 'التخصص', 4);

CREATE TABLE categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_type VARCHAR(64) NOT NULL,
    name VARCHAR(150) NOT NULL,
    is_hidden TINYINT(1) NOT NULL DEFAULT 0,

    PRIMARY KEY (id),
    UNIQUE KEY uq_category_type_name (category_type, name),

    CONSTRAINT chk_category_name_nonblank
        CHECK (CHAR_LENGTH(TRIM(name)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 3. Scholarship content and publication settings
CREATE TABLE scholarships (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    provider VARCHAR(255) NULL,
    description TEXT NOT NULL,
    eligibility TEXT NULL,
    required_documents TEXT NULL,
    application_steps TEXT NULL,
    image_path VARCHAR(255) NULL,

    application_url VARCHAR(2048) NULL,
    announcement_url VARCHAR(2048) NULL,
    deadline DATE NULL,
    expiry_mode ENUM('manual', 'automatic') NOT NULL DEFAULT 'manual',
    status ENUM('draft', 'published', 'archived') NOT NULL DEFAULT 'draft',

    published_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_scholarships_status_published (status, published_at),

    CONSTRAINT chk_automatic_expiry_deadline
        CHECK (expiry_mode = 'manual' OR deadline IS NOT NULL),

    CONSTRAINT chk_scholarship_title_nonblank
        CHECK (CHAR_LENGTH(TRIM(title)) > 0),

    CONSTRAINT chk_scholarship_description_nonblank
        CHECK (CHAR_LENGTH(TRIM(description)) > 0),

    CONSTRAINT chk_published_has_date
        CHECK (status <> 'published' OR published_at IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 4. Categories assigned to each scholarship
CREATE TABLE scholarship_categories (
    scholarship_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,

    PRIMARY KEY (scholarship_id, category_id),
    KEY idx_category_scholarships (category_id, scholarship_id),

    CONSTRAINT fk_sc_scholarship
        FOREIGN KEY (scholarship_id) REFERENCES scholarships (id)
        ON DELETE CASCADE,

    CONSTRAINT fk_sc_category
        FOREIGN KEY (category_id) REFERENCES categories (id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Included in fresh installs since migration 001 & hardened in 002.
CREATE TABLE IF NOT EXISTS login_limits (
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

CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version)
VALUES ('001_login_limits'), ('002_security_and_limits'), ('003_dynamic_category_types'), ('004_category_visibility'), ('005_scholarship_requests');

CREATE TABLE IF NOT EXISTS scholarship_requests (
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    scholarship_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_request_scholarship FOREIGN KEY (scholarship_id) REFERENCES scholarships(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

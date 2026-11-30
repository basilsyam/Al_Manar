-- Migration 003: Allow administrator-defined dynamic category groups.

CREATE TABLE IF NOT EXISTS category_groups (
    slug VARCHAR(64) NOT NULL PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    UNIQUE KEY uq_category_group_label (label),
    CONSTRAINT chk_category_group_label
        CHECK (CHAR_LENGTH(TRIM(label)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO category_groups (slug, label, sort_order) VALUES
('country', 'الدولة', 1),
('degree', 'الدرجة الدراسية', 2),
('funding', 'نوع التمويل', 3),
('specialty', 'التخصص', 4);

ALTER TABLE categories
    MODIFY COLUMN category_type VARCHAR(64) NOT NULL;

INSERT IGNORE INTO schema_migrations (version) VALUES ('003_dynamic_category_types');

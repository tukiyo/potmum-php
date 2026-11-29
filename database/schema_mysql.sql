-- Potmum-PHP MySQL / MariaDB Schema (potmum-ruby compatible)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(32) NOT NULL,
    email VARCHAR(255) DEFAULT '',
    avatar VARCHAR(255) DEFAULT '',
    stock_count INT NOT NULL DEFAULT 0,
    like_count INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY index_users_on_name (name),
    KEY index_users_on_like_count (like_count)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS articles (
    id VARCHAR(128) NOT NULL PRIMARY KEY,
    user_id INT DEFAULT NULL,
    title VARCHAR(128) DEFAULT NULL,
    newest_revision_id INT DEFAULT NULL,
    view_count INT NOT NULL DEFAULT 0,
    stock_count INT NOT NULL DEFAULT 0,
    comment_count INT NOT NULL DEFAULT 0,
    like_count INT NOT NULL DEFAULT 0,
    publish_type INT NOT NULL DEFAULT 0,
    published_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY index_articles_on_user_id (user_id),
    KEY index_articles_on_publish_type (publish_type),
    KEY index_articles_on_published_at (published_at),
    KEY index_articles_on_created_at (created_at),
    KEY index_articles_on_like_count (like_count),
    KEY index_articles_on_stock_count (stock_count),
    KEY index_articles_on_view_count (view_count),
    KEY index_articles_on_comment_count (comment_count)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS revisions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    article_id VARCHAR(128) DEFAULT NULL,
    user_id INT DEFAULT NULL,
    title VARCHAR(255) DEFAULT '',
    tags_text TEXT,
    body MEDIUMTEXT,
    note TEXT,
    revision_type INT NOT NULL DEFAULT 0,
    published_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY index_revisions_on_article_id (article_id),
    KEY index_revisions_on_user_id (user_id),
    KEY index_revisions_on_revision_type (revision_type),
    KEY index_revisions_on_published_at (published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(64) NOT NULL,
    content VARCHAR(64) NOT NULL,
    article_count INT NOT NULL DEFAULT 0,
    is_menu TINYINT(1) NOT NULL DEFAULT 0,
    `key` VARCHAR(128) DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY index_tags_on_content (content),
    UNIQUE KEY index_tags_on_key (`key`),
    KEY index_tags_on_article_count (article_count),
    KEY index_tags_on_is_menu (is_menu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS link_article_tags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    article_id VARCHAR(128) DEFAULT NULL,
    tag_id INT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY index_link_article_tags_on_article_id_and_tag_id (article_id, tag_id),
    KEY index_link_article_tags_on_tag_id (tag_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    article_id VARCHAR(128) NOT NULL,
    user_id INT DEFAULT NULL,
    body TEXT,
    `key` VARCHAR(128) DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY index_comments_on_key (`key`),
    KEY index_comments_on_article_id (article_id),
    KEY index_comments_on_user_id (user_id),
    KEY index_comments_on_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stocks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    article_id VARCHAR(128) NOT NULL,
    user_id INT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY index_stocks_on_article_id_and_user_id (article_id, user_id),
    KEY index_stocks_on_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS likes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    target_type VARCHAR(64) NOT NULL,
    target_id VARCHAR(128) NOT NULL,
    user_id INT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY index_likes_on_target_type_and_target_id_and_user_id (target_type, target_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attachment_files (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    file VARCHAR(128) DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY index_attachment_files_on_file (file),
    KEY index_attachment_files_on_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS article_search_index (
    article_id VARCHAR(128) NOT NULL PRIMARY KEY,
    norm_title TEXT NOT NULL,
    norm_tags TEXT NOT NULL,
    norm_body MEDIUMTEXT NOT NULL,
    raw_body MEDIUMTEXT NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    `key` VARCHAR(64) NOT NULL PRIMARY KEY,
    value TEXT,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_trusted_devices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_hash VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY idx_utd_token_hash (token_hash),
    KEY idx_utd_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS security_rate_limits (
    rate_key VARCHAR(128) NOT NULL PRIMARY KEY,
    attempts INT NOT NULL DEFAULT 0,
    first_attempt_at DATETIME NOT NULL,
    locked_until DATETIME DEFAULT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS security_audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_type VARCHAR(48) NOT NULL,
    username VARCHAR(64) DEFAULT '',
    ip_address VARCHAR(64) DEFAULT '',
    detail VARCHAR(255) DEFAULT '',
    created_at DATETIME NOT NULL,
    KEY idx_sal_created_at (created_at),
    KEY idx_sal_event_type (event_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

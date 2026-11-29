-- Potmum-PHP SQLite Schema (potmum-ruby compatible)
PRAGMA foreign_keys = OFF;

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name VARCHAR(32) NOT NULL UNIQUE,
    email VARCHAR(255) DEFAULT '',
    avatar VARCHAR(255) DEFAULT '',
    stock_count INTEGER NOT NULL DEFAULT 0,
    like_count INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);

CREATE INDEX IF NOT EXISTS index_users_on_like_count ON users (like_count);

CREATE TABLE IF NOT EXISTS articles (
    id VARCHAR(128) PRIMARY KEY NOT NULL,
    user_id INTEGER,
    title VARCHAR(128),
    newest_revision_id INTEGER,
    view_count INTEGER NOT NULL DEFAULT 0,
    stock_count INTEGER NOT NULL DEFAULT 0,
    comment_count INTEGER NOT NULL DEFAULT 0,
    like_count INTEGER NOT NULL DEFAULT 0,
    publish_type INTEGER NOT NULL DEFAULT 0,
    published_at DATETIME,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);

CREATE INDEX IF NOT EXISTS index_articles_on_user_id ON articles (user_id);
CREATE INDEX IF NOT EXISTS index_articles_on_publish_type ON articles (publish_type);
CREATE INDEX IF NOT EXISTS index_articles_on_published_at ON articles (published_at);
CREATE INDEX IF NOT EXISTS index_articles_on_created_at ON articles (created_at);
CREATE INDEX IF NOT EXISTS index_articles_on_like_count ON articles (like_count);
CREATE INDEX IF NOT EXISTS index_articles_on_stock_count ON articles (stock_count);
CREATE INDEX IF NOT EXISTS index_articles_on_view_count ON articles (view_count);
CREATE INDEX IF NOT EXISTS index_articles_on_comment_count ON articles (comment_count);

CREATE TABLE IF NOT EXISTS revisions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    article_id VARCHAR(128),
    user_id INTEGER,
    title VARCHAR(255) DEFAULT '',
    tags_text TEXT DEFAULT '',
    body TEXT,
    note TEXT,
    revision_type INTEGER NOT NULL DEFAULT 0,
    published_at DATETIME,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);

CREATE INDEX IF NOT EXISTS index_revisions_on_article_id ON revisions (article_id);
CREATE INDEX IF NOT EXISTS index_revisions_on_user_id ON revisions (user_id);
CREATE INDEX IF NOT EXISTS index_revisions_on_revision_type ON revisions (revision_type);
CREATE INDEX IF NOT EXISTS index_revisions_on_published_at ON revisions (published_at);

CREATE TABLE IF NOT EXISTS tags (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name VARCHAR(64) NOT NULL,
    content VARCHAR(64) NOT NULL UNIQUE,
    article_count INTEGER NOT NULL DEFAULT 0,
    is_menu INTEGER NOT NULL DEFAULT 0,
    "key" VARCHAR(128) UNIQUE,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);

CREATE INDEX IF NOT EXISTS index_tags_on_article_count ON tags (article_count);
CREATE INDEX IF NOT EXISTS index_tags_on_is_menu ON tags (is_menu);

CREATE TABLE IF NOT EXISTS link_article_tags (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    article_id VARCHAR(128),
    tag_id INTEGER NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE (article_id, tag_id)
);

CREATE INDEX IF NOT EXISTS index_link_article_tags_on_tag_id ON link_article_tags (tag_id);

CREATE TABLE IF NOT EXISTS comments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    article_id VARCHAR(128) NOT NULL,
    user_id INTEGER,
    body TEXT,
    "key" VARCHAR(128) UNIQUE,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);

CREATE INDEX IF NOT EXISTS index_comments_on_article_id ON comments (article_id);
CREATE INDEX IF NOT EXISTS index_comments_on_user_id ON comments (user_id);
CREATE INDEX IF NOT EXISTS index_comments_on_created_at ON comments (created_at);

CREATE TABLE IF NOT EXISTS stocks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    article_id VARCHAR(128) NOT NULL,
    user_id INTEGER NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE (article_id, user_id)
);

CREATE INDEX IF NOT EXISTS index_stocks_on_created_at ON stocks (created_at);

CREATE TABLE IF NOT EXISTS likes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    target_type VARCHAR(64) NOT NULL,
    target_id VARCHAR(128) NOT NULL,
    user_id INTEGER NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE (target_type, target_id, user_id)
);

CREATE TABLE IF NOT EXISTS attachment_files (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    file VARCHAR(128) UNIQUE,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);

CREATE INDEX IF NOT EXISTS index_attachment_files_on_user_id ON attachment_files (user_id);

-- 日本語高速検索用インデックス（全角/半角・かな正規化済みテーブル）
CREATE TABLE IF NOT EXISTS article_search_index (
    article_id VARCHAR(128) PRIMARY KEY NOT NULL,
    norm_title TEXT NOT NULL DEFAULT '',
    norm_tags TEXT NOT NULL DEFAULT '',
    norm_body TEXT NOT NULL DEFAULT '',
    raw_body TEXT NOT NULL DEFAULT '',
    updated_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS settings (
    "key" VARCHAR(64) PRIMARY KEY NOT NULL,
    value TEXT,
    updated_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS user_trusted_devices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    token_hash VARCHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_utd_user_id ON user_trusted_devices (user_id);

CREATE TABLE IF NOT EXISTS security_rate_limits (
    rate_key VARCHAR(128) PRIMARY KEY NOT NULL,
    attempts INTEGER NOT NULL DEFAULT 0,
    first_attempt_at DATETIME NOT NULL,
    locked_until DATETIME DEFAULT NULL,
    updated_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS security_audit_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_type VARCHAR(48) NOT NULL,
    username VARCHAR(64) DEFAULT '',
    ip_address VARCHAR(64) DEFAULT '',
    detail VARCHAR(255) DEFAULT '',
    created_at DATETIME NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_sal_created_at ON security_audit_logs (created_at);

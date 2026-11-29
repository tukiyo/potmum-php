<?php
declare(strict_types=1);

namespace Potmum\Services;

use Potmum\Core\Database;
use Potmum\Models\Tag;

/**
 * Japanese-optimized full-text search index manager.
 *
 * - Normalizes Japanese text (full-width/half-width, dakuten, katakana<->hiragana, case)
 *   so queries like "サーバー", "サーバ", "ｻｰﾊﾞｰ", "さーばー", "ＰＨＰ", "php" all match seamlessly.
 * - On SQLite (default DB), automatically builds & maintains an FTS5 trigram virtual table
 *   (article_search_fts) for fast Japanese substring search (3+ chars), paired with the
 *   normalized table (article_search_index) for 1-2 char queries and relevance ranking.
 */
class SearchIndexService
{
    private static ?bool $ftsAvailable = null;

    /**
     * Normalize text for Japanese-friendly matching:
     * - Full-width ASCII & spaces -> half-width ('as')
     * - Half-width katakana -> full-width katakana with dakuten composition ('KV')
     * - Katakana -> hiragana ('c') so カタカナ and ひらがな match each other
     * - Lowercase UTF-8
     */
    public static function normalize(string $text): string
    {
        if ($text === '') {
            return '';
        }
        if (function_exists('mb_convert_kana')) {
            // 1. Full-width ASCII/space -> half-width, half-width katakana -> full-width katakana (with dakuten)
            $text = mb_convert_kana($text, 'asKV', 'UTF-8');
            // 2. Full-width katakana -> hiragana so カタカナ / ｶﾀｶﾅ / ひらがな all match
            $text = mb_convert_kana($text, 'c', 'UTF-8');
        }
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[\r\n\t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ {2,}/u', ' ', $text) ?? $text;
        return trim($text);
    }

    /**
     * Strip Markdown syntax into clean plain text for body indexing & snippets.
     */
    public static function stripMarkdown(string $markdown): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $markdown);
        // Remove image markdown ![alt](url) -> alt
        $text = preg_replace('/!\[([^\]]*)\]\([^)]+\)/u', ' $1 ', $text) ?? $text;
        // Convert links [label](url) -> label
        $text = preg_replace('/\[([^\]]+)\]\([^)]+\)/u', ' $1 ', $text) ?? $text;
        // Remove fenced code markers
        $text = preg_replace('/^(`{3,}|~{3,})[^\n]*$/mu', ' ', $text) ?? $text;
        // Remove heading hashes, blockquote markers, list markers
        $text = preg_replace('/^\s*(?:#{1,6}\s+|>\s*|[*+-]\s+|\d+\.\s+)/mu', ' ', $text) ?? $text;
        // Remove inline formatting chars
        $text = str_replace(['**', '__', '~~', '`'], '', $text);
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        return trim($text);
    }

    public static function isFtsTrigramAvailable(): bool
    {
        if (self::$ftsAvailable !== null) {
            return self::$ftsAvailable;
        }
        if (Database::driver() !== 'sqlite') {
            self::$ftsAvailable = false;
            return false;
        }
        try {
            $pdo = Database::connection();
            $pdo->exec(
                "CREATE VIRTUAL TABLE IF NOT EXISTS article_search_fts USING fts5(
                    article_id UNINDEXED,
                    norm_title,
                    norm_tags,
                    norm_body,
                    tokenize='trigram'
                )"
            );
            self::$ftsAvailable = true;
        } catch (\Throwable) {
            self::$ftsAvailable = false;
        }
        return self::$ftsAvailable;
    }

    public static function ensureTableExists(): void
    {
        $driver = Database::driver();
        $pdo = Database::connection();
        if ($driver === 'sqlite') {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS article_search_index (
                    article_id VARCHAR(128) PRIMARY KEY NOT NULL,
                    norm_title TEXT NOT NULL DEFAULT '',
                    norm_tags TEXT NOT NULL DEFAULT '',
                    norm_body TEXT NOT NULL DEFAULT '',
                    raw_body TEXT NOT NULL DEFAULT '',
                    updated_at DATETIME NOT NULL
                )"
            );
            self::isFtsTrigramAvailable();
        }
    }

    public static function indexArticle(string $articleId): void
    {
        self::ensureTableExists();

        $row = Database::fetchOne(
            'SELECT a.id, a.title, COALESCE(r.body, \'\') AS body
             FROM articles a
             LEFT JOIN revisions r ON r.id = a.newest_revision_id
             WHERE a.id = ?',
            [$articleId]
        );
        if ($row === null) {
            self::removeArticle($articleId);
            return;
        }

        $tags = Tag::forArticle($articleId);
        $tagNames = [];
        foreach ($tags as $t) {
            $tagNames[] = (string)$t['name'];
            if ((string)$t['content'] !== (string)$t['name']) {
                $tagNames[] = (string)$t['content'];
            }
        }

        $rawPlainBody = self::stripMarkdown((string)$row['body']);
        $normTitle = self::normalize((string)$row['title']);
        $normTags = self::normalize(implode(' ', $tagNames));
        $normBody = self::normalize($rawPlainBody);
        $now = Database::now();

        $driver = Database::driver();
        if ($driver === 'sqlite') {
            Database::execute(
                'INSERT OR REPLACE INTO article_search_index (article_id, norm_title, norm_tags, norm_body, raw_body, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$articleId, $normTitle, $normTags, $normBody, $rawPlainBody, $now]
            );
            if (self::isFtsTrigramAvailable()) {
                Database::execute('DELETE FROM article_search_fts WHERE article_id = ?', [$articleId]);
                Database::execute(
                    'INSERT INTO article_search_fts (article_id, norm_title, norm_tags, norm_body) VALUES (?, ?, ?, ?)',
                    [$articleId, $normTitle, $normTags, $normBody]
                );
            }
        } elseif ($driver === 'mysql') {
            Database::execute(
                'REPLACE INTO article_search_index (article_id, norm_title, norm_tags, norm_body, raw_body, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$articleId, $normTitle, $normTags, $normBody, $rawPlainBody, $now]
            );
        } else {
            Database::execute(
                'INSERT INTO article_search_index (article_id, norm_title, norm_tags, norm_body, raw_body, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON CONFLICT (article_id) DO UPDATE SET
                   norm_title = EXCLUDED.norm_title,
                   norm_tags = EXCLUDED.norm_tags,
                   norm_body = EXCLUDED.norm_body,
                   raw_body = EXCLUDED.raw_body,
                   updated_at = EXCLUDED.updated_at',
                [$articleId, $normTitle, $normTags, $normBody, $rawPlainBody, $now]
            );
        }
    }

    public static function removeArticle(string $articleId): void
    {
        self::ensureTableExists();
        Database::execute('DELETE FROM article_search_index WHERE article_id = ?', [$articleId]);
        if (self::isFtsTrigramAvailable()) {
            Database::execute('DELETE FROM article_search_fts WHERE article_id = ?', [$articleId]);
        }
    }

    public static function reindexByTag(int $tagId): void
    {
        $rows = Database::fetchAll('SELECT article_id FROM link_article_tags WHERE tag_id = ?', [$tagId]);
        foreach ($rows as $r) {
            self::indexArticle((string)$r['article_id']);
        }
    }

    /**
     * Rebuild the entire search index for all articles.
     */
    public static function rebuildAll(): int
    {
        self::ensureTableExists();
        $ids = Database::fetchAll('SELECT id FROM articles');
        $count = 0;

        Database::transaction(static function () use ($ids, &$count): void {
            Database::execute('DELETE FROM article_search_index');
            if (self::isFtsTrigramAvailable()) {
                Database::execute('DELETE FROM article_search_fts');
            }
            foreach ($ids as $row) {
                self::indexArticle((string)$row['id']);
                $count++;
            }
        });

        return $count;
    }

    /**
     * Ensure index is populated if articles exist (auto-healing after direct SQL import).
     */
    public static function ensureSynced(): void
    {
        self::ensureTableExists();
        $articleCount = (int)Database::fetchValue('SELECT COUNT(*) FROM articles');
        if ($articleCount === 0) {
            return;
        }
        $indexCount = (int)Database::fetchValue('SELECT COUNT(*) FROM article_search_index');
        if ($indexCount !== $articleCount) {
            self::rebuildAll();
        }
    }
}

<?php
declare(strict_types=1);

namespace Potmum\Models;

use Potmum\Core\Database;

class Tag
{
    public static function normalize(string $str): string
    {
        $str = trim($str);
        if (function_exists('mb_convert_kana')) {
            $str = mb_convert_kana($str, 'asKV', 'UTF-8');
        }
        return mb_strtolower($str, 'UTF-8');
    }

    public static function find(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM tags WHERE id = ?', [$id]);
    }

    public static function findByContent(string $content): ?array
    {
        $normalized = self::normalize($content);
        return Database::fetchOne('SELECT * FROM tags WHERE content = ?', [$normalized]);
    }

    public static function findOrCreateByName(string $rawName): ?array
    {
        $rawName = trim($rawName);
        if ($rawName === '') {
            return null;
        }
        $content = self::normalize($rawName);
        if (mb_strlen($content, 'UTF-8') < 1 || mb_strlen($content, 'UTF-8') > 40 || preg_match('/[\s\n]/u', $content)) {
            return null;
        }

        $existing = Database::fetchOne('SELECT * FROM tags WHERE content = ?', [$content]);
        if ($existing !== null) {
            return $existing;
        }

        $now = Database::now();
        $keyCol = Database::quoteIdent('key');
        Database::execute(
            "INSERT INTO tags (name, content, article_count, is_menu, {$keyCol}, created_at, updated_at) VALUES (?, ?, 0, ?, ?, ?, ?)",
            [mb_substr($rawName, 0, 64, 'UTF-8'), $content, Database::boolValue(false), Database::uuid(), $now, $now]
        );
        $id = Database::lastInsertId('tags_id_seq');
        return self::find($id);
    }

    public static function popular(): array
    {
        return Database::fetchAll(
            'SELECT * FROM tags WHERE article_count > 0 ORDER BY article_count DESC, name ASC'
        );
    }

    public static function menu(): array
    {
        return Database::fetchAll(
            'SELECT * FROM tags WHERE is_menu = ? ORDER BY name ASC',
            [Database::boolValue(true)]
        );
    }

    public static function update(int $id, string $name, bool $isMenu): array
    {
        $name = trim($name);
        $content = self::normalize($name);
        if (mb_strlen($content, 'UTF-8') < 1 || mb_strlen($content, 'UTF-8') > 40 || preg_match('/[\s\n]/u', $content)) {
            return ['ok' => false, 'errors' => ['タグ名は1〜40文字（空白なし）で入力してください。']];
        }

        $existing = Database::fetchOne('SELECT * FROM tags WHERE content = ? AND id != ?', [$content, $id]);
        if ($existing !== null) {
            return ['ok' => false, 'errors' => ['同じ正規化名のタグが既に存在します。']];
        }

        Database::execute(
            'UPDATE tags SET name = ?, content = ?, is_menu = ?, updated_at = ? WHERE id = ?',
            [mb_substr($name, 0, 64, 'UTF-8'), $content, Database::boolValue($isMenu), Database::now(), $id]
        );
        return ['ok' => true, 'tag' => self::find($id)];
    }

    public static function updateCount(int $tagId): void
    {
        $count = (int)Database::fetchValue(
            'SELECT COUNT(*) FROM link_article_tags lat
             INNER JOIN articles a ON a.id = lat.article_id
             WHERE lat.tag_id = ? AND a.publish_type = ?',
            [$tagId, Article::PUBLISH_PUBLIC]
        );
        Database::execute(
            'UPDATE tags SET article_count = ?, updated_at = ? WHERE id = ?',
            [$count, Database::now(), $tagId]
        );
    }

    public static function forArticle(string $articleId): array
    {
        return Database::fetchAll(
            'SELECT t.* FROM tags t
             INNER JOIN link_article_tags lat ON lat.tag_id = t.id
             WHERE lat.article_id = ?
             ORDER BY lat.id ASC',
            [$articleId]
        );
    }

    /**
     * Batch load tags for a list of article IDs.
     *
     * @return array<string, array<int, array>>
     */
    public static function mapForArticles(array $articleIds): array
    {
        if (empty($articleIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($articleIds), '?'));
        $rows = Database::fetchAll(
            "SELECT lat.article_id, t.* FROM link_article_tags lat
             INNER JOIN tags t ON t.id = lat.tag_id
             WHERE lat.article_id IN ({$placeholders})
             ORDER BY lat.id ASC",
            array_values($articleIds)
        );
        $map = [];
        foreach ($rows as $row) {
            $aid = (string)$row['article_id'];
            $map[$aid][] = $row;
        }
        return $map;
    }
}

<?php
declare(strict_types=1);

namespace Potmum\Models;

use Potmum\Core\Database;

class Article
{
    public const PUBLISH_DRAFT = 0;
    public const PUBLISH_PRIVATE = 1;
    public const PUBLISH_PUBLIC = 2;

    public const PER_PAGE = 20;

    public static function publishTypeFromString(string $type): int
    {
        return match ($type) {
            'public_item' => self::PUBLISH_PUBLIC,
            'private_item' => self::PUBLISH_PRIVATE,
            default => self::PUBLISH_DRAFT,
        };
    }

    public static function publishTypeToString(int $type): string
    {
        return match ($type) {
            self::PUBLISH_PUBLIC => 'public_item',
            self::PUBLISH_PRIVATE => 'private_item',
            default => 'draft_item',
        };
    }

    public static function find(string $id): ?array
    {
        User::ensureAvatarColumn();
        $row = Database::fetchOne(
            'SELECT a.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar, u.like_count AS user_like_count
             FROM articles a
             INNER JOIN users u ON u.id = a.user_id
             WHERE a.id = ?',
            [$id]
        );
        if ($row === null) {
            return null;
        }
        $row['tags'] = Tag::forArticle($id);
        return $row;
    }

    public static function findByUserAndId(int $userId, string $id): ?array
    {
        User::ensureAvatarColumn();
        $row = Database::fetchOne(
            'SELECT a.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar, u.like_count AS user_like_count
             FROM articles a
             INNER JOIN users u ON u.id = a.user_id
             WHERE a.user_id = ? AND a.id = ?',
            [$userId, $id]
        );
        if ($row === null) {
            return null;
        }
        $row['tags'] = Tag::forArticle($id);
        return $row;
    }

    /**
     * Hydrate tags onto a list of article rows.
     */
    public static function attachTags(array $articles): array
    {
        if (empty($articles)) {
            return [];
        }
        $ids = array_map(static fn(array $a): string => (string)$a['id'], $articles);
        $tagMap = Tag::mapForArticles($ids);
        foreach ($articles as &$a) {
            $a['tags'] = $tagMap[(string)$a['id']] ?? [];
        }
        return $articles;
    }

    public static function paginatePublic(int $page = 1, string $order = 'newest', int $perPage = self::PER_PAGE): array
    {
        User::ensureAvatarColumn();
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        $total = (int)Database::fetchValue(
            'SELECT COUNT(*) FROM articles WHERE publish_type = ?',
            [self::PUBLISH_PUBLIC]
        );

        $orderSql = match ($order) {
            'popular' => '(a.stock_count * 2 + a.like_count * 2 + a.view_count) DESC, a.published_at DESC',
            default => 'a.published_at DESC, a.created_at DESC',
        };

        $items = Database::fetchAll(
            "SELECT a.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar
             FROM articles a
             INNER JOIN users u ON u.id = a.user_id
             WHERE a.publish_type = ?
             ORDER BY {$orderSql}
             LIMIT ? OFFSET ?",
            [self::PUBLISH_PUBLIC, $perPage, $offset]
        );

        return [
            'items' => self::attachTags($items),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    public static function paginateByUser(int $targetUserId, ?int $viewerUserId, string $mode = 'show', int $page = 1, int $perPage = self::PER_PAGE): array
    {
        User::ensureAvatarColumn();
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;
        $isOwner = $viewerUserId !== null && $viewerUserId === $targetUserId;

        if ($mode === 'drafts') {
            $where = 'a.user_id = ? AND a.publish_type = ?';
            $params = [$targetUserId, self::PUBLISH_DRAFT];
            $order = 'a.updated_at DESC';
        } elseif ($mode === 'stocks') {
            if ($isOwner) {
                $total = (int)Database::fetchValue(
                    'SELECT COUNT(*) FROM stocks s INNER JOIN articles a ON a.id = s.article_id WHERE s.user_id = ?',
                    [$targetUserId]
                );
                $items = Database::fetchAll(
                    'SELECT a.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar
                     FROM stocks s
                     INNER JOIN articles a ON a.id = s.article_id
                     INNER JOIN users u ON u.id = a.user_id
                     WHERE s.user_id = ?
                     ORDER BY s.created_at DESC
                     LIMIT ? OFFSET ?',
                    [$targetUserId, $perPage, $offset]
                );
            } else {
                $total = (int)Database::fetchValue(
                    'SELECT COUNT(*) FROM stocks s INNER JOIN articles a ON a.id = s.article_id WHERE s.user_id = ? AND a.publish_type = ?',
                    [$targetUserId, self::PUBLISH_PUBLIC]
                );
                $items = Database::fetchAll(
                    'SELECT a.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar
                     FROM stocks s
                     INNER JOIN articles a ON a.id = s.article_id
                     INNER JOIN users u ON u.id = a.user_id
                     WHERE s.user_id = ? AND a.publish_type = ?
                     ORDER BY s.created_at DESC
                     LIMIT ? OFFSET ?',
                    [$targetUserId, self::PUBLISH_PUBLIC, $perPage, $offset]
                );
            }
            return [
                'items' => self::attachTags($items),
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => max(1, (int)ceil($total / $perPage)),
            ];
        } else {
            if ($isOwner) {
                $where = 'a.user_id = ? AND a.publish_type != ?';
                $params = [$targetUserId, self::PUBLISH_DRAFT];
            } else {
                $where = 'a.user_id = ? AND a.publish_type = ?';
                $params = [$targetUserId, self::PUBLISH_PUBLIC];
            }
            $order = 'a.published_at DESC, a.created_at DESC';
        }

        $total = (int)Database::fetchValue("SELECT COUNT(*) FROM articles a WHERE {$where}", $params);
        $items = Database::fetchAll(
            "SELECT a.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar
             FROM articles a
             INNER JOIN users u ON u.id = a.user_id
             WHERE {$where}
             ORDER BY {$order}
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        );

        return [
            'items' => self::attachTags($items),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    public static function paginateByTag(int $tagId, ?int $viewerUserId, string $mode = 'newest', int $page = 1, int $perPage = self::PER_PAGE): array
    {
        User::ensureAvatarColumn();
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        if ($mode === 'popular') {
            $where = 'lat.tag_id = ? AND a.publish_type = ?';
            $params = [$tagId, self::PUBLISH_PUBLIC];
            $order = 'a.stock_count DESC, a.like_count DESC, a.view_count DESC';
        } else {
            if ($viewerUserId !== null) {
                $where = 'lat.tag_id = ? AND (a.publish_type = ? OR (a.user_id = ? AND a.publish_type != ?))';
                $params = [$tagId, self::PUBLISH_PUBLIC, $viewerUserId, self::PUBLISH_DRAFT];
            } else {
                $where = 'lat.tag_id = ? AND a.publish_type = ?';
                $params = [$tagId, self::PUBLISH_PUBLIC];
            }
            $order = 'a.published_at DESC, a.created_at DESC';
        }

        $total = (int)Database::fetchValue(
            "SELECT COUNT(*) FROM link_article_tags lat INNER JOIN articles a ON a.id = lat.article_id WHERE {$where}",
            $params
        );

        $items = Database::fetchAll(
            "SELECT a.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar
             FROM link_article_tags lat
             INNER JOIN articles a ON a.id = lat.article_id
             INNER JOIN users u ON u.id = a.user_id
             WHERE {$where}
             ORDER BY {$order}
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        );

        return [
            'items' => self::attachTags($items),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    public static function popularByUser(int $userId, int $limit = 5): array
    {
        return Database::fetchAll(
            'SELECT a.*, u.name AS user_name
             FROM articles a
             INNER JOIN users u ON u.id = a.user_id
             WHERE a.user_id = ? AND a.publish_type = ?
             ORDER BY a.stock_count DESC, a.like_count DESC, a.view_count DESC
             LIMIT ?',
            [$userId, self::PUBLISH_PUBLIC, $limit]
        );
    }

    public static function incrementViewCount(string $articleId): void
    {
        Database::execute('UPDATE articles SET view_count = view_count + 1 WHERE id = ?', [$articleId]);
    }

    public static function syncTags(string $articleId, string $tagsText): void
    {
        $oldLinks = Database::fetchAll('SELECT tag_id FROM link_article_tags WHERE article_id = ?', [$articleId]);
        $affectedTagIds = array_map(static fn(array $r): int => (int)$r['tag_id'], $oldLinks);

        Database::execute('DELETE FROM link_article_tags WHERE article_id = ?', [$articleId]);

        $parts = preg_split('/[\s\p{Z}]+/u', trim($tagsText)) ?: [];
        $parts = array_slice(array_values(array_filter($parts, static fn(string $s): bool => $s !== '')), 0, 5);
        $now = Database::now();

        $insertedTagIds = [];
        foreach ($parts as $rawTag) {
            $tag = Tag::findOrCreateByName($rawTag);
            if ($tag === null) {
                continue;
            }
            $tid = (int)$tag['id'];
            if (in_array($tid, $insertedTagIds, true)) {
                continue;
            }
            $insertedTagIds[] = $tid;
            Database::execute(
                'INSERT INTO link_article_tags (article_id, tag_id, created_at, updated_at) VALUES (?, ?, ?, ?)',
                [$articleId, $tid, $now, $now]
            );
            $affectedTagIds[] = $tid;
        }

        foreach (array_unique($affectedTagIds) as $tid) {
            Tag::updateCount($tid);
        }
    }

    public static function updateStockCount(string $articleId): void
    {
        $article = Database::fetchOne('SELECT id, user_id, stock_count FROM articles WHERE id = ?', [$articleId]);
        if ($article === null) {
            return;
        }
        $newCount = (int)Database::fetchValue('SELECT COUNT(*) FROM stocks WHERE article_id = ?', [$articleId]);
        if ($newCount !== (int)$article['stock_count']) {
            Database::execute('UPDATE articles SET stock_count = ? WHERE id = ?', [$newCount, $articleId]);
            User::recalculateCounts((int)$article['user_id']);
        }
    }

    public static function updateLikeCount(string $articleId): void
    {
        $article = Database::fetchOne('SELECT id, user_id, like_count FROM articles WHERE id = ?', [$articleId]);
        if ($article === null) {
            return;
        }
        $newCount = (int)Database::fetchValue(
            'SELECT COUNT(*) FROM likes WHERE target_type = ? AND target_id = ?',
            ['Article', $articleId]
        );
        if ($newCount !== (int)$article['like_count']) {
            Database::execute('UPDATE articles SET like_count = ? WHERE id = ?', [$newCount, $articleId]);
            User::recalculateCounts((int)$article['user_id']);
        }
    }

    public static function updateCommentCount(string $articleId): void
    {
        $count = (int)Database::fetchValue('SELECT COUNT(*) FROM comments WHERE article_id = ?', [$articleId]);
        Database::execute('UPDATE articles SET comment_count = ? WHERE id = ?', [$count, $articleId]);
    }

    public static function delete(string $articleId): void
    {
        $article = Database::fetchOne('SELECT id, user_id FROM articles WHERE id = ?', [$articleId]);
        if ($article === null) {
            return;
        }

        Database::transaction(static function () use ($articleId, $article): void {
            $tagRows = Database::fetchAll('SELECT tag_id FROM link_article_tags WHERE article_id = ?', [$articleId]);
            Database::execute('DELETE FROM link_article_tags WHERE article_id = ?', [$articleId]);
            Database::execute('DELETE FROM revisions WHERE article_id = ?', [$articleId]);
            Database::execute('DELETE FROM comments WHERE article_id = ?', [$articleId]);
            Database::execute('DELETE FROM stocks WHERE article_id = ?', [$articleId]);
            Database::execute('DELETE FROM likes WHERE target_type = ? AND target_id = ?', ['Article', $articleId]);
            Database::execute('DELETE FROM articles WHERE id = ?', [$articleId]);

            foreach ($tagRows as $r) {
                Tag::updateCount((int)$r['tag_id']);
            }
            User::recalculateCounts((int)$article['user_id']);
        });

        \Potmum\Services\SearchIndexService::removeArticle($articleId);
    }
}

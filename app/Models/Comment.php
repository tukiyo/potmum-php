<?php
declare(strict_types=1);

namespace Potmum\Models;

use Potmum\Core\Database;

class Comment
{
    public static function find(int $id): ?array
    {
        User::ensureAvatarColumn();
        return Database::fetchOne(
            'SELECT c.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar, u.like_count AS user_like_count,
                    a.title AS article_title, a.publish_type AS article_publish_type, au.name AS article_user_name
             FROM comments c
             INNER JOIN users u ON u.id = c.user_id
             INNER JOIN articles a ON a.id = c.article_id
             INNER JOIN users au ON au.id = a.user_id
             WHERE c.id = ?',
            [$id]
        );
    }

    public static function forArticle(string $articleId): array
    {
        User::ensureAvatarColumn();
        return Database::fetchAll(
            'SELECT c.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar, u.like_count AS user_like_count,
                    a.title AS article_title, a.publish_type AS article_publish_type, au.name AS article_user_name
             FROM comments c
             INNER JOIN users u ON u.id = c.user_id
             INNER JOIN articles a ON a.id = c.article_id
             INNER JOIN users au ON au.id = a.user_id
             WHERE c.article_id = ?
             ORDER BY c.created_at ASC, c.id ASC',
            [$articleId]
        );
    }

    public static function paginateRecent(?int $viewerUserId, int $page = 1, int $perPage = 20): array
    {
        User::ensureAvatarColumn();
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        if ($viewerUserId !== null) {
            $where = '(a.publish_type = ? OR (a.user_id = ? AND a.publish_type != ?))';
            $params = [Article::PUBLISH_PUBLIC, $viewerUserId, Article::PUBLISH_DRAFT];
        } else {
            $where = 'a.publish_type = ?';
            $params = [Article::PUBLISH_PUBLIC];
        }

        $total = (int)Database::fetchValue(
            "SELECT COUNT(*) FROM comments c INNER JOIN articles a ON a.id = c.article_id WHERE {$where}",
            $params
        );

        $items = Database::fetchAll(
            "SELECT c.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar, u.like_count AS user_like_count,
                    a.title AS article_title, a.publish_type AS article_publish_type, au.name AS article_user_name
             FROM comments c
             INNER JOIN users u ON u.id = c.user_id
             INNER JOIN articles a ON a.id = c.article_id
             INNER JOIN users au ON au.id = a.user_id
             WHERE {$where}
             ORDER BY c.created_at DESC, c.id DESC
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        );

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    public static function paginateByUser(int $targetUserId, ?int $viewerUserId, int $page = 1, int $perPage = 20): array
    {
        User::ensureAvatarColumn();
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;
        $isOwner = $viewerUserId !== null && $viewerUserId === $targetUserId;

        if ($isOwner) {
            $where = 'c.user_id = ?';
            $params = [$targetUserId];
        } else {
            $where = 'c.user_id = ? AND a.publish_type = ?';
            $params = [$targetUserId, Article::PUBLISH_PUBLIC];
        }

        $total = (int)Database::fetchValue(
            "SELECT COUNT(*) FROM comments c INNER JOIN articles a ON a.id = c.article_id WHERE {$where}",
            $params
        );

        $items = Database::fetchAll(
            "SELECT c.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar, u.like_count AS user_like_count,
                    a.title AS article_title, a.publish_type AS article_publish_type, au.name AS article_user_name
             FROM comments c
             INNER JOIN users u ON u.id = c.user_id
             INNER JOIN articles a ON a.id = c.article_id
             INNER JOIN users au ON au.id = a.user_id
             WHERE {$where}
             ORDER BY c.created_at DESC, c.id DESC
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        );

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    public static function validate(string $body): array
    {
        $len = mb_strlen($body, 'UTF-8');
        if ($len < 1 || $len > 2048 || !preg_match('/[^\s\p{Z}\n]/u', $body)) {
            return ['コメントは1〜2,048文字で入力してください。'];
        }
        return [];
    }

    public static function create(string $articleId, int $userId, string $body): array
    {
        $now = Database::now();
        $keyCol = Database::quoteIdent('key');
        Database::execute(
            "INSERT INTO comments (article_id, user_id, body, {$keyCol}, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)",
            [$articleId, $userId, $body, Database::uuid(), $now, $now]
        );
        $id = Database::lastInsertId('comments_id_seq');
        Article::updateCommentCount($articleId);
        return self::find($id) ?? ['id' => $id, 'article_id' => $articleId, 'user_id' => $userId, 'body' => $body];
    }

    public static function delete(int $id, string $articleId): void
    {
        Database::execute('DELETE FROM comments WHERE id = ?', [$id]);
        Article::updateCommentCount($articleId);
    }
}

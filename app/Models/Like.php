<?php
declare(strict_types=1);

namespace Potmum\Models;

use Potmum\Core\Database;

class Like
{
    public static function exists(int $userId, string $articleId): bool
    {
        $cnt = (int)Database::fetchValue(
            'SELECT COUNT(*) FROM likes WHERE target_type = ? AND target_id = ? AND user_id = ?',
            ['Article', $articleId, $userId]
        );
        return $cnt > 0;
    }

    public static function add(int $userId, string $articleId): void
    {
        if (!self::exists($userId, $articleId)) {
            $now = Database::now();
            Database::execute(
                'INSERT INTO likes (target_type, target_id, user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
                ['Article', $articleId, $userId, $now, $now]
            );
            Article::updateLikeCount($articleId);
        }
    }

    public static function remove(int $userId, string $articleId): void
    {
        Database::execute(
            'DELETE FROM likes WHERE target_type = ? AND target_id = ? AND user_id = ?',
            ['Article', $articleId, $userId]
        );
        Article::updateLikeCount($articleId);
    }
}

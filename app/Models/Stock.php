<?php
declare(strict_types=1);

namespace Potmum\Models;

use Potmum\Core\Database;

class Stock
{
    public static function exists(int $userId, string $articleId): bool
    {
        $cnt = (int)Database::fetchValue(
            'SELECT COUNT(*) FROM stocks WHERE article_id = ? AND user_id = ?',
            [$articleId, $userId]
        );
        return $cnt > 0;
    }

    public static function add(int $userId, string $articleId): void
    {
        if (!self::exists($userId, $articleId)) {
            $now = Database::now();
            Database::execute(
                'INSERT INTO stocks (article_id, user_id, created_at, updated_at) VALUES (?, ?, ?, ?)',
                [$articleId, $userId, $now, $now]
            );
            Article::updateStockCount($articleId);
        }
    }

    public static function remove(int $userId, string $articleId): void
    {
        Database::execute(
            'DELETE FROM stocks WHERE article_id = ? AND user_id = ?',
            [$articleId, $userId]
        );
        Article::updateStockCount($articleId);
    }
}

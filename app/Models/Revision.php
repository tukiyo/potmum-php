<?php
declare(strict_types=1);

namespace Potmum\Models;

use Potmum\Core\Database;

class Revision
{
    public const TYPE_UNKNOWN = 0;
    public const TYPE_DRAFT = 1;
    public const TYPE_PUBLISHED = 2;

    public static function find(int $id): ?array
    {
        User::ensureAvatarColumn();
        return Database::fetchOne(
            'SELECT r.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar
             FROM revisions r
             LEFT JOIN users u ON u.id = r.user_id
             WHERE r.id = ?',
            [$id]
        );
    }

    public static function findLatestDraft(string $articleId): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM revisions
             WHERE article_id = ? AND revision_type = ?
             ORDER BY published_at DESC, id DESC
             LIMIT 1',
            [$articleId, self::TYPE_DRAFT]
        );
    }

    public static function publishedForArticle(string $articleId): array
    {
        User::ensureAvatarColumn();
        return Database::fetchAll(
            'SELECT r.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar
             FROM revisions r
             LEFT JOIN users u ON u.id = r.user_id
             WHERE r.article_id = ? AND r.revision_type = ?
             ORDER BY r.published_at DESC, r.id DESC',
            [$articleId, self::TYPE_PUBLISHED]
        );
    }

    public static function prevRevision(array $revision): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM revisions
             WHERE article_id = ? AND revision_type = ?
               AND (published_at < ? OR (published_at = ? AND id < ?))
             ORDER BY published_at DESC, id DESC
             LIMIT 1',
            [
                $revision['article_id'],
                self::TYPE_PUBLISHED,
                $revision['published_at'],
                $revision['published_at'],
                (int)$revision['id'],
            ]
        );
    }

    public static function validate(string $title, string $body, string $note): array
    {
        $errors = [];
        $titleLen = mb_strlen($title, 'UTF-8');
        if ($titleLen < 1 || $titleLen > 64 || !preg_match('/[^\s\p{Z}\n]/u', $title)) {
            $errors[] = 'タイトルは1〜64文字で入力してください。';
        }
        $bodyLen = mb_strlen($body, 'UTF-8');
        if ($bodyLen < 1 || $bodyLen > 100000 || !preg_match('/[^\s\p{Z}\n]/u', $body)) {
            $errors[] = '本文は1〜100,000文字で入力してください。';
        }
        if (mb_strlen($note, 'UTF-8') > 1000) {
            $errors[] = '変更メッセージは1,000文字以内で入力してください。';
        }
        return $errors;
    }

    public static function create(array $data): int
    {
        $now = Database::now();
        Database::execute(
            'INSERT INTO revisions (article_id, user_id, title, tags_text, body, note, revision_type, published_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['article_id'],
                $data['user_id'],
                $data['title'],
                $data['tags_text'] ?? '',
                $data['body'],
                $data['note'] ?? '',
                $data['revision_type'],
                $data['published_at'] ?? $now,
                $now,
                $now,
            ]
        );
        return Database::lastInsertId('revisions_id_seq');
    }

    public static function update(int $id, array $data): void
    {
        $now = Database::now();
        Database::execute(
            'UPDATE revisions
             SET user_id = ?, title = ?, tags_text = ?, body = ?, note = ?, revision_type = ?, published_at = ?, updated_at = ?
             WHERE id = ?',
            [
                $data['user_id'],
                $data['title'],
                $data['tags_text'] ?? '',
                $data['body'],
                $data['note'] ?? '',
                $data['revision_type'],
                $data['published_at'] ?? $now,
                $now,
                $id,
            ]
        );
    }
}

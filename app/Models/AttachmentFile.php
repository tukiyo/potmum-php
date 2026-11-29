<?php
declare(strict_types=1);

namespace Potmum\Models;

use Potmum\Core\Config;
use Potmum\Core\Database;

class AttachmentFile
{
    public static function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT af.*, u.name AS user_name
             FROM attachment_files af
             LEFT JOIN users u ON u.id = af.user_id
             WHERE af.id = ?',
            [$id]
        );
    }

    public static function all(?int $userId = null): array
    {
        if ($userId !== null) {
            return Database::fetchAll(
                'SELECT af.*, u.name AS user_name
                 FROM attachment_files af
                 LEFT JOIN users u ON u.id = af.user_id
                 WHERE af.user_id = ?
                 ORDER BY af.created_at DESC, af.id DESC',
                [$userId]
            );
        }
        return Database::fetchAll(
            'SELECT af.*, u.name AS user_name
             FROM attachment_files af
             LEFT JOIN users u ON u.id = af.user_id
             ORDER BY af.created_at DESC, af.id DESC'
        );
    }

    public static function create(int $userId, string $filename): array
    {
        $now = Database::now();
        Database::execute(
            'INSERT INTO attachment_files (user_id, file, created_at, updated_at) VALUES (?, ?, ?, ?)',
            [$userId, $filename, $now, $now]
        );
        $id = Database::lastInsertId('attachment_files_id_seq');
        return self::find($id) ?? [
            'id' => $id,
            'user_id' => $userId,
            'file' => $filename,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM attachment_files WHERE id = ?', [$id]);
    }

    public static function publicUrl(string $filename): string
    {
        $prefix = rtrim((string)Config::get('uploads.url_prefix', '/uploads/attachment_files'), '/');
        return Config::url($prefix . '/' . basename($filename));
    }

    public static function diskPath(string $filename): string
    {
        $dir = rtrim((string)Config::get('uploads.dir'), '/');
        return $dir . '/' . basename($filename);
    }
}

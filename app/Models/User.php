<?php
declare(strict_types=1);

namespace Potmum\Models;

use Potmum\Core\Config;
use Potmum\Core\Database;
use Potmum\Core\View;

class User
{
    private static bool $avatarColumnChecked = false;

    /**
     * Auto-add `avatar` column to existing databases created before avatar upload support.
     */
    public static function ensureAvatarColumn(): void
    {
        if (self::$avatarColumnChecked) {
            return;
        }
        self::$avatarColumnChecked = true;

        try {
            $driver = Database::driver();
            if ($driver === 'sqlite') {
                $cols = Database::fetchAll('PRAGMA table_info(users)');
                $has = false;
                foreach ($cols as $c) {
                    if (($c['name'] ?? '') === 'avatar') {
                        $has = true;
                        break;
                    }
                }
                if (!$has && !empty($cols)) {
                    Database::connection()->exec("ALTER TABLE users ADD COLUMN avatar VARCHAR(255) DEFAULT ''");
                }
            } elseif ($driver === 'mysql') {
                $col = Database::fetchOne("SHOW COLUMNS FROM users LIKE 'avatar'");
                if ($col === null) {
                    Database::connection()->exec("ALTER TABLE users ADD COLUMN avatar VARCHAR(255) DEFAULT '' AFTER email");
                }
            } elseif ($driver === 'pgsql') {
                Database::connection()->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS avatar VARCHAR(255) DEFAULT ''");
            }
        } catch (\Throwable) {
            // Table may not exist yet before setup
        }
    }

    public static function find(int $id): ?array
    {
        self::ensureAvatarColumn();
        return Database::fetchOne('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public static function findByName(string $name): ?array
    {
        self::ensureAvatarColumn();
        return Database::fetchOne('SELECT * FROM users WHERE name = ?', [$name]);
    }

    public static function findOrCreateByName(string $name, string $email = ''): array
    {
        self::ensureAvatarColumn();
        $existing = self::findByName($name);
        if ($existing !== null) {
            return $existing;
        }
        $now = Database::now();
        Database::execute(
            'INSERT INTO users (name, email, avatar, stock_count, like_count, created_at, updated_at) VALUES (?, ?, ?, 0, 0, ?, ?)',
            [$name, $email, '', $now, $now]
        );
        $id = Database::lastInsertId('users_id_seq');
        return self::find($id) ?? [
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'avatar' => '',
            'stock_count' => 0,
            'like_count' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    public static function update(int $id, string $name, string $email): array
    {
        self::ensureAvatarColumn();
        $errors = self::validate($name, $email, $id);
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }
        $now = Database::now();
        Database::execute(
            'UPDATE users SET name = ?, email = ?, updated_at = ? WHERE id = ?',
            [$name, $email, $now, $id]
        );
        return ['ok' => true, 'user' => self::find($id)];
    }

    public static function validate(string $name, string $email, ?int $ignoreId = null): array
    {
        $errors = [];
        if (strlen($name) < 3 || strlen($name) > 16 || !preg_match('/\A[A-Za-z0-9\-_]+\z/', $name)) {
            $errors[] = 'ユーザー名は3〜16文字の半角英数字・ハイフン(-)、アンダーバー(_)で入力してください。';
        } else {
            $existing = self::findByName($name);
            if ($existing !== null && (int)$existing['id'] !== $ignoreId) {
                $errors[] = 'そのユーザー名は既に使用されています。';
            }
        }
        if ($email !== '' && (strlen($email) < 3 || strlen($email) > 255 || !preg_match('/\A.+@.+\z/', $email))) {
            $errors[] = 'メールアドレスの形式が正しくありません。';
        }
        return $errors;
    }

    /**
     * Upload a local profile avatar image and replace any previous avatar file.
     *
     * @return array{ok:bool, error?:string, avatar?:string}
     */
    public static function uploadAvatar(int $userId, array $file): array
    {
        self::ensureAvatarColumn();

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'プロフィール画像のアップロードに失敗しました。'];
        }

        $maxBytes = (int)Config::get('uploads.avatar_max_size_bytes', 2 * 1024 * 1024);
        if ((int)($file['size'] ?? 0) <= 0 || (int)$file['size'] > $maxBytes) {
            return ['ok' => false, 'error' => 'プロフィール画像は ' . View::formatBytes($maxBytes) . ' 以内にしてください。'];
        }

        $tmpPath = (string)$file['tmp_name'];
        $origName = (string)($file['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExts = (array)Config::get('uploads.allowed_extensions', ['jpg', 'jpeg', 'gif', 'png', 'webp']);
        if (!in_array($ext, $allowedExts, true)) {
            return ['ok' => false, 'error' => 'プロフィール画像は jpg / png / gif / webp 形式のみ対応しています。'];
        }

        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = (string)finfo_file($finfo, $tmpPath);
                unset($finfo);
            }
        }
        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if ($mime !== '' && !in_array($mime, $allowedMimes, true)) {
            return ['ok' => false, 'error' => '画像ファイルの内容が不正です。'];
        }

        $avatarsDir = rtrim((string)Config::get('uploads.avatars_dir'), '/');
        if (!is_dir($avatarsDir)) {
            mkdir($avatarsDir, 0755, true);
        }

        $newFilename = 'avatar-' . $userId . '-' . time() . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
        $destPath = $avatarsDir . '/' . $newFilename;

        $moved = is_uploaded_file($tmpPath)
            ? move_uploaded_file($tmpPath, $destPath)
            : rename($tmpPath, $destPath);

        if (!$moved) {
            return ['ok' => false, 'error' => 'プロフィール画像の保存に失敗しました。ディレクトリの書き込み権限を確認してください。'];
        }
        @chmod($destPath, 0644);

        // Optional server-side GD compression fallback for avatars
        $opt = \Potmum\Services\ImageOptimizer::optimize($destPath, $newFilename, 512, 82);
        $newFilename = $opt['filename'];

        // Remove previous avatar file if any
        $user = self::find($userId);
        $oldAvatar = basename((string)($user['avatar'] ?? ''));
        if ($oldAvatar !== '' && $oldAvatar !== $newFilename) {
            $oldPath = $avatarsDir . '/' . $oldAvatar;
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }

        Database::execute(
            'UPDATE users SET avatar = ?, updated_at = ? WHERE id = ?',
            [$newFilename, Database::now(), $userId]
        );

        return ['ok' => true, 'avatar' => $newFilename];
    }

    public static function removeAvatar(int $userId): void
    {
        self::ensureAvatarColumn();
        $user = self::find($userId);
        $oldAvatar = basename((string)($user['avatar'] ?? ''));
        if ($oldAvatar !== '') {
            $oldPath = rtrim((string)Config::get('uploads.avatars_dir'), '/') . '/' . $oldAvatar;
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }
        Database::execute(
            'UPDATE users SET avatar = ?, updated_at = ? WHERE id = ?',
            ['', Database::now(), $userId]
        );
    }

    /**
     * Return local uploaded avatar URL, or a 100% local inline SVG initial icon (zero external requests).
     */
    public static function avatarUrl(?string $avatarFile, string $userName = ''): string
    {
        $filename = basename(trim((string)$avatarFile));
        if ($filename !== '') {
            $diskPath = rtrim((string)Config::get('uploads.avatars_dir'), '/') . '/' . $filename;
            if (is_file($diskPath)) {
                $prefix = rtrim((string)Config::get('uploads.avatars_url_prefix', '/uploads/avatars'), '/');
                return Config::url($prefix . '/' . $filename);
            }
        }

        // Local SVG data URI (no Gravatar / no external network call)
        $palette = [
            '#1976d2', '#388e3c', '#7b1fa2', '#c2185b', '#00796b',
            '#f57c00', '#455a64', '#5d4037', '#303f9f', '#0288d1',
        ];
        $seed = $userName !== '' ? $userName : 'user';
        $idx = abs(crc32($seed)) % count($palette);
        $bg = $palette[$idx];
        $initial = strtoupper(mb_substr(trim($seed), 0, 1, 'UTF-8'));
        if ($initial === '') {
            $initial = '?';
        }
        $safeInitial = htmlspecialchars($initial, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 80 80">'
            . '<rect width="80" height="80" fill="' . $bg . '"/>'
            . '<text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" '
            . 'fill="#ffffff" font-family="sans-serif" font-size="38" font-weight="600">'
            . $safeInitial . '</text></svg>';

        return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
    }

    public static function recalculateCounts(int $userId): void
    {
        $likeCount = (int)Database::fetchValue(
            'SELECT COALESCE(SUM(like_count), 0) FROM articles WHERE user_id = ?',
            [$userId]
        );
        $stockCount = (int)Database::fetchValue(
            'SELECT COALESCE(SUM(stock_count), 0) FROM articles WHERE user_id = ?',
            [$userId]
        );
        Database::execute(
            'UPDATE users SET like_count = ?, stock_count = ? WHERE id = ?',
            [$likeCount, $stockCount, $userId]
        );
    }

    public static function all(): array
    {
        self::ensureAvatarColumn();
        return Database::fetchAll('SELECT * FROM users ORDER BY id ASC');
    }
}

<?php
declare(strict_types=1);

namespace Potmum\Models;

use Potmum\Core\Config;
use Potmum\Core\Database;
use Potmum\Core\Session;

/**
 * Trusted browser devices for "Remember this device for N days" after 2FA verification.
 * Uses an instance-unique HttpOnly cookie (POTMUM_2FA_<hash>) and stores only HMAC hashes in DB.
 */
class TrustedDevice
{
    private static bool $tableChecked = false;

    public static function ensureTable(): void
    {
        if (self::$tableChecked) {
            return;
        }
        self::$tableChecked = true;

        try {
            $driver = Database::driver();
            if ($driver === 'mysql') {
                Database::connection()->exec(
                    'CREATE TABLE IF NOT EXISTS user_trusted_devices (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        user_id INT NOT NULL,
                        token_hash VARCHAR(64) NOT NULL,
                        expires_at DATETIME NOT NULL,
                        created_at DATETIME NOT NULL,
                        UNIQUE KEY idx_utd_token_hash (token_hash),
                        KEY idx_utd_user_id (user_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                );
            } elseif ($driver === 'pgsql') {
                Database::connection()->exec(
                    'CREATE TABLE IF NOT EXISTS user_trusted_devices (
                        id SERIAL PRIMARY KEY,
                        user_id INTEGER NOT NULL,
                        token_hash VARCHAR(64) NOT NULL UNIQUE,
                        expires_at TIMESTAMP WITHOUT TIME ZONE NOT NULL,
                        created_at TIMESTAMP WITHOUT TIME ZONE NOT NULL
                    )'
                );
                Database::connection()->exec(
                    'CREATE INDEX IF NOT EXISTS idx_utd_user_id ON user_trusted_devices (user_id)'
                );
            } else {
                Database::connection()->exec(
                    'CREATE TABLE IF NOT EXISTS user_trusted_devices (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER NOT NULL,
                        token_hash VARCHAR(64) NOT NULL UNIQUE,
                        expires_at DATETIME NOT NULL,
                        created_at DATETIME NOT NULL
                    )'
                );
                Database::connection()->exec(
                    'CREATE INDEX IF NOT EXISTS idx_utd_user_id ON user_trusted_devices (user_id)'
                );
            }
        } catch (\Throwable) {
            // DB may not exist yet
        }
    }

    public static function cookieName(): string
    {
        return 'POTMUM_2FA_' . substr(Session::instanceSignature(), 0, 12);
    }

    public static function hashToken(string $rawToken): string
    {
        return hash_hmac('sha256', $rawToken, Session::instanceSignature());
    }

    public static function trustCurrentBrowser(int $userId, int $days): string
    {
        self::ensureTable();
        self::pruneExpired();

        $days = max(1, min(365, $days));
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = self::hashToken($rawToken);
        $now = Database::now();
        $expiresTs = time() + ($days * 86400);
        $expiresAt = date('Y-m-d H:i:s', $expiresTs);

        Database::execute(
            'INSERT INTO user_trusted_devices (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)',
            [$userId, $tokenHash, $expiresAt, $now]
        );

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            $basePath = (string)Config::get('base_path', '');
            $cookiePath = $basePath !== '' ? rtrim($basePath, '/') . '/' : '/';
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            setcookie(self::cookieName(), $rawToken, [
                'expires' => $expiresTs,
                'path' => $cookiePath,
                'httponly' => true,
                'secure' => $secure,
                'samesite' => 'Lax',
            ]);
        }

        return $rawToken;
    }

    public static function isCurrentBrowserTrusted(int $userId, ?string $rawTokenOverride = null): bool
    {
        self::ensureTable();
        $rawToken = $rawTokenOverride ?? (string)($_COOKIE[self::cookieName()] ?? '');
        if ($rawToken === '' || strlen($rawToken) < 32) {
            return false;
        }

        $tokenHash = self::hashToken($rawToken);
        $row = Database::fetchOne(
            'SELECT id, expires_at FROM user_trusted_devices WHERE user_id = ? AND token_hash = ?',
            [$userId, $tokenHash]
        );
        if ($row === null) {
            return false;
        }

        if (strtotime((string)$row['expires_at']) <= time()) {
            Database::execute('DELETE FROM user_trusted_devices WHERE id = ?', [(int)$row['id']]);
            return false;
        }

        return true;
    }

    public static function countForUser(int $userId): int
    {
        self::ensureTable();
        self::pruneExpired();
        return (int)Database::fetchValue(
            'SELECT COUNT(*) FROM user_trusted_devices WHERE user_id = ? AND expires_at > ?',
            [$userId, Database::now()]
        );
    }

    public static function revokeAllForUser(int $userId): void
    {
        self::ensureTable();
        Database::execute('DELETE FROM user_trusted_devices WHERE user_id = ?', [$userId]);

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            $basePath = (string)Config::get('base_path', '');
            $cookiePath = $basePath !== '' ? rtrim($basePath, '/') . '/' : '/';
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            setcookie(self::cookieName(), '', [
                'expires' => time() - 3600,
                'path' => $cookiePath,
                'httponly' => true,
                'secure' => $secure,
                'samesite' => 'Lax',
            ]);
        }
    }

    public static function pruneExpired(): void
    {
        self::ensureTable();
        try {
            Database::execute('DELETE FROM user_trusted_devices WHERE expires_at <= ?', [Database::now()]);
        } catch (\Throwable) {
            // Ignore
        }
    }
}

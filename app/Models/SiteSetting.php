<?php
declare(strict_types=1);

namespace Potmum\Models;

use Potmum\Core\Database;

/**
 * Runtime site settings stored in DB (editable by admins via /setting/site).
 * Falls back to .env / config.php defaults when a key is not stored in DB.
 */
class SiteSetting
{
    private static ?array $cache = null;
    private static bool $tableChecked = false;

    public static function ensureTable(): void
    {
        if (self::$tableChecked) {
            return;
        }
        self::$tableChecked = true;

        try {
            $driver = Database::driver();
            $keyCol = Database::quoteIdent('key');
            if ($driver === 'mysql') {
                Database::connection()->exec(
                    "CREATE TABLE IF NOT EXISTS settings (
                        {$keyCol} VARCHAR(64) NOT NULL PRIMARY KEY,
                        value TEXT,
                        updated_at DATETIME NOT NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            } elseif ($driver === 'pgsql') {
                Database::connection()->exec(
                    "CREATE TABLE IF NOT EXISTS settings (
                        {$keyCol} VARCHAR(64) PRIMARY KEY NOT NULL,
                        value TEXT,
                        updated_at TIMESTAMP WITHOUT TIME ZONE NOT NULL
                    )"
                );
            } else {
                Database::connection()->exec(
                    "CREATE TABLE IF NOT EXISTS settings (
                        {$keyCol} VARCHAR(64) PRIMARY KEY NOT NULL,
                        value TEXT,
                        updated_at DATETIME NOT NULL
                    )"
                );
            }
        } catch (\Throwable) {
            // DB may not be initialized yet before setup
        }
    }

    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        self::ensureTable();
        $map = [];
        try {
            $keyCol = Database::quoteIdent('key');
            $rows = Database::fetchAll("SELECT {$keyCol} AS setting_key, value FROM settings");
            foreach ($rows as $row) {
                $map[(string)$row['setting_key']] = (string)($row['value'] ?? '');
            }
        } catch (\Throwable) {
            return [];
        }
        self::$cache = $map;
        return $map;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function set(string $key, string $value): void
    {
        self::ensureTable();
        $now = Database::now();
        $keyCol = Database::quoteIdent('key');
        $driver = Database::driver();

        if ($driver === 'sqlite') {
            Database::execute(
                "INSERT OR REPLACE INTO settings ({$keyCol}, value, updated_at) VALUES (?, ?, ?)",
                [$key, $value, $now]
            );
        } elseif ($driver === 'mysql') {
            Database::execute(
                "REPLACE INTO settings ({$keyCol}, value, updated_at) VALUES (?, ?, ?)",
                [$key, $value, $now]
            );
        } else {
            Database::execute(
                "INSERT INTO settings ({$keyCol}, value, updated_at) VALUES (?, ?, ?)
                 ON CONFLICT ({$keyCol}) DO UPDATE SET value = EXCLUDED.value, updated_at = EXCLUDED.updated_at",
                [$key, $value, $now]
            );
        }

        if (self::$cache !== null) {
            self::$cache[$key] = $value;
        }
    }

    public static function setMany(array $pairs): void
    {
        self::ensureTable();
        Database::transaction(static function () use ($pairs): void {
            foreach ($pairs as $k => $v) {
                self::set((string)$k, (string)$v);
            }
        });
    }

    public static function clearCache(): void
    {
        self::$cache = null;
        self::$tableChecked = false;
    }
}

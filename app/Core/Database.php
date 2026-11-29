<?php
declare(strict_types=1);

namespace Potmum\Core;

use PDO;
use PDOException;
use RuntimeException;

class Database
{
    private static ?PDO $pdo = null;
    private static string $driver = 'sqlite';

    public static function connection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $cfg = Config::get('db', []);
        $driver = strtolower((string)($cfg['driver'] ?? 'sqlite'));
        self::$driver = $driver;

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        try {
            if ($driver === 'sqlite') {
                $path = (string)($cfg['sqlite_path'] ?? '');
                if ($path === '') {
                    throw new RuntimeException('SQLite path is not configured.');
                }
                $dir = dirname($path);
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                self::$pdo = new PDO('sqlite:' . $path, null, null, $options);
                self::$pdo->exec('PRAGMA journal_mode = WAL;');
                self::$pdo->exec('PRAGMA busy_timeout = 5000;');
            } elseif ($driver === 'mysql') {
                $host = (string)($cfg['host'] ?? '127.0.0.1');
                $port = (string)($cfg['port'] ?? '3306');
                $db = (string)($cfg['database'] ?? 'potmum');
                $charset = (string)($cfg['charset'] ?? 'utf8mb4');
                $dsn = "mysql:host={$host};port={$port};dbname={$db};charset={$charset}";
                self::$pdo = new PDO($dsn, (string)($cfg['username'] ?? ''), (string)($cfg['password'] ?? ''), $options);
            } elseif ($driver === 'pgsql') {
                $host = (string)($cfg['host'] ?? '127.0.0.1');
                $port = (string)($cfg['port'] ?? '5432');
                $db = (string)($cfg['database'] ?? 'potmum');
                $dsn = "pgsql:host={$host};port={$port};dbname={$db}";
                self::$pdo = new PDO($dsn, (string)($cfg['username'] ?? ''), (string)($cfg['password'] ?? ''), $options);
            } else {
                throw new RuntimeException("Unsupported DB driver: {$driver}");
            }
        } catch (PDOException $e) {
            throw new RuntimeException('Database connection failed: ' . $e->getMessage(), 0, $e);
        }

        return self::$pdo;
    }

    public static function driver(): string
    {
        if (self::$pdo === null) {
            self::$driver = strtolower((string)Config::get('db.driver', 'sqlite'));
        }
        return self::$driver;
    }

    public static function quoteIdent(string $ident): string
    {
        return self::driver() === 'mysql' ? "`{$ident}`" : "\"{$ident}\"";
    }

    public static function boolValue(bool $value): int|string
    {
        if (self::driver() === 'pgsql') {
            return $value ? 'true' : 'false';
        }
        return $value ? 1 : 0;
    }

    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    public static function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function initSchema(?PDO $pdo = null, ?string $driver = null): void
    {
        $pdo = $pdo ?? self::connection();
        $driver = $driver ?? self::driver();
        $rootDir = (string)Config::get('root_dir');
        $schemaFile = $rootDir . "/database/schema_{$driver}.sql";
        if (!is_file($schemaFile)) {
            throw new RuntimeException("Schema file not found: {$schemaFile}");
        }
        $sql = (string)file_get_contents($schemaFile);
        $lines = preg_split('/\r\n|\r|\n/', $sql) ?: [];
        $cleanLines = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*--/', $line)) {
                continue;
            }
            $cleanLines[] = $line;
        }
        $statements = array_filter(
            array_map('trim', explode(';', implode("\n", $cleanLines))),
            static fn(string $s): bool => $s !== ''
        );
        foreach ($statements as $stmtSql) {
            $pdo->exec($stmtSql);
        }
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchValue(string $sql, array $params = []): mixed
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public static function lastInsertId(?string $seqName = null): int
    {
        $pdo = self::connection();
        if (self::driver() === 'pgsql' && $seqName !== null) {
            return (int)$pdo->lastInsertId($seqName);
        }
        return (int)$pdo->lastInsertId();
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::connection();
        $inTx = $pdo->inTransaction();
        if (!$inTx) {
            $pdo->beginTransaction();
        }
        try {
            $result = $fn($pdo);
            if (!$inTx) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if (!$inTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

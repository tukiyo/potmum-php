<?php
declare(strict_types=1);

namespace Potmum\Core;

/**
 * Application-level security guard:
 * - WAF request inspection (blocks traversal, scanner probes, SQLi/XSS query probes, disallowed HTTP methods)
 * - Brute-force rate limiting & lockout for login and 2FA (IP + username)
 * - Security audit logging (auto-pruned, viewable by admins at /setting/security)
 */
class SecurityGuard
{
    public const MAX_LOGIN_ATTEMPTS = 5;
    public const MAX_2FA_ATTEMPTS = 5;
    public const LOCKOUT_SECONDS = 900; // 15 minutes
    public const WINDOW_SECONDS = 900;  // 15-minute sliding window

    private static bool $tablesChecked = false;

    public static function ensureTables(): void
    {
        if (self::$tablesChecked) {
            return;
        }
        self::$tablesChecked = true;

        try {
            $driver = Database::driver();
            $pdo = Database::connection();

            if ($driver === 'mysql') {
                $pdo->exec(
                    'CREATE TABLE IF NOT EXISTS security_rate_limits (
                        rate_key VARCHAR(128) NOT NULL PRIMARY KEY,
                        attempts INT NOT NULL DEFAULT 0,
                        first_attempt_at DATETIME NOT NULL,
                        locked_until DATETIME DEFAULT NULL,
                        updated_at DATETIME NOT NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                );
                $pdo->exec(
                    'CREATE TABLE IF NOT EXISTS security_audit_logs (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        event_type VARCHAR(48) NOT NULL,
                        username VARCHAR(64) DEFAULT \'\',
                        ip_address VARCHAR(64) DEFAULT \'\',
                        detail VARCHAR(255) DEFAULT \'\',
                        created_at DATETIME NOT NULL,
                        KEY idx_sal_created_at (created_at),
                        KEY idx_sal_event_type (event_type)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
                );
            } elseif ($driver === 'pgsql') {
                $pdo->exec(
                    'CREATE TABLE IF NOT EXISTS security_rate_limits (
                        rate_key VARCHAR(128) PRIMARY KEY NOT NULL,
                        attempts INTEGER NOT NULL DEFAULT 0,
                        first_attempt_at TIMESTAMP WITHOUT TIME ZONE NOT NULL,
                        locked_until TIMESTAMP WITHOUT TIME ZONE DEFAULT NULL,
                        updated_at TIMESTAMP WITHOUT TIME ZONE NOT NULL
                    )'
                );
                $pdo->exec(
                    'CREATE TABLE IF NOT EXISTS security_audit_logs (
                        id SERIAL PRIMARY KEY,
                        event_type VARCHAR(48) NOT NULL,
                        username VARCHAR(64) DEFAULT \'\',
                        ip_address VARCHAR(64) DEFAULT \'\',
                        detail VARCHAR(255) DEFAULT \'\',
                        created_at TIMESTAMP WITHOUT TIME ZONE NOT NULL
                    )'
                );
                $pdo->exec('CREATE INDEX IF NOT EXISTS idx_sal_created_at ON security_audit_logs (created_at)');
            } else {
                $pdo->exec(
                    'CREATE TABLE IF NOT EXISTS security_rate_limits (
                        rate_key VARCHAR(128) PRIMARY KEY NOT NULL,
                        attempts INTEGER NOT NULL DEFAULT 0,
                        first_attempt_at DATETIME NOT NULL,
                        locked_until DATETIME DEFAULT NULL,
                        updated_at DATETIME NOT NULL
                    )'
                );
                $pdo->exec(
                    'CREATE TABLE IF NOT EXISTS security_audit_logs (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        event_type VARCHAR(48) NOT NULL,
                        username VARCHAR(64) DEFAULT \'\',
                        ip_address VARCHAR(64) DEFAULT \'\',
                        detail VARCHAR(255) DEFAULT \'\',
                        created_at DATETIME NOT NULL
                    )'
                );
                $pdo->exec('CREATE INDEX IF NOT EXISTS idx_sal_created_at ON security_audit_logs (created_at)');
            }
        } catch (\Throwable) {
            // DB may not exist yet before setup
        }
    }

    public static function clientIp(): string
    {
        return substr(trim((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')), 0, 64);
    }

    /**
     * Inspect incoming HTTP request for common attack patterns BEFORE routing.
     * Note: Does not scan POST/PUT article Markdown bodies to avoid false positives on code snippets.
     *
     * @return array{blocked:bool, status:int, reason:string}
     */
    public static function inspectRequest(Request $request): array
    {
        // 1. Allowed HTTP methods only
        if (!in_array($request->method, ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return ['blocked' => true, 'status' => 405, 'reason' => 'Disallowed HTTP method: ' . $request->method];
        }

        $rawUri = (string)($_SERVER['REQUEST_URI'] ?? $request->path);
        $decodedUri = rawurldecode($rawUri);
        $decodedPath = rawurldecode($request->path);

        // 2. Null byte injection
        if (str_contains($rawUri, "\0") || str_contains($decodedUri, "\0")) {
            return ['blocked' => true, 'status' => 400, 'reason' => 'Null byte in URI'];
        }

        // 3. Path traversal
        if (preg_match('#(\.\./|\.\.\\\\|%2e%2e)#i', $rawUri) || preg_match('#(\.\./|\.\.\\\\)#', $decodedUri)) {
            return ['blocked' => true, 'status' => 403, 'reason' => 'Path traversal attempt'];
        }

        // 4. Known vulnerability scanner & sensitive path probes
        $scannerPattern = '#/(?:wp-login\.php|wp-admin|wp-content|wp-includes|xmlrpc\.php|phpmyadmin|pma|adminer|'
            . '\.env|\.git|\.svn|\.hg|\.htaccess|\.htpasswd|cgi-bin|etc/passwd|proc/self|'
            . 'vendor/phpunit|eval-stdin\.php|shell\.php|cmd\.php|config\.php|storage/|app/|bin/|database/)#i';
        if (preg_match($scannerPattern, $decodedPath)) {
            return ['blocked' => true, 'status' => 403, 'reason' => 'Scanner/sensitive path probe: ' . mb_substr($decodedPath, 0, 80, 'UTF-8')];
        }

        // 5. Classic SQLi / XSS probe signatures in query string (exempt search query `q` from overly broad checks)
        $queryPairs = $request->query;
        foreach ($queryPairs as $k => $v) {
            $val = is_array($v) ? json_encode($v) : (string)$v;
            if (str_contains((string)$val, "\0")) {
                return ['blocked' => true, 'status' => 400, 'reason' => 'Null byte in query parameter'];
            }
            if ($k === 'q' || $k === 'url') {
                // Still block raw <script> / javascript: in query parameters
                if (preg_match('#<\s*script\b|javascript\s*:#i', (string)$val)) {
                    return ['blocked' => true, 'status' => 403, 'reason' => 'XSS probe in query parameter'];
                }
                continue;
            }
            if (preg_match('#(union\s+(all\s+)?select\b|information_schema\b|sleep\s*\(|benchmark\s*\(|waitfor\s+delay|<\s*script\b|onerror\s*=|onload\s*=)#i', (string)$val)) {
                return ['blocked' => true, 'status' => 403, 'reason' => 'Injection probe in query parameter: ' . $k];
            }
        }

        return ['blocked' => false, 'status' => 200, 'reason' => ''];
    }

    /**
     * Check if a rate-limit bucket (e.g. login IP or username) is currently locked out.
     * Returns remaining lock seconds (0 if not locked).
     */
    public static function remainingLockSeconds(string $scope, string $identifier): int
    {
        self::ensureTables();
        $key = self::makeRateKey($scope, $identifier);
        try {
            $row = Database::fetchOne('SELECT locked_until FROM security_rate_limits WHERE rate_key = ?', [$key]);
            if ($row === null || empty($row['locked_until'])) {
                return 0;
            }
            $rem = strtotime((string)$row['locked_until']) - time();
            return $rem > 0 ? $rem : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Record a failed auth attempt; locks out once threshold is reached.
     * Returns remaining lock seconds (>0 if newly locked).
     */
    public static function recordFailure(string $scope, string $identifier, int $maxAttempts = self::MAX_LOGIN_ATTEMPTS): int
    {
        self::ensureTables();
        $key = self::makeRateKey($scope, $identifier);
        $nowTs = time();
        $now = date('Y-m-d H:i:s', $nowTs);

        try {
            $row = Database::fetchOne('SELECT * FROM security_rate_limits WHERE rate_key = ?', [$key]);
            $attempts = 1;
            $firstAt = $now;

            if ($row !== null) {
                $prevFirst = strtotime((string)$row['first_attempt_at']);
                if ($prevFirst !== false && ($nowTs - $prevFirst) <= self::WINDOW_SECONDS) {
                    $attempts = (int)$row['attempts'] + 1;
                    $firstAt = (string)$row['first_attempt_at'];
                }
            }

            $lockedUntil = null;
            $lockSeconds = 0;
            if ($attempts >= $maxAttempts) {
                $lockSeconds = self::LOCKOUT_SECONDS;
                $lockedUntil = date('Y-m-d H:i:s', $nowTs + $lockSeconds);
            }

            $driver = Database::driver();
            if ($driver === 'sqlite') {
                Database::execute(
                    'INSERT OR REPLACE INTO security_rate_limits (rate_key, attempts, first_attempt_at, locked_until, updated_at)
                     VALUES (?, ?, ?, ?, ?)',
                    [$key, $attempts, $firstAt, $lockedUntil, $now]
                );
            } elseif ($driver === 'mysql') {
                Database::execute(
                    'REPLACE INTO security_rate_limits (rate_key, attempts, first_attempt_at, locked_until, updated_at)
                     VALUES (?, ?, ?, ?, ?)',
                    [$key, $attempts, $firstAt, $lockedUntil, $now]
                );
            } else {
                Database::execute(
                    'INSERT INTO security_rate_limits (rate_key, attempts, first_attempt_at, locked_until, updated_at)
                     VALUES (?, ?, ?, ?, ?)
                     ON CONFLICT (rate_key) DO UPDATE SET
                       attempts = EXCLUDED.attempts,
                       first_attempt_at = EXCLUDED.first_attempt_at,
                       locked_until = EXCLUDED.locked_until,
                       updated_at = EXCLUDED.updated_at',
                    [$key, $attempts, $firstAt, $lockedUntil, $now]
                );
            }

            return $lockSeconds;
        } catch (\Throwable) {
            return 0;
        }
    }

    public static function clearFailures(string $scope, string $identifier): void
    {
        self::ensureTables();
        $key = self::makeRateKey($scope, $identifier);
        try {
            Database::execute('DELETE FROM security_rate_limits WHERE rate_key = ?', [$key]);
        } catch (\Throwable) {
            // Ignore
        }
    }

    public static function clearAllLocks(): int
    {
        self::ensureTables();
        try {
            return Database::execute('DELETE FROM security_rate_limits');
        } catch (\Throwable) {
            return 0;
        }
    }

    public static function unlockKey(string $rateKey): void
    {
        self::ensureTables();
        try {
            Database::execute('DELETE FROM security_rate_limits WHERE rate_key = ?', [$rateKey]);
        } catch (\Throwable) {
            // Ignore
        }
    }

    public static function activeLocks(): array
    {
        self::ensureTables();
        try {
            return Database::fetchAll(
                'SELECT * FROM security_rate_limits WHERE locked_until IS NOT NULL AND locked_until > ? ORDER BY locked_until DESC',
                [Database::now()]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Record a security audit event (auto-prunes records older than 90 days).
     */
    public static function logEvent(string $eventType, string $username = '', string $detail = '', ?string $ip = null): void
    {
        self::ensureTables();
        $ip = $ip ?? self::clientIp();
        $now = Database::now();

        try {
            Database::execute(
                'INSERT INTO security_audit_logs (event_type, username, ip_address, detail, created_at) VALUES (?, ?, ?, ?, ?)',
                [
                    mb_substr($eventType, 0, 48, 'UTF-8'),
                    mb_substr($username, 0, 64, 'UTF-8'),
                    mb_substr($ip, 0, 64, 'UTF-8'),
                    mb_substr($detail, 0, 255, 'UTF-8'),
                    $now,
                ]
            );
            // Opportunistic pruning (~2% of writes) to keep DB lean
            if (random_int(1, 50) === 1) {
                $cutoff = date('Y-m-d H:i:s', time() - 86400 * 90);
                Database::execute('DELETE FROM security_audit_logs WHERE created_at < ?', [$cutoff]);
                Database::execute('DELETE FROM security_rate_limits WHERE locked_until IS NOT NULL AND locked_until < ?', [$now]);
            }
        } catch (\Throwable) {
            // Never break app flow on audit log write failure
        }
    }

    public static function recentLogs(int $limit = 100): array
    {
        self::ensureTables();
        try {
            return Database::fetchAll(
                'SELECT * FROM security_audit_logs ORDER BY id DESC LIMIT ?',
                [max(1, min(500, $limit))]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public static function makeRateKey(string $scope, string $identifier): string
    {
        return $scope . ':' . strtolower(trim($identifier));
    }
}

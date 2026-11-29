<?php
declare(strict_types=1);

namespace Potmum\Core;

class Session
{
    public static function instanceSignature(): string
    {
        $rootDir = (string)Config::get('root_dir', '');
        $basePath = (string)Config::get('base_path', '');
        $key = (string)Config::get('auth.encryption_key', '');
        $instanceId = (string)Config::get('session.instance_id', '');
        $secret = $key !== '' ? $key : $rootDir;
        return hash_hmac('sha256', "{$rootDir}|{$basePath}|{$instanceId}", $secret);
    }

    public static function cookieName(): string
    {
        $sig = self::instanceSignature();
        return 'POTMUM_SESS_' . substr($sig, 0, 12);
    }

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        // Store sessions inside this instance's private directory (prevents sharing across
        // multiple Potmum installations or other tenants on shared rental servers)
        $savePath = (string)Config::get('session.save_path', '');
        if ($savePath !== '') {
            if (!is_dir($savePath)) {
                @mkdir($savePath, 0700, true);
            }
            if (is_dir($savePath) && is_writable($savePath)) {
                session_save_path($savePath);
            }
        }

        $basePath = (string)Config::get('base_path', '');
        $cookiePath = $basePath !== '' ? rtrim($basePath, '/') . '/' : '/';
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string)(86400 * 30));

        // Host-only cookie (no explicit domain) + instance-unique cookie name
        session_set_cookie_params([
            'lifetime' => 86400 * 30,
            'path' => $cookiePath,
            'httponly' => true,
            'secure' => $secure,
            'samesite' => 'Lax',
        ]);
        session_name(self::cookieName());
        session_start();

        // Verify this session belongs to THIS Potmum instance
        $expectedSig = self::instanceSignature();
        $storedSig = isset($_SESSION['_instance_sig']) ? (string)$_SESSION['_instance_sig'] : '';
        if ($storedSig !== '' && !hash_equals($expectedSig, $storedSig)) {
            self::clear();
        }
        $_SESSION['_instance_sig'] = $expectedSig;

        // Bind session to User-Agent hash to mitigate stolen session cookie replay
        $currentUaHash = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $storedUaHash = isset($_SESSION['_ua_hash']) ? (string)$_SESSION['_ua_hash'] : '';
        if ($storedUaHash !== '' && !hash_equals($storedUaHash, $currentUaHash)) {
            self::clear();
        }
        $_SESSION['_ua_hash'] = $currentUaHash;

        // 30-day inactivity expiration (matching potmum-ruby)
        $lastUpdate = (int)($_SESSION['_last_update'] ?? 0);
        if ($lastUpdate > 0 && $lastUpdate < (time() - 86400 * 30)) {
            self::clear();
        }
        $_SESSION['_last_update'] = time();

        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function clear(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['_instance_sig'] = self::instanceSignature();
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['_last_update'] = time();
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['_instance_sig'] = self::instanceSignature();
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['_csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        if ($token === null || $token === '' || empty($_SESSION['_csrf_token'])) {
            return false;
        }
        return hash_equals((string)$_SESSION['_csrf_token'], $token);
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][$type] = $message;
    }

    public static function consumeFlashes(): array
    {
        $flashes = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return is_array($flashes) ? $flashes : [];
    }
}

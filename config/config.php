<?php
declare(strict_types=1);

/**
 * Potmum-PHP configuration loader.
 * Reads .env from project root (if present) and environment variables.
 */
$rootDir = dirname(__DIR__);
$envFile = $rootDir . '/.env';

if (is_file($envFile) && is_readable($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines !== false) {
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $eqPos));
            $val = trim(substr($trimmed, $eqPos + 1));
            if (
                (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
                (str_starts_with($val, "'") && str_ends_with($val, "'"))
            ) {
                $val = substr($val, 1, -1);
            }
            if ($key !== '' && getenv($key) === false) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
            }
        }
    }
}

$env = static function (string $key, mixed $default = ''): mixed {
    $v = getenv($key);
    if ($v === false) {
        return $_ENV[$key] ?? $default;
    }
    return $v;
};

$resolvePath = static function (string $path) use ($rootDir): string {
    if ($path === '') {
        return $rootDir;
    }
    if ($path[0] === '/' || preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
        return $path;
    }
    return $rootDir . '/' . ltrim($path, '/');
};

$colorsFile = __DIR__ . '/colors.json';
$colors = is_file($colorsFile) ? (json_decode((string)file_get_contents($colorsFile), true) ?: []) : [];
$themeName = (string)$env('COLOR_THEME', 'blue');
if (!isset($colors[$themeName])) {
    $themeName = 'blue';
}

return [
    'root_dir' => $rootDir,
    'public_dir' => $rootDir . '/public',
    'debug' => ((int)$env('APP_DEBUG', 0)) !== 0,
    'timezone' => (string)$env('APP_TIMEZONE', 'Asia/Tokyo'),
    'root_url' => rtrim((string)$env('ROOT_URL', ''), '/'),
    'base_path' => rtrim((string)$env('BASE_PATH', ''), '/'),

    'db' => [
        'driver' => strtolower((string)$env('DB_DRIVER', 'sqlite')),
        'sqlite_path' => $resolvePath((string)$env('DB_SQLITE_PATH', 'storage/db/potmum.sqlite')),
        'host' => (string)$env('DB_HOST', '127.0.0.1'),
        'port' => (string)$env('DB_PORT', '3306'),
        'database' => (string)$env('DB_DATABASE', 'potmum'),
        'username' => (string)$env('DB_USERNAME', 'potmum'),
        'password' => (string)$env('DB_PASSWORD', ''),
        'charset' => 'utf8mb4',
    ],

    'auth' => [
        'encryption_key' => (string)$env('AUTH_ENCRYPTION_KEY', ''),
        'file_path' => $resolvePath((string)$env('AUTH_FILE_PATH', 'storage/auth/users.enc')),
        'auto_login_from_basic_auth' => ((int)$env('AUTO_LOGIN_FROM_BASIC_AUTH', 0)) !== 0,
    ],

    'session' => [
        'save_path' => $resolvePath((string)$env('SESSION_SAVE_PATH', 'storage/sessions')),
        'instance_id' => (string)$env('APP_INSTANCE_ID', ''),
    ],

    'private_mode' => ((int)$env('PRIVATE_MODE', 1)) !== 0,
    'site_title' => (string)$env('SITE_TITLE', ''),
    'totp_mode' => (string)$env('TOTP_MODE', 'optional'),
    'totp_trust_days' => max(1, min(365, (int)$env('TOTP_TRUST_DAYS', 30))),
    'theme_name' => $themeName,
    'theme_colors' => $colors[$themeName] ?? ['#64b5f6', '#42a5f5', '#2196f3', '#1976d2'],
    'all_themes' => $colors,
    'use_redirector' => ((int)$env('USE_REDIRECTOR', 0)) !== 0,
    'global_alert' => (string)$env('GLOBAL_ALERT', ''),

    'uploads' => [
        'enabled' => ((int)$env('USE_ATTACHMENT_FILE', 1)) !== 0,
        'dir' => $rootDir . '/public/uploads/attachment_files',
        'url_prefix' => '/uploads/attachment_files',
        'avatars_dir' => $rootDir . '/public/uploads/avatars',
        'avatars_url_prefix' => '/uploads/avatars',
        'avatar_max_size_bytes' => max(1, (int)$env('MAX_AVATAR_SIZE_MB', 2)) * 1024 * 1024,
        'max_size_bytes' => max(1, (int)$env('MAX_UPLOAD_SIZE_MB', 10)) * 1024 * 1024,
        'allowed_extensions' => ['jpg', 'jpeg', 'gif', 'png', 'webp'],
        'allow_all_users_cleanup' => ((int)$env('ALLOW_ALL_USERS_IMAGE_CLEANUP', 1)) !== 0,
    ],
];

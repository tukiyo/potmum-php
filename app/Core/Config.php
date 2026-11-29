<?php
declare(strict_types=1);

namespace Potmum\Core;

class Config
{
    private static array $data = [];

    public static function load(string $configFile): void
    {
        self::$data = require $configFile;
        $tz = self::get('timezone', 'Asia/Tokyo');
        if ($tz !== '') {
            date_default_timezone_set($tz);
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $parts = explode('.', $key);
        $val = self::$data;
        foreach ($parts as $part) {
            if (!is_array($val) || !array_key_exists($part, $val)) {
                return $default;
            }
            $val = $val[$part];
        }
        return $val;
    }

    public static function all(): array
    {
        return self::$data;
    }

    public static function url(string $path = ''): string
    {
        $base = (string)self::get('base_path', '');
        $path = '/' . ltrim($path, '/');
        if ($path === '/') {
            return $base === '' ? '/' : $base . '/';
        }
        return $base . $path;
    }

    public static function fullUrl(string $path = ''): string
    {
        $root = (string)self::get('root_url', '');
        if ($root === '' && isset($_SERVER['HTTP_HOST'])) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $root = $scheme . '://' . $_SERVER['HTTP_HOST'];
        }
        return rtrim($root, '/') . self::url($path);
    }

    public static function isPrivateMode(): bool
    {
        $dbVal = \Potmum\Models\SiteSetting::get('private_mode');
        if ($dbVal !== null) {
            return ((int)$dbVal) !== 0;
        }
        return (bool)self::get('private_mode', true);
    }

    public static function siteTitle(): string
    {
        $dbVal = \Potmum\Models\SiteSetting::get('site_title');
        if ($dbVal !== null) {
            return trim($dbVal);
        }
        return trim((string)self::get('site_title', ''));
    }

    public static function useAttachmentFile(): bool
    {
        return (bool)self::get('uploads.enabled', true);
    }

    public static function useRedirector(): bool
    {
        return (bool)self::get('use_redirector', false);
    }

    public static function globalAlert(): string
    {
        $dbVal = \Potmum\Models\SiteSetting::get('global_alert');
        if ($dbVal !== null) {
            return $dbVal;
        }
        return (string)self::get('global_alert', '');
    }

    public static function themeName(): string
    {
        $allThemes = (array)self::get('all_themes', []);
        $dbVal = \Potmum\Models\SiteSetting::get('theme_name');
        if ($dbVal !== null && isset($allThemes[$dbVal])) {
            return $dbVal;
        }
        return (string)self::get('theme_name', 'blue');
    }

    public static function themeColors(): array
    {
        $allThemes = (array)self::get('all_themes', []);
        $name = self::themeName();
        if (isset($allThemes[$name])) {
            return (array)$allThemes[$name];
        }
        return (array)self::get('theme_colors', ['#64b5f6', '#42a5f5', '#2196f3', '#1976d2']);
    }

    /**
     * Site-wide 2FA (TOTP) policy: 'optional' | 'required' | 'disabled'
     */
    public static function totpMode(): string
    {
        $dbVal = \Potmum\Models\SiteSetting::get('totp_mode');
        $val = $dbVal !== null ? $dbVal : (string)self::get('totp_mode', 'optional');
        return in_array($val, ['optional', 'required', 'disabled'], true) ? $val : 'optional';
    }

    /**
     * Number of days to remember a trusted browser after 2FA verification (1..365).
     */
    public static function totpTrustDays(): int
    {
        $dbVal = \Potmum\Models\SiteSetting::get('totp_trust_days');
        $days = $dbVal !== null ? (int)$dbVal : (int)self::get('totp_trust_days', 30);
        return max(1, min(365, $days));
    }

    /**
     * Whether article comments (and comment preview) are enabled site-wide (default: OFF).
     */
    public static function commentsEnabled(): bool
    {
        $dbVal = \Potmum\Models\SiteSetting::get('comments_enabled');
        if ($dbVal !== null) {
            return ((int)$dbVal) === 1;
        }
        return false;
    }
}

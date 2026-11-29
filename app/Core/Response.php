<?php
declare(strict_types=1);

namespace Potmum\Core;

class Response
{
    public static function sendCommonSecurityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Resource-Policy: same-origin');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');

        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    public static function html(string $content, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
        self::sendCommonSecurityHeaders();
        // Block all external resource requests (zero outbound communication from browser)
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; font-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
        echo $content;
        exit;
    }

    public static function markdown(string $content, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: text/markdown; charset=UTF-8');
        self::sendCommonSecurityHeaders();
        echo $content;
        exit;
    }

    public static function json(mixed $data, int $status = 200, string $message = ''): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        self::sendCommonSecurityHeaders();
        echo json_encode([
            'meta' => [
                'status' => $status,
                'message' => $message,
            ],
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function noContent(): never
    {
        http_response_code(204);
        self::sendCommonSecurityHeaders();
        exit;
    }

    public static function redirect(string $location, int $status = 302): never
    {
        if (!str_starts_with($location, 'http://') && !str_starts_with($location, 'https://')) {
            $location = Config::url($location);
        }
        http_response_code($status);
        self::sendCommonSecurityHeaders();
        header('Location: ' . $location);
        exit;
    }
}

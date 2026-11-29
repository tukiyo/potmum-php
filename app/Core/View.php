<?php
declare(strict_types=1);

namespace Potmum\Core;

class View
{
    public static function render(string $template, array $vars = [], ?string $layout = 'layouts/application'): string
    {
        $content = self::partial($template, $vars);
        if ($layout === null) {
            return $content;
        }
        $vars['content'] = $content;
        return self::partial($layout, $vars);
    }

    public static function partial(string $template, array $vars = []): string
    {
        $viewsDir = (string)Config::get('root_dir') . '/app/Views';
        $file = $viewsDir . '/' . ltrim($template, '/') . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: {$template}");
        }

        extract($vars, EXTR_SKIP);
        ob_start();
        require $file;
        return (string)ob_get_clean();
    }

    public static function e(?string $str): string
    {
        return htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function formatDate(?string $datetime, string $format = 'Y/m/d', bool $withWeekday = true): string
    {
        if ($datetime === null || $datetime === '') {
            return '';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return $datetime;
        }
        $formatted = date($format, $ts);
        if ($withWeekday && $format === 'Y/m/d') {
            $weekdays = ['日', '月', '火', '水', '木', '金', '土'];
            $w = $weekdays[(int)date('w', $ts)] ?? '';
            return $formatted . " ({$w})";
        }
        return $formatted;
    }

    public static function formatDateTime(?string $datetime): string
    {
        if ($datetime === null || $datetime === '') {
            return '';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return $datetime;
        }
        $weekdays = ['日', '月', '火', '水', '木', '金', '土'];
        $w = $weekdays[(int)date('w', $ts)] ?? '';
        return date('Y/m/d', $ts) . " ({$w}) " . date('H:i', $ts);
    }

    public static function truncate(string $text, int $length = 64): string
    {
        $plain = trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '');
        if (mb_strlen($plain, 'UTF-8') <= $length) {
            return $plain;
        }
        return mb_substr($plain, 0, $length, 'UTF-8') . '…';
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }
}

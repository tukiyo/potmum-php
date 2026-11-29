#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from CLI.\n");
    exit(1);
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/Core/Autoloader.php';
\Potmum\Core\Autoloader::register($rootDir . '/app');

use Potmum\Core\Config;
use Potmum\Core\View;
use Potmum\Services\ImageOptimizer;

Config::load($rootDir . '/config/config.php');

$execute = false;
$includeAvatars = false;
$maxDim = 1920;
$quality = 82;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--execute') {
        $execute = true;
    } elseif ($arg === '--include-avatars') {
        $includeAvatars = true;
    } elseif (str_starts_with($arg, '--max-dim=')) {
        $maxDim = max(320, min(4096, (int)substr($arg, 10)));
    } elseif (str_starts_with($arg, '--quality=')) {
        $quality = max(40, min(95, (int)substr($arg, 10)));
    } elseif ($arg === '-h' || $arg === '--help') {
        echo <<<TXT
Potmum-PHP 既存アップロード画像 再圧縮CLI

使い方:
  php bin/compress_existing_images.php                           # ドライラン（削減見込みを確認）
  php bin/compress_existing_images.php --execute                 # 実際に再圧縮し記事/コメントURLを更新
  php bin/compress_existing_images.php --execute --include-avatars
  php bin/compress_existing_images.php --execute --max-dim=1600 --quality=80

TXT;
        exit(0);
    }
}

if (!ImageOptimizer::isAvailable()) {
    fwrite(STDERR, "[ERROR] PHP GD 拡張が有効になっていません。\n");
    exit(1);
}

$dryRun = !$execute;
echo '=== Potmum-PHP 既存画像再圧縮 (' . ($dryRun ? 'DRY-RUN' : 'EXECUTE') . ", max={$maxDim}px, quality={$quality}) ===\n";

$res = ImageOptimizer::recompressExistingAttachments(null, $maxDim, $quality, $dryRun);
echo "記事添付画像:\n";
echo "  処理対象: {$res['processed_count']} 件 / 再圧縮: {$res['compressed_count']} 件 / スキップ: {$res['skipped_count']} 件\n";
if ($res['compressed_count'] > 0) {
    echo '  容量変化: ' . View::formatBytes($res['before_bytes']) . ' -> ' . View::formatBytes($res['after_bytes'])
        . ' (削減: ' . View::formatBytes($res['saved_bytes']) . ")\n";
    if (!$dryRun) {
        echo "  URL自動更新: 記事履歴 {$res['updated_revisions']} 件 / コメント {$res['updated_comments']} 件\n";
    }
}

if ($includeAvatars) {
    $av = ImageOptimizer::recompressExistingAvatars(512, $quality, $dryRun);
    echo "プロフィール画像:\n";
    echo "  処理対象: {$av['processed_count']} 件 / 再圧縮: {$av['compressed_count']} 件 / スキップ: {$av['skipped_count']} 件\n";
    if ($av['compressed_count'] > 0) {
        echo '  容量変化: ' . View::formatBytes($av['before_bytes']) . ' -> ' . View::formatBytes($av['after_bytes'])
            . ' (削減: ' . View::formatBytes($av['saved_bytes']) . ")\n";
    }
}

if ($dryRun && $res['compressed_count'] > 0) {
    echo "\n※実際に再圧縮するには --execute を付けて実行してください。\n";
}

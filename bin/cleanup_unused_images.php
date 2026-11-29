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
use Potmum\Services\UnusedImageService;

Config::load($rootDir . '/config/config.php');

$doDelete = false;
$strictOnly = false;
$includeOrphans = false;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '-h' || $arg === '--help') {
        echo <<<TXT
Potmum-PHP 未使用画像チェック・削除 CLI

使い方:
  php bin/cleanup_unused_images.php [オプション]

オプション:
  (指定なし)        ドライラン（削除対象の一覧と削減可能容量のみ表示）
  --delete          未使用画像を実際に削除する（DBレコード + 実ファイル）
  --strict          過去リビジョンにも一切参照がない「完全未使用画像」のみを対象にする
  --include-orphans DB未登録の孤立ファイル（未使用のみ）も削除対象に含める

TXT;
        exit(0);
    }
    if ($arg === '--delete') {
        $doDelete = true;
    } elseif ($arg === '--strict') {
        $strictOnly = true;
    } elseif ($arg === '--include-orphans') {
        $includeOrphans = true;
    }
}

$analysis = UnusedImageService::analyze(null);
$summary = $analysis['summary'];

echo "=== アップロード画像解析結果 ===\n";
echo "総画像数 (DB):   {$summary['total_count']} 件 (" . View::formatBytes($summary['total_bytes']) . ")\n";
echo "使用中:          {$summary['used_count']} 件\n";
echo "未使用 (全体):   {$summary['unused_current_count']} 件 (" . View::formatBytes($summary['reclaimable_bytes']) . ")\n";
echo "  - 完全未使用:  {$summary['completely_unused_count']} 件\n";
echo "  - 過去履歴のみ: {$summary['past_revision_only_count']} 件\n";
echo "DB未登録ファイル: {$summary['orphan_count']} 件 (" . View::formatBytes($summary['orphan_bytes']) . ")\n\n";

$targets = [];
foreach ($analysis['items'] as $item) {
    if ($item['status'] === 'unused' || (!$strictOnly && $item['status'] === 'past_revision_only')) {
        $targets[] = $item;
    }
}

if (empty($targets)) {
    echo "削除対象の未使用画像（DB登録分）はありません。\n";
} else {
    echo "削除対象リスト (" . count($targets) . " 件):\n";
    foreach ($targets as $t) {
        echo sprintf(
            "  [ID:%d] %-48s %10s  [%s] by %s (%s)\n",
            $t['id'],
            $t['file'],
            View::formatBytes($t['size_bytes']),
            $t['status'],
            $t['user_name'],
            $t['created_at']
        );
    }
}

$orphanTargets = [];
if ($includeOrphans) {
    foreach ($analysis['orphans'] as $o) {
        if ($o['status'] === 'unused' || (!$strictOnly && $o['status'] === 'past_revision_only')) {
            $orphanTargets[] = $o['file'];
        }
    }
    if (!empty($orphanTargets)) {
        echo "\n削除対象のDB未登録ファイル (" . count($orphanTargets) . " 件):\n";
        foreach ($orphanTargets as $f) {
            echo "  - {$f}\n";
        }
    }
}

if (!$doDelete) {
    echo "\n[DRY-RUN] 削除は実行されていません。実際に削除するには --delete を付けて実行してください。\n";
    exit(0);
}

$res = UnusedImageService::deleteAllUnused(!$strictOnly, null);
echo "\n[OK] 未使用画像 {$res['deleted_count']} 件を削除しました（削減容量: " . View::formatBytes($res['freed_bytes']) . "）。\n";

if ($includeOrphans && !empty($orphanTargets)) {
    $ores = UnusedImageService::deleteOrphanFiles($orphanTargets, false);
    echo "[OK] DB未登録ファイル {$ores['deleted_count']} 件を削除しました（削減容量: " . View::formatBytes($ores['freed_bytes']) . "）。\n";
}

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
use Potmum\Services\SearchIndexService;

Config::load($rootDir . '/config/config.php');

$count = SearchIndexService::rebuildAll();
$fts = SearchIndexService::isFtsTrigramAvailable() ? '有効 (SQLite FTS5 trigram)' : '無効 (正規化テーブル検索)';
echo "[OK] {$count} 件の記事の日本語検索インデックスを再構築しました。\n";
echo "     FTS5 trigram: {$fts}\n";

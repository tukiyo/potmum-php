#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Potmum-Ruby -> Potmum-PHP Data Migration Tool
 *
 * Supports:
 *   1. Direct migration from PostgreSQL (--pg-url=... or --pg-dsn=... --pg-user=... --pg-pass=...)
 *   2. Migration from exported CSV directory (--from-csv=/path/to/export_dir)
 *
 * Also supports:
 *   - Copying uploaded images (--copy-uploads=/path/to/potmum-ruby/public/uploads/attachment_files)
 *   - Rewriting old image URLs in revisions.body and comments.body (--rewrite-image-url-from=... --rewrite-image-url-to=...)
 *   - Auto-registering migrated users into storage/auth/users.enc with initial passwords
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from CLI.\n");
    exit(1);
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/Core/Autoloader.php';
\Potmum\Core\Autoloader::register($rootDir . '/app');

use Potmum\Core\Config;
use Potmum\Core\Database;
use Potmum\Core\EncryptedAuthStore;

Config::load($rootDir . '/config/config.php');

function usage(): void
{
    echo <<<TXT
Potmum-Ruby -> Potmum-PHP データ移行ツール

使い方:
  [方法1] PostgreSQL から直接移行:
    php bin/migrate_from_ruby.php \\
      --pg-url="postgres://user:pass@host:5432/potmum_production" \\
      [--truncate] [--dry-run]

  [方法2] CSV エクスポートフォルダから移行:
    php bin/migrate_from_ruby.php \\
      --from-csv=/path/to/ruby_export_csv \\
      [--truncate] [--dry-run]

オプション:
  --pg-url=URL                 移行元 PostgreSQL 接続URL (postgres://...)
  --pg-dsn=DSN                 移行元 PDO DSN (例: pgsql:host=127.0.0.1;port=5432;dbname=potmum)
  --pg-user=USER               移行元 PostgreSQL ユーザー名
  --pg-pass=PASS               移行元 PostgreSQL パスワード
  --from-csv=DIR               CSVファイル群（users.csv, articles.csv 等）があるディレクトリ
  --truncate                   移行先テーブルを空にしてからインポートする
  --copy-uploads=DIR           移行元の attachment_files 画像ディレクトリを public/uploads/attachment_files/ へコピー
  --rewrite-image-url-from=STR revisions.body / comments.body 内の旧画像URLプレフィックスを置換
  --rewrite-image-url-to=STR   置換先URLプレフィックス（デフォルト: /uploads/attachment_files/）
  --admin-user=NAME            管理者権限を付与するユーザー名（カンマ区切りで複数指定可）
  --default-password=PASS      移行ユーザーの初期パスワード（未指定時はユーザーごとにランダム生成）
  --overwrite-auth             暗号化認証ファイルに既存ユーザーがある場合もパスワードを上書きする
  --password-report=FILE       生成した初期パスワード一覧をCSV出力するファイルパス
  --skip-auth                  暗号化認証ファイルへの自動登録を行わない
  --dry-run                    実際の書き込みを行わずに件数と変換内容を確認する

TXT;
}

$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '-h' || $arg === '--help') {
        usage();
        exit(0);
    }
    if (str_starts_with($arg, '--')) {
        $eq = strpos($arg, '=');
        if ($eq !== false) {
            $opts[substr($arg, 2, $eq - 2)] = substr($arg, $eq + 1);
        } else {
            $opts[substr($arg, 2)] = true;
        }
    }
}

$fromCsv = isset($opts['from-csv']) && is_string($opts['from-csv']) ? rtrim($opts['from-csv'], '/') : null;
$pgUrl = isset($opts['pg-url']) && is_string($opts['pg-url']) ? $opts['pg-url'] : null;
$pgDsn = isset($opts['pg-dsn']) && is_string($opts['pg-dsn']) ? $opts['pg-dsn'] : null;
$dryRun = !empty($opts['dry-run']);
$truncate = !empty($opts['truncate']);
$rewriteFrom = isset($opts['rewrite-image-url-from']) && is_string($opts['rewrite-image-url-from']) ? $opts['rewrite-image-url-from'] : '';
$rewriteTo = isset($opts['rewrite-image-url-to']) && is_string($opts['rewrite-image-url-to']) ? $opts['rewrite-image-url-to'] : '/uploads/attachment_files/';
$copyUploads = isset($opts['copy-uploads']) && is_string($opts['copy-uploads']) ? rtrim($opts['copy-uploads'], '/') : null;
$adminUsers = isset($opts['admin-user']) && is_string($opts['admin-user'])
    ? array_map('trim', explode(',', $opts['admin-user']))
    : [];
$defaultPassword = isset($opts['default-password']) && is_string($opts['default-password']) ? $opts['default-password'] : null;
$overwriteAuth = !empty($opts['overwrite-auth']);
$skipAuth = !empty($opts['skip-auth']);
$passwordReport = isset($opts['password-report']) && is_string($opts['password-report']) ? $opts['password-report'] : null;

if ($fromCsv === null && $pgUrl === null && $pgDsn === null) {
    fwrite(STDERR, "[ERROR] --pg-url / --pg-dsn または --from-csv のいずれかを指定してください。\n\n");
    usage();
    exit(1);
}

$tables = [
    'users' => ['id', 'name', 'email', 'stock_count', 'like_count', 'created_at', 'updated_at'],
    'articles' => ['id', 'user_id', 'title', 'newest_revision_id', 'view_count', 'stock_count', 'comment_count', 'like_count', 'publish_type', 'published_at', 'created_at', 'updated_at'],
    'revisions' => ['id', 'article_id', 'user_id', 'title', 'tags_text', 'body', 'note', 'revision_type', 'published_at', 'created_at', 'updated_at'],
    'tags' => ['id', 'name', 'content', 'article_count', 'is_menu', 'key', 'created_at', 'updated_at'],
    'link_article_tags' => ['id', 'article_id', 'tag_id', 'created_at', 'updated_at'],
    'comments' => ['id', 'article_id', 'user_id', 'body', 'key', 'created_at', 'updated_at'],
    'stocks' => ['id', 'article_id', 'user_id', 'created_at', 'updated_at'],
    'likes' => ['id', 'target_type', 'target_id', 'user_id', 'created_at', 'updated_at'],
    'attachment_files' => ['id', 'user_id', 'file', 'created_at', 'updated_at'],
];

// Load source rows either from PostgreSQL or CSV files
$sourceData = [];

if ($fromCsv !== null) {
    if (!is_dir($fromCsv)) {
        fwrite(STDERR, "[ERROR] CSVディレクトリが見つかりません: {$fromCsv}\n");
        exit(1);
    }
    echo "[INFO] CSVディレクトリから読み込み中: {$fromCsv}\n";
    foreach ($tables as $table => $cols) {
        $file = "{$fromCsv}/{$table}.csv";
        if (!is_file($file)) {
            echo "  [SKIP] {$table}.csv が存在しないためスキップ\n";
            $sourceData[$table] = [];
            continue;
        }
        $fp = fopen($file, 'r');
        if ($fp === false) {
            fwrite(STDERR, "[ERROR] ファイルを開けません: {$file}\n");
            exit(1);
        }
        $header = fgetcsv($fp, 0, ',', '"', '');
        if ($header === false) {
            $sourceData[$table] = [];
            fclose($fp);
            continue;
        }
        // Strip UTF-8 BOM if present
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
        $rows = [];
        while (($line = fgetcsv($fp, 0, ',', '"', '')) !== false) {
            if (count($line) === 1 && $line[0] === null) {
                continue;
            }
            $assoc = [];
            foreach ($header as $idx => $colName) {
                $val = $line[$idx] ?? null;
                if ($val === '\\N' || $val === 'NULL') {
                    $val = null;
                }
                $assoc[$colName] = $val;
            }
            $rows[] = $assoc;
        }
        fclose($fp);
        $sourceData[$table] = $rows;
        echo "  [READ] {$table}: " . count($rows) . " 件\n";
    }
} else {
    $dsn = $pgDsn;
    $pgUser = isset($opts['pg-user']) && is_string($opts['pg-user']) ? $opts['pg-user'] : '';
    $pgPass = isset($opts['pg-pass']) && is_string($opts['pg-pass']) ? $opts['pg-pass'] : '';

    if ($pgUrl !== null) {
        $parsed = parse_url($pgUrl);
        if ($parsed === false || empty($parsed['host']) || empty($parsed['path'])) {
            fwrite(STDERR, "[ERROR] --pg-url の形式が不正です。\n");
            exit(1);
        }
        $host = $parsed['host'];
        $port = $parsed['port'] ?? 5432;
        $db = ltrim($parsed['path'], '/');
        $dsn = "pgsql:host={$host};port={$port};dbname={$db}";
        $pgUser = rawurldecode((string)($parsed['user'] ?? $pgUser));
        $pgPass = rawurldecode((string)($parsed['pass'] ?? $pgPass));
    }

    echo "[INFO] 移行元 PostgreSQL に接続中...\n";
    try {
        $srcPdo = new PDO((string)$dsn, $pgUser, $pgPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (\Throwable $e) {
        fwrite(STDERR, "[ERROR] 移行元 PostgreSQL 接続失敗: {$e->getMessage()}\n");
        exit(1);
    }

    foreach ($tables as $table => $cols) {
        try {
            $stmt = $srcPdo->query("SELECT * FROM \"{$table}\"");
            $rows = $stmt->fetchAll();
            $sourceData[$table] = $rows;
            echo "  [READ] {$table}: " . count($rows) . " 件\n";
        } catch (\Throwable $e) {
            echo "  [WARN] {$table} の読み込みをスキップ ({$e->getMessage()})\n";
            $sourceData[$table] = [];
        }
    }
}

function normalizeTimestamp(?string $val, bool $nullable = false): ?string
{
    if ($val === null || trim($val) === '') {
        return $nullable ? null : Database::now();
    }
    // Strip PostgreSQL fractional seconds / timezone offset cleanly
    $ts = strtotime($val);
    if ($ts !== false) {
        return date('Y-m-d H:i:s', $ts);
    }
    return substr($val, 0, 19);
}

function normalizeBool(mixed $val): bool
{
    if (is_bool($val)) {
        return $val;
    }
    $s = strtolower(trim((string)$val));
    return in_array($s, ['1', 't', 'true', 'yes', 'on'], true);
}

if ($dryRun) {
    echo "\n[DRY-RUN] 書き込みはスキップしました。実際の移行を行うには --dry-run を外して再実行してください。\n";
    exit(0);
}

// Initialize target database schema if needed
echo "\n[INFO] 移行先データベース (" . Database::driver() . ") を準備中...\n";
Database::initSchema();
$destPdo = Database::connection();
$destDriver = Database::driver();

if ($destDriver === 'mysql') {
    $destPdo->exec('SET FOREIGN_KEY_CHECKS = 0');
}

Database::transaction(static function (PDO $pdo) use ($tables, $sourceData, $truncate, $rewriteFrom, $rewriteTo, $destDriver): void {
    if ($truncate) {
        echo "[INFO] 既存テーブルをクリア中 (--truncate)...\n";
        foreach (array_reverse(array_keys($tables)) as $table) {
            $pdo->exec("DELETE FROM {$table}");
        }
    }

    foreach ($tables as $table => $cols) {
        $rows = $sourceData[$table] ?? [];
        if (empty($rows)) {
            echo "  [WRITE] {$table}: 0 件\n";
            continue;
        }

        $quotedCols = array_map(static fn(string $c): string => Database::quoteIdent($c), $cols);
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $colList = implode(', ', $quotedCols);

        $insertPrefix = match ($destDriver) {
            'sqlite' => 'INSERT OR REPLACE INTO',
            'mysql' => 'REPLACE INTO',
            default => 'INSERT INTO',
        };
        $suffix = $destDriver === 'pgsql' ? ' ON CONFLICT DO NOTHING' : '';
        $sql = "{$insertPrefix} {$table} ({$colList}) VALUES ({$placeholders}){$suffix}";
        $stmt = $pdo->prepare($sql);

        $count = 0;
        foreach ($rows as $row) {
            $values = [];
            foreach ($cols as $col) {
                $val = $row[$col] ?? null;

                if (in_array($col, ['created_at', 'updated_at'], true)) {
                    $val = normalizeTimestamp($val !== null ? (string)$val : null, false);
                } elseif ($col === 'published_at') {
                    $val = normalizeTimestamp($val !== null ? (string)$val : null, true);
                } elseif ($table === 'tags' && $col === 'is_menu') {
                    $val = Database::boolValue(normalizeBool($val));
                } elseif ($table === 'attachment_files' && $col === 'file') {
                    $val = $val !== null ? basename((string)$val) : null;
                } elseif (in_array($col, ['stock_count', 'like_count', 'view_count', 'comment_count', 'article_count', 'publish_type', 'revision_type', 'token_type', 'permit_type'], true)) {
                    $val = ($val === null || $val === '') ? 0 : (int)$val;
                } elseif (in_array($col, ['user_id', 'newest_revision_id', 'tag_id'], true)) {
                    $val = ($val === null || $val === '') ? null : (int)$val;
                } elseif ($col === 'id' && $table !== 'articles') {
                    $val = (int)$val;
                } elseif ($col === 'key' && ($val === null || $val === '')) {
                    $val = Database::uuid();
                } elseif ($col === 'body' && $rewriteFrom !== '' && is_string($val)) {
                    $val = str_replace($rewriteFrom, $rewriteTo, $val);
                }

                $values[] = $val;
            }
            $stmt->execute($values);
            $count++;
        }
        echo "  [WRITE] {$table}: {$count} 件\n";
    }

    // Reset PostgreSQL sequences so subsequent INSERTs won't collide
    if ($destDriver === 'pgsql') {
        $seqTables = ['users', 'revisions', 'tags', 'link_article_tags', 'comments', 'stocks', 'likes', 'attachment_files'];
        foreach ($seqTables as $st) {
            $pdo->exec("SELECT setval(pg_get_serial_sequence('{$st}', 'id'), COALESCE((SELECT MAX(id) FROM {$st}), 1), true)");
        }
        echo "[OK] PostgreSQL シーケンスを再同期しました。\n";
    }
});

if ($destDriver === 'mysql') {
    $destPdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

// Rebuild Japanese full-text search index (FTS5 trigram + normalized index)
echo "\n[INFO] 日本語検索インデックスを構築中...\n";
$indexedCount = \Potmum\Services\SearchIndexService::rebuildAll();
$ftsLabel = \Potmum\Services\SearchIndexService::isFtsTrigramAvailable() ? 'SQLite FTS5 trigram + 正規化インデックス' : '正規化インデックス';
echo "  [OK] {$indexedCount} 件の記事をインデックス化しました ({$ftsLabel})。\n";

// Copy uploaded image files if --copy-uploads is provided
if ($copyUploads !== null) {
    echo "\n[INFO] アップロード画像をコピー中: {$copyUploads}\n";
    if (!is_dir($copyUploads)) {
        echo "  [WARN] コピー元ディレクトリが存在しません: {$copyUploads}\n";
    } else {
        $destUploadDir = rtrim((string)Config::get('uploads.dir'), '/');
        if (!is_dir($destUploadDir)) {
            mkdir($destUploadDir, 0755, true);
        }
        $copied = 0;
        $entries = scandir($copyUploads) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            $srcFile = $copyUploads . '/' . $entry;
            if (!is_file($srcFile)) {
                continue;
            }
            $dstFile = $destUploadDir . '/' . $entry;
            if (copy($srcFile, $dstFile)) {
                @chmod($dstFile, 0644);
                $copied++;
            }
        }
        echo "  [OK] {$copied} 件の画像ファイルを {$destUploadDir} へコピーしました。\n";
    }
}

// Sync migrated users to encrypted credential file
if (!$skipAuth && !empty($sourceData['users'])) {
    echo "\n[INFO] 移行ユーザーを暗号化認証ファイルに登録中...\n";
    $store = new EncryptedAuthStore();
    $existingAuth = $store->loadUsers();
    $createdReport = [];

    foreach ($sourceData['users'] as $u) {
        $name = trim((string)($u['name'] ?? ''));
        $email = trim((string)($u['email'] ?? ''));
        if ($name === '') {
            continue;
        }
        if (isset($existingAuth[$name]) && !$overwriteAuth) {
            echo "  [SKIP] {$name} (既に認証ファイルに登録済み)\n";
            continue;
        }
        $pw = $defaultPassword ?? bin2hex(random_bytes(8));
        $role = in_array($name, $adminUsers, true) ? 'admin' : 'user';
        try {
            $store->upsertUser($name, $pw, $role, $email);
            $createdReport[] = [$name, $pw, $role, $email];
            echo "  [AUTH] {$name} (role: {$role}) -> 初期パスワード: {$pw}\n";
        } catch (\Throwable $e) {
            echo "  [WARN] {$name} の認証登録をスキップ: {$e->getMessage()}\n";
        }
    }

    if ($passwordReport !== null && !empty($createdReport)) {
        $fp = fopen($passwordReport, 'w');
        if ($fp !== false) {
            fputcsv($fp, ['username', 'initial_password', 'role', 'email']);
            foreach ($createdReport as $line) {
                fputcsv($fp, $line);
            }
            fclose($fp);
            @chmod($passwordReport, 0600);
            echo "[OK] 初期パスワード一覧を保存しました: {$passwordReport}\n";
            echo "     ※配布後は必ずこのCSVファイルを削除してください。\n";
        }
    }
}

echo "\n=== データ移行が完了しました！ ===\n";

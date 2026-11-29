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
use Potmum\Core\Database;
use Potmum\Core\EncryptedAuthStore;
use Potmum\Models\User;

function promptMaskedPassword(string $label): string
{
    echo $label;
    $isTty = function_exists('stream_isatty') ? @stream_isatty(STDIN) : false;
    if ($isTty && DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec')) {
        $saved = trim((string)@shell_exec('stty -g < /dev/tty 2>/dev/null'));
        if ($saved !== '') {
            @shell_exec('stty -icanon -echo < /dev/tty 2>/dev/null');
            $buf = [];
            try {
                while (true) {
                    $ch = fgetc(STDIN);
                    if ($ch === false || $ch === "\n" || $ch === "\r") {
                        break;
                    }
                    $ord = ord($ch);
                    if ($ord === 3) { // Ctrl+C
                        echo "\n";
                        exit(130);
                    }
                    if ($ord === 127 || $ord === 8) { // Backspace
                        if (!empty($buf)) {
                            array_pop($buf);
                            echo "\x08 \x08";
                        }
                        continue;
                    }
                    if ($ord < 32) {
                        continue;
                    }
                    $buf[] = $ch;
                    echo '*';
                }
            } finally {
                @shell_exec('stty ' . escapeshellarg($saved) . ' < /dev/tty 2>/dev/null');
            }
            echo "\n";
            return implode('', $buf);
        }
    }
    return rtrim((string)fgets(STDIN), "\r\n");
}

echo "=== Potmum-PHP 初期セットアップ ===\n\n";

$envPath = $rootDir . '/.env';
$envExamplePath = $rootDir . '/.env.example';

if (!is_file($envPath)) {
    if (!is_file($envExamplePath)) {
        fwrite(STDERR, ".env.example が見つかりません。\n");
        exit(1);
    }
    $content = (string)file_get_contents($envExamplePath);
    $key = bin2hex(random_bytes(32));
    $content = str_replace('CHANGE_ME_TO_64_HEX_CHARS_RANDOM_KEY', $key, $content);
    file_put_contents($envPath, $content);
    @chmod($envPath, 0600);
    echo "[OK] .env を生成しました（AUTH_ENCRYPTION_KEY 自動生成済み）。\n";
} else {
    echo "[INFO] 既存の .env を使用します。\n";
}

Config::load($rootDir . '/config/config.php');

// Ensure writable directories
$dirs = [
    $rootDir . '/storage/auth',
    $rootDir . '/storage/db',
    $rootDir . '/storage/sessions',
    (string)Config::get('uploads.dir'),
    (string)Config::get('uploads.avatars_dir'),
];
foreach ($dirs as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}
@chmod($rootDir . '/storage/sessions', 0700);

// Initialize database schema
$driver = Database::driver();
echo "[INFO] データベース初期化中 (driver: {$driver})...\n";
try {
    Database::initSchema();
    echo "[OK] データベーステーブルを初期化しました。\n";
} catch (\Throwable $e) {
    fwrite(STDERR, "[ERROR] DB初期化に失敗しました: {$e->getMessage()}\n");
    exit(1);
}

// Check / initialize encrypted auth file
try {
    $store = new EncryptedAuthStore();
    $existingUsers = $store->loadUsers();
    if (count($existingUsers) === 0) {
        $adminName = 'admin';
        $adminPass = '';

        // Parse optional CLI flags: --admin-user=xxx --admin-pass=yyy --non-interactive
        $nonInteractive = false;
        foreach (array_slice($argv, 1) as $arg) {
            if ($arg === '--non-interactive') {
                $nonInteractive = true;
            } elseif (str_starts_with($arg, '--admin-user=')) {
                $adminName = substr($arg, 13);
            } elseif (str_starts_with($arg, '--admin-pass=')) {
                $adminPass = substr($arg, 13);
            }
        }

        if (!$nonInteractive && $adminPass === '') {
            echo "\n初期管理者ユーザーを暗号化認証ファイルに登録します。\n";
            echo "管理者ユーザー名 [admin]: ";
            $inName = trim((string)fgets(STDIN));
            if ($inName !== '') {
                $adminName = $inName;
            }
            $adminPass = trim(promptMaskedPassword("管理者パスワード（空欄で自動生成・入力は * でマスクされます）: "));
        }

        $generated = false;
        if ($adminPass === '') {
            $adminPass = bin2hex(random_bytes(8));
            $generated = true;
        }

        $store->upsertUser($adminName, $adminPass, 'admin');
        User::findOrCreateByName($adminName);

        echo "[OK] 初期管理者ユーザーを作成しました。\n";
        echo "  ユーザー名: {$adminName}\n";
        if ($generated) {
            echo "  自動生成パスワード: {$adminPass}\n";
            echo "  ※ログイン後、「設定 > パスワード変更」から変更してください。\n";
        }
        echo "  暗号化認証ファイル: {$store->getFilePath()}\n";
    } else {
        echo "[INFO] 暗号化認証ファイルには既に " . count($existingUsers) . " 名のユーザーが登録されています。\n";
    }
} catch (\Throwable $e) {
    fwrite(STDERR, "[ERROR] 暗号化認証ファイルの初期化に失敗しました: {$e->getMessage()}\n");
    exit(1);
}

echo "\nセットアップが完了しました！\n\n";
echo "■ ローカルですぐに動作確認する場合:\n";
echo "  php -S 127.0.0.1:8080 -t public bin/dev_router.php\n";
echo "  ※起動後、ブラウザで http://127.0.0.1:8080 を開いてください。\n\n";
echo "■ 本番サーバー (Apache / レンタルサーバー) で運用する場合:\n";
echo "  1. Apache の DocumentRoot を " . $rootDir . "/public に設定してください（変更できない場合はフォルダごと配置可）。\n";
echo "  2. .htaccess は初期状態で「全拒否」になっています。許可IPを登録してください:\n";
echo "     php bin/manage_htaccess.php add <許可するIPまたはCIDR>\n";
echo "     （ログイン後は「設定 > セキュリティ」画面からも編集できます）\n";
echo "  3. potmum-ruby から過去データを移行する場合は MIGRATION.md を参照してください。\n";

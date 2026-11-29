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
use Potmum\Core\EncryptedAuthStore;
use Potmum\Models\User;

Config::load($rootDir . '/config/config.php');

function printUsage(): void
{
    echo <<<TXT
Potmum-PHP 暗号化認証ファイル ユーザー管理CLI

使い方:
  php bin/manage_users.php list
  php bin/manage_users.php add <username> [--password=<pw>] [--email=<email>] [--admin]
  php bin/manage_users.php passwd <username> [--password=<pw>]
  php bin/manage_users.php role <username> <admin|user>
  php bin/manage_users.php reset-2fa <username>
  php bin/manage_users.php delete <username>
  php bin/manage_users.php verify <username> <password>

説明:
  - ユーザー名とパスワードは AES-256-GCM で暗号化されたファイル (AUTH_FILE_PATH) に保存されます。
  - パスワード自体はさらに bcrypt (password_hash) でハッシュ化されます。
  - --password を省略した場合は対話プロンプトで入力できます。

TXT;
}

function promptPassword(string $label = 'パスワード: '): string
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

$cmd = $argv[1] ?? '';
if ($cmd === '' || $cmd === '-h' || $cmd === '--help') {
    printUsage();
    exit(0);
}

try {
    $store = new EncryptedAuthStore();
} catch (\Throwable $e) {
    fwrite(STDERR, "[ERROR] {$e->getMessage()}\n");
    exit(1);
}

$args = array_slice($argv, 2);
$opts = [];
$pos = [];
foreach ($args as $a) {
    if (str_starts_with($a, '--')) {
        $eq = strpos($a, '=');
        if ($eq !== false) {
            $opts[substr($a, 2, $eq - 2)] = substr($a, $eq + 1);
        } else {
            $opts[substr($a, 2)] = true;
        }
    } else {
        $pos[] = $a;
    }
}

try {
    switch ($cmd) {
        case 'list':
            $users = $store->listUsers();
            echo "認証ファイル: {$store->getFilePath()}\n";
            if (empty($users)) {
                echo "登録ユーザーはいません。\n";
                exit(0);
            }
            printf("%-18s %-8s %-6s %-26s %s\n", 'USERNAME', 'ROLE', '2FA', 'EMAIL', 'UPDATED_AT');
            echo str_repeat('-', 84) . "\n";
            foreach ($users as $u) {
                printf("%-18s %-8s %-6s %-26s %s\n", $u['name'], $u['role'], !empty($u['totp_enabled']) ? 'ON' : 'off', $u['email'], $u['updated_at']);
            }
            break;

        case 'add':
            $username = $pos[0] ?? '';
            if ($username === '') {
                fwrite(STDERR, "ユーザー名を指定してください。\n");
                exit(1);
            }
            $password = isset($opts['password']) && is_string($opts['password'])
                ? $opts['password']
                : promptPassword("パスワード ({$username}): ");
            $email = isset($opts['email']) && is_string($opts['email']) ? $opts['email'] : '';
            $role = !empty($opts['admin']) ? 'admin' : 'user';

            $store->upsertUser($username, $password, $role, $email);
            try {
                User::findOrCreateByName($username, $email);
            } catch (\Throwable) {
                // DB may not be initialized yet; login will auto-create DB row
            }
            echo "[OK] ユーザー '{$username}' (role: {$role}) を暗号化認証ファイルに登録しました。\n";
            break;

        case 'passwd':
            $username = $pos[0] ?? '';
            if ($username === '') {
                fwrite(STDERR, "ユーザー名を指定してください。\n");
                exit(1);
            }
            $password = isset($opts['password']) && is_string($opts['password'])
                ? $opts['password']
                : promptPassword("新しいパスワード ({$username}): ");
            $store->updatePassword($username, $password);
            echo "[OK] ユーザー '{$username}' のパスワードを更新しました。\n";
            break;

        case 'role':
            $username = $pos[0] ?? '';
            $role = $pos[1] ?? '';
            if ($username === '' || $role === '') {
                fwrite(STDERR, "使い方: php bin/manage_users.php role <username> <admin|user>\n");
                exit(1);
            }
            $store->updateRole($username, $role);
            echo "[OK] ユーザー '{$username}' の権限を '{$role}' に変更しました。\n";
            break;

        case 'reset-2fa':
            $username = $pos[0] ?? '';
            if ($username === '') {
                fwrite(STDERR, "使い方: php bin/manage_users.php reset-2fa <username>\n");
                exit(1);
            }
            $store->disableTotp($username);
            try {
                $dbUser = User::findByName($username);
                if ($dbUser !== null) {
                    \Potmum\Models\TrustedDevice::revokeAllForUser((int)$dbUser['id']);
                }
            } catch (\Throwable) {
                // Ignore if DB is not initialized
            }
            echo "[OK] ユーザー '{$username}' の2要素認証をリセットしました。\n";
            break;

        case 'delete':
            $username = $pos[0] ?? '';
            if ($username === '') {
                fwrite(STDERR, "ユーザー名を指定してください。\n");
                exit(1);
            }
            if ($store->deleteUser($username)) {
                echo "[OK] ユーザー '{$username}' を暗号化認証ファイルから削除しました。\n";
            } else {
                echo "[WARN] ユーザー '{$username}' は見つかりませんでした。\n";
            }
            break;

        case 'verify':
            $username = $pos[0] ?? '';
            $password = $pos[1] ?? '';
            $res = $store->verify($username, $password);
            if ($res !== null) {
                echo "[OK] 認証成功: {$res['name']} (role: {$res['role']})\n";
                exit(0);
            }
            echo "[NG] 認証失敗\n";
            exit(1);

        default:
            fwrite(STDERR, "不明なコマンドです: {$cmd}\n");
            printUsage();
            exit(1);
    }
} catch (\Throwable $e) {
    fwrite(STDERR, "[ERROR] {$e->getMessage()}\n");
    exit(1);
}

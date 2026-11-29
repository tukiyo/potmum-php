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
use Potmum\Services\HtaccessManager;

Config::load($rootDir . '/config/config.php');

function printUsage(): void
{
    echo <<<TXT
Potmum-PHP .htaccess IPホワイトリスト管理 CLI

使い方:
  php bin/manage_htaccess.php list
  php bin/manage_htaccess.php add <IPまたはCIDR> [--note="メモ"]
  php bin/manage_htaccess.php remove <IPまたはCIDR>
  php bin/manage_htaccess.php deny-all
  php bin/manage_htaccess.php basic-auth <on|off> [--htpasswd=/path/to/.htpasswd]

説明:
  - 初期値は「全拒否 (Require all denied)」です。
  - add で許可IPを登録すると public/.htaccess とルート .htaccess が即時更新されます。
  - IP変更などで管理画面にアクセスできなくなった際の緊急復旧にも利用できます。

TXT;
}

$cmd = $argv[1] ?? '';
if ($cmd === '' || $cmd === '-h' || $cmd === '--help') {
    printUsage();
    exit(0);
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

$cfg = HtaccessManager::loadConfig();

switch ($cmd) {
    case 'list':
        $entries = $cfg['entries'];
        echo '状態: ' . (empty($entries) ? '全拒否 (Require all denied)' : count($entries) . ' 件許可（ホワイトリスト稼働中）') . "\n";
        echo 'Basic認証併用: ' . ($cfg['basic_auth_enabled'] ? 'ON (' . $cfg['htpasswd_path'] . ')' : 'OFF') . "\n\n";
        foreach ($entries as $e) {
            echo '  - ' . $e['ip'] . ($e['note'] !== '' ? '  # ' . $e['note'] : '') . "\n";
        }
        break;

    case 'add':
        $ip = trim((string)($pos[0] ?? ''));
        $note = isset($opts['note']) && is_string($opts['note']) ? trim($opts['note']) : '';
        if ($ip === '' || !HtaccessManager::isValidIpOrCidr($ip)) {
            fwrite(STDERR, "[ERROR] 有効なIPアドレスまたはCIDRを指定してください（例: 203.0.113.10 / 192.168.1.0/24）。\n");
            exit(1);
        }
        $line = $note !== '' ? "{$ip} # {$note}" : $ip;
        $newRaw = trim($cfg['raw_text']) !== '' ? ($cfg['raw_text'] . "\n" . $line) : $line;
        $res = HtaccessManager::saveAndApply($newRaw, $cfg['basic_auth_enabled'], $cfg['htpasswd_path'], $cfg['sync_root']);
        if (!$res['ok']) {
            fwrite(STDERR, "[ERROR] " . implode("\n", $res['errors']) . "\n");
            exit(1);
        }
        echo "[OK] 許可IP '{$ip}' を追加し、.htaccess を更新しました。\n";
        break;

    case 'remove':
        $ip = strtolower(trim((string)($pos[0] ?? '')));
        if ($ip === '') {
            fwrite(STDERR, "[ERROR] 削除するIPアドレスを指定してください。\n");
            exit(1);
        }
        $filtered = array_values(array_filter(
            $cfg['entries'],
            static fn(array $e): bool => strtolower($e['ip']) !== $ip
        ));
        $newRaw = HtaccessManager::entriesToText($filtered);
        $res = HtaccessManager::saveAndApply($newRaw, $cfg['basic_auth_enabled'], $cfg['htpasswd_path'], $cfg['sync_root']);
        if (!$res['ok']) {
            fwrite(STDERR, "[ERROR] " . implode("\n", $res['errors']) . "\n");
            exit(1);
        }
        echo "[OK] '{$ip}' を削除しました（残り許可IP: " . count($filtered) . " 件）。\n";
        break;

    case 'deny-all':
        $res = HtaccessManager::saveAndApply('', $cfg['basic_auth_enabled'], $cfg['htpasswd_path'], $cfg['sync_root']);
        if (!$res['ok']) {
            fwrite(STDERR, "[ERROR] " . implode("\n", $res['errors']) . "\n");
            exit(1);
        }
        echo "[OK] .htaccess を初期状態「全拒否 (Require all denied)」へ戻しました。\n";
        break;

    case 'basic-auth':
        $mode = strtolower((string)($pos[0] ?? ''));
        if (!in_array($mode, ['on', 'off'], true)) {
            fwrite(STDERR, "使い方: php bin/manage_htaccess.php basic-auth <on|off> [--htpasswd=/path/to/.htpasswd]\n");
            exit(1);
        }
        $enabled = $mode === 'on';
        $htPath = isset($opts['htpasswd']) && is_string($opts['htpasswd']) ? $opts['htpasswd'] : $cfg['htpasswd_path'];
        $res = HtaccessManager::saveAndApply($cfg['raw_text'], $enabled, $htPath, $cfg['sync_root']);
        if (!$res['ok']) {
            fwrite(STDERR, "[ERROR] " . implode("\n", $res['errors']) . "\n");
            exit(1);
        }
        echo "[OK] Basic認証併用を " . strtoupper($mode) . " に更新しました。\n";
        foreach ($res['warnings'] as $w) {
            echo "[WARN] {$w}\n";
        }
        break;

    default:
        fwrite(STDERR, "不明なコマンドです: {$cmd}\n");
        printUsage();
        exit(1);
}

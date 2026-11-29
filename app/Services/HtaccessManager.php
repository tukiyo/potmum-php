<?php
declare(strict_types=1);

namespace Potmum\Services;

use Potmum\Core\Config;
use Potmum\Models\SiteSetting;
use RuntimeException;

/**
 * Manages the Apache .htaccess IP whitelist block safely.
 *
 * - Default policy: DENY ALL (Require all denied) when whitelist is empty.
 * - Whitelist mode: Allows ONLY validated IPv4 / IPv6 addresses and CIDRs.
 * - Optional Basic Auth integration (<RequireAll> + Require valid-user).
 * - Strict input validation prevents Apache directive injection and 500 errors.
 * - Atomic file writes with backup in storage/auth/.
 */
class HtaccessManager
{
    public const MARKER_BEGIN = '# BEGIN POTMUM_IP_WHITELIST';
    public const MARKER_END = '# END POTMUM_IP_WHITELIST';

    /**
     * Parse raw textarea lines (e.g. "203.0.113.10 # 本社") and validate every IP/CIDR strictly.
     *
     * @return array{ok:bool, entries:array<int, array{ip:string, note:string}>, errors:string[]}
     */
    public static function parseAndValidate(string $rawText): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $rawText) ?: [];
        $entries = [];
        $seen = [];
        $errors = [];

        foreach ($lines as $idx => $line) {
            $lineNo = $idx + 1;
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $ipPart = $trimmed;
            $note = '';
            $hashPos = strpos($trimmed, '#');
            if ($hashPos !== false) {
                $ipPart = trim(substr($trimmed, 0, $hashPos));
                $note = trim(substr($trimmed, $hashPos + 1));
            }
            // Strip any control characters from note
            $note = preg_replace('/[\x00-\x1F\x7F]/u', '', $note) ?? '';
            $note = mb_substr($note, 0, 80, 'UTF-8');

            if ($ipPart === '') {
                continue;
            }

            if (!self::isValidIpOrCidr($ipPart)) {
                $errors[] = "{$lineNo}行目: 「{$ipPart}」は有効なIPアドレスまたはCIDR形式ではありません（例: 203.0.113.10 / 192.168.1.0/24 / ::1）。";
                continue;
            }

            $normKey = strtolower($ipPart);
            if (isset($seen[$normKey])) {
                continue;
            }
            $seen[$normKey] = true;
            $entries[] = ['ip' => $ipPart, 'note' => $note];
        }

        return [
            'ok' => empty($errors),
            'entries' => $entries,
            'errors' => $errors,
        ];
    }

    public static function isValidIpOrCidr(string $value): bool
    {
        if (str_contains($value, '/')) {
            $parts = explode('/', $value, 2);
            if (count($parts) !== 2) {
                return false;
            }
            [$ip, $prefix] = $parts;
            if (!ctype_digit($prefix)) {
                return false;
            }
            $prefixInt = (int)$prefix;
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                return $prefixInt >= 0 && $prefixInt <= 32;
            }
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
                return $prefixInt >= 0 && $prefixInt <= 128;
            }
            return false;
        }
        return filter_var($value, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * Check whether a given client IP is allowed by a list of validated whitelist entries.
     *
     * @param array<int, array{ip:string, note:string}> $entries
     */
    public static function ipMatchesWhitelist(string $clientIp, array $entries): bool
    {
        $clientBin = @inet_pton($clientIp);
        if ($clientBin === false) {
            return false;
        }
        $clientLen = strlen($clientBin);

        foreach ($entries as $entry) {
            $rule = (string)$entry['ip'];
            if (str_contains($rule, '/')) {
                [$netIp, $prefixStr] = explode('/', $rule, 2);
                $netBin = @inet_pton($netIp);
                if ($netBin === false || strlen($netBin) !== $clientLen) {
                    continue;
                }
                $prefix = (int)$prefixStr;
                if (self::binaryPrefixMatch($clientBin, $netBin, $prefix)) {
                    return true;
                }
            } else {
                $ruleBin = @inet_pton($rule);
                if ($ruleBin !== false && $ruleBin === $clientBin) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function binaryPrefixMatch(string $binA, string $binB, int $prefixBits): bool
    {
        $fullBytes = intdiv($prefixBits, 8);
        $remBits = $prefixBits % 8;

        for ($i = 0; $i < $fullBytes; $i++) {
            if ($binA[$i] !== $binB[$i]) {
                return false;
            }
        }
        if ($remBits > 0) {
            $mask = (0xFF << (8 - $remBits)) & 0xFF;
            if ((ord($binA[$fullBytes]) & $mask) !== (ord($binB[$fullBytes]) & $mask)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Load current whitelist configuration (DB settings take priority; falls back to parsing public/.htaccess).
     *
     * @return array{
     *   entries: array<int, array{ip:string, note:string}>,
     *   raw_text: string,
     *   basic_auth_enabled: bool,
     *   htpasswd_path: string,
     *   sync_root: bool
     * }
     */
    public static function loadConfig(): array
    {
        $savedRaw = SiteSetting::get('htaccess_whitelist_raw');
        $basicEnabled = SiteSetting::get('htaccess_basic_auth_enabled', '0') === '1';
        $htpasswdPath = (string)SiteSetting::get('htaccess_htpasswd_path', '');
        $syncRoot = SiteSetting::get('htaccess_sync_root', '1') !== '0';

        if ($savedRaw === null) {
            // Read existing IPs from public/.htaccess if already edited manually
            $entries = self::extractEntriesFromFile(self::publicHtaccessPath());
            $savedRaw = self::entriesToText($entries);
        } else {
            $parsed = self::parseAndValidate($savedRaw);
            $entries = $parsed['entries'];
        }

        return [
            'entries' => $entries,
            'raw_text' => $savedRaw,
            'basic_auth_enabled' => $basicEnabled,
            'htpasswd_path' => $htpasswdPath,
            'sync_root' => $syncRoot,
        ];
    }

    /**
     * Save whitelist settings to DB and update .htaccess file(s) atomically.
     *
     * @return array{ok:bool, errors:string[], updated_files:string[], warnings:string[]}
     */
    public static function saveAndApply(
        string $rawText,
        bool $basicAuthEnabled,
        string $htpasswdPath,
        bool $syncRoot = true
    ): array {
        $parsed = self::parseAndValidate($rawText);
        $errors = $parsed['errors'];
        $warnings = [];

        $htpasswdPath = trim($htpasswdPath);
        if ($basicAuthEnabled) {
            if ($htpasswdPath === '') {
                $errors[] = 'Basic認証を有効にする場合は .htpasswd の絶対パスを指定してください。';
            } elseif (preg_match('/[\r\n"\'\x00-\x1F]/', $htpasswdPath)) {
                $errors[] = '.htpasswd パスに不正な文字が含まれています。';
            } elseif (!is_file($htpasswdPath)) {
                $warnings[] = "指定された .htpasswd ファイル（{$htpasswdPath}）が現在見つかりません。配置を確認してください。";
            }
        }

        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'updated_files' => [], 'warnings' => $warnings];
        }

        $entries = $parsed['entries'];
        $normalizedText = self::entriesToText($entries);
        $block = self::buildBlock($entries, $basicAuthEnabled, $htpasswdPath);

        $targets = [self::publicHtaccessPath()];
        if ($syncRoot) {
            $targets[] = self::rootHtaccessPath();
        }

        $updatedFiles = [];
        foreach ($targets as $filePath) {
            try {
                self::replaceBlockInFile($filePath, $block);
                $updatedFiles[] = $filePath;
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'updated_files' => $updatedFiles, 'warnings' => $warnings];
        }

        SiteSetting::setMany([
            'htaccess_whitelist_raw' => $normalizedText,
            'htaccess_basic_auth_enabled' => $basicAuthEnabled ? '1' : '0',
            'htaccess_htpasswd_path' => $htpasswdPath,
            'htaccess_sync_root' => $syncRoot ? '1' : '0',
        ]);

        return [
            'ok' => true,
            'errors' => [],
            'updated_files' => $updatedFiles,
            'warnings' => $warnings,
        ];
    }

    /**
     * Build the Apache .htaccess whitelist block.
     * Empty whitelist ALWAYS generates `Require all denied` (default deny-all).
     *
     * @param array<int, array{ip:string, note:string}> $entries
     */
    public static function buildBlock(array $entries, bool $basicAuthEnabled = false, string $htpasswdPath = ''): string
    {
        $lines = [self::MARKER_BEGIN];

        if (empty($entries)) {
            $lines[] = '# ホワイトリスト形式（初期値: 全拒否。管理画面またはCLIで許可IPを追加してください）';
            $lines[] = '<IfModule mod_authz_core.c>';
            $lines[] = '    Require all denied';
            $lines[] = '</IfModule>';
            $lines[] = '<IfModule !mod_authz_core.c>';
            $lines[] = '    Order allow,deny';
            $lines[] = '    Deny from all';
            $lines[] = '</IfModule>';
            $lines[] = self::MARKER_END;
            return implode("\n", $lines);
        }

        if ($basicAuthEnabled && $htpasswdPath !== '') {
            $lines[] = '# ホワイトリスト形式（許可IP かつ Basic認証の両方を必須・その他は全拒否）';
            $lines[] = 'AuthType Basic';
            $lines[] = 'AuthName "Potmum Restricted Area"';
            $lines[] = 'AuthUserFile ' . $htpasswdPath;
            $lines[] = '<IfModule mod_authz_core.c>';
            $lines[] = '    <RequireAll>';
            $lines[] = '        <RequireAny>';
            foreach ($entries as $e) {
                if ($e['note'] !== '') {
                    $lines[] = '            # ' . $e['note'];
                }
                $lines[] = '            Require ip ' . $e['ip'];
            }
            $lines[] = '        </RequireAny>';
            $lines[] = '        Require valid-user';
            $lines[] = '    </RequireAll>';
            $lines[] = '</IfModule>';
            $lines[] = '<IfModule !mod_authz_core.c>';
            $lines[] = '    Order Deny,Allow';
            $lines[] = '    Deny from all';
            foreach ($entries as $e) {
                $lines[] = '    Allow from ' . $e['ip'];
            }
            $lines[] = '    Require valid-user';
            $lines[] = '    Satisfy All';
            $lines[] = '</IfModule>';
        } else {
            $lines[] = '# ホワイトリスト形式（登録IPのみ許可・その他は全拒否）';
            $lines[] = '<IfModule mod_authz_core.c>';
            $lines[] = '    <RequireAny>';
            foreach ($entries as $e) {
                if ($e['note'] !== '') {
                    $lines[] = '        # ' . $e['note'];
                }
                $lines[] = '        Require ip ' . $e['ip'];
            }
            $lines[] = '    </RequireAny>';
            $lines[] = '</IfModule>';
            $lines[] = '<IfModule !mod_authz_core.c>';
            $lines[] = '    Order Deny,Allow';
            $lines[] = '    Deny from all';
            foreach ($entries as $e) {
                $lines[] = '    Allow from ' . $e['ip'];
            }
            $lines[] = '</IfModule>';
        }

        $lines[] = self::MARKER_END;
        return implode("\n", $lines);
    }

    public static function replaceBlockInFile(string $filePath, string $newBlock): void
    {
        if (!is_file($filePath)) {
            throw new RuntimeException(".htaccess ファイルが見つかりません: {$filePath}");
        }
        if (!is_writable($filePath) || !is_writable(dirname($filePath))) {
            throw new RuntimeException(".htaccess ファイルに書き込み権限がありません: {$filePath}");
        }

        $content = (string)file_get_contents($filePath);

        // Save backup copy in protected storage/auth/ directory
        $backupDir = rtrim((string)Config::get('root_dir'), '/') . '/storage/auth';
        if (is_dir($backupDir) && is_writable($backupDir)) {
            $bakName = (basename(dirname($filePath)) === 'public' ? 'public_' : 'root_') . 'htaccess.bak';
            @file_put_contents($backupDir . '/' . $bakName, $content);
            @chmod($backupDir . '/' . $bakName, 0600);
        }

        $pattern = '/' . preg_quote(self::MARKER_BEGIN, '/') . '.*?' . preg_quote(self::MARKER_END, '/') . '/s';
        if (preg_match($pattern, $content) === 1) {
            $updated = preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $newBlock), $content, 1);
            if ($updated === null) {
                throw new RuntimeException(".htaccess の書き換えに失敗しました: {$filePath}");
            }
        } else {
            $updated = $newBlock . "\n\n" . ltrim($content);
        }

        $tmpFile = dirname($filePath) . '/.htaccess.' . bin2hex(random_bytes(6)) . '.tmp';
        if (file_put_contents($tmpFile, $updated, LOCK_EX) === false) {
            throw new RuntimeException(".htaccess 一時ファイルの書き込みに失敗しました: {$filePath}");
        }
        @chmod($tmpFile, 0644);
        if (!rename($tmpFile, $filePath)) {
            @unlink($tmpFile);
            throw new RuntimeException(".htaccess の更新に失敗しました: {$filePath}");
        }
    }

    /**
     * Extract existing `Require ip ...` entries from the managed block of an .htaccess file.
     *
     * @return array<int, array{ip:string, note:string}>
     */
    public static function extractEntriesFromFile(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return [];
        }
        $content = (string)file_get_contents($filePath);
        $pattern = '/' . preg_quote(self::MARKER_BEGIN, '/') . '(.*?)' . preg_quote(self::MARKER_END, '/') . '/s';
        if (preg_match($pattern, $content, $m) !== 1) {
            return [];
        }

        $blockLines = preg_split('/\r\n|\r|\n/', $m[1]) ?: [];
        $entries = [];
        $pendingNote = '';
        foreach ($blockLines as $line) {
            $t = trim($line);
            if (preg_match('/^#\s*(.+)$/', $t, $cm)) {
                $cText = trim($cm[1]);
                if (!str_starts_with($cText, 'ホワイトリスト形式')) {
                    $pendingNote = $cText;
                }
            } elseif (preg_match('/^Require\s+ip\s+([^\s]+)$/i', $t, $im)) {
                $ip = trim($im[1]);
                if (self::isValidIpOrCidr($ip)) {
                    $entries[] = ['ip' => $ip, 'note' => $pendingNote];
                }
                $pendingNote = '';
            } else {
                $pendingNote = '';
            }
        }
        return $entries;
    }

    /**
     * @param array<int, array{ip:string, note:string}> $entries
     */
    public static function entriesToText(array $entries): string
    {
        $lines = [];
        foreach ($entries as $e) {
            $lines[] = $e['note'] !== '' ? ($e['ip'] . ' # ' . $e['note']) : $e['ip'];
        }
        return implode("\n", $lines);
    }

    public static function publicHtaccessPath(): string
    {
        return rtrim((string)Config::get('root_dir'), '/') . '/public/.htaccess';
    }

    public static function rootHtaccessPath(): string
    {
        return rtrim((string)Config::get('root_dir'), '/') . '/.htaccess';
    }
}

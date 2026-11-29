<?php
declare(strict_types=1);

namespace Potmum\Core;

use RuntimeException;

/**
 * AES-256-GCM encrypted user credential store.
 *
 * File format (JSON):
 * {
 *   "version": 1,
 *   "cipher": "aes-256-gcm",
 *   "iv": "<base64 12 bytes>",
 *   "tag": "<base64 16 bytes>",
 *   "payload": "<base64 encrypted json>"
 * }
 *
 * Decrypted payload (JSON):
 * {
 *   "users": {
 *     "<username>": {
 *       "password_hash": "<password_hash() output>",
 *       "email": "",
 *       "role": "admin|user",
 *       "updated_at": "2026-01-01T00:00:00+09:00"
 *     }
 *   }
 * }
 */
class EncryptedAuthStore
{
    private const CIPHER = 'aes-256-gcm';

    private string $filePath;
    private string $binaryKey;

    public function __construct(?string $filePath = null, ?string $encryptionKey = null)
    {
        $this->filePath = $filePath ?? (string)Config::get('auth.file_path');
        $rawKey = $encryptionKey ?? (string)Config::get('auth.encryption_key');

        if ($rawKey === '' || $rawKey === 'CHANGE_ME_TO_64_HEX_CHARS_RANDOM_KEY') {
            throw new RuntimeException(
                'AUTH_ENCRYPTION_KEY が設定されていません。.env に安全な暗号化キーを設定するか php bin/setup.php を実行してください。'
            );
        }

        if (!extension_loaded('openssl')) {
            throw new RuntimeException('PHP OpenSSL 拡張が必要です。');
        }

        // Derive exact 32-byte key for AES-256-GCM
        if (ctype_xdigit($rawKey) && strlen($rawKey) === 64) {
            $decoded = hex2bin($rawKey);
            $this->binaryKey = $decoded !== false ? $decoded : hash('sha256', $rawKey, true);
        } else {
            $this->binaryKey = hash('sha256', $rawKey, true);
        }
    }

    public function exists(): bool
    {
        return is_file($this->filePath);
    }

    public function getFilePath(): string
    {
        return $this->filePath;
    }

    /**
     * Load all users from the encrypted credential file.
     *
     * @return array<string, array{password_hash:string, email:string, role:string, updated_at:string}>
     */
    public function loadUsers(): array
    {
        if (!is_file($this->filePath)) {
            return [];
        }

        $raw = @file_get_contents($this->filePath);
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $envelope = json_decode($raw, true);
        if (!is_array($envelope) || empty($envelope['iv']) || empty($envelope['tag']) || empty($envelope['payload'])) {
            throw new RuntimeException('暗号化認証ファイルの形式が不正です。');
        }

        $iv = base64_decode((string)$envelope['iv'], true);
        $tag = base64_decode((string)$envelope['tag'], true);
        $ciphertext = base64_decode((string)$envelope['payload'], true);

        if ($iv === false || $tag === false || $ciphertext === false) {
            throw new RuntimeException('暗号化認証ファイルのデコードに失敗しました。');
        }

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->binaryKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            throw new RuntimeException('認証ファイルの復号に失敗しました。AUTH_ENCRYPTION_KEY を確認してください。');
        }

        $data = json_decode($plaintext, true);
        if (!is_array($data) || !isset($data['users']) || !is_array($data['users'])) {
            throw new RuntimeException('復号された認証データの構造が不正です。');
        }

        return $data['users'];
    }

    /**
     * Encrypt and atomically save all users to the credential file.
     */
    public function saveUsers(array $users): void
    {
        $dir = dirname($this->filePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $plaintext = json_encode(
            ['users' => $users],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        if ($plaintext === false) {
            throw new RuntimeException('認証データのJSONエンコードに失敗しました。');
        }

        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $this->binaryKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            16
        );

        if ($ciphertext === false || $tag === '') {
            throw new RuntimeException('認証データの暗号化に失敗しました。');
        }

        $envelope = json_encode([
            'version' => 1,
            'cipher' => self::CIPHER,
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'payload' => base64_encode($ciphertext),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";

        $lockFile = $this->filePath . '.lock';
        $lockFp = fopen($lockFile, 'c');
        if ($lockFp !== false) {
            flock($lockFp, LOCK_EX);
        }

        try {
            $tmpFile = $dir . '/.users.enc.' . bin2hex(random_bytes(8)) . '.tmp';
            if (file_put_contents($tmpFile, $envelope, LOCK_EX) === false) {
                throw new RuntimeException("認証ファイルの書き込みに失敗しました: {$tmpFile}");
            }
            @chmod($tmpFile, 0600);
            if (!rename($tmpFile, $this->filePath)) {
                @unlink($tmpFile);
                throw new RuntimeException("認証ファイルの保存に失敗しました: {$this->filePath}");
            }
            @chmod($this->filePath, 0600);
        } finally {
            if ($lockFp !== false) {
                flock($lockFp, LOCK_UN);
                fclose($lockFp);
            }
        }
    }

    /**
     * Authenticate username and password against the encrypted store.
     *
     * @return array{name:string, email:string, role:string}|null
     */
    public function verify(string $username, string $password): ?array
    {
        $username = trim($username);
        if ($username === '' || $password === '') {
            return null;
        }

        $users = $this->loadUsers();
        if (!isset($users[$username])) {
            // Mitigate timing attacks by running a dummy password_verify
            password_verify($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
            return null;
        }

        $entry = $users[$username];
        if (!password_verify($password, (string)($entry['password_hash'] ?? ''))) {
            return null;
        }

        return [
            'name' => $username,
            'email' => (string)($entry['email'] ?? ''),
            'role' => (string)($entry['role'] ?? 'user'),
            'totp_enabled' => !empty($entry['totp_enabled']) && !empty($entry['totp_secret']),
            'totp_secret' => !empty($entry['totp_enabled']) ? (string)($entry['totp_secret'] ?? '') : '',
        ];
    }

    public function getUser(string $username): ?array
    {
        $users = $this->loadUsers();
        if (!isset($users[$username])) {
            return null;
        }
        $entry = $users[$username];
        return [
            'name' => $username,
            'email' => (string)($entry['email'] ?? ''),
            'role' => (string)($entry['role'] ?? 'user'),
            'totp_enabled' => !empty($entry['totp_enabled']) && !empty($entry['totp_secret']),
            'updated_at' => (string)($entry['updated_at'] ?? ''),
        ];
    }

    public function isAdmin(string $username): bool
    {
        $user = $this->getUser($username);
        return $user !== null && $user['role'] === 'admin';
    }

    public function hasTotpEnabled(string $username): bool
    {
        $users = $this->loadUsers();
        if (!isset($users[$username])) {
            return false;
        }
        return !empty($users[$username]['totp_enabled']) && !empty($users[$username]['totp_secret']);
    }

    public function getTotpSecret(string $username): ?string
    {
        $users = $this->loadUsers();
        if (!isset($users[$username]) || empty($users[$username]['totp_enabled'])) {
            return null;
        }
        $secret = (string)($users[$username]['totp_secret'] ?? '');
        return $secret !== '' ? $secret : null;
    }

    public function enableTotp(string $username, string $secret): void
    {
        $users = $this->loadUsers();
        if (!isset($users[$username])) {
            throw new RuntimeException("ユーザーが見つかりません: {$username}");
        }
        $users[$username]['totp_enabled'] = true;
        $users[$username]['totp_secret'] = strtoupper(preg_replace('/\s+/', '', $secret) ?? $secret);
        $users[$username]['updated_at'] = date(DATE_ATOM);
        $this->saveUsers($users);
    }

    public function disableTotp(string $username): void
    {
        $users = $this->loadUsers();
        if (!isset($users[$username])) {
            throw new RuntimeException("ユーザーが見つかりません: {$username}");
        }
        $users[$username]['totp_enabled'] = false;
        unset($users[$username]['totp_secret']);
        $users[$username]['updated_at'] = date(DATE_ATOM);
        $this->saveUsers($users);
    }

    public function upsertUser(string $username, string $password, string $role = 'user', string $email = ''): void
    {
        if (!preg_match('/\A[A-Za-z0-9\-_]{3,16}\z/', $username)) {
            throw new RuntimeException('ユーザー名は3〜16文字の半角英数字・ハイフン・アンダースコアで指定してください。');
        }
        if (strlen($password) < 4) {
            throw new RuntimeException('パスワードは4文字以上で指定してください。');
        }
        if (!in_array($role, ['admin', 'user'], true)) {
            $role = 'user';
        }

        $users = $this->loadUsers();
        $prev = $users[$username] ?? [];
        $users[$username] = [
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'email' => $email !== '' ? $email : (string)($prev['email'] ?? ''),
            'role' => $role,
            'totp_enabled' => !empty($prev['totp_enabled']) && !empty($prev['totp_secret']),
            'updated_at' => date(DATE_ATOM),
        ];
        if (!empty($prev['totp_secret']) && !empty($prev['totp_enabled'])) {
            $users[$username]['totp_secret'] = (string)$prev['totp_secret'];
        }
        ksort($users);
        $this->saveUsers($users);
    }

    public function updatePassword(string $username, string $newPassword): void
    {
        if (strlen($newPassword) < 4) {
            throw new RuntimeException('パスワードは4文字以上で指定してください。');
        }
        $users = $this->loadUsers();
        if (!isset($users[$username])) {
            throw new RuntimeException("ユーザーが見つかりません: {$username}");
        }
        $users[$username]['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
        $users[$username]['updated_at'] = date(DATE_ATOM);
        $this->saveUsers($users);
    }

    public function renameUser(string $oldName, string $newName): void
    {
        if ($oldName === $newName) {
            return;
        }
        if (!preg_match('/\A[A-Za-z0-9\-_]{3,16}\z/', $newName)) {
            throw new RuntimeException('ユーザー名は3〜16文字の半角英数字・ハイフン・アンダースコアで指定してください。');
        }
        $users = $this->loadUsers();
        if (!isset($users[$oldName])) {
            return;
        }
        if (isset($users[$newName])) {
            throw new RuntimeException("ユーザー名 '{$newName}' は既に認証ファイルに存在します。");
        }
        $users[$newName] = $users[$oldName];
        $users[$newName]['updated_at'] = date(DATE_ATOM);
        unset($users[$oldName]);
        ksort($users);
        $this->saveUsers($users);
    }

    public function updateRole(string $username, string $role): void
    {
        if (!in_array($role, ['admin', 'user'], true)) {
            throw new RuntimeException('権限は admin または user を指定してください。');
        }
        $users = $this->loadUsers();
        if (!isset($users[$username])) {
            throw new RuntimeException("ユーザーが見つかりません: {$username}");
        }
        $users[$username]['role'] = $role;
        $users[$username]['updated_at'] = date(DATE_ATOM);
        $this->saveUsers($users);
    }

    public function deleteUser(string $username): bool
    {
        $users = $this->loadUsers();
        if (!isset($users[$username])) {
            return false;
        }
        unset($users[$username]);
        $this->saveUsers($users);
        return true;
    }

    public function listUsers(): array
    {
        $users = $this->loadUsers();
        $list = [];
        foreach ($users as $name => $entry) {
            $list[] = [
                'name' => $name,
                'email' => (string)($entry['email'] ?? ''),
                'role' => (string)($entry['role'] ?? 'user'),
                'totp_enabled' => !empty($entry['totp_enabled']) && !empty($entry['totp_secret']),
                'updated_at' => (string)($entry['updated_at'] ?? ''),
            ];
        }
        return $list;
    }
}

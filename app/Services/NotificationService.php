<?php
declare(strict_types=1);

namespace Potmum\Services;

use Potmum\Core\Config;
use Potmum\Core\Database;
use Potmum\Models\Article;
use Potmum\Models\SiteSetting;

/**
 * Pure-PHP Notification Service (Email + Slack Incoming Webhook).
 * - Both Email and Slack are strictly OFF by default (zero external requests unless enabled by admin).
 * - Secrets (SMTP password, Slack Webhook URL) are encrypted at rest using AES-256-GCM.
 * - Includes SSRF protection for Slack URLs and header-injection protection for Email.
 * - Drafts and private articles are NEVER broadcast to Slack or all-user email.
 */
class NotificationService
{
    private const SECRET_PREFIX = 'enc:v1:';

    public static function getConfig(): array
    {
        return [
            'slack_enabled' => SiteSetting::get('slack_enabled', '0') === '1',
            'slack_webhook_url' => self::decryptSecret((string)SiteSetting::get('slack_webhook_url', '')),
            'slack_notify_article' => SiteSetting::get('slack_notify_article', '1') === '1',
            'slack_notify_comment' => SiteSetting::get('slack_notify_comment', '1') === '1',

            'mail_enabled' => SiteSetting::get('mail_enabled', '0') === '1',
            'mail_driver' => (string)SiteSetting::get('mail_driver', 'mail'),
            'mail_from_address' => (string)SiteSetting::get('mail_from_address', ''),
            'mail_from_name' => (string)SiteSetting::get('mail_from_name', ''),
            'mail_smtp_host' => (string)SiteSetting::get('mail_smtp_host', ''),
            'mail_smtp_port' => (int)(SiteSetting::get('mail_smtp_port', '587') ?: 587),
            'mail_smtp_encryption' => (string)SiteSetting::get('mail_smtp_encryption', 'tls'),
            'mail_smtp_user' => (string)SiteSetting::get('mail_smtp_user', ''),
            'mail_smtp_pass' => self::decryptSecret((string)SiteSetting::get('mail_smtp_pass', '')),
            'mail_notify_comment' => SiteSetting::get('mail_notify_comment', '1') === '1',
            'mail_notify_article' => SiteSetting::get('mail_notify_article', '0') === '1',
        ];
    }

    public static function hasStoredSlackWebhook(): bool
    {
        return trim((string)SiteSetting::get('slack_webhook_url', '')) !== '';
    }

    public static function hasStoredSmtpPass(): bool
    {
        return trim((string)SiteSetting::get('mail_smtp_pass', '')) !== '';
    }

    public static function encryptSecret(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $key = self::deriveSecretKey();
        if ($key === '') {
            return $plain;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            return '';
        }
        return self::SECRET_PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public static function decryptSecret(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        if (!str_starts_with($stored, self::SECRET_PREFIX)) {
            return $stored;
        }
        $key = self::deriveSecretKey();
        if ($key === '') {
            return '';
        }
        $raw = base64_decode(substr($stored, strlen(self::SECRET_PREFIX)), true);
        if ($raw === false || strlen($raw) < 28) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? '' : $plain;
    }

    private static function deriveSecretKey(): string
    {
        $hex = trim((string)Config::get('auth.encryption_key', ''));
        if ($hex === '') {
            return '';
        }
        return hash('sha256', 'potmum-notify-secret|' . $hex, true);
    }

    public static function validateSlackUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return 'Slack Webhook URL を入力してください。';
        }
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https') {
            return 'Slack Webhook URL は https:// で始まるURLを指定してください。';
        }
        $host = strtolower((string)($parts['host'] ?? ''));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return '無効なホスト名です。';
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return 'プライベートIPまたはローカルアドレスは指定できません。';
            }
        }
        return null;
    }

    /**
     * Notify on newly published PUBLIC article. Never broadcasts drafts or private articles.
     */
    public static function notifyArticlePublished(array $article, string $authorName): void
    {
        if ((int)($article['publish_type'] ?? Article::PUBLISH_DRAFT) !== Article::PUBLISH_PUBLIC) {
            return;
        }
        $cfg = self::getConfig();
        if (!$cfg['slack_enabled'] && !$cfg['mail_enabled']) {
            return;
        }

        $brand = self::brandName();
        $title = (string)($article['title'] ?? '');
        $url = self::absoluteUrl('/@' . rawurlencode($authorName) . '/items/' . rawurlencode((string)$article['id']));

        if ($cfg['slack_enabled'] && $cfg['slack_notify_article'] && $cfg['slack_webhook_url'] !== '') {
            try {
                $msg = "[{$brand}] {$authorName} さんが新しい記事を公開しました\n*{$title}*\n{$url}";
                self::postSlackWebhook($cfg['slack_webhook_url'], $msg);
            } catch (\Throwable) {
                // Never block article publishing
            }
        }

        if ($cfg['mail_enabled'] && $cfg['mail_notify_article']) {
            try {
                $recipients = Database::fetchAll(
                    "SELECT email FROM users WHERE id != ? AND email IS NOT NULL AND email != ''",
                    [(int)($article['user_id'] ?? 0)]
                );
                $subject = "[{$brand}] 新規記事: {$title}";
                $body = "{$authorName} さんが新しい記事を公開しました。\n\n"
                    . "タイトル: {$title}\n"
                    . "URL: {$url}\n";
                foreach ($recipients as $row) {
                    $to = trim((string)$row['email']);
                    if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL) !== false) {
                        self::deliverMail($cfg, $to, $subject, $body);
                    }
                }
            } catch (\Throwable) {
                // Never block article publishing
            }
        }
    }

    /**
     * Notify on new comment posted to an article.
     */
    public static function notifyCommentCreated(array $article, array $comment, string $commenterName, int $commenterId): void
    {
        $cfg = self::getConfig();
        if (!$cfg['slack_enabled'] && !$cfg['mail_enabled']) {
            return;
        }

        $brand = self::brandName();
        $title = (string)($article['title'] ?? '');
        $articleOwnerName = (string)($article['user_name'] ?? '');
        $url = self::absoluteUrl(
            '/@' . rawurlencode($articleOwnerName) . '/items/' . rawurlencode((string)$article['id'])
            . '#comment-' . (int)($comment['id'] ?? 0)
        );
        $excerpt = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($comment['body'] ?? '')) ?? ''), 0, 140, 'UTF-8');

        // Slack notification only for public articles
        if (
            $cfg['slack_enabled']
            && $cfg['slack_notify_comment']
            && $cfg['slack_webhook_url'] !== ''
            && (int)($article['publish_type'] ?? Article::PUBLISH_DRAFT) === Article::PUBLISH_PUBLIC
        ) {
            try {
                $msg = "[{$brand}] {$commenterName} さんが記事「{$title}」にコメントしました\n> {$excerpt}\n{$url}";
                self::postSlackWebhook($cfg['slack_webhook_url'], $msg);
            } catch (\Throwable) {
                // Never block commenting
            }
        }

        // Email notification to article author & prior commenters (excluding commenter themselves)
        if ($cfg['mail_enabled'] && $cfg['mail_notify_comment']) {
            try {
                $userIds = [(int)($article['user_id'] ?? 0)];
                $prior = Database::fetchAll(
                    'SELECT DISTINCT user_id FROM comments WHERE article_id = ?',
                    [(string)$article['id']]
                );
                foreach ($prior as $p) {
                    $userIds[] = (int)$p['user_id'];
                }
                $userIds = array_values(array_unique(array_filter(
                    $userIds,
                    static fn(int $id): bool => $id > 0 && $id !== $commenterId
                )));

                if (!empty($userIds)) {
                    $placeholders = implode(',', array_fill(0, count($userIds), '?'));
                    $rows = Database::fetchAll(
                        "SELECT email FROM users WHERE id IN ({$placeholders}) AND email IS NOT NULL AND email != ''",
                        $userIds
                    );
                    $subject = "[{$brand}] コメント通知: {$title}";
                    $body = "{$commenterName} さんが記事「{$title}」にコメントしました。\n\n"
                        . "---\n{$excerpt}\n---\n\n"
                        . "URL: {$url}\n";
                    foreach ($rows as $row) {
                        $to = trim((string)$row['email']);
                        if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL) !== false) {
                            self::deliverMail($cfg, $to, $subject, $body);
                        }
                    }
                }
            } catch (\Throwable) {
                // Never block commenting
            }
        }
    }

    /**
     * Send a test Slack message using saved settings.
     *
     * @return array{ok:bool, error:string}
     */
    public static function sendTestSlack(): array
    {
        $cfg = self::getConfig();
        if (!$cfg['slack_enabled']) {
            return ['ok' => false, 'error' => 'Slack 連携が OFF になっています。ON にして保存してからテスト送信してください。'];
        }
        $err = self::validateSlackUrl($cfg['slack_webhook_url']);
        if ($err !== null) {
            return ['ok' => false, 'error' => $err];
        }
        $brand = self::brandName();
        return self::postSlackWebhook($cfg['slack_webhook_url'], "[{$brand}] Slack 連携のテスト通知です。正常に送信できました。");
    }

    /**
     * Send a test email using saved settings.
     *
     * @return array{ok:bool, error:string}
     */
    public static function sendTestMail(string $to): array
    {
        $cfg = self::getConfig();
        if (!$cfg['mail_enabled']) {
            return ['ok' => false, 'error' => 'メール送信機能が OFF になっています。ON にして保存してからテスト送信してください。'];
        }
        $to = trim($to);
        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'error' => '有効な送信先メールアドレスを入力してください。'];
        }
        $brand = self::brandName();
        return self::deliverMail(
            $cfg,
            $to,
            "[{$brand}] メール送信テスト",
            "{$brand} からのメール送信テストです。\nこのメールが届いていれば、メール通知設定は正常に動作しています。\n"
        );
    }

    /**
     * @return array{ok:bool, error:string}
     */
    private static function postSlackWebhook(string $url, string $text): array
    {
        $urlErr = self::validateSlackUrl($url);
        if ($urlErr !== null) {
            return ['ok' => false, 'error' => $urlErr];
        }

        // SSRF check on resolved DNS IP
        $host = (string)(parse_url($url, PHP_URL_HOST) ?? '');
        $resolvedIp = @gethostbyname($host);
        if ($resolvedIp !== '' && filter_var($resolvedIp, FILTER_VALIDATE_IP) !== false) {
            if (filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return ['ok' => false, 'error' => 'プライベートIPへ解決されるURLへの送信はブロックされました。'];
            }
        }

        $payload = json_encode(['text' => $text], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            return ['ok' => false, 'error' => 'JSON の生成に失敗しました。'];
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch !== false) {
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $payload,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=UTF-8'],
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT => 4,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                ]);
                $resp = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curlErr = curl_error($ch);
                unset($ch);

                if ($resp === false) {
                    return ['ok' => false, 'error' => 'Slack 通信エラー: ' . $curlErr];
                }
                if ($code >= 200 && $code < 300) {
                    return ['ok' => true, 'error' => ''];
                }
                return ['ok' => false, 'error' => "Slack API エラー (HTTP {$code})"];
            }
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json; charset=UTF-8\r\n",
                'content' => $payload,
                'timeout' => 4,
                'follow_location' => 0,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp === false) {
            return ['ok' => false, 'error' => 'Slack への接続に失敗しました。'];
        }
        return ['ok' => true, 'error' => ''];
    }

    /**
     * @return array{ok:bool, error:string}
     */
    private static function deliverMail(array $cfg, string $to, string $subject, string $body): array
    {
        $to = self::sanitizeHeader($to);
        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'error' => '宛先メールアドレスが不正です。'];
        }

        $fromAddr = self::sanitizeHeader((string)($cfg['mail_from_address'] ?? ''));
        if ($fromAddr === '' || filter_var($fromAddr, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'error' => '送信元メールアドレス (From) を設定してください。'];
        }
        $fromName = self::sanitizeHeader((string)($cfg['mail_from_name'] ?? ''));
        if ($fromName === '') {
            $fromName = self::brandName();
        }

        $encodedSubject = self::encodeMimeHeader($subject);
        $encodedFrom = self::encodeMimeHeader($fromName) . ' <' . $fromAddr . '>';
        $encodedBody = rtrim(chunk_split(base64_encode(str_replace(["\r\n", "\r"], "\n", $body))));

        $headers = [
            'From: ' . $encodedFrom,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'Date: ' . date('r'),
        ];

        if (($cfg['mail_driver'] ?? 'mail') === 'smtp') {
            return self::sendViaSmtp($cfg, $fromAddr, $to, $encodedSubject, $headers, $encodedBody);
        }

        if (!function_exists('mail')) {
            return ['ok' => false, 'error' => 'このPHP環境では mail() 関数が利用できません。SMTP方式を選択してください。'];
        }

        $ok = @mail($to, $encodedSubject, $encodedBody, implode("\r\n", $headers));
        return $ok
            ? ['ok' => true, 'error' => '']
            : ['ok' => false, 'error' => 'PHP mail() による送信に失敗しました。サーバーのメール設定または SMTP 設定を確認してください。'];
    }

    /**
     * Pure-PHP SMTP client supporting STARTTLS, SSL/TLS, AUTH LOGIN/PLAIN.
     *
     * @param string[] $headers
     * @return array{ok:bool, error:string}
     */
    private static function sendViaSmtp(array $cfg, string $fromAddr, string $to, string $encodedSubject, array $headers, string $encodedBody): array
    {
        $host = trim((string)($cfg['mail_smtp_host'] ?? ''));
        $port = (int)($cfg['mail_smtp_port'] ?? 587);
        $enc = strtolower(trim((string)($cfg['mail_smtp_encryption'] ?? 'tls')));
        $user = (string)($cfg['mail_smtp_user'] ?? '');
        $pass = (string)($cfg['mail_smtp_pass'] ?? '');

        if ($host === '' || $port < 1 || $port > 65535) {
            return ['ok' => false, 'error' => 'SMTP ホストまたはポート番号が正しく設定されていません。'];
        }

        $transport = $enc === 'ssl' ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";
        $errno = 0;
        $errstr = '';
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $sock = @stream_socket_client($transport, $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $ctx);
        if (!is_resource($sock)) {
            return ['ok' => false, 'error' => "SMTP 接続失敗: {$errstr} ({$errno})"];
        }
        stream_set_timeout($sock, 5);

        $readResp = static function () use ($sock): array {
            $lines = '';
            $code = 0;
            while (($line = fgets($sock, 512)) !== false) {
                $lines .= $line;
                if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
                    $code = (int)$m[1];
                    if ($m[2] === ' ') {
                        break;
                    }
                } else {
                    break;
                }
            }
            return [$code, trim($lines)];
        };

        $cmd = static function (string $line, array $expectCodes) use ($sock, $readResp): ?string {
            fwrite($sock, $line . "\r\n");
            [$code, $resp] = $readResp();
            return in_array($code, $expectCodes, true) ? null : "SMTP応答エラー ({$code}): {$resp}";
        };

        try {
            [$greetCode, $greetResp] = $readResp();
            if ($greetCode !== 220) {
                return ['ok' => false, 'error' => "SMTPグリーティング異常 ({$greetCode}): {$greetResp}"];
            }

            $ehloHost = preg_replace('/[^A-Za-z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
            if (($err = $cmd("EHLO {$ehloHost}", [250])) !== null) {
                return ['ok' => false, 'error' => $err];
            }

            if ($enc === 'tls') {
                if (($err = $cmd('STARTTLS', [220])) !== null) {
                    return ['ok' => false, 'error' => $err];
                }
                if (!@stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    return ['ok' => false, 'error' => 'SMTP STARTTLS の暗号化ネゴシエーションに失敗しました。'];
                }
                if (($err = $cmd("EHLO {$ehloHost}", [250])) !== null) {
                    return ['ok' => false, 'error' => $err];
                }
            }

            if ($user !== '') {
                $plainToken = base64_encode("\0{$user}\0{$pass}");
                $authErr = $cmd("AUTH PLAIN {$plainToken}", [235]);
                if ($authErr !== null) {
                    // Fallback to AUTH LOGIN
                    if (($err = $cmd('AUTH LOGIN', [334])) !== null) {
                        return ['ok' => false, 'error' => $err];
                    }
                    if (($err = $cmd(base64_encode($user), [334])) !== null) {
                        return ['ok' => false, 'error' => $err];
                    }
                    if (($err = $cmd(base64_encode($pass), [235])) !== null) {
                        return ['ok' => false, 'error' => $err];
                    }
                }
            }

            if (($err = $cmd("MAIL FROM:<{$fromAddr}>", [250])) !== null) {
                return ['ok' => false, 'error' => $err];
            }
            if (($err = $cmd("RCPT TO:<{$to}>", [250, 251])) !== null) {
                return ['ok' => false, 'error' => $err];
            }
            if (($err = $cmd('DATA', [354])) !== null) {
                return ['ok' => false, 'error' => $err];
            }

            $dataLines = array_merge(
                ['To: ' . $to, 'Subject: ' . $encodedSubject],
                $headers,
                ['', $encodedBody]
            );
            $rawData = implode("\r\n", $dataLines);
            // Dot-stuffing per RFC 5321
            $rawData = preg_replace('/^\./m', '..', $rawData) ?? $rawData;
            fwrite($sock, $rawData . "\r\n.\r\n");
            [$dataCode, $dataResp] = $readResp();
            if ($dataCode !== 250) {
                return ['ok' => false, 'error' => "SMTPデータ送信エラー ({$dataCode}): {$dataResp}"];
            }

            @fwrite($sock, "QUIT\r\n");
            return ['ok' => true, 'error' => ''];
        } finally {
            fclose($sock);
        }
    }

    private static function sanitizeHeader(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', $value));
    }

    private static function encodeMimeHeader(string $text): string
    {
        $clean = self::sanitizeHeader($text);
        if (preg_match('/^[\x20-\x7E]*$/', $clean)) {
            return $clean;
        }
        return '=?UTF-8?B?' . base64_encode($clean) . '?=';
    }

    private static function brandName(): string
    {
        $title = Config::siteTitle();
        return $title !== '' ? $title : 'Potmum';
    }

    private static function absoluteUrl(string $path): string
    {
        $root = rtrim((string)Config::get('root_url', ''), '/');
        $rel = Config::url($path);
        return $root !== '' ? $root . $rel : $rel;
    }
}

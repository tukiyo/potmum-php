<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Config;
use Potmum\Core\Response;
use Potmum\Core\SecurityGuard;
use Potmum\Core\Session;
use Potmum\Models\SiteSetting;
use Potmum\Services\NotificationService;

class SiteSettingsController extends BaseController
{
    public function edit(): never
    {
        $this->requireAdmin();
        $this->renderForm([]);
    }

    public function update(): never
    {
        $this->requireAdmin();

        $siteTitle = trim((string)$this->request->input('site_title', ''));
        $privateMode = ((int)$this->request->input('private_mode', 1)) !== 0;
        $totpMode = trim((string)$this->request->input('totp_mode', 'optional'));
        $totpTrustDays = (int)$this->request->input('totp_trust_days', 30);
        $themeName = trim((string)$this->request->input('theme_name', 'blue'));
        $globalAlert = trim((string)$this->request->input('global_alert', ''));
        $commentsEnabled = ((int)$this->request->input('comments_enabled', 0)) === 1;

        // Slack settings (default OFF)
        $slackEnabled = ((int)$this->request->input('slack_enabled', 0)) === 1;
        $slackWebhookInput = trim((string)$this->request->input('slack_webhook_url', ''));
        $clearSlackWebhook = ((int)$this->request->input('clear_slack_webhook', 0)) === 1;
        $slackNotifyArticle = ((int)$this->request->input('slack_notify_article', 0)) === 1;
        $slackNotifyComment = ((int)$this->request->input('slack_notify_comment', 0)) === 1;

        // Mail settings (default OFF)
        $mailEnabled = ((int)$this->request->input('mail_enabled', 0)) === 1;
        $mailDriver = trim((string)$this->request->input('mail_driver', 'mail'));
        if (!in_array($mailDriver, ['mail', 'smtp'], true)) {
            $mailDriver = 'mail';
        }
        $mailFromAddr = trim((string)$this->request->input('mail_from_address', ''));
        $mailFromName = trim((string)$this->request->input('mail_from_name', ''));
        $mailSmtpHost = trim((string)$this->request->input('mail_smtp_host', ''));
        $mailSmtpPort = (int)$this->request->input('mail_smtp_port', 587);
        $mailSmtpEnc = trim((string)$this->request->input('mail_smtp_encryption', 'tls'));
        if (!in_array($mailSmtpEnc, ['tls', 'ssl', 'none'], true)) {
            $mailSmtpEnc = 'tls';
        }
        $mailSmtpUser = trim((string)$this->request->input('mail_smtp_user', ''));
        $mailSmtpPassInput = (string)$this->request->input('mail_smtp_pass', '');
        $clearSmtpPass = ((int)$this->request->input('clear_smtp_pass', 0)) === 1;
        $mailNotifyComment = ((int)$this->request->input('mail_notify_comment', 0)) === 1;
        $mailNotifyArticle = ((int)$this->request->input('mail_notify_article', 0)) === 1;

        $allThemes = (array)Config::get('all_themes', []);
        $errors = [];

        if (mb_strlen($siteTitle, 'UTF-8') > 40) {
            $errors[] = 'ヘッダー表示テキスト（サイト名）は40文字以内で入力してください。';
        }
        if (!in_array($totpMode, ['optional', 'required', 'disabled'], true)) {
            $totpMode = 'optional';
        }
        if ($totpTrustDays < 1 || $totpTrustDays > 365) {
            $errors[] = '信頼済みブラウザの有効日数は1〜365日で指定してください。';
        }
        if (!isset($allThemes[$themeName])) {
            $themeName = 'blue';
        }
        if (mb_strlen($globalAlert, 'UTF-8') > 200) {
            $errors[] = 'フッターお知らせメッセージは200文字以内で入力してください。';
        }

        // Validate Slack settings
        if ($slackWebhookInput !== '') {
            $slackErr = NotificationService::validateSlackUrl($slackWebhookInput);
            if ($slackErr !== null) {
                $errors[] = $slackErr;
            }
        } elseif ($slackEnabled && ($clearSlackWebhook || !NotificationService::hasStoredSlackWebhook())) {
            $errors[] = 'Slack 連携を有効にする場合は Webhook URL を入力してください。';
        }

        // Validate Mail settings
        if ($mailEnabled) {
            if ($mailFromAddr === '' || filter_var($mailFromAddr, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = 'メール送信を有効にする場合は有効な送信元メールアドレス (From) を入力してください。';
            }
            if ($mailDriver === 'smtp') {
                if ($mailSmtpHost === '') {
                    $errors[] = 'SMTP 方式を選択した場合は SMTP ホストを入力してください。';
                }
                if ($mailSmtpPort < 1 || $mailSmtpPort > 65535) {
                    $errors[] = 'SMTP ポート番号は 1〜65535 で指定してください。';
                }
            }
        } elseif ($mailFromAddr !== '' && filter_var($mailFromAddr, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = '送信元メールアドレス (From) の形式が正しくありません。';
        }

        if (!empty($errors)) {
            $this->renderForm($errors, 400);
        }

        $pairs = [
            'site_title' => $siteTitle,
            'private_mode' => $privateMode ? '1' : '0',
            'totp_mode' => $totpMode,
            'totp_trust_days' => (string)$totpTrustDays,
            'theme_name' => $themeName,
            'global_alert' => $globalAlert,
            'comments_enabled' => $commentsEnabled ? '1' : '0',

            'slack_enabled' => $slackEnabled ? '1' : '0',
            'slack_notify_article' => $slackNotifyArticle ? '1' : '0',
            'slack_notify_comment' => $slackNotifyComment ? '1' : '0',

            'mail_enabled' => $mailEnabled ? '1' : '0',
            'mail_driver' => $mailDriver,
            'mail_from_address' => $mailFromAddr,
            'mail_from_name' => $mailFromName,
            'mail_smtp_host' => $mailSmtpHost,
            'mail_smtp_port' => (string)max(1, min(65535, $mailSmtpPort)),
            'mail_smtp_encryption' => $mailSmtpEnc,
            'mail_smtp_user' => $mailSmtpUser,
            'mail_notify_comment' => $mailNotifyComment ? '1' : '0',
            'mail_notify_article' => $mailNotifyArticle ? '1' : '0',
        ];

        if ($clearSlackWebhook) {
            $pairs['slack_webhook_url'] = '';
        } elseif ($slackWebhookInput !== '') {
            $pairs['slack_webhook_url'] = NotificationService::encryptSecret($slackWebhookInput);
        }

        if ($clearSmtpPass) {
            $pairs['mail_smtp_pass'] = '';
        } elseif ($mailSmtpPassInput !== '') {
            $pairs['mail_smtp_pass'] = NotificationService::encryptSecret($mailSmtpPassInput);
        }

        SiteSetting::setMany($pairs);

        SecurityGuard::logEvent(
            'site_settings_updated',
            (string)$this->currentUser['name'],
            'private=' . ($privateMode ? '1' : '0')
            . ', 2fa=' . $totpMode
            . ', slack=' . ($slackEnabled ? '1' : '0')
            . ', mail=' . ($mailEnabled ? '1' : '0')
        );

        Session::flash('success', 'サイト設定を更新しました。');
        Response::redirect('/setting/site');
    }

    public function testSlack(): never
    {
        $this->requireAdmin();
        $res = NotificationService::sendTestSlack();
        if ($res['ok']) {
            Session::flash('success', 'Slack へテスト通知を送信しました。チャンネルを確認してください。');
        } else {
            Session::flash('danger', 'Slack テスト送信に失敗しました: ' . $res['error']);
        }
        Response::redirect('/setting/site');
    }

    public function testMail(): never
    {
        $this->requireAdmin();
        $to = trim((string)$this->request->input('test_mail_to', (string)($this->currentUser['email'] ?? '')));
        $res = NotificationService::sendTestMail($to);
        if ($res['ok']) {
            Session::flash('success', "テストメールを {$to} へ送信しました。受信ボックスを確認してください。");
        } else {
            Session::flash('danger', 'テストメール送信に失敗しました: ' . $res['error']);
        }
        Response::redirect('/setting/site');
    }

    private function renderForm(array $errors, int $status = 200): never
    {
        $this->render('users/site_settings', [
            'pageTitle' => 'サイト設定',
            'siteTitle' => Config::siteTitle(),
            'privateMode' => Config::isPrivateMode(),
            'totpMode' => Config::totpMode(),
            'totpTrustDays' => Config::totpTrustDays(),
            'themeName' => Config::themeName(),
            'allThemes' => (array)Config::get('all_themes', []),
            'globalAlert' => Config::globalAlert(),
            'commentsEnabled' => Config::commentsEnabled(),
            'notifyConfig' => NotificationService::getConfig(),
            'hasSlackWebhook' => NotificationService::hasStoredSlackWebhook(),
            'hasSmtpPass' => NotificationService::hasStoredSmtpPass(),
            'errors' => $errors,
        ], $status);
    }
}

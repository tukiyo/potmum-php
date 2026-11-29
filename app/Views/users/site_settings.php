<?php
use Potmum\Core\Config;
use Potmum\Core\View;
?>
<div class="container container-medium margin-top">
    <?= View::partial('users/_setting_tabs', ['mode' => 'site', 'isAdmin' => $isAdmin]) ?>
    <div class="panel">
        <h2 class="panel-title">サイト設定（管理者専用）</h2>

        <?php foreach ($errors as $err): ?>
            <p class="text-danger"><?= View::e($err) ?></p>
        <?php endforeach; ?>

        <form action="<?= View::e(Config::url('/setting/site')) ?>" method="post" class="form-vertical">
            <input type="hidden" name="_method" value="PUT">
            <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">

            <div class="form-row">
                <label for="site-title">ヘッダー表示テキスト（左上のロゴ文字）</label>
                <input id="site-title" type="text" name="site_title" value="<?= View::e($siteTitle) ?>" maxlength="40" placeholder="例: Project Alpha Wiki（空欄でPotmumロゴ画像）">
                <p class="form-help">
                    プロジェクト名などを入力すると、左上の「Potmum」画像の代わりにこの文字が表示されます（横幅は最大180pxに制限され、長い場合は自動で「…」省略表示されます）。<br>
                    空欄にすると標準の Potmum ロゴ画像が表示されます。
                </p>
            </div>

            <div class="form-row">
                <label>未ログイン時の記事閲覧設定</label>
                <div class="radio-stack">
                    <label class="radio-card">
                        <input type="radio" name="private_mode" value="1" <?= $privateMode ? 'checked' : '' ?>>
                        <span>
                            <strong>ログイン必須（メンバー限定）</strong><br>
                            <span class="text-muted small">未ログインの人はログイン画面へ移動し、記事・タグ・検索を閲覧できません。</span>
                        </span>
                    </label>
                    <label class="radio-card">
                        <input type="radio" name="private_mode" value="0" <?= !$privateMode ? 'checked' : '' ?>>
                        <span>
                            <strong>未ログインでも全体公開記事を閲覧可能</strong><br>
                            <span class="text-muted small">未ログインの人も「全体公開」の記事・タグ・検索を閲覧できます（投稿・編集・コメント・いいね等はログイン必須）。</span>
                        </span>
                    </label>
                </div>
            </div>

            <div class="form-row">
                <label>2要素認証（Google Authenticator）の運用ポリシー</label>
                <div class="radio-stack">
                    <label class="radio-card">
                        <input type="radio" name="totp_mode" value="optional" <?= ($totpMode ?? 'optional') === 'optional' ? 'checked' : '' ?>>
                        <span>
                            <strong>ユーザーごとに任意で選択（推奨）</strong><br>
                            <span class="text-muted small">各ユーザーが「設定 &gt; 2要素認証」から利用の有無を自由に切り替えられます。</span>
                        </span>
                    </label>
                    <label class="radio-card">
                        <input type="radio" name="totp_mode" value="required" <?= ($totpMode ?? '') === 'required' ? 'checked' : '' ?>>
                        <span>
                            <strong>全ユーザーに2要素認証を必須化</strong><br>
                            <span class="text-muted small">未設定のユーザーはログイン後に Google Authenticator 設定画面へ自動誘導されます。</span>
                        </span>
                    </label>
                    <label class="radio-card">
                        <input type="radio" name="totp_mode" value="disabled" <?= ($totpMode ?? '') === 'disabled' ? 'checked' : '' ?>>
                        <span>
                            <strong>サイト全体で無効</strong><br>
                            <span class="text-muted small">2要素認証を使用せず、ユーザー名とパスワードのみでログインします。</span>
                        </span>
                    </label>
                </div>
            </div>

            <div class="form-row">
                <label for="totp-trust-days">2要素認証の省略期間（信頼済みブラウザの有効日数）</label>
                <input id="totp-trust-days" type="number" name="totp_trust_days" value="<?= (int)($totpTrustDays ?? 30) ?>" min="1" max="365" style="max-width: 140px;">
                <p class="form-help">一度2要素認証に成功したブラウザで、次回から認証コード入力を省略できる日数（1〜365日、デフォルト30日）。</p>
            </div>

            <div class="form-row">
                <label>カラーテーマ</label>
                <div class="theme-picker">
                    <?php foreach ($allThemes as $tName => $tColors): ?>
                        <?php $swatch = (string)($tColors[3] ?? $tColors[2] ?? '#1976d2'); ?>
                        <label class="theme-swatch <?= $themeName === $tName ? 'is-selected' : '' ?>" title="<?= View::e($tName) ?>">
                            <input type="radio" name="theme_name" value="<?= View::e($tName) ?>" <?= $themeName === $tName ? 'checked' : '' ?>>
                            <span class="swatch-dot" style="background: <?= View::e($swatch) ?>;"></span>
                            <span class="swatch-name"><?= View::e($tName) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-row">
                <label for="global-alert">フッターお知らせメッセージ（任意）</label>
                <input id="global-alert" type="text" name="global_alert" value="<?= View::e($globalAlert) ?>" maxlength="200" placeholder="例: 社外秘につき持ち出し禁止（空欄で非表示）">
            </div>

            <div class="form-row">
                <label>コメント機能（初期設定: OFF）</label>
                <label class="checkbox-label" style="font-weight:normal;">
                    <input type="checkbox" name="comments_enabled" value="1" <?= !empty($commentsEnabled) ? 'checked' : '' ?>>
                    <strong>記事へのコメント投稿・コメントプレビュー機能を有効にする</strong>
                    <span class="badge <?= !empty($commentsEnabled) ? 'badge-success' : 'badge-muted' ?>"><?= !empty($commentsEnabled) ? 'ON' : 'OFF' ?></span>
                </label>
                <p class="form-help">OFF の場合、記事下部のコメント欄・コメントプレビュー・最近のコメントタブを非表示にします。</p>
            </div>

            <hr class="section-divider">

            <?php
            $nc = $notifyConfig ?? [];
            $slackEnabled = !empty($nc['slack_enabled']);
            $mailEnabled = !empty($nc['mail_enabled']);
            $mailDriver = (string)($nc['mail_driver'] ?? 'mail');
            ?>

            <h3 class="section-subtitle">Slack 連携（初期設定: OFF）</h3>
            <div class="form-row">
                <label class="checkbox-label">
                    <input type="checkbox" name="slack_enabled" value="1" class="js-toggle-slack-fields" <?= $slackEnabled ? 'checked' : '' ?>>
                    <strong>Slack 通知を有効にする</strong>
                    <span class="badge <?= $slackEnabled ? 'badge-success' : 'badge-muted' ?>"><?= $slackEnabled ? 'ON' : 'OFF' ?></span>
                </label>
                <p class="form-help">OFF の間は Slack への外部通信は一切発生しません。ON にした場合も、下書きや限定公開記事は通知されません（全体公開記事のみ対象）。</p>
            </div>

            <div class="js-slack-fields" style="<?= $slackEnabled ? '' : 'display:none;' ?>">
                <div class="form-row">
                    <label for="slack-webhook-url">Incoming Webhook URL</label>
                    <input id="slack-webhook-url" type="password" name="slack_webhook_url" value="" autocomplete="off"
                           placeholder="<?= !empty($hasSlackWebhook) ? '（設定済み・変更する場合のみ入力）' : 'https://hooks.slack.com/services/...' ?>">
                    <p class="form-help">URL は AES-256-GCM で暗号化して保存されます。</p>
                    <?php if (!empty($hasSlackWebhook)): ?>
                        <label class="checkbox-label small text-muted" style="margin-top:6px; font-weight:normal;">
                            <input type="checkbox" name="clear_slack_webhook" value="1">
                            保存済みの Webhook URL を削除する
                        </label>
                    <?php endif; ?>
                </div>
                <div class="form-row">
                    <label class="checkbox-label" style="font-weight:normal;">
                        <input type="checkbox" name="slack_notify_article" value="1" <?= !empty($nc['slack_notify_article']) ? 'checked' : '' ?>>
                        新しい全体公開記事が投稿されたときに通知する
                    </label>
                    <label class="checkbox-label" style="font-weight:normal; margin-top:6px;">
                        <input type="checkbox" name="slack_notify_comment" value="1" <?= !empty($nc['slack_notify_comment']) ? 'checked' : '' ?>>
                        全体公開記事にコメントが投稿されたときに通知する
                    </label>
                </div>
            </div>

            <hr class="section-divider">

            <h3 class="section-subtitle">メール送信機能（初期設定: OFF）</h3>
            <div class="form-row">
                <label class="checkbox-label">
                    <input type="checkbox" name="mail_enabled" value="1" class="js-toggle-mail-fields" <?= $mailEnabled ? 'checked' : '' ?>>
                    <strong>メール通知を有効にする</strong>
                    <span class="badge <?= $mailEnabled ? 'badge-success' : 'badge-muted' ?>"><?= $mailEnabled ? 'ON' : 'OFF' ?></span>
                </label>
                <p class="form-help">OFF の間はメール送信処理は一切行われません。ON にすると、メールアドレスを登録しているメンバーへ通知を送信できます。</p>
            </div>

            <div class="js-mail-fields" style="<?= $mailEnabled ? '' : 'display:none;' ?>">
                <div class="form-grid">
                    <div class="form-row">
                        <label for="mail-driver">送信方式</label>
                        <select id="mail-driver" name="mail_driver" class="js-mail-driver-select">
                            <option value="mail" <?= $mailDriver === 'mail' ? 'selected' : '' ?>>PHP 標準 mail() 関数</option>
                            <option value="smtp" <?= $mailDriver === 'smtp' ? 'selected' : '' ?>>SMTP サーバー直結（STARTTLS / SSL）</option>
                        </select>
                    </div>
                    <div class="form-row">
                        <label for="mail-from-name">送信者名（省略可）</label>
                        <input id="mail-from-name" type="text" name="mail_from_name" value="<?= View::e((string)($nc['mail_from_name'] ?? '')) ?>" maxlength="80" placeholder="空欄でサイト名">
                    </div>
                    <div class="form-row form-row-full">
                        <label for="mail-from-address">送信元メールアドレス (From)</label>
                        <input id="mail-from-address" type="email" name="mail_from_address" value="<?= View::e((string)($nc['mail_from_address'] ?? '')) ?>" maxlength="255" placeholder="no-reply@example.com">
                    </div>
                </div>

                <div class="js-smtp-fields" style="margin-top:10px; <?= $mailDriver === 'smtp' ? '' : 'display:none;' ?>">
                    <div class="form-grid">
                        <div class="form-row">
                            <label for="smtp-host">SMTP ホスト</label>
                            <input id="smtp-host" type="text" name="mail_smtp_host" value="<?= View::e((string)($nc['mail_smtp_host'] ?? '')) ?>" placeholder="smtp.example.com">
                        </div>
                        <div class="form-row">
                            <label for="smtp-port">SMTP ポート</label>
                            <input id="smtp-port" type="number" name="mail_smtp_port" value="<?= (int)($nc['mail_smtp_port'] ?? 587) ?>" min="1" max="65535">
                        </div>
                        <div class="form-row">
                            <label for="smtp-enc">暗号化方式</label>
                            <select id="smtp-enc" name="mail_smtp_encryption">
                                <?php $enc = (string)($nc['mail_smtp_encryption'] ?? 'tls'); ?>
                                <option value="tls" <?= $enc === 'tls' ? 'selected' : '' ?>>STARTTLS (推奨 / 587)</option>
                                <option value="ssl" <?= $enc === 'ssl' ? 'selected' : '' ?>>SSL / SMTPS (465)</option>
                                <option value="none" <?= $enc === 'none' ? 'selected' : '' ?>>暗号化なし (25)</option>
                            </select>
                        </div>
                        <div class="form-row">
                            <label for="smtp-user">SMTP ユーザー名（認証ありの場合）</label>
                            <input id="smtp-user" type="text" name="mail_smtp_user" value="<?= View::e((string)($nc['mail_smtp_user'] ?? '')) ?>" autocomplete="off">
                        </div>
                        <div class="form-row form-row-full">
                            <label for="smtp-pass">SMTP パスワード（AES-256-GCM 暗号化保存）</label>
                            <input id="smtp-pass" type="password" name="mail_smtp_pass" value="" autocomplete="new-password"
                                   placeholder="<?= !empty($hasSmtpPass) ? '（設定済み・変更する場合のみ入力）' : 'SMTPパスワード' ?>">
                            <?php if (!empty($hasSmtpPass)): ?>
                                <label class="checkbox-label small text-muted" style="margin-top:6px; font-weight:normal;">
                                    <input type="checkbox" name="clear_smtp_pass" value="1">
                                    保存済みの SMTP パスワードを削除する
                                </label>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="form-row" style="margin-top:10px;">
                    <label class="checkbox-label" style="font-weight:normal;">
                        <input type="checkbox" name="mail_notify_comment" value="1" <?= !empty($nc['mail_notify_comment']) ? 'checked' : '' ?>>
                        コメント投稿時に、記事作成者・参加メンバーへメール通知する
                    </label>
                    <label class="checkbox-label" style="font-weight:normal; margin-top:6px;">
                        <input type="checkbox" name="mail_notify_article" value="1" <?= !empty($nc['mail_notify_article']) ? 'checked' : '' ?>>
                        新しい全体公開記事の投稿時に、メール登録済みメンバー全員へ通知する
                    </label>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-large">設定を保存する</button>
            </div>
        </form>

        <?php if ($slackEnabled || $mailEnabled): ?>
            <hr class="section-divider">
            <h3 class="section-subtitle">通知テスト送信</h3>
            <div class="security-grid">
                <?php if ($slackEnabled): ?>
                    <div class="sec-card">
                        <div class="sec-title">Slack テスト送信</div>
                        <p class="small text-muted" style="margin-bottom:10px;">保存済みの Webhook URL へテストメッセージを送信します。</p>
                        <form action="<?= View::e(Config::url('/setting/site/test-slack')) ?>" method="post">
                            <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                            <button type="submit" class="btn btn-small btn-primary">Slack テスト送信</button>
                        </form>
                    </div>
                <?php endif; ?>
                <?php if ($mailEnabled): ?>
                    <div class="sec-card">
                        <div class="sec-title">メール テスト送信</div>
                        <form action="<?= View::e(Config::url('/setting/site/test-mail')) ?>" method="post" class="form-vertical">
                            <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                            <div style="display:flex; gap:6px; margin-top:6px;">
                                <input type="email" name="test_mail_to" value="<?= View::e((string)($currentUser['email'] ?? '')) ?>" placeholder="test@example.com" required style="height:32px; flex:1;">
                                <button type="submit" class="btn btn-small btn-primary">送信</button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

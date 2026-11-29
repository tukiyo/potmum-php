<?php
use Potmum\Core\Config;
use Potmum\Core\View;
?>
<div class="container container-medium margin-top">
    <?= View::partial('users/_setting_tabs', ['mode' => '2fa', 'isAdmin' => $isAdmin]) ?>
    <div class="panel">
        <h2 class="panel-title">2要素認証（Google Authenticator）</h2>

        <?php if ($totpMode === 'disabled'): ?>
            <div class="alert alert-info">
                現在、管理者のサイト設定により2要素認証は無効化されています。
            </div>
        <?php elseif ($enabled): ?>
            <div class="alert alert-success">
                <span><strong>2要素認証は有効です。</strong> Google Authenticator によるログイン保護が機能しています。</span>
            </div>

            <div class="twofa-device-box">
                <h3 class="section-subtitle" style="margin-top:0;">信頼済みブラウザ（認証コード省略設定）</h3>
                <p class="text-muted small">
                    一度2要素認証に成功したブラウザは <strong><?= (int)$trustDays ?> 日間</strong> 認証コード入力を省略できます。<br>
                    現在のブラウザ:
                    <?php if ($currentTrusted): ?>
                        <span class="badge badge-success">信頼済み</span>
                    <?php else: ?>
                        <span class="badge badge-muted">未登録</span>
                    <?php endif; ?>
                    / 登録中の信頼済みブラウザ数: <strong><?= (int)$trustedCount ?></strong> 件
                </p>
                <?php if ($trustedCount > 0): ?>
                    <form action="<?= View::e(Config::url('/setting/2fa/revoke-devices')) ?>" method="post" onsubmit="return confirm('すべての信頼済みブラウザを解除しますか？\n次回ログイン時に再度6桁の認証コードが必要になります。');">
                        <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                        <button type="submit" class="btn btn-small">すべての信頼済みブラウザを解除</button>
                    </form>
                <?php endif; ?>
            </div>

            <?php if ($totpMode !== 'required'): ?>
                <hr class="section-divider">
                <h3 class="section-subtitle">2要素認証を無効にする</h3>
                <p class="text-muted small">解除する場合は現在のパスワードを入力してください。</p>
                <form action="<?= View::e(Config::url('/setting/2fa/disable')) ?>" method="post" class="form-vertical" onsubmit="return confirm('2要素認証を無効にしますか？');">
                    <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                    <div class="form-row">
                        <label for="disable-2fa-pw">現在のパスワード</label>
                        <input id="disable-2fa-pw" type="password" name="current_password" required autocomplete="current-password">
                    </div>
                    <button type="submit" class="btn btn-danger">2要素認証を無効にする</button>
                </form>
            <?php else: ?>
                <p class="text-muted small margin-top">※ サイト設定で2要素認証が必須になっているため、無効化はできません（端末紛失時は管理者にご連絡ください）。</p>
            <?php endif; ?>
        <?php else: ?>
            <p class="text-muted">
                Google Authenticator（または TOTP 対応認証アプリ）で QR コードを読み取り、表示される6桁コードを入力して2要素認証を有効化できます。<br>
                QRコードはサーバー内で直接生成されており、外部サービスへの通信は一切発生しません。
            </p>

            <div class="twofa-setup-grid">
                <div class="twofa-qr-box">
                    <?= $qrSvg ?>
                </div>
                <div class="twofa-steps">
                    <ol class="twofa-step-list">
                        <li>スマホで <strong>Google Authenticator</strong> を開きます。</li>
                        <li>「＋」→「QRコードをスキャン」で左のQRコードを読み取ります。</li>
                        <li>読み取れない場合は以下のセットアップキーを手動入力してください：
                            <div class="twofa-secret-code"><code><?= View::e($formattedSecret) ?></code></div>
                        </li>
                        <li>アプリに表示された6桁の数字を下記に入力し、有効化ボタンを押します。</li>
                    </ol>

                    <form action="<?= View::e(Config::url('/setting/2fa/enable')) ?>" method="post" class="form-vertical">
                        <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                        <div class="form-row">
                            <label for="enable-totp-code">確認用 6桁コード</label>
                            <input id="enable-totp-code" type="text" name="code" inputmode="numeric" pattern="[0-9\s\-]{6,8}" maxlength="8" required autocomplete="one-time-code" placeholder="123456" class="totp-code-input">
                        </div>
                        <div class="form-row">
                            <label class="checkbox-label" style="font-weight: normal;">
                                <input type="checkbox" name="remember_device" value="1" checked>
                                このブラウザを <?= (int)$trustDays ?> 日間信頼する
                            </label>
                        </div>
                        <button type="submit" class="btn btn-primary btn-large">2要素認証を有効にする</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
use Potmum\Core\Config;
use Potmum\Core\View;
$brandLabel = Config::siteTitle() !== '' ? Config::siteTitle() : 'Potmum';
?>
<div class="container container-narrow margin-top">
    <div class="panel">
        <h2 class="panel-title"><?= View::e($brandLabel) ?> 2要素認証</h2>
        <p class="text-muted small">
            ユーザー <strong><?= View::e($username) ?></strong> でログイン中です。<br>
            Google Authenticator アプリに表示されている6桁の認証コードを入力してください。
        </p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= View::e($error) ?></div>
        <?php endif; ?>

        <form action="<?= View::e(Config::url('/login/2fa')) ?>" method="post" class="form-vertical">
            <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">

            <div class="form-row">
                <label for="totp-code">認証コード（6桁）</label>
                <input id="totp-code" type="text" name="code" inputmode="numeric" pattern="[0-9\s\-]{6,8}" maxlength="8" required autofocus autocomplete="one-time-code" placeholder="123456" class="totp-code-input">
            </div>

            <div class="form-row">
                <label class="checkbox-label" style="font-weight: normal;">
                    <input type="checkbox" name="remember_device" value="1" checked>
                    このブラウザを <?= (int)$trustDays ?> 日間信頼する（次回から認証コード入力を省略）
                </label>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-large btn-block">認証してログイン</button>
            </div>
        </form>

        <p class="text-center margin-top small">
            <a href="<?= View::e(Config::url('/login')) ?>">ログイン画面に戻る</a>
        </p>
    </div>
</div>

<?php
use Potmum\Core\Config;
use Potmum\Core\View;
$brandLabel = Config::siteTitle() !== '' ? Config::siteTitle() : 'Potmum';
?>
<div class="container container-narrow margin-top">
    <div class="panel">
        <h2 class="panel-title"><?= View::e($brandLabel) ?> ログイン</h2>

        <?php if (!$storeReady): ?>
            <div class="alert alert-danger">
                <div>
                    <strong>認証ファイルが未設定です。</strong><br>
                    <?= View::e($storeError) ?><br>
                    サーバーで <code>php bin/setup.php</code> または <code>php bin/manage_users.php add &lt;username&gt; --admin</code> を実行してください。
                </div>
            </div>
        <?php elseif (!$hasUsers): ?>
            <div class="alert alert-warning">
                <div>
                    暗号化認証ファイルにユーザーが登録されていません。<br>
                    サーバーで <code>php bin/manage_users.php add admin --admin</code> を実行して初期ユーザーを作成してください。
                </div>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= View::e($error) ?></div>
        <?php endif; ?>

        <form action="<?= View::e(Config::url('/login')) ?>" method="post" class="form-vertical">
            <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
            <div class="form-row">
                <label for="login-username">ユーザー名</label>
                <input id="login-username" type="text" name="username" value="<?= View::e($username) ?>" required autofocus autocomplete="username" placeholder="例: admin">
            </div>
            <div class="form-row">
                <label for="login-password">パスワード</label>
                <input id="login-password" type="password" name="password" required autocomplete="current-password">
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-large btn-block">ログイン</button>
            </div>
        </form>
    </div>
</div>

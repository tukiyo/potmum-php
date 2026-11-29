<?php
use Potmum\Core\Config;
use Potmum\Core\View;
?>
<div class="container container-medium margin-top">
    <?= View::partial('users/_setting_tabs', ['mode' => 'password', 'isAdmin' => $isAdmin]) ?>
    <div class="panel">
        <h2 class="panel-title">パスワード変更</h2>
        <p class="text-muted">パスワードは AES-256-GCM で暗号化された認証ファイル内にハッシュ化して保存されます。</p>

        <?php foreach ($errors as $err): ?>
            <p class="text-danger"><?= View::e($err) ?></p>
        <?php endforeach; ?>

        <form action="<?= View::e(Config::url('/setting/password')) ?>" method="post" class="form-vertical">
            <input type="hidden" name="_method" value="PUT">
            <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">

            <div class="form-row">
                <label for="current-password">現在のパスワード</label>
                <input id="current-password" type="password" name="current_password" required autocomplete="current-password">
            </div>
            <div class="form-row">
                <label for="new-password">新しいパスワード</label>
                <input id="new-password" type="password" name="new_password" required minlength="6" autocomplete="new-password">
                <p class="form-help">6文字以上で入力してください。</p>
            </div>
            <div class="form-row">
                <label for="confirm-password">新しいパスワード（確認）</label>
                <input id="confirm-password" type="password" name="confirm_password" required minlength="6" autocomplete="new-password">
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-large">パスワードを変更する</button>
            </div>
        </form>
    </div>
</div>

<?php
use Potmum\Core\Config;
use Potmum\Core\View;
use Potmum\Models\User;

$hasUploadedAvatar = trim((string)($user['avatar'] ?? '')) !== '';
$maxAvatarMb = (int)round(((int)Config::get('uploads.avatar_max_size_bytes', 2 * 1024 * 1024)) / (1024 * 1024));
?>
<div class="container container-medium margin-top">
    <?= View::partial('users/_setting_tabs', ['mode' => 'setting', 'isAdmin' => $isAdmin]) ?>
    <div class="panel">
        <h2 class="panel-title">ユーザー設定</h2>
        <?php foreach ($errors as $err): ?>
            <p class="text-danger"><?= View::e($err) ?></p>
        <?php endforeach; ?>

        <form action="<?= View::e(Config::url('/setting')) ?>" method="post" enctype="multipart/form-data" class="form-vertical">
            <input type="hidden" name="_method" value="PUT">
            <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">

            <div class="form-row">
                <label for="user-name">ユーザー名</label>
                <input id="user-name" type="text" name="user[name]" value="<?= View::e((string)$user['name']) ?>" required minlength="3" maxlength="16">
                <p class="form-help">3〜16文字以内。半角英数字、ハイフン(-)、アンダーバー(_)が使用できます。（変更すると暗号化認証ファイルのログイン名も同期されます）</p>
            </div>

            <div class="form-row">
                <label for="user-avatar">プロフィール画像</label>
                <div class="avatar-upload-box">
                    <img class="avatar-image" src="<?= View::e(User::avatarUrl($user['avatar'] ?? '', (string)$user['name'])) ?>" width="72" height="72" alt="<?= View::e((string)$user['name']) ?>">
                    <div class="avatar-upload-controls">
                        <input id="user-avatar" type="file" name="avatar" accept="image/jpeg,image/png,image/gif,image/webp">
                        <p class="form-help">
                            jpg / png / gif / webp 形式（最大 <?= $maxAvatarMb ?>MB）。未設定時はイニシャルのローカルアイコンが表示されます（外部サービス通信は行いません）。
                        </p>
                        <?php if ($hasUploadedAvatar): ?>
                            <label class="checkbox-label" style="margin-top: 8px; font-weight: normal;">
                                <input type="checkbox" name="remove_avatar" value="1">
                                現在のプロフィール画像を削除して初期アイコンに戻す
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <label for="user-email">メールアドレス（任意）</label>
                <input id="user-email" type="email" name="user[email]" value="<?= View::e((string)($user['email'] ?? '')) ?>" maxlength="255" placeholder="任意入力">
                <p class="form-help">連絡先メモとして保存されます。外部サービス（Gravatar等）への送信は行いません。</p>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-large">更新する</button>
            </div>
        </form>
    </div>
</div>

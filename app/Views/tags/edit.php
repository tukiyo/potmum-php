<?php
use Potmum\Core\Config;
use Potmum\Core\View;

$tagContent = (string)$tag['content'];
$isMenu = !empty($tagInput['is_menu']);
?>
<div class="content-header">
    <div class="container">
        <h1>🏷 <?= View::e($tag['name']) ?></h1>
    </div>
</div>

<div class="container container-medium margin-top">
    <div class="panel">
        <h2 class="panel-title">タグ情報の設定</h2>
        <?php foreach ($errors as $err): ?>
            <p class="text-danger"><?= View::e($err) ?></p>
        <?php endforeach; ?>

        <form action="<?= View::e(Config::url('/tags/' . rawurlencode($tagContent))) ?>" method="post" class="form-vertical">
            <input type="hidden" name="_method" value="PUT">
            <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">

            <div class="form-row">
                <label>URL</label>
                <p class="wrap text-muted"><?= View::e(Config::fullUrl('/tags/' . rawurlencode($tagContent))) ?></p>
            </div>
            <div class="form-row">
                <label for="tag-name">タグ名</label>
                <input id="tag-name" type="text" name="tag[name]" value="<?= View::e((string)$tagInput['name']) ?>" required maxlength="40">
                <p class="form-help">画面に表示される文字列です。大文字・小文字の調整などに利用できます。</p>
            </div>
            <div class="form-row">
                <label>メニュー表示フラグ</label>
                <div class="radio-group">
                    <label><input type="radio" name="tag[is_menu]" value="1" <?= $isMenu ? 'checked' : '' ?>> 表示する</label>
                    <label><input type="radio" name="tag[is_menu]" value="0" <?= !$isMenu ? 'checked' : '' ?>> 表示しない</label>
                </div>
                <p class="form-help">サイドバーのタグメニューに固定表示します。</p>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-large">更新する</button>
            </div>
        </form>
    </div>
</div>

<?php
use Potmum\Core\Config;
use Potmum\Core\View;
?>
<ul class="tabs">
    <li class="<?= $mode === 'setting' ? 'is-active' : '' ?>">
        <a href="<?= View::e(Config::url('/setting')) ?>">ユーザー設定</a>
    </li>
    <li class="<?= $mode === 'password' ? 'is-active' : '' ?>">
        <a href="<?= View::e(Config::url('/setting/password')) ?>">パスワード変更</a>
    </li>
    <li class="<?= $mode === '2fa' ? 'is-active' : '' ?>">
        <a href="<?= View::e(Config::url('/setting/2fa')) ?>">2要素認証</a>
    </li>
    <li class="<?= $mode === 'history' ? 'is-active' : '' ?>">
        <a href="<?= View::e(Config::url('/setting/history')) ?>">ログイン・編集履歴</a>
    </li>
    <li class="<?= $mode === 'images' ? 'is-active' : '' ?>">
        <a href="<?= View::e(Config::url('/setting/images')) ?>">画像管理・未使用画像削除</a>
    </li>
    <?php if (!empty($isAdmin)): ?>
        <li class="<?= $mode === 'site' ? 'is-active' : '' ?>">
            <a href="<?= View::e(Config::url('/setting/site')) ?>">サイト設定</a>
        </li>
        <li class="<?= $mode === 'users' ? 'is-active' : '' ?>">
            <a href="<?= View::e(Config::url('/setting/users')) ?>">ユーザー管理</a>
        </li>
    <?php endif; ?>
</ul>

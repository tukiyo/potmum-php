<?php
use Potmum\Core\Config;
use Potmum\Core\View;
use Potmum\Models\User;

$userName = (string)$user['name'];
$userBase = '/@' . rawurlencode($userName);
$isMe = $currentUser !== null && (int)$currentUser['id'] === (int)$user['id'];
?>
<div class="content-header">
    <div class="container">
        <div class="user-profile">
            <img class="avatar-image" src="<?= View::e(User::avatarUrl($user['avatar'] ?? '', $userName)) ?>" alt="<?= View::e($userName) ?>">
            <div>
                <h1><?= View::e($userName) ?></h1>
                <div class="user-profile-contribute">
                    <span class="contribute-num"><?= (int)$user['like_count'] ?></span> Contributes
                </div>
            </div>
        </div>
    </div>
</div>

<div class="container margin-top">
    <ul class="tabs">
        <li class="<?= $mode === 'show' ? 'is-active' : '' ?>">
            <a href="<?= View::e(Config::url($userBase)) ?>">最近の投稿</a>
        </li>
        <?php if ($isMe): ?>
            <li class="<?= $mode === 'drafts' ? 'is-active' : '' ?>">
                <a href="<?= View::e(Config::url($userBase . '/drafts')) ?>">未公開の記事</a>
            </li>
        <?php endif; ?>
        <li class="<?= $mode === 'stock_articles' ? 'is-active' : '' ?>">
            <a href="<?= View::e(Config::url($userBase . '/stocks')) ?>">ストックした記事</a>
        </li>
        <li class="<?= $mode === 'comments' ? 'is-active' : '' ?>">
            <a href="<?= View::e(Config::url($userBase . '/comments')) ?>">コメント</a>
        </li>
    </ul>

    <div class="panel">
        <?php if ($articles !== null): ?>
            <?= View::partial('articles/_list', ['articles' => $articles, 'pagination' => $pagination, 'baseUrl' => $baseUrl]) ?>
        <?php endif; ?>
        <?php if ($comments !== null): ?>
            <?= View::partial('comments/_list', ['comments' => $comments, 'mode' => 'view', 'currentUser' => $currentUser, 'csrfToken' => $csrfToken, 'pagination' => $pagination, 'baseUrl' => $baseUrl]) ?>
        <?php endif; ?>
    </div>
</div>

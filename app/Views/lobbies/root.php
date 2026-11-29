<?php
use Potmum\Core\Config;
use Potmum\Core\View;
?>
<div class="container margin-top">
    <div class="grid-main-side">
        <div class="grid-main">
            <ul class="tabs">
                <li class="<?= $mode === 'newest' ? 'is-active' : '' ?>">
                    <a href="<?= View::e(Config::url('/newest')) ?>">最近の記事</a>
                </li>
                <li class="<?= $mode === 'popular' ? 'is-active' : '' ?>">
                    <a href="<?= View::e(Config::url('/popular')) ?>">人気の記事</a>
                </li>
                <?php if (Config::commentsEnabled()): ?>
                    <li class="<?= $mode === 'comments' ? 'is-active' : '' ?>">
                        <a href="<?= View::e(Config::url('/comments')) ?>">最近のコメント</a>
                    </li>
                <?php endif; ?>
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
        <aside class="grid-side">
            <?= View::partial('tags/_menu', ['menuTags' => $menuTags]) ?>
        </aside>
    </div>
</div>

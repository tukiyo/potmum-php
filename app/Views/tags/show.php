<?php
use Potmum\Core\Config;
use Potmum\Core\View;

$tagContent = (string)$tag['content'];
?>
<div class="content-header article-header">
    <div class="container">
        <div class="grid-main-side">
            <div class="grid-main">
                <h1>🏷 <?= View::e($tag['name']) ?></h1>
                <p class="header-sub">登録記事: <?= (int)$pagination['total'] ?> 件</p>
            </div>
            <div class="grid-side text-right">
                <?php if ($currentUser !== null): ?>
                    <a class="btn btn-large btn-primary" href="<?= View::e(Config::url('/tags/' . rawurlencode($tagContent) . '/edit')) ?>">✎ 編集</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="container margin-top">
    <div class="grid-main-side">
        <div class="grid-main">
            <ul class="tabs">
                <li class="<?= $mode === 'newest' ? 'is-active' : '' ?>">
                    <a href="<?= View::e(Config::url('/tags/' . rawurlencode($tagContent))) ?>">最近の記事</a>
                </li>
                <li class="<?= $mode === 'popular' ? 'is-active' : '' ?>">
                    <a href="<?= View::e(Config::url('/tags/' . rawurlencode($tagContent) . '/popular')) ?>">人気の記事</a>
                </li>
            </ul>
            <div class="panel">
                <?= View::partial('articles/_list', ['articles' => $articles, 'pagination' => $pagination, 'baseUrl' => $baseUrl]) ?>
            </div>
        </div>
        <aside class="grid-side">
            <?= View::partial('tags/_menu', ['menuTags' => $menuTags]) ?>
        </aside>
    </div>
</div>

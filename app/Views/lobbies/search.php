<?php
use Potmum\Core\Config;
use Potmum\Core\View;

$q = (string)$searchResult['query'];
$sort = (string)($searchResult['sort'] ?? 'relevance');
?>
<div class="content-header">
    <div class="container">
        <h1>🔍 <?= View::e($q !== '' ? $q : 'すべての記事') ?></h1>
        <p class="header-sub">
            検索結果: <?= (int)$searchResult['total'] ?> 件
            <span class="search-tips">（スペース区切りAND検索 / 全角・半角・かな自動吸収 / <code>-除外語</code> / <code>tag:タグ名</code> 対応）</span>
        </p>
    </div>
</div>

<div class="container margin-top">
    <div class="grid-main-side">
        <div class="grid-main">
            <ul class="tabs">
                <li class="<?= $sort === 'relevance' ? 'is-active' : '' ?>">
                    <a href="<?= View::e(Config::url('/search?q=' . rawurlencode($q) . '&sort=relevance')) ?>">関連度順</a>
                </li>
                <li class="<?= $sort === 'newest' ? 'is-active' : '' ?>">
                    <a href="<?= View::e(Config::url('/search?q=' . rawurlencode($q) . '&sort=newest')) ?>">新着順</a>
                </li>
            </ul>
            <div class="panel">
                <?= View::partial('articles/_list', [
                    'articles' => $searchResult['items'],
                    'pagination' => $searchResult,
                    'baseUrl' => $baseUrl,
                ]) ?>
            </div>
        </div>
        <aside class="grid-side">
            <?= View::partial('tags/_menu', ['menuTags' => $menuTags]) ?>
        </aside>
    </div>
</div>

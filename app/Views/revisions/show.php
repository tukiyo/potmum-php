<?php
use Potmum\Core\Config;
use Potmum\Core\View;
use Potmum\Models\Article;

$authorName = (string)$author['name'];
$articleUrl = Config::url('/@' . rawurlencode($authorName) . '/items/' . rawurlencode((string)$article['id']));
$revUrl = $articleUrl . '/revisions/' . (int)$revision['id'];
?>
<div class="content-header article-header">
    <div class="container">
        <h1>
            <?php if ((int)$article['publish_type'] === Article::PUBLISH_PRIVATE): ?>🔒 <?php endif; ?>
            <a href="<?= View::e($articleUrl) ?>"><?= View::e($article['title']) ?></a> の編集履歴
        </h1>
        <p class="header-sub">
            <?= View::e((string)($revision['user_name'] ?? '')) ?> - <?= View::e(View::formatDateTime($revision['published_at'] ?? $revision['created_at'])) ?>
            <?php if (trim((string)($revision['note'] ?? '')) !== ''): ?>
                （<?= View::e((string)$revision['note']) ?>）
            <?php endif; ?>
        </p>
    </div>
</div>

<div class="container container-medium margin-top">
    <ul class="tabs">
        <li class="<?= $mode === 'show' ? 'is-active' : '' ?>"><a href="<?= View::e($revUrl) ?>">diff</a></li>
        <li class="<?= $mode === 'preview' ? 'is-active' : '' ?>"><a href="<?= View::e($revUrl . '/preview') ?>">プレビュー</a></li>
    </ul>

    <?php if ($mode === 'show'): ?>
        <div class="panel">
            <h3>タイトル</h3>
            <?= $diff['title'] !== '' ? $diff['title'] : '<p class="text-muted">変更なし</p>' ?>

            <h3>タグ</h3>
            <?= $diff['tags'] !== '' ? $diff['tags'] : '<p class="text-muted">変更なし</p>' ?>

            <h3>本文</h3>
            <?= $diff['body'] !== '' ? $diff['body'] : '<p class="text-muted">変更なし</p>' ?>
        </div>
    <?php else: ?>
        <div class="panel markdown">
            <?= $markdownHtml ?>
        </div>
    <?php endif; ?>
</div>

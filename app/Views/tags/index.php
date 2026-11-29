<?php
use Potmum\Core\Config;
use Potmum\Core\View;

$count = count($tags);
?>
<div class="container margin-top">
    <div class="panel">
        <h2 class="panel-title">タグ一覧</h2>
        <?php if ($count > 0): ?>
            <div class="tag-cloud">
                <?php foreach ($tags as $i => $tag): ?>
                    <?php $fontSize = 15 + (($count - $i) / $count) * 26; ?>
                    <a class="tag-cloud-word"
                       href="<?= View::e(Config::url('/tags/' . rawurlencode((string)$tag['content']))) ?>"
                       style="font-size: <?= number_format($fontSize, 1) ?>px;">
                        <?= View::e($tag['name']) ?>
                        <span class="tag-cloud-count">(<?= (int)$tag['article_count'] ?>)</span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="empty-message">タグはまだありません。</p>
        <?php endif; ?>
    </div>
</div>

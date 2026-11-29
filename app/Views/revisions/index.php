<?php
use Potmum\Core\Config;
use Potmum\Core\View;
use Potmum\Models\Article;
use Potmum\Models\User;

$authorName = (string)$author['name'];
$articleUrl = Config::url('/@' . rawurlencode($authorName) . '/items/' . rawurlencode((string)$article['id']));
?>
<div class="content-header article-header">
    <div class="container">
        <h1>
            <?php if ((int)$article['publish_type'] === Article::PUBLISH_PRIVATE): ?>🔒 <?php endif; ?>
            <a href="<?= View::e($articleUrl) ?>"><?= View::e($article['title']) ?></a> の編集履歴
        </h1>
    </div>
</div>

<div class="container container-medium margin-top">
    <div class="panel">
        <?php if (!empty($revisions)): ?>
            <ul class="article-list">
                <?php foreach ($revisions as $rev): ?>
                    <li>
                        <a class="article-avatar" href="<?= View::e(Config::url('/@' . rawurlencode((string)$rev['user_name']))) ?>">
                            <img class="avatar-image" src="<?= View::e(User::avatarUrl($rev['user_avatar'] ?? '', (string)$rev['user_name'])) ?>" alt="<?= View::e((string)$rev['user_name']) ?>">
                        </a>
                        <div class="article-content">
                            <div class="article-author">
                                <a href="<?= View::e(Config::url('/@' . rawurlencode((string)$rev['user_name']))) ?>"><?= View::e((string)$rev['user_name']) ?></a>
                                が <?= View::e(View::formatDateTime($rev['published_at'] ?? $rev['created_at'])) ?> に投稿
                            </div>
                            <div class="article-title">
                                <a href="<?= View::e($articleUrl . '/revisions/' . (int)$rev['id']) ?>">
                                    <?= View::e(trim((string)($rev['note'] ?? '')) !== '' ? (string)$rev['note'] : (string)$rev['title']) ?>
                                </a>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="empty-message">編集履歴はありません。</p>
        <?php endif; ?>
    </div>
</div>

<?php
use Potmum\Core\Config;
use Potmum\Core\View;
use Potmum\Models\Article;
use Potmum\Models\User;
?>
<?php if (!empty($articles)): ?>
    <ul class="article-list">
        <?php foreach ($articles as $article): ?>
            <?php
            $userName = (string)$article['user_name'];
            $articleUrl = Config::url('/@' . rawurlencode($userName) . '/items/' . rawurlencode((string)$article['id']));
            $userUrl = Config::url('/@' . rawurlencode($userName));
            $isPrivate = (int)$article['publish_type'] === Article::PUBLISH_PRIVATE;
            $isDraft = empty($article['published_at']) || (int)$article['publish_type'] === Article::PUBLISH_DRAFT;
            ?>
            <li>
                <a class="article-avatar" href="<?= View::e($userUrl) ?>">
                    <img class="avatar-image" src="<?= View::e(User::avatarUrl($article['user_avatar'] ?? '', $userName)) ?>" alt="<?= View::e($userName) ?>">
                </a>
                <div class="article-content">
                    <div class="article-author">
                        <?php if (!$isDraft): ?>
                            <a href="<?= View::e($userUrl) ?>"><?= View::e($userName) ?></a>
                            が <?= View::e(View::formatDate($article['published_at'] ?? $article['created_at'])) ?> に投稿
                            <?php if ($isPrivate): ?>
                                <span class="badge badge-muted">[限定公開]</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-danger">[編集中]</span>
                            <span class="text-muted">(最終更新: <?= View::e(View::formatDateTime($article['updated_at'])) ?>)</span>
                        <?php endif; ?>
                    </div>
                    <div class="article-title">
                        <a href="<?= View::e($isDraft ? $articleUrl . '/edit' : $articleUrl) ?>">
                            <?php if ($isPrivate): ?>🔒 <?php endif; ?>
                            <?= View::e($article['title']) ?>
                        </a>
                    </div>
                    <?php if (!empty($article['search_snippet_html'])): ?>
                        <p class="article-search-snippet"><?= $article['search_snippet_html'] ?></p>
                    <?php endif; ?>
                    <div class="article-meta-row">
                        <ul class="article-tags">
                            <?php foreach ($article['tags'] ?? [] as $tag): ?>
                                <li>
                                    <a href="<?= View::e(Config::url('/tags/' . rawurlencode((string)$tag['content']))) ?>">
                                        <?= View::e($tag['name']) ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <ul class="article-status-box">
                            <li title="いいね">♥ <?= (int)$article['like_count'] ?></li>
                            <?php if (Config::commentsEnabled()): ?>
                                <li title="コメント">💬 <?= (int)$article['comment_count'] ?></li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if (!empty($pagination) && $pagination['total_pages'] > 1): ?>
        <?php
        $cur = (int)$pagination['page'];
        $totalPages = (int)$pagination['total_pages'];
        $sep = str_contains($baseUrl, '?') ? '&' : '?';
        $pageLink = static fn(int $p): string => Config::url($baseUrl) . $sep . 'page=' . $p;
        ?>
        <nav class="pagination" aria-label="ページネーション">
            <?php if ($cur > 1): ?>
                <a class="page-link" href="<?= View::e($pageLink($cur - 1)) ?>">&laquo; 前へ</a>
            <?php endif; ?>
            <?php for ($p = max(1, $cur - 3); $p <= min($totalPages, $cur + 3); $p++): ?>
                <?php if ($p === $cur): ?>
                    <span class="page-link is-current"><?= $p ?></span>
                <?php else: ?>
                    <a class="page-link" href="<?= View::e($pageLink($p)) ?>"><?= $p ?></a>
                <?php endif; ?>
            <?php endfor; ?>
            <?php if ($cur < $totalPages): ?>
                <a class="page-link" href="<?= View::e($pageLink($cur + 1)) ?>">次へ &raquo;</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php else: ?>
    <p class="empty-message">記事はありません。</p>
<?php endif; ?>

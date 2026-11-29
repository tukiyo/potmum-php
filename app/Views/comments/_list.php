<?php
use Potmum\Core\Config;
use Potmum\Core\Markdown;
use Potmum\Core\View;
use Potmum\Models\Article;
use Potmum\Models\User;

$mode = $mode ?? 'article';
?>
<?php if (!empty($comments)): ?>
    <ul class="comment-list">
        <?php foreach ($comments as $c): ?>
            <?php
            $commentUser = (string)$c['user_name'];
            $artUser = (string)$c['article_user_name'];
            $artUrl = Config::url('/@' . rawurlencode($artUser) . '/items/' . rawurlencode((string)$c['article_id']));
            $htmlBody = Markdown::toHtml((string)$c['body']);
            ?>
            <li class="comment-item" id="comment-<?= (int)$c['id'] ?>">
                <div class="comment-header <?= $mode === 'view' ? 'is-small' : '' ?>">
                    <a class="comment-avatar" href="<?= View::e(Config::url('/@' . rawurlencode($commentUser))) ?>">
                        <img class="avatar-image" src="<?= View::e(User::avatarUrl($c['user_avatar'] ?? '', $commentUser)) ?>" alt="<?= View::e($commentUser) ?>">
                    </a>
                    <div class="comment-meta">
                        <?php if ($mode === 'view'): ?>
                            <a href="<?= View::e(Config::url('/@' . rawurlencode($commentUser))) ?>"><?= View::e($commentUser) ?></a>
                            が
                            <a href="<?= View::e($artUrl) ?>">
                                <?php if ((int)($c['article_publish_type'] ?? 2) === Article::PUBLISH_PRIVATE): ?>🔒 <?php endif; ?>
                                <?= View::e((string)$c['article_title']) ?>
                            </a>
                            にコメント
                        <?php else: ?>
                            <a class="comment-author" href="<?= View::e(Config::url('/@' . rawurlencode($commentUser))) ?>"><?= View::e($commentUser) ?></a>
                            <span class="comment-contribute"><?= (int)($c['user_like_count'] ?? 0) ?> contribution</span>
                        <?php endif; ?>
                    </div>
                    <div class="comment-date">
                        <a href="<?= View::e($artUrl . '#comment-' . (int)$c['id']) ?>">
                            <?= View::e(View::formatDateTime($c['created_at'])) ?>
                        </a>
                        <?php if ($currentUser !== null && (int)$currentUser['id'] === (int)$c['user_id']): ?>
                            <form action="<?= View::e(Config::url('/comments/' . (int)$c['id'])) ?>" method="post" class="inline-form" onsubmit="return confirm('本当に削除してもよろしいですか？');">
                                <input type="hidden" name="_method" value="DELETE">
                                <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                                <button type="submit" class="comment-delete-btn" title="削除する">&times;</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($mode === 'view'): ?>
                    <div class="comment-body comment-excerpt">
                        <?= View::e(View::truncate($htmlBody, 80)) ?>
                    </div>
                <?php else: ?>
                    <div class="comment-body markdown">
                        <?= $htmlBody ?>
                    </div>
                <?php endif; ?>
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
        <nav class="pagination">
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
    <p class="empty-message">コメントはありません。</p>
<?php endif; ?>

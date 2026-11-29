<?php
use Potmum\Core\Config;
use Potmum\Core\View;
use Potmum\Models\Article;
use Potmum\Models\User;

$authorName = (string)$author['name'];
$articleId = (string)$article['id'];
$articleBase = '/@' . rawurlencode($authorName) . '/items/' . rawurlencode($articleId);
$isOwner = $currentUser !== null && (int)$currentUser['id'] === (int)$author['id'];
$isPrivate = (int)$article['publish_type'] === Article::PUBLISH_PRIVATE;
$isPublic = (int)$article['publish_type'] === Article::PUBLISH_PUBLIC;
$commentsEnabled = Config::commentsEnabled();
?>
<div class="article-viewer">
    <div class="content-header article-header">
        <div class="container">
            <div class="grid-main-side">
                <div class="grid-main">
                    <h1 class="article-title">
                        <?php if ($isPrivate): ?><span class="no-print">🔒 </span><?php endif; ?>
                        <?= View::e($article['title']) ?>
                    </h1>
                    <ul class="article-header-tags">
                        <?php if (!empty($article['tags'])): ?>
                            <?php foreach ($article['tags'] as $tag): ?>
                                <li>
                                    <a class="tag-content" href="<?= View::e(Config::url('/tags/' . rawurlencode((string)$tag['content']))) ?>"><?= View::e($tag['name']) ?></a>
                                    <?php if ($isPublic): ?>
                                        <a class="tag-count" href="<?= View::e(Config::url('/tags/' . rawurlencode((string)$tag['content']))) ?>"><?= (int)$tag['article_count'] ?></a>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <li class="no-tags">登録タグはありません</li>
                        <?php endif; ?>
                    </ul>
                    <div class="article-author">
                        <a href="<?= View::e(Config::url('/@' . rawurlencode($authorName))) ?>">
                            <img class="avatar-image no-print" src="<?= View::e(User::avatarUrl($author['avatar'] ?? '', $authorName)) ?>" alt="<?= View::e($authorName) ?>">
                            <?= View::e($authorName) ?>
                        </a>
                        <span class="no-print">が </span><span class="print-only"> / </span><?= View::e(View::formatDate($article['published_at'] ?? $article['created_at'])) ?><span class="no-print"> に投稿 -
                        <a href="<?= View::e(Config::url($articleBase . '/revisions')) ?>">
                            編集履歴(<?= (int)$revisionsCount ?>)
                        </a>
                        -
                        <a href="<?= View::e(Config::url($articleBase . '.md')) ?>">Markdown</a>
                        -
                        <a href="#" class="js-print-page">印刷</a></span>
                    </div>
                </div>
                <div class="grid-side">
                    <ul class="article-score">
                        <li>
                            <div class="score-num"><?= (int)$article['view_count'] ?></div>
                            <div class="score-label">View</div>
                        </li>
                        <li>
                            <div class="score-num js-like-count"><?= (int)$article['like_count'] ?></div>
                            <div class="score-label">いいね</div>
                        </li>
                        <?php if ($commentsEnabled): ?>
                            <li>
                                <div class="score-num"><?= (int)$article['comment_count'] ?></div>
                                <div class="score-label">コメント</div>
                            </li>
                        <?php endif; ?>
                    </ul>
                    <div class="article-actions">
                        <?php if ($isOwner): ?>
                            <a class="btn btn-large btn-primary" href="<?= View::e(Config::url($articleBase . '/edit')) ?>">✎ 編集する</a>
                            <form action="<?= View::e(Config::url($articleBase)) ?>" method="post" class="inline-form" onsubmit="return confirm('この記事を削除してもよろしいでしょうか？');">
                                <input type="hidden" name="_method" value="DELETE">
                                <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                                <button type="submit" class="btn btn-large btn-danger-outline">削除</button>
                            </form>
                        <?php elseif ($currentUser !== null): ?>
                            <button type="button"
                                    class="btn btn-large js-toggle-btn <?= $isLiked ? 'btn-success' : 'btn-primary' ?>"
                                    data-url="<?= View::e(Config::url($articleBase . '/like.json')) ?>"
                                    data-checked="<?= $isLiked ? '1' : '0' ?>"
                                    data-label-on="♥ いいね済み"
                                    data-label-off="♡ いいね"
                                    data-update-count=".js-like-count">
                                <?= $isLiked ? '♥ いいね済み' : '♡ いいね' ?>
                            </button>
                            <button type="button"
                                    class="btn btn-large js-toggle-btn <?= $isStocked ? 'btn-success' : 'btn-primary' ?>"
                                    data-url="<?= View::e(Config::url($articleBase . '/stock.json')) ?>"
                                    data-checked="<?= $isStocked ? '1' : '0' ?>"
                                    data-label-on="✓ ストック済み"
                                    data-label-off="📁 ストック">
                                <?= $isStocked ? '✓ ストック済み' : '📁 ストック' ?>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php if ($isPrivate): ?>
            <div class="content-header-alert">
                <div class="container">🔒 この記事はURLを知る人だけがアクセスできる限定公開記事です</div>
            </div>
        <?php endif; ?>
    </div>

    <div class="container margin-top">
        <div class="grid-main-side">
            <div class="grid-main">
                <article class="panel markdown">
                    <?= $markdownHtml ?>
                </article>

                <?php if ($commentsEnabled): ?>
                <section class="comments-section">
                    <h3>コメント (<?= count($comments) ?>)</h3>
                    <?php if (!empty($comments)): ?>
                        <div class="panel">
                            <?= View::partial('comments/_list', [
                                'comments' => $comments,
                                'mode' => 'article',
                                'currentUser' => $currentUser,
                                'csrfToken' => $csrfToken,
                            ]) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($currentUser !== null): ?>
                        <div class="js-comment-form margin-top"
                             data-post-url="<?= View::e(Config::url($articleBase . '/comments.json')) ?>"
                             data-preview-url="<?= View::e(Config::url('/comments/preview.json')) ?>">
                            <ul class="tabs">
                                <li class="is-active js-comment-tab-edit"><a href="#">コメント</a></li>
                                <li class="js-comment-tab-preview"><a href="#">プレビュー</a></li>
                            </ul>
                            <div class="panel">
                                <form class="js-comment-submit-form">
                                    <div class="js-comment-edit-area">
                                        <textarea class="js-comment-body" rows="5" maxlength="2048" placeholder="Markdownでコメントを記述できます"></textarea>
                                    </div>
                                    <div class="js-comment-preview-area markdown" style="display:none; min-height: 100px;"></div>
                                    <div class="comment-form-footer">
                                        <span class="js-comment-count text-muted">2048</span>
                                        <button type="submit" class="btn btn-primary js-comment-submit">コメント投稿</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">コメントを投稿するためにはログインが必要です。</p>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
            </div>

            <aside class="grid-side article-sidebar">
                <div class="panel sidebar-author">
                    <a class="sidebar-author-head" href="<?= View::e(Config::url('/@' . rawurlencode($authorName))) ?>">
                        <img class="avatar-image" src="<?= View::e(User::avatarUrl($author['avatar'] ?? '', $authorName)) ?>" width="48" height="48" alt="<?= View::e($authorName) ?>">
                        <div>
                            <div class="sidebar-author-name"><?= View::e($authorName) ?></div>
                            <div class="text-muted small"><?= (int)$author['like_count'] ?> Contributes</div>
                        </div>
                    </a>
                    <?php if (!empty($popularArticles)): ?>
                        <h4 class="sidebar-heading">人気の投稿</h4>
                        <ul class="sidebar-list">
                            <?php foreach ($popularArticles as $pop): ?>
                                <li>
                                    <a href="<?= View::e(Config::url('/@' . rawurlencode($authorName) . '/items/' . rawurlencode((string)$pop['id']))) ?>">
                                        <?= View::e($pop['title']) ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <?php if ($tocHtml !== ''): ?>
                    <div class="panel article-index">
                        <h4 class="sidebar-heading" style="margin-top:0;">見出し</h4>
                        <?= $tocHtml ?>
                    </div>
                <?php endif; ?>
            </aside>
        </div>
    </div>
</div>

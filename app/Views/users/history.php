<?php
use Potmum\Core\Config;
use Potmum\Core\View;
use Potmum\Models\User;

$badgeMeta = [
    'edit_public' => ['記事編集（公開）', 'badge-primary'],
    'edit_private' => ['記事編集（限定）', 'badge-warning'],
    'edit_draft' => ['下書き保存', 'badge-muted'],
    'login_success' => ['ログイン成功', 'badge-success'],
    'login_failed' => ['ログイン失敗', 'badge-warning'],
    'login_locked' => ['ログインロック', 'badge-danger'],
    '2fa_failed' => ['2FA失敗', 'badge-warning'],
    '2fa_locked' => ['2FAロック', 'badge-danger'],
];
?>
<div class="container margin-top">
    <?= View::partial('users/_setting_tabs', ['mode' => 'history', 'isAdmin' => $isAdmin]) ?>

    <div class="panel">
        <div class="images-header-row" style="margin-bottom: 14px;">
            <div>
                <h2 class="panel-title" style="margin-bottom:4px;">ログイン・編集履歴</h2>
                <p class="text-muted small" style="margin:0;">
                    <?php if (!empty($isAdmin)): ?>
                        全ユーザーのログイン履歴および記事の編集履歴を確認できます。
                    <?php else: ?>
                        自分のログイン履歴と、閲覧可能な記事の編集履歴を確認できます。
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <div class="stats-grid stats-grid-3">
            <div class="stat-card">
                <div class="stat-label">記事の編集履歴</div>
                <div class="stat-value"><?= (int)$counts['edits'] ?> <span class="stat-unit">件</span></div>
                <div class="stat-sub">最新300件から集計</div>
            </div>
            <div class="stat-card stat-card-ok">
                <div class="stat-label">ログイン成功</div>
                <div class="stat-value"><?= (int)$counts['login_success'] ?> <span class="stat-unit">件</span></div>
                <div class="stat-sub">過去90日間の記録</div>
            </div>
            <div class="stat-card <?= (int)$counts['login_fail'] > 0 ? 'stat-card-warn' : '' ?>">
                <div class="stat-label">ログイン失敗 / 2FA失敗</div>
                <div class="stat-value"><?= (int)$counts['login_fail'] ?> <span class="stat-unit">件</span></div>
                <div class="stat-sub">不正ログイン監視</div>
            </div>
        </div>

        <div class="filter-bar">
            <a class="filter-pill <?= $tab === 'all' ? 'is-active' : '' ?>" href="<?= View::e(Config::url('/setting/history?tab=all')) ?>">
                すべて (<?= (int)$counts['all'] ?>)
            </a>
            <a class="filter-pill <?= $tab === 'edits' ? 'is-active' : '' ?>" href="<?= View::e(Config::url('/setting/history?tab=edits')) ?>">
                編集履歴 (<?= (int)$counts['edits'] ?>)
            </a>
            <a class="filter-pill <?= $tab === 'logins' ? 'is-active' : '' ?>" href="<?= View::e(Config::url('/setting/history?tab=logins')) ?>">
                ログイン履歴 (<?= (int)$counts['logins'] ?>)
            </a>
        </div>

        <?php if (!empty($items)): ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width:148px;">日時</th>
                            <th style="width:140px;">種別</th>
                            <th style="width:140px;">ユーザー</th>
                            <th>内容</th>
                            <th style="width:130px;">補足 / 操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <?php
                            $ev = (string)$item['event_type'];
                            [$label, $badgeClass] = $badgeMeta[$ev] ?? [$ev, 'badge-muted'];
                            $uname = (string)$item['username'];
                            ?>
                            <tr>
                                <td class="small text-muted"><?= View::e(View::formatDateTime((string)$item['occurred_at'])) ?></td>
                                <td><span class="badge <?= View::e($badgeClass) ?>"><?= View::e($label) ?></span></td>
                                <td class="small">
                                    <?php if ($uname !== ''): ?>
                                        <a href="<?= View::e(Config::url('/@' . rawurlencode($uname))) ?>" style="display:inline-flex; align-items:center; gap:6px;">
                                            <?php if ($item['kind'] === 'edit'): ?>
                                                <img class="avatar-image" src="<?= View::e(User::avatarUrl((string)$item['avatar'], $uname)) ?>" width="20" height="20" alt="">
                                            <?php endif; ?>
                                            <span><?= View::e($uname) ?></span>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="wrap">
                                    <?php if ($item['kind'] === 'edit'): ?>
                                        <a href="<?= View::e((string)$item['article_url']) ?>">
                                            <?php if (!empty($item['is_private'])): ?>🔒 <?php endif; ?>
                                            <strong><?= View::e((string)$item['title']) ?></strong>
                                        </a>
                                    <?php else: ?>
                                        <span class="small text-muted"><?= View::e((string)$item['detail']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <?php if ($item['kind'] === 'edit'): ?>
                                        <?php if ($item['diff_url'] !== ''): ?>
                                            <a class="btn btn-small" href="<?= View::e((string)$item['diff_url']) ?>">差分を見る</a>
                                        <?php else: ?>
                                            <a class="btn btn-small" href="<?= View::e((string)$item['article_url']) ?>">編集を続ける</a>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <code><?= View::e((string)$item['ip_address']) ?></code>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($pagination['total_pages'] > 1): ?>
                <nav class="pagination" aria-label="ページネーション">
                    <?php
                    $cur = (int)$pagination['page'];
                    $totalPages = (int)$pagination['total_pages'];
                    $pageUrl = static fn(int $p): string => Config::url('/setting/history?tab=' . rawurlencode($tab) . '&page=' . $p);
                    ?>
                    <?php if ($cur > 1): ?>
                        <a class="page-link" href="<?= View::e($pageUrl($cur - 1)) ?>">&laquo; 前へ</a>
                    <?php endif; ?>
                    <?php for ($p = max(1, $cur - 3); $p <= min($totalPages, $cur + 3); $p++): ?>
                        <?php if ($p === $cur): ?>
                            <span class="page-link is-current"><?= $p ?></span>
                        <?php else: ?>
                            <a class="page-link" href="<?= View::e($pageUrl($p)) ?>"><?= $p ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    <?php if ($cur < $totalPages): ?>
                        <a class="page-link" href="<?= View::e($pageUrl($cur + 1)) ?>">次へ &raquo;</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php else: ?>
            <p class="empty-message">表示する履歴はありません。</p>
        <?php endif; ?>
    </div>
</div>

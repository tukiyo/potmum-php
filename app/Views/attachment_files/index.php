<?php
use Potmum\Core\Config;
use Potmum\Core\View;
?>
<div class="container margin-top">
    <?= View::partial('users/_setting_tabs', ['mode' => 'images', 'isAdmin' => $isAdmin]) ?>

    <div class="panel">
        <div class="images-header-row">
            <div>
                <h2 class="panel-title" style="margin-bottom:4px;">アップロード画像の管理・未使用画像削除</h2>
                <p class="text-muted small" style="margin:0;">
                    記事の最新本文・下書き・コメントのどこからも参照されていない画像を一覧表示し、個別または一括で削除できます。
                    <?php if (!$canManageAll): ?>
                        （自分がアップロードした画像のみ表示中）
                    <?php endif; ?>
                </p>
            </div>
            <div class="images-bulk-quick" style="display:flex; gap:8px; flex-wrap:wrap;">
                <?php if (!empty($gdAvailable) && !empty($compressible['count'])): ?>
                    <form action="<?= View::e(Config::url('/setting/images/compress')) ?>" method="post" class="inline-form"
                          onsubmit="return confirm('アップロード済みの未圧縮画像 <?= (int)$compressible['count'] ?> 件（現在 <?= View::e(View::formatBytes((int)$compressible['total_bytes'])) ?>）を最大1920pxのWebP形式へ再圧縮します。\n記事・コメント内の画像URLも自動で書き換えます。実行しますか？');">
                        <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                        <input type="hidden" name="filter" value="<?= View::e($filter) ?>">
                        <button type="submit" class="btn btn-primary">
                            🗜 既存画像を再圧縮 (<?= (int)$compressible['count'] ?>件)
                        </button>
                    </form>
                <?php elseif (empty($gdAvailable)): ?>
                    <button type="button" class="btn" disabled title="サーバーに PHP GD 拡張が未導入のため利用できません">
                        🗜 既存画像を再圧縮（PHP GD 未有効）
                    </button>
                <?php endif; ?>

                <?php if ($summary['unused_current_count'] > 0 && $filter !== 'orphans'): ?>
                    <form action="<?= View::e(Config::url('/setting/images/delete-unused')) ?>" method="post" class="inline-form"
                          onsubmit="return confirm('現在の記事・コメントで使われていない画像 <?= (int)$summary['unused_current_count'] ?> 件（<?= View::e(View::formatBytes($summary['reclaimable_bytes'])) ?>）をすべて削除します。\n削除した画像は元に戻せません。実行しますか？');">
                        <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                        <input type="hidden" name="mode" value="<?= $filter === 'unused_strict' ? 'strict' : 'current' ?>">
                        <button type="submit" class="btn btn-danger">
                            🗑 <?= $filter === 'unused_strict'
                                ? '完全未使用画像を一括削除 (' . (int)$summary['completely_unused_count'] . '件)'
                                : '未使用画像を一括削除 (' . (int)$summary['unused_current_count'] . '件)' ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-label">総アップロード画像</div>
                <div class="stat-value"><?= (int)$summary['total_count'] ?> <span class="stat-unit">件</span></div>
                <div class="stat-sub"><?= View::e(View::formatBytes($summary['total_bytes'])) ?></div>
            </div>
            <div class="stat-card stat-card-ok">
                <div class="stat-label">使用中（記事・コメント）</div>
                <div class="stat-value"><?= (int)$summary['used_count'] ?> <span class="stat-unit">件</span></div>
                <div class="stat-sub">現在参照あり</div>
            </div>
            <div class="stat-card stat-card-warn">
                <div class="stat-label">未使用（削除候補）</div>
                <div class="stat-value"><?= (int)$summary['unused_current_count'] ?> <span class="stat-unit">件</span></div>
                <div class="stat-sub">
                    完全未使用 <?= (int)$summary['completely_unused_count'] ?>件 / 過去履歴のみ <?= (int)$summary['past_revision_only_count'] ?>件
                </div>
            </div>
            <div class="stat-card stat-card-danger">
                <div class="stat-label">削減可能容量</div>
                <div class="stat-value"><?= View::e(View::formatBytes($summary['reclaimable_bytes'])) ?></div>
                <div class="stat-sub">
                    <?php if ($summary['orphan_count'] > 0): ?>
                        + DB未登録 <?= (int)$summary['orphan_count'] ?>件
                    <?php else: ?>
                        ディスク実ファイル合計
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="filter-bar">
            <a class="filter-pill <?= $filter === 'unused_current' ? 'is-active' : '' ?>" href="<?= View::e(Config::url('/setting/images?filter=unused_current')) ?>">
                未使用（最新記事・コメントで未使用） (<?= (int)$summary['unused_current_count'] ?>)
            </a>
            <a class="filter-pill <?= $filter === 'unused_strict' ? 'is-active' : '' ?>" href="<?= View::e(Config::url('/setting/images?filter=unused_strict')) ?>">
                完全未使用（過去履歴にもなし） (<?= (int)$summary['completely_unused_count'] ?>)
            </a>
            <a class="filter-pill <?= $filter === 'used' ? 'is-active' : '' ?>" href="<?= View::e(Config::url('/setting/images?filter=used')) ?>">
                使用中 (<?= (int)$summary['used_count'] ?>)
            </a>
            <a class="filter-pill <?= $filter === 'all' ? 'is-active' : '' ?>" href="<?= View::e(Config::url('/setting/images?filter=all')) ?>">
                すべて (<?= (int)$summary['total_count'] ?>)
            </a>
            <?php if ($canManageAll && $summary['orphan_count'] > 0): ?>
                <a class="filter-pill <?= $filter === 'orphans' ? 'is-active' : '' ?>" href="<?= View::e(Config::url('/setting/images?filter=orphans')) ?>">
                    DB未登録ファイル (<?= (int)$summary['orphan_count'] ?>)
                </a>
            <?php endif; ?>
        </div>

        <?php if ($filter === 'orphans'): ?>
            <?php if (!empty($orphans)): ?>
                <form action="<?= View::e(Config::url('/setting/images/delete-orphans')) ?>" method="post" class="js-image-bulk-form">
                    <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                    <div class="bulk-toolbar">
                        <label class="checkbox-label">
                            <input type="checkbox" class="js-select-all-images"> 未使用の未登録ファイルをすべて選択
                        </label>
                        <button type="submit" class="btn btn-danger btn-small" onclick="return confirm('選択したDB未登録ファイルをディスクから削除しますか？');">
                            選択したファイルを削除
                        </button>
                    </div>
                    <div class="table-wrap">
                        <table class="data-table images-table">
                            <thead>
                                <tr>
                                    <th style="width:36px;"></th>
                                    <th style="width:96px;">プレビュー</th>
                                    <th>ファイル名</th>
                                    <th>サイズ</th>
                                    <th>更新日時</th>
                                    <th>状態</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orphans as $o): ?>
                                    <tr>
                                        <td>
                                            <?php if ($o['status'] !== 'used'): ?>
                                                <input type="checkbox" class="js-image-checkbox" name="files[]" value="<?= View::e($o['file']) ?>">
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="<?= View::e($o['url']) ?>" target="_blank" rel="noopener noreferrer">
                                                <img class="img-thumb" src="<?= View::e($o['url']) ?>" alt="" loading="lazy">
                                            </a>
                                        </td>
                                        <td class="wrap small">
                                            <code><?= View::e($o['file']) ?></code>
                                        </td>
                                        <td class="small"><?= View::e(View::formatBytes($o['size_bytes'])) ?></td>
                                        <td class="small text-muted"><?= View::e($o['modified_at']) ?></td>
                                        <td>
                                            <?php if ($o['status'] === 'used'): ?>
                                                <span class="badge badge-success">使用中（削除保護）</span>
                                            <?php elseif ($o['status'] === 'past_revision_only'): ?>
                                                <span class="badge badge-warning">過去履歴のみ</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">完全未使用</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </form>
            <?php else: ?>
                <p class="empty-message">DB未登録の孤立ファイルはありません。</p>
            <?php endif; ?>
        <?php else: ?>
            <?php if (!empty($items)): ?>
                <form action="<?= View::e(Config::url('/setting/images/delete')) ?>" method="post" class="js-image-bulk-form">
                    <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                    <input type="hidden" name="filter" value="<?= View::e($filter) ?>">
                    <div class="bulk-toolbar">
                        <label class="checkbox-label">
                            <input type="checkbox" class="js-select-all-images"> 選択可能な画像をすべて選択
                        </label>
                        <div class="bulk-toolbar-right">
                            <span class="small text-muted js-selected-count">0 件選択中</span>
                            <button type="submit" class="btn btn-danger btn-small js-bulk-delete-btn" disabled
                                    onclick="return confirm('選択した画像を削除しますか？\n（ファイル本体とDBレコードが削除され、元に戻せません）');">
                                選択した画像を削除
                            </button>
                        </div>
                    </div>

                    <div class="table-wrap">
                        <table class="data-table images-table">
                            <thead>
                                <tr>
                                    <th style="width:36px;"></th>
                                    <th style="width:96px;">プレビュー</th>
                                    <th>ファイル情報</th>
                                    <th>状態 / 参照元</th>
                                    <th>サイズ</th>
                                    <th>操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $item): ?>
                                    <?php $isUsed = $item['status'] === 'used'; ?>
                                    <tr class="<?= $isUsed ? 'row-used' : 'row-unused' ?>">
                                        <td>
                                            <?php if (!$isUsed): ?>
                                                <input type="checkbox" class="js-image-checkbox" name="ids[]" value="<?= (int)$item['id'] ?>">
                                            <?php else: ?>
                                                <span title="使用中のため一括削除対象外">🔒</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($item['exists_on_disk']): ?>
                                                <a href="<?= View::e($item['url']) ?>" target="_blank" rel="noopener noreferrer">
                                                    <img class="img-thumb" src="<?= View::e($item['url']) ?>" alt="" loading="lazy">
                                                </a>
                                            <?php else: ?>
                                                <div class="img-missing">ファイル欠損</div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="wrap small">
                                                <a href="<?= View::e($item['url']) ?>" target="_blank" rel="noopener noreferrer">
                                                    <code><?= View::e($item['file']) ?></code>
                                                </a>
                                            </div>
                                            <div class="small text-muted">
                                                投稿者: <a href="<?= View::e(Config::url('/@' . rawurlencode($item['user_name']))) ?>"><?= View::e($item['user_name']) ?></a>
                                                / <?= View::e(View::formatDateTime($item['created_at'])) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($item['status'] === 'used'): ?>
                                                <span class="badge badge-success">使用中</span>
                                                <ul class="ref-list">
                                                    <?php foreach ($item['current_articles'] as $ref): ?>
                                                        <li>
                                                            記事:
                                                            <a href="<?= View::e(Config::url('/@' . rawurlencode($ref['user_name']) . '/items/' . rawurlencode($ref['id']))) ?>">
                                                                <?= View::e($ref['title']) ?>
                                                            </a>
                                                        </li>
                                                    <?php endforeach; ?>
                                                    <?php foreach ($item['comments'] as $ref): ?>
                                                        <li>
                                                            コメント:
                                                            <a href="<?= View::e(Config::url('/@' . rawurlencode($ref['article_user_name']) . '/items/' . rawurlencode($ref['article_id']) . '#comment-' . (int)$ref['id'])) ?>">
                                                                <?= View::e($ref['article_title']) ?>
                                                            </a>
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php elseif ($item['status'] === 'past_revision_only'): ?>
                                                <span class="badge badge-warning">最新記事で未使用（過去履歴のみ）</span>
                                                <ul class="ref-list">
                                                    <?php foreach ($item['past_revisions'] as $ref): ?>
                                                        <li>
                                                            過去履歴:
                                                            <?php if ($ref['article_user_name'] !== ''): ?>
                                                                <a href="<?= View::e(Config::url('/@' . rawurlencode($ref['article_user_name']) . '/items/' . rawurlencode($ref['article_id']) . '/revisions/' . (int)$ref['revision_id'])) ?>">
                                                                    <?= View::e($ref['article_title']) ?>
                                                                </a>
                                                            <?php else: ?>
                                                                <?= View::e($ref['article_title']) ?>
                                                            <?php endif; ?>
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php else: ?>
                                                <span class="badge badge-danger">完全未使用</span>
                                                <div class="small text-muted">記事・コメント・編集履歴のいずれにも参照なし</div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small">
                                            <?= $item['exists_on_disk'] ? View::e(View::formatBytes($item['size_bytes'])) : '<span class="text-danger">0 B (欠損)</span>' ?>
                                        </td>
                                        <td>
                                            <?php if (!$isUsed): ?>
                                                <button type="button"
                                                        class="btn btn-small btn-danger js-single-delete-image"
                                                        data-id="<?= (int)$item['id'] ?>"
                                                        data-filename="<?= View::e($item['file']) ?>">
                                                    削除
                                                </button>
                                            <?php else: ?>
                                                <span class="small text-muted">保護中</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </form>

                <!-- Hidden single delete form -->
                <form action="<?= View::e(Config::url('/setting/images/delete')) ?>" method="post" class="js-single-delete-form" style="display:none;">
                    <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                    <input type="hidden" name="filter" value="<?= View::e($filter) ?>">
                    <input type="hidden" name="ids[]" class="js-single-delete-id" value="">
                </form>
            <?php else: ?>
                <p class="empty-message">
                    <?= $filter === 'unused_current' || $filter === 'unused_strict'
                        ? '未使用の画像はありません。きれいな状態です！'
                        : '該当する画像はありません。' ?>
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

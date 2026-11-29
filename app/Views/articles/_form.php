<?php
use Potmum\Core\Config;
use Potmum\Core\Session;
use Potmum\Core\View;

$isEdit = !empty($article['id']);
$isDraft = empty($article['published_at']);
$userName = (string)$article['user_name'];
$deleteUrl = $isEdit
    ? Config::url('/@' . rawurlencode($userName) . '/items/' . rawurlencode((string)$article['id']))
    : '';
$csrfToken = Session::csrfToken();
$saveUrl = $isEdit
    ? Config::url('/@' . rawurlencode($userName) . '/items/' . rawurlencode((string)$article['id']) . '.json')
    : Config::url('/@' . rawurlencode($userName) . '/items.json');
$previewUrl = Config::url('/@' . rawurlencode($userName) . '/items/preview.json');
$draftsUrl = Config::url('/@' . rawurlencode($userName) . '/drafts');
$uploadUrl = Config::url('/attachment_files.json');
$globalAlert = Config::globalAlert();
$publishType = (string)$article['publish_type_str'];
$statusLabels = [
    'public_item' => '全体公開',
    'private_item' => '限定公開',
    'draft_item' => '下書き',
];
// Unpublished (new or draft) articles always display "下書き" in the top-right status pill
$statusKey = $isDraft ? 'draft_item' : $publishType;
$statusLabel = $statusLabels[$statusKey] ?? '下書き';
?>
<div class="article-editor qiita-editor js-article-editor"
     data-id="<?= View::e((string)($article['id'] ?? '')) ?>"
     data-method="<?= $isEdit ? 'PUT' : 'POST' ?>"
     data-is-published="<?= !empty($article['published_at']) ? '1' : '0' ?>"
     data-save-url="<?= View::e($saveUrl) ?>"
     data-preview-url="<?= View::e($previewUrl) ?>"
     data-drafts-url="<?= View::e($draftsUrl) ?>"
     data-upload-url="<?= View::e($uploadUrl) ?>"
     data-publish-type="<?= View::e($publishType) ?>">

    <div class="editor-header">
        <div class="editor-title-row">
            <input type="text" class="js-editor-title" placeholder="タイトルを入力してください" maxlength="64" value="<?= View::e($article['title']) ?>">
            <span class="editor-status-pill js-editor-status-pill is-<?= View::e($statusKey) ?>"><?= View::e($statusLabel) ?></span>
        </div>
        <div class="editor-tags">
            <div class="tag-form js-tag-form" data-initial-tags="<?= View::e($article['tags_text']) ?>">
                <span class="tag-form-icon" aria-hidden="true">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                </span>
                <span class="tag-chips js-tag-chips"></span>
                <input type="text" class="js-tag-input" placeholder="タグを入力してください。スペース区切りで5つまで入力できます。">
            </div>
        </div>
    </div>

    <div class="qiita-toolbar" role="toolbar" aria-label="Markdownエディタツールバー">
        <div class="qiita-toolbar-left">
            <span class="qiita-toolbar-tab is-active">本文</span>

            <div class="qiita-toolbar-group">
                <?php if (Config::useAttachmentFile()): ?>
                    <label class="qtb-btn" title="画像を挿入（ドラッグ＆ドロップ・貼り付けにも対応）">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                        <span class="qtb-label">画像</span>
                        <input type="file" class="js-picture-input" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;">
                    </label>
                <?php endif; ?>

                <div class="qtb-popover-wrap">
                    <button type="button" class="qtb-btn js-qtb-toggle" data-popover="codeblock" title="コードブロックを挿入">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="16 18 22 12 16 6"></polyline><polyline points="8 6 2 12 8 18"></polyline></svg>
                        <span class="qtb-label">コードブロック</span>
                    </button>
                    <div class="qtb-popover js-qtb-popover" data-popover-name="codeblock" role="dialog" aria-label="コードブロック挿入">
                        <div class="qtb-popover-title">コードブロックを挿入</div>
                        <div class="qtb-popover-row">
                            <label for="qtb-code-lang">言語</label>
                            <select id="qtb-code-lang" class="js-code-lang">
                                <option value="">指定なし</option>
                                <option value="php">PHP</option>
                                <option value="javascript">JavaScript</option>
                                <option value="typescript">TypeScript</option>
                                <option value="ruby">Ruby</option>
                                <option value="python">Python</option>
                                <option value="sql">SQL</option>
                                <option value="html">HTML</option>
                                <option value="css">CSS</option>
                                <option value="bash">Bash / Shell</option>
                                <option value="json">JSON</option>
                                <option value="yaml">YAML</option>
                                <option value="go">Go</option>
                                <option value="java">Java</option>
                                <option value="diff">Diff</option>
                                <option value="diff_php">Diff (PHP)</option>
                                <option value="diff_ruby">Diff (Ruby)</option>
                                <option value="diff_javascript">Diff (JavaScript)</option>
                                <option value="mermaid">Mermaid (図表)</option>
                                <option value="math">Math (数式)</option>
                            </select>
                        </div>
                        <div class="qtb-popover-row">
                            <label for="qtb-code-filename">ファイル名（任意）</label>
                            <input type="text" id="qtb-code-filename" class="js-code-filename" placeholder="例: qiita.rb" maxlength="100">
                        </div>
                        <div class="qtb-popover-actions">
                            <button type="button" class="btn btn-small js-qtb-close">キャンセル</button>
                            <button type="button" class="btn btn-small btn-qiita js-insert-codeblock">挿入</button>
                        </div>
                    </div>
                </div>

                <div class="qtb-popover-wrap">
                    <button type="button" class="qtb-btn js-qtb-toggle" data-popover="table" title="テーブルを挿入（本文で 3x2 + Tab でも作成可）">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"></rect><line x1="3" y1="9" x2="21" y2="9"></line><line x1="3" y1="15" x2="21" y2="15"></line><line x1="9" y1="3" x2="9" y2="21"></line><line x1="15" y1="3" x2="15" y2="21"></line></svg>
                        <span class="qtb-label">テーブル</span>
                    </button>
                    <div class="qtb-popover qtb-popover-table js-qtb-popover" data-popover-name="table" role="dialog" aria-label="テーブル挿入">
                        <div class="qtb-popover-title">
                            テーブルを挿入
                            <span class="table-grid-size js-table-grid-size">3列 × 2行</span>
                        </div>
                        <div class="table-grid-picker js-table-grid" role="grid" aria-label="テーブルサイズ選択"></div>
                        <div class="table-custom-row">
                            <label>列 <input type="number" class="js-table-cols" value="3" min="1" max="15"></label>
                            <span class="text-muted">×</span>
                            <label>行 <input type="number" class="js-table-rows" value="2" min="1" max="30"></label>
                            <button type="button" class="btn btn-small btn-qiita js-insert-table-custom">挿入</button>
                        </div>
                        <div class="qtb-popover-hint">ヒント: 本文で <code>3x2</code> と打って <kbd>Tab</kbd> でも作成できます</div>
                    </div>
                </div>

                <div class="qtb-popover-wrap">
                    <button type="button" class="qtb-btn js-qtb-toggle" data-popover="snippet" title="Qiita拡張記法を挿入（/コマンドでも補完可能）">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2L2 7l10 5 10-5-10-5z"></path><path d="M2 17l10 5 10-5"></path><path d="M2 12l10 5 10-5"></path></svg>
                        <span class="qtb-label">記法</span>
                    </button>
                    <div class="qtb-popover qtb-popover-menu js-qtb-popover" data-popover-name="snippet" role="menu">
                        <div class="qtb-popover-title">Qiita 拡張記法</div>
                        <button type="button" class="qtb-menu-item js-insert-snippet" data-snippet="info"><span class="qtb-dot is-info"></span>Note (補足 / info)</button>
                        <button type="button" class="qtb-menu-item js-insert-snippet" data-snippet="warn"><span class="qtb-dot is-warn"></span>Note (警告 / warn)</button>
                        <button type="button" class="qtb-menu-item js-insert-snippet" data-snippet="alert"><span class="qtb-dot is-alert"></span>Note (注意 / alert)</button>
                        <button type="button" class="qtb-menu-item js-insert-snippet" data-snippet="details">▸ 折り畳み (details)</button>
                        <button type="button" class="qtb-menu-item js-insert-snippet" data-snippet="mermaid">◇ Mermaid 図表</button>
                        <button type="button" class="qtb-menu-item js-insert-snippet" data-snippet="tasklist">☑ チェックリスト</button>
                        <button type="button" class="qtb-menu-item js-insert-snippet" data-snippet="footnote">[*] 脚注 (footnote)</button>
                        <button type="button" class="qtb-menu-item js-insert-snippet" data-snippet="reference">[1] リンク参照定義</button>
                        <button type="button" class="qtb-menu-item js-insert-snippet" data-snippet="commentout">&lt;!-- コメントアウト --&gt;</button>
                    </div>
                </div>
            </div>

            <span class="qiita-toolbar-sep" aria-hidden="true"></span>

            <button type="button" class="qtb-btn js-toggle-cheatsheet" title="Markdown記法チートシートを表示" aria-pressed="false">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                <span class="qtb-label">記法ヘルプ</span>
            </button>
        </div>

        <div class="qiita-toolbar-right">
            <label class="qtb-switch" title="エディタとプレビューのスクロールを連動">
                <input type="checkbox" class="js-sync-scroll" checked>
                <span class="qtb-switch-track" aria-hidden="true"></span>
                <span class="qtb-switch-label">同時スクロール</span>
            </label>

            <div class="qtb-mode-group" role="group" aria-label="表示モード切替">
                <button type="button" class="qtb-mode-btn js-view-mode" data-mode="edit" title="エディタのみ">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"></path></svg>
                </button>
                <button type="button" class="qtb-mode-btn js-view-mode is-active" data-mode="split" title="エディタとプレビューを並べて表示">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"></rect><line x1="12" y1="3" x2="12" y2="21"></line></svg>
                </button>
                <button type="button" class="qtb-mode-btn js-view-mode" data-mode="preview" title="プレビューのみ">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                </button>
            </div>
        </div>
    </div>

    <div class="editor-main js-editor-main" data-view-mode="split">
        <div class="editor-pane editor-markdown">
            <div class="editor-pane-content editor-code-wrap js-drop-zone">
                <div class="editor-gutter js-editor-gutter" aria-hidden="true">1</div>
                <textarea class="js-editor-body" spellcheck="false" placeholder="エンジニアに関わる知識をMarkdown記法で書いて共有しよう（行頭で「/」と入力するとコマンド補完、「3x2」+Tabでテーブルを作成できます）"><?= View::e($article['body']) ?></textarea>
                <div class="slash-menu js-slash-menu" role="listbox" aria-label="コマンド補完" hidden></div>
            </div>
        </div>
        <div class="editor-pane editor-preview">
            <div class="editor-pane-content">
                <div class="editor-preview-field markdown js-editor-preview"></div>
                <div class="editor-cheatsheet js-editor-cheatsheet" hidden>
                    <div class="cheatsheet-head">
                        <strong>Markdown記法 チートシート（Qiita準拠）</strong>
                        <button type="button" class="btn btn-small js-close-cheatsheet">プレビューに戻る</button>
                    </div>
                    <div class="cheatsheet-body">
                        <h4>コードブロック（ファイル名・Diff対応）</h4>
                        <pre>```ruby:qiita.rb
puts 'Hello'
```

```diff_ruby:example.rb
- old_method
+ new_method
```</pre>

                        <h4>カラープレビュー・コードスパン</h4>
                        <pre>`#ffce44` `rgb(255,0,0)` `` `バッククオート` ``</pre>

                        <h4>Note（補足 / 警告 / 注意）</h4>
                        <pre>:::note info
補足メッセージ（info は省略可）
:::
:::note warn
警告メッセージ
:::
:::note alert
重要な注意メッセージ
:::</pre>

                        <h4>テーブル（<code>3x2</code> + Tab でも作成可）</h4>
                        <pre>| Left | Center | Right |
| :--- | :---: | ---: |
| A | B | C |</pre>

                        <h4>折り畳み (details)</h4>
                        <pre>&lt;details&gt;&lt;summary&gt;クリックして展開&lt;/summary&gt;

中身（Markdownが使えます）

&lt;/details&gt;</pre>

                        <h4>脚注・参照リンク・絵文字</h4>
                        <pre>脚注[^1] や [参照リンク][ref] や :smile:

[^1]: 脚注の説明文
[ref]: https://example.com</pre>

                        <h4>Mermaid 図表</h4>
                        <pre>```mermaid
graph LR
  A[開始] --&gt; B[終了]
```</pre>

                        <h4>コマンド補完（行頭で <code>/</code> を入力）</h4>
                        <p class="small text-muted">
                            <code>/codeblock</code> <code>/table</code> <code>/info</code> <code>/warn</code> <code>/alert</code> <code>/details</code> <code>/mermaid</code> <code>/footnote</code> <code>/reference</code> <code>/commentout</code>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="editor-footer">
        <div class="editor-footer-left">
            <?php if ($isDraft): ?>
                <form action="<?= View::e($deleteUrl) ?>" method="post" class="inline-form js-draft-delete-form"<?= !$isEdit ? ' hidden' : '' ?>>
                    <input type="hidden" name="_method" value="DELETE">
                    <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                    <button type="submit" class="btn btn-small js-draft-delete-btn" title="この下書きと未使用画像を削除">下書きを削除</button>
                </form>
            <?php endif; ?>
            <span class="editor-autosave-status js-autosave-status" aria-live="polite"></span>
            <?php if ($globalAlert !== ''): ?>
                <span class="text-danger editor-alert-text"><?= View::e($globalAlert) ?></span>
            <?php endif; ?>
        </div>
        <div class="editor-footer-right">
            <select class="js-publish-type-select" aria-label="公開設定">
                <option value="public_item" <?= $publishType === 'public_item' ? 'selected' : '' ?>>全体公開で保存</option>
                <option value="private_item" <?= $publishType === 'private_item' ? 'selected' : '' ?>>限定公開で保存</option>
                <?php if (empty($article['published_at'])): ?>
                    <option value="draft_item" <?= $publishType === 'draft_item' ? 'selected' : '' ?>>下書き保存</option>
                <?php endif; ?>
            </select>
            <button type="button" class="btn btn-qiita js-editor-submit">保存する</button>
        </div>
    </div>
</div>

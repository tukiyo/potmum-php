<?php
use Potmum\Core\Config;
use Potmum\Core\SecurityGuard;
use Potmum\Core\View;

$eventMeta = [
    'login_success' => ['ログイン成功', 'badge-success'],
    'login_failed' => ['ログイン失敗', 'badge-warning'],
    'login_locked' => ['ログインロック', 'badge-danger'],
    '2fa_failed' => ['2FAコード不一致', 'badge-warning'],
    '2fa_locked' => ['2FAロック', 'badge-danger'],
    '2fa_enabled' => ['2FA有効化', 'badge-success'],
    '2fa_disabled' => ['2FA無効化', 'badge-muted'],
    '2fa_reset' => ['管理者2FA解除', 'badge-warning'],
    'waf_blocked' => ['攻撃遮断 (WAF)', 'badge-danger'],
    'csrf_failed' => ['CSRF検証失敗', 'badge-danger'],
    'unauthorized_image' => ['未認証画像アクセス拒否', 'badge-danger'],
    'htaccess_updated' => ['.htaccess更新', 'badge-primary'],
    'password_changed' => ['パスワード変更', 'badge-primary'],
    'user_created' => ['ユーザー登録/更新', 'badge-primary'],
    'user_deleted' => ['ユーザー削除', 'badge-warning'],
    'site_settings_updated' => ['サイト設定変更', 'badge-primary'],
    'images_deleted' => ['画像削除', 'badge-muted'],
    'images_compressed' => ['画像再圧縮', 'badge-primary'],
    'lock_cleared' => ['ロック解除', 'badge-primary'],
];

$whitelistCount = count($htConfig['entries'] ?? []);
?>
<div class="container margin-top">
    <?= View::partial('users/_setting_tabs', ['mode' => 'security', 'isAdmin' => $isAdmin]) ?>

    <div class="panel">
        <div class="images-header-row" style="margin-bottom: 12px;">
            <div>
                <h2 class="panel-title" style="margin-bottom:4px;">.htaccess IPホワイトリスト管理（初期値: 全拒否）</h2>
                <p class="text-muted small" style="margin:0;">
                    ホワイトリストに記載した IP / CIDR からのみアクセスを許可し、それ以外は Apache レベルで全拒否します。空欄で保存すると「全拒否（Require all denied）」になります。
                </p>
            </div>
            <div>
                <?php if ($whitelistCount === 0): ?>
                    <span class="badge badge-danger">全拒否中 (許可IP: 0件)</span>
                <?php else: ?>
                    <span class="badge badge-success">ホワイトリスト稼働中 (<?= $whitelistCount ?>件許可)</span>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($htErrors)): ?>
            <div class="alert alert-danger">
                <div>
                    <?php foreach ($htErrors as $err): ?>
                        <div><?= View::e($err) ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$publicWritable): ?>
            <div class="alert alert-warning">
                <span><code>public/.htaccess</code> に書き込み権限がありません。サーバーでパーミッションを確認してください。</span>
            </div>
        <?php endif; ?>

        <form action="<?= View::e(Config::url('/setting/security/htaccess')) ?>" method="post" class="form-vertical">
            <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">

            <div class="form-row">
                <div class="whitelist-label-row">
                    <label for="htaccess-whitelist" style="margin:0;">許可IP / CIDR 一覧（1行に1件・<code># メモ</code> 記述可）</label>
                    <button type="button" class="btn btn-small js-add-my-ip" data-ip="<?= View::e($clientIp) ?>">
                        + 現在のIP（<?= View::e($clientIp) ?>）を追加
                    </button>
                </div>
                <textarea id="htaccess-whitelist"
                          name="whitelist_raw"
                          rows="6"
                          class="htaccess-textarea js-whitelist-textarea"
                          placeholder="例:&#10;203.0.113.10 # 本社固定IP&#10;192.168.1.0/24 # 社内LAN&#10;::1 # IPv6ローカル"><?= View::e((string)($htConfig['raw_text'] ?? '')) ?></textarea>
                <p class="form-help">
                    IPv4（例: <code>203.0.113.10</code>）、CIDR（例: <code>203.0.113.0/24</code>）、IPv6（例: <code>2001:db8::1</code>）に対応。不正な書式は保存前に自動ブロックされるため .htaccess 破損による 500 エラーを防ぎます。
                </p>
            </div>

            <div class="form-row">
                <label class="checkbox-label">
                    <input type="checkbox" name="basic_auth_enabled" value="1" class="js-toggle-basic-auth" <?= !empty($htConfig['basic_auth_enabled']) ? 'checked' : '' ?>>
                    Basic認証も併用する（許可IP かつ Basic認証の両方を必須にする）
                </label>
                <div class="js-basic-auth-fields" style="margin-top:8px; <?= empty($htConfig['basic_auth_enabled']) ? 'display:none;' : '' ?>">
                    <label for="htpasswd-path" class="small"><code>.htpasswd</code> ファイルの絶対パス</label>
                    <input id="htpasswd-path" type="text" name="htpasswd_path" value="<?= View::e((string)($htConfig['htpasswd_path'] ?? '')) ?>" placeholder="/home/your-account/potmum-php/storage/auth/.htpasswd">
                    <p class="form-help">作成例: <code>htpasswd -cB /path/to/potmum-php/storage/auth/.htpasswd teamuser</code></p>
                </div>
            </div>

            <div class="form-row">
                <label class="checkbox-label" style="font-weight: normal;">
                    <input type="checkbox" name="sync_root" value="1" <?= !empty($htConfig['sync_root']) ? 'checked' : '' ?> <?= !$rootWritable ? 'disabled' : '' ?>>
                    ルート <code>.htaccess</code> にも同じホワイトリストを同時反映する（レンタルサーバーでフォルダごと配置している場合）
                    <?php if (!$rootWritable): ?>
                        <span class="text-danger small">（書き込み権限なし）</span>
                    <?php endif; ?>
                </label>
            </div>

            <div class="form-row">
                <label class="checkbox-label text-muted small" style="font-weight: normal;">
                    <input type="checkbox" name="allow_self_lockout" value="1">
                    現在のIP（<?= View::e($clientIp) ?>）を含めずに保存することを許可する（全拒否へ戻す場合や別IPへ切り替える場合のみチェック）
                </label>
            </div>

            <div class="form-actions" style="margin-top: 14px;">
                <button type="submit" class="btn btn-primary btn-large">ホワイトリストを .htaccess へ反映する</button>
            </div>
        </form>

        <details class="margin-top">
            <summary class="small text-muted" style="cursor:pointer;">生成される .htaccess ブロックを確認する</summary>
            <pre class="htaccess-preview"><?= View::e($htPreview) ?></pre>
        </details>
    </div>

    <div class="panel margin-top">
        <h2 class="panel-title">セキュリティ対策・攻撃遮断ステータス</h2>

        <div class="security-grid">
            <div class="sec-card">
                <div class="sec-title">🛡 アプリ層 WAF（攻撃パターン遮断）</div>
                <div class="sec-status"><span class="badge badge-success">有効</span></div>
                <p class="small text-muted">ディレクトリトラバーサル・脆弱性スキャナ（wp-admin/.env/.git等）・SQLi/XSSクエリ探索・危険なHTTPメソッドをルーティング前に自動遮断します。</p>
            </div>
            <div class="sec-card">
                <div class="sec-title">🔒 総当たり攻撃対策（自動ロック）</div>
                <div class="sec-status"><span class="badge badge-success">有効</span></div>
                <p class="small text-muted">ログイン / 2FAコード入力を連続 <?= SecurityGuard::MAX_LOGIN_ATTEMPTS ?> 回失敗したIP・ユーザーを <?= (int)(SecurityGuard::LOCKOUT_SECONDS / 60) ?> 分間自動ロック（HTTP 429）します。</p>
            </div>
            <div class="sec-card">
                <div class="sec-title">🖼 添付画像の未認証直リンク遮断</div>
                <div class="sec-status">
                    <?php if ($privateMode): ?>
                        <span class="badge badge-success">ログイン必須で保護中</span>
                    <?php else: ?>
                        <span class="badge badge-warning">公開モード</span>
                    <?php endif; ?>
                </div>
                <p class="small text-muted">記事添付画像は Apache 直接配信を禁止し PHP 認証経由で配信します。メンバー限定モード時は画像URL直打ちでも 403 で流出を防ぎます。</p>
            </div>
            <div class="sec-card">
                <div class="sec-title">🌐 外部通信遮断 ＆ キャッシュ/検索除外</div>
                <div class="sec-status"><span class="badge badge-success">有効</span></div>
                <p class="small text-muted">CSP（外部送信禁止）・<code>Cache-Control: no-store</code>・<code>X-Frame-Options: DENY</code>・<code>X-Robots-Tag: noindex</code>・<code>robots.txt</code> により情報残留と外部送信を防止します。</p>
            </div>
        </div>

        <h3 class="section-subtitle margin-top">現在ロック中の IP / ユーザー (<?= count($activeLocks) ?> 件)</h3>
        <?php if (!empty($activeLocks)): ?>
            <div class="margin-small-bottom">
                <form action="<?= View::e(Config::url('/setting/security/unlock')) ?>" method="post" class="inline-form" onsubmit="return confirm('すべてのロックを解除しますか？');">
                    <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                    <input type="hidden" name="rate_key" value="__ALL__">
                    <button type="submit" class="btn btn-small">すべてのロックを解除</button>
                </form>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>対象キー</th>
                            <th>失敗回数</th>
                            <th>ロック解除予定</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activeLocks as $lk): ?>
                            <tr>
                                <td><code><?= View::e((string)$lk['rate_key']) ?></code></td>
                                <td><?= (int)$lk['attempts'] ?> 回</td>
                                <td class="small"><?= View::e(View::formatDateTime((string)$lk['locked_until'])) ?></td>
                                <td>
                                    <form action="<?= View::e(Config::url('/setting/security/unlock')) ?>" method="post" class="inline-form">
                                        <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                                        <input type="hidden" name="rate_key" value="<?= View::e((string)$lk['rate_key']) ?>">
                                        <button type="submit" class="btn btn-small btn-primary">解除</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-muted small">現在ロックされている IP やユーザーはありません。</p>
        <?php endif; ?>

        <h3 class="section-subtitle margin-top">セキュリティ監査ログ（最新 <?= count($auditLogs) ?> 件 / 90日保持）</h3>
        <?php if (!empty($auditLogs)): ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width:140px;">日時</th>
                            <th style="width:165px;">イベント</th>
                            <th style="width:110px;">ユーザー</th>
                            <th style="width:130px;">IPアドレス</th>
                            <th>詳細</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($auditLogs as $log): ?>
                            <?php
                            $ev = (string)$log['event_type'];
                            [$label, $badgeClass] = $eventMeta[$ev] ?? [$ev, 'badge-muted'];
                            ?>
                            <tr>
                                <td class="small text-muted"><?= View::e(View::formatDateTime((string)$log['created_at'])) ?></td>
                                <td><span class="badge <?= View::e($badgeClass) ?>"><?= View::e($label) ?></span></td>
                                <td class="small"><?= View::e((string)$log['username']) ?></td>
                                <td class="small"><code><?= View::e((string)$log['ip_address']) ?></code></td>
                                <td class="small wrap"><?= View::e((string)$log['detail']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-muted small">監査ログはまだありません。</p>
        <?php endif; ?>
    </div>
</div>

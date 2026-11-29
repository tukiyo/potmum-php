<?php
use Potmum\Core\Config;
use Potmum\Core\View;
?>
<div class="container container-medium margin-top">
    <?= View::partial('users/_setting_tabs', ['mode' => 'users', 'isAdmin' => $isAdmin]) ?>
    <div class="panel">
        <h2 class="panel-title">ユーザー管理（暗号化認証ファイル）</h2>
        <p class="text-muted small">保存先: <code><?= View::e($authFilePath) ?></code>（AES-256-GCM暗号化 + bcryptハッシュ）</p>

        <h3 class="section-subtitle">ユーザーの追加 / パスワード再設定</h3>
        <form action="<?= View::e(Config::url('/setting/users')) ?>" method="post" class="form-grid">
            <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
            <div class="form-row">
                <label>ユーザー名 (3〜16文字)</label>
                <input type="text" name="username" required minlength="3" maxlength="16" pattern="[A-Za-z0-9\-_]+" placeholder="yamada">
            </div>
            <div class="form-row">
                <label>パスワード</label>
                <input type="password" name="password" required minlength="4" placeholder="初期パスワード">
            </div>
            <div class="form-row">
                <label>メールアドレス（任意）</label>
                <input type="email" name="email" placeholder="yamada@example.com">
            </div>
            <div class="form-row">
                <label>権限</label>
                <select name="role">
                    <option value="user">一般ユーザー (user)</option>
                    <option value="admin">管理者 (admin)</option>
                </select>
            </div>
            <div class="form-row form-row-full">
                <button type="submit" class="btn btn-primary">登録 / 上書き更新</button>
            </div>
        </form>

        <h3 class="section-subtitle margin-top">登録済みユーザー一覧 (<?= count($authUsers) ?>名)</h3>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ユーザー名</th>
                        <th>権限</th>
                        <th>2要素認証</th>
                        <th>メール</th>
                        <th>最終更新</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($authUsers as $u): ?>
                        <tr>
                            <td>
                                <a href="<?= View::e(Config::url('/@' . rawurlencode($u['name']))) ?>">
                                    <strong><?= View::e($u['name']) ?></strong>
                                </a>
                            </td>
                            <td>
                                <span class="badge <?= $u['role'] === 'admin' ? 'badge-primary' : 'badge-muted' ?>">
                                    <?= View::e($u['role']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($u['totp_enabled'])): ?>
                                    <span class="badge badge-success">有効</span>
                                <?php else: ?>
                                    <span class="badge badge-muted">未設定</span>
                                <?php endif; ?>
                            </td>
                            <td><?= View::e($u['email']) ?></td>
                            <td class="small text-muted"><?= View::e($u['updated_at']) ?></td>
                            <td>
                                <?php if (!empty($u['totp_enabled'])): ?>
                                    <form action="<?= View::e(Config::url('/setting/users/reset-2fa')) ?>" method="post" class="inline-form" onsubmit="return confirm('ユーザー「<?= View::e($u['name']) ?>」の2要素認証をリセット（解除）しますか？');">
                                        <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                                        <input type="hidden" name="username" value="<?= View::e($u['name']) ?>">
                                        <button type="submit" class="btn btn-small">2FA解除</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($u['name'] !== $currentUser['name']): ?>
                                    <form action="<?= View::e(Config::url('/setting/users')) ?>" method="post" class="inline-form" onsubmit="return confirm('ユーザー「<?= View::e($u['name']) ?>」を認証ファイルから削除しますか？\n（投稿済み記事は削除されません）');">
                                        <input type="hidden" name="_method" value="DELETE">
                                        <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                                        <input type="hidden" name="username" value="<?= View::e($u['name']) ?>">
                                        <button type="submit" class="btn btn-small btn-danger">削除</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">ログイン中</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

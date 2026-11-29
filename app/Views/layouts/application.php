<?php
use Potmum\Core\Config;
use Potmum\Core\View;
use Potmum\Models\User;

$themeColors = Config::themeColors();
$themeName = Config::themeName();
$siteTitle = Config::siteTitle();
$brandLabel = $siteTitle !== '' ? $siteTitle : 'Potmum';
$fullTitle = ($pageTitle !== '' ? $pageTitle . ' - ' : '') . $brandLabel;
$globalAlert = Config::globalAlert();
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <title><?= View::e($fullTitle) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <meta name="csrf-token" content="<?= View::e($csrfToken) ?>">
    <meta name="theme-color" content="<?= View::e($themeColors[3] ?? '#1976d2') ?>">
    <link rel="icon" type="image/png" href="<?= View::e(Config::url("/themes/{$themeName}/favicon-32x32.png")) ?>" sizes="32x32">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= View::e(Config::url("/themes/{$themeName}/apple-touch-icon-180x180.png")) ?>">
    <link rel="stylesheet" href="<?= View::e(Config::url('/assets/css/app.css')) ?>">
    <style>
        :root {
            --color-light: <?= View::e($themeColors[0] ?? '#64b5f6') ?>;
            --color-mid-light: <?= View::e($themeColors[1] ?? '#42a5f5') ?>;
            --color-mid-dark: <?= View::e($themeColors[2] ?? '#2196f3') ?>;
            --color-dark: <?= View::e($themeColors[3] ?? '#1976d2') ?>;
        }
    </style>
</head>
<body class="<?= !empty($fullMode) ? 'is-full-mode' : '' ?>">
    <nav class="global-header">
        <div class="<?= !empty($fullMode) ? 'header-inner-full' : 'container header-inner' ?>">
            <div class="header-left">
                <a class="navbar-brand" href="<?= View::e(Config::url('/')) ?>" title="<?= View::e($brandLabel) ?>">
                    <?php if ($siteTitle !== ''): ?>
                        <span class="brand-text"><?= View::e($siteTitle) ?></span>
                    <?php else: ?>
                        <img src="<?= View::e(Config::url('/assets/images/potmum-logo.png')) ?>" width="129" height="24" alt="Potmum">
                    <?php endif; ?>
                </a>
                <?php if ($currentUser !== null || !Config::isPrivateMode()): ?>
                <form class="header-search" action="<?= View::e(Config::url('/search')) ?>" method="get">
                    <input type="search" name="q" value="<?= View::e($searchWord) ?>" placeholder="キーワードを入力">
                </form>
                <?php endif; ?>
            </div>
            <div class="header-right">
                <?php if ($currentUser !== null): ?>
                    <a class="nav-link nav-new-btn" href="<?= View::e(Config::url('/@' . rawurlencode($currentUser['name']) . '/items/new')) ?>">
                        + 新規作成
                    </a>
                    <div class="dropdown">
                        <button type="button" class="nav-link dropdown-toggle" aria-expanded="false">
                            <img class="avatar-image" src="<?= View::e(User::avatarUrl($currentUser['avatar'] ?? '', (string)$currentUser['name'])) ?>" width="24" height="24" alt="<?= View::e($currentUser['name']) ?>">
                            <span class="nav-username"><?= View::e($currentUser['name']) ?></span>
                            <span class="caret">▾</span>
                        </button>
                        <div class="dropdown-menu">
                            <a href="<?= View::e(Config::url('/@' . rawurlencode($currentUser['name']))) ?>">マイページ</a>
                            <a href="<?= View::e(Config::url('/@' . rawurlencode($currentUser['name']) . '/drafts')) ?>">未公開の記事</a>
                            <a href="<?= View::e(Config::url('/@' . rawurlencode($currentUser['name']) . '/stocks')) ?>">ストックした記事</a>
                            <div class="dropdown-divider"></div>
                            <a href="<?= View::e(Config::url('/setting')) ?>">設定</a>
                            <a href="<?= View::e(Config::url('/setting/history')) ?>">ログイン・編集履歴</a>
                            <a href="<?= View::e(Config::url('/setting/images')) ?>">画像管理・未使用画像削除</a>
                            <?php if (!empty($isAdmin)): ?>
                                <a href="<?= View::e(Config::url('/setting/site')) ?>">サイト設定</a>
                                <a href="<?= View::e(Config::url('/setting/users')) ?>">ユーザー管理</a>
                            <?php endif; ?>
                            <div class="dropdown-divider"></div>
                            <form action="<?= View::e(Config::url('/logout')) ?>" method="post" class="dropdown-form">
                                <input type="hidden" name="_csrf_token" value="<?= View::e($csrfToken) ?>">
                                <button type="submit" class="dropdown-submit">ログアウト</button>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <a class="nav-link" href="<?= View::e(Config::url('/login')) ?>">ログイン</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <?php if (!empty($flashes)): ?>
        <div class="global-notify">
            <div class="container">
                <?php foreach ($flashes as $type => $msg): ?>
                    <div class="alert alert-<?= View::e($type) ?>">
                        <span><?= View::e($msg) ?></span>
                        <button type="button" class="alert-close" aria-label="閉じる">&times;</button>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <main class="<?= !empty($fullMode) ? 'main-full' : 'main-default' ?>">
        <?= $content ?>
    </main>

    <?php if (empty($fullMode)): ?>
        <footer class="global-footer">
            <div class="text-center text-muted">- <?= View::e($brandLabel) ?> -</div>
        </footer>
        <?php if ($globalAlert !== ''): ?>
            <div class="global-alert"><?= View::e($globalAlert) ?></div>
        <?php endif; ?>
    <?php endif; ?>

    <script>
        window.POTMUM_BASE_PATH = <?= json_encode(Config::get('base_path', ''), JSON_UNESCAPED_SLASHES) ?>;
    </script>
    <script src="<?= View::e(Config::url('/assets/js/mermaid.min.js')) ?>" defer></script>
    <script src="<?= View::e(Config::url('/assets/js/app.js')) ?>" defer></script>
</body>
</html>

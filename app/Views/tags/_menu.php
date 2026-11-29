<?php
use Potmum\Core\Config;
use Potmum\Core\View;
?>
<div class="panel">
    <h4 class="sidebar-heading" style="margin-top:0;">タグメニュー</h4>
    <ul class="sidebar-list tag-menu">
        <?php foreach ($menuTags ?? [] as $tag): ?>
            <li>
                <a href="<?= View::e(Config::url('/tags/' . rawurlencode((string)$tag['content']))) ?>">
                    🏷 <?= View::e($tag['name']) ?>
                </a>
            </li>
        <?php endforeach; ?>
        <li class="text-right">
            <a href="<?= View::e(Config::url('/tags')) ?>">☰ 全てのタグを見る</a>
        </li>
    </ul>
</div>

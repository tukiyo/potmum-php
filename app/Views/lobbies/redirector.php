<?php
use Potmum\Core\View;
?>
<div class="container container-narrow margin-top">
    <div class="panel text-center">
        <h2 class="panel-title">外部サイトへ移動します</h2>
        <p class="text-muted">以下のURLを開きます。よろしければリンクをクリックしてください。</p>
        <p class="wrap" style="margin: 20px 0;">
            <a href="<?= View::e($url) ?>" rel="noopener noreferrer"><?= View::e($url) ?></a>
        </p>
    </div>
</div>

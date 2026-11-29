<?php
use Potmum\Core\View;
?>
<div class="container container-narrow margin-top">
    <div class="panel text-center" style="padding: 60px 20px;">
        <h1 class="text-muted" style="font-size: 36px; margin-bottom: 12px;"><?= (int)($status ?? 404) ?></h1>
        <p class="text-muted" style="font-size: 18px;"><?= View::e($message ?? 'Error') ?></p>
    </div>
</div>

<?php

/**
 * Uyenin kendi beslenme gecmisi (son N gun).
 *
 * @var array $records
 * @var int   $days
 */

$linkable = true;
?>
<div class="page">
    <p class="muted"><?= e(t('Son')) ?> <?= e((string) $days) ?> <?= e(t('günün kayıtları.')) ?></p>

    <?php require base_path('resources/views/partials/nutrition-history.php'); ?>
</div>

<?php

/**
 * Trainer/admin icin uye beslenme gecmisi — SALT OKUNUR.
 *
 * Erisim MemberController::nutrition() icinde
 * OwnershipMiddleware::requireTrainerMember() ile korunur.
 * Bu ekranda hicbir form veya duzenleme baglantisi yoktur.
 *
 * @var array $member
 * @var array $records
 * @var int   $days
 */

$linkable = false;
?>
<div class="page">
    <div class="card">
        <div class="row-between">
            <span class="list__title"><?= e($member['first_name'] . ' ' . $member['last_name']) ?></span>
            <span class="chip"><?= e(t('Salt okunur')) ?></span>
        </div>
    </div>

    <p class="muted"><?= e(t('Son')) ?> <?= e((string) $days) ?> <?= e(t('günün kayıtları.')) ?></p>

    <?php require base_path('resources/views/partials/nutrition-history.php'); ?>
</div>

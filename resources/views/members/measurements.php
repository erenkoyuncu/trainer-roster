<?php

/**
 * Trainer/admin icin uye olcum gecmisi — SALT OKUNUR.
 *
 * Erisim MemberController::measurements() icinde
 * OwnershipMiddleware::requireTrainerMember() ile korunur.
 * Bu ekranda hicbir form veya duzenleme baglantisi yoktur.
 *
 * @var array $member
 * @var array $summary
 * @var array $records
 * @var int   $limit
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

    <?php require base_path('resources/views/partials/measurement-summary.php'); ?>

    <section class="section" aria-labelledby="history-title">
        <div class="section__head">
            <h2 class="section__title" id="history-title"><?= e(t('Geçmiş')) ?></h2>
            <span class="muted"><?= e(t('son')) ?> <?= e((string) $limit) ?> <?= e(t('kayıt')) ?></span>
        </div>

        <?php require base_path('resources/views/partials/measurement-history.php'); ?>
    </section>
</div>

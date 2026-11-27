<?php

/**
 * Uyenin olcum ekrani: son olcum + fark + gecmis.
 *
 * @var array       $summary
 * @var array       $records
 * @var int         $limit
 * @var string|null $success
 * @var string|null $error
 */

$linkable = true;
?>
<div class="page">
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php require base_path('resources/views/partials/measurement-summary.php'); ?>

    <div class="toolbar">
        <a class="button-link" href="<?= e(url('/measurements/create')) ?>"><?= e(t('Yeni Ölçüm')) ?></a>
    </div>

    <section class="section" aria-labelledby="history-title">
        <div class="section__head">
            <h2 class="section__title" id="history-title"><?= e(t('Geçmiş')) ?></h2>
            <span class="muted"><?= e(t('son')) ?> <?= e((string) $limit) ?> <?= e(t('kayıt')) ?></span>
        </div>

        <?php require base_path('resources/views/partials/measurement-history.php'); ?>
    </section>
</div>

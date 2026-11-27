<?php

/**
 * Paket gecmisi.
 *
 * Ayni view hem trainer/admin (yonetim aksiyonlariyla) hem uye
 * (salt okunur) icin kullanilir; ayrim $canManage ile yapilir.
 *
 * @var array       $member
 * @var array       $summary
 * @var array       $packages
 * @var bool        $canManage
 * @var string      $csrf
 * @var string|null $success
 * @var string|null $error
 */

$creditService = new App\Services\CreditService();
?>
<div class="page">
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($canManage): ?>
        <div class="card">
            <div class="row-between">
                <span class="list__title"><?= e($member['first_name'] . ' ' . $member['last_name']) ?></span>
                <span class="chip chip--brand"><?= e(t('Kredi yönetimi')) ?></span>
            </div>
        </div>
    <?php endif; ?>

    <?php require base_path('resources/views/partials/credit-summary.php'); ?>

    <div class="toolbar">
        <?php if ($canManage): ?>
            <a class="button-link button-link--ghost"
               href="<?= e(url('/members/' . (int) $member['id'] . '/credits')) ?>"><?= e(t('Kredi Hareketleri')) ?></a>
            <a class="button-link button-link--ghost"
               href="<?= e(url('/members/' . (int) $member['id'] . '/lesson-history')) ?>"><?= e(t('Ders Geçmişi')) ?></a>
        <?php else: ?>
            <a class="button-link button-link--ghost" href="<?= e(url('/credit-history')) ?>"><?= e(t('Kredi Hareketleri')) ?></a>
            <a class="button-link button-link--ghost" href="<?= e(url('/lesson-history')) ?>"><?= e(t('Ders Geçmişi')) ?></a>
        <?php endif; ?>
    </div>

    <section class="section" aria-labelledby="package-history-title">
        <div class="section__head">
            <h2 class="section__title" id="package-history-title"><?= e(t('Paket Geçmişi')) ?></h2>
            <span class="muted"><?= e((string) count($packages)) ?></span>
        </div>

        <?php if (!$packages): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('dumbbell', 20) ?></span>
                <p class="muted"><?= e(t('Henüz tanımlanmış ders paketi bulunmuyor.')) ?></p>
            </div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($packages as $package): ?>
                    <?php
                    $state = $creditService->packageState($package);
                    $daysLeft = $creditService->daysUntilExpiry($package);
                    ?>
                    <div class="package-row package-row--stacked">
                        <span class="package-row__size"><?= e((string) (int) $package['package_size']) ?></span>

                        <span class="package-row__body">
                            <span class="package-row__title">
                                <?= e((string) (int) $package['remaining_credits']) ?> /
                                <?= e((string) (int) $package['total_credits']) ?> <?= e(t('kredi kaldı')) ?>
                            </span>
                            <span class="package-row__meta">
                                <?= e(business_date_label($package['started_at'])) ?>
                                <?php if (!empty($package['expires_at'])): ?>
                                    &middot; <?= e(t('bitiş')) ?> <?= e(business_date_label($package['expires_at'])) ?>
                                <?php endif; ?>
                            </span>
                            <?php if (!empty($package['notes'])): ?>
                                <span class="package-row__meta"><?= e($package['notes']) ?></span>
                            <?php endif; ?>
                            <?php if ($state === 'active'): ?>
                                <span class="package-row__meta"><?= package_expiry_note($daysLeft) ?></span>
                            <?php endif; ?>
                        </span>

                        <span class="package-row__side">
                            <?= package_status_label($state) ?>

                            <?php if ($canManage && $state === 'active'): ?>
                                <?php /* Iptal geri alinamaz; kaza ile tiklamayi onlemek icin onay istenir. */ ?>
                                <form method="post"
                                      action="<?= e(url('/members/' . (int) $member['id'] . '/packages/' . (int) $package['id'] . '/cancel')) ?>"
                                      data-confirm="<?= e(sprintf(t('Paket iptal edilecek ve kullanılmayan %d kredi kapatılacak. Bu işlem geri alınamaz. Devam edilsin mi?'), (int) $package['remaining_credits'])) ?>">
                                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                    <button type="submit" class="button--small"><?= e(t('Paketi İptal Et')) ?></button>
                                </form>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

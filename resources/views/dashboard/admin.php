<?php

/**
 * Admin dashboard.
 *
 * Admin mobil bottom navigation gormez; yonetim ekranlarina gecis buradan
 * yapilir. Ayrintili admin panel Phase 11'de genisletilecektir.
 *
 * @var array  $user
 * @var string $today
 * @var array  $counts
 */
?>
<div class="page">
    <div class="grid gap-1">
        <h1 class="text-2xl font-semibold tracking-[-0.022em]"><?= e(t('Yönetim paneli')) ?></h1>
        <p class="text-sm text-[var(--text-faint)]">
            <?= e($user['first_name'] . ' ' . $user['last_name']) ?>
        </p>
    </div>

    <div class="stats">
        <div class="stat">
            <span class="stat__value"><?= e((string) $counts['member']) ?></span>
            <span class="stat__label"><?= e(t('Aktif üye')) ?></span>
        </div>
        <div class="stat">
            <span class="stat__value"><?= e((string) $counts['trainer']) ?></span>
            <span class="stat__label"><?= e(t('Aktif eğitmen')) ?></span>
        </div>
    </div>

    <section class="section">
        <div class="section__head">
            <h2 class="section__title"><?= e(t('Yönetim')) ?></h2>
        </div>

        <div class="list">
            <a class="list__item" href="<?= e(url('/admin/users')) ?>">
                <span class="app-row__icon"><?= svg_icon('users', 18) ?></span>
                <span class="list__body">
                    <span class="list__title"><?= e(t('Kullanıcılar')) ?></span>
                    <span class="list__meta"><?= e(t('Üye, eğitmen ve yönetici hesapları')) ?></span>
                </span>
                <?= svg_icon('chevron-right', 18) ?>
            </a>

            <a class="list__item" href="<?= e(url('/admin/assignments')) ?>">
                <span class="app-row__icon"><?= svg_icon('user', 18) ?></span>
                <span class="list__body">
                    <span class="list__title"><?= e(t('Eğitmen Atamaları')) ?></span>
                    <span class="list__meta"><?= e(t('Üyeleri eğitmenlere atayın')) ?></span>
                </span>
                <?= svg_icon('chevron-right', 18) ?>
            </a>

            <a class="list__item" href="<?= e(url('/members')) ?>">
                <span class="app-row__icon"><?= svg_icon('users', 18) ?></span>
                <span class="list__body">
                    <span class="list__title"><?= e(t('Üyeler')) ?></span>
                    <span class="list__meta"><?= e(t('Tüm aktif üyeleri görüntüleyin')) ?></span>
                </span>
                <?= svg_icon('chevron-right', 18) ?>
            </a>

            <a class="list__item" href="<?= e(url('/reports')) ?>">
                <span class="app-row__icon"><?= svg_icon('clock', 18) ?></span>
                <span class="list__body">
                    <span class="list__title"><?= e(t('Raporlar')) ?></span>
                    <span class="list__meta"><?= e(t('Dönemsel ders, katılım ve kredi özeti')) ?></span>
                </span>
                <?= svg_icon('chevron-right', 18) ?>
            </a>
        </div>
    </section>

</div>

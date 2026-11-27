<?php

/**
 * Ders katilim gecmisi + basit istatistikler.
 *
 * Trainer/admin uye baglaminda, uye ise kendi ekraninda gorur;
 * her iki durumda da SALT OKUNUR (durum degisimi ders detayindan yapilir).
 *
 * @var array $member
 * @var array $records
 * @var array $stats
 * @var array $summary
 */
?>
<div class="page">
    <div class="card">
        <div class="row-between">
            <span class="list__title"><?= e($member['first_name'] . ' ' . $member['last_name']) ?></span>
            <span class="chip"><?= e(t('Salt okunur')) ?></span>
        </div>
    </div>

    <div class="stats">
        <div class="stat">
            <span class="stat__value"><?= e((string) (int) $stats['attended']) ?></span>
            <span class="stat__label"><?= e(t('Katıldığı ders')) ?></span>
        </div>
        <div class="stat">
            <span class="stat__value"><?= e((string) (int) $stats['absent']) ?></span>
            <span class="stat__label"><?= e(t('Gelmedi')) ?></span>
        </div>
        <div class="stat">
            <span class="stat__value"><?= e((string) (int) $summary['remaining']) ?></span>
            <span class="stat__label"><?= e(t('Kalan kredi')) ?></span>
        </div>
    </div>

    <section class="section" aria-labelledby="lesson-history-title">
        <div class="section__head">
            <h2 class="section__title" id="lesson-history-title"><?= e(t('Ders Geçmişi')) ?></h2>
            <span class="muted"><?= e((string) count($records)) ?></span>
        </div>

        <?php if (!$records): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('dumbbell', 20) ?></span>
                <p class="muted"><?= e(t('Henüz ders katılım kaydı bulunmuyor.')) ?></p>
            </div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($records as $record): ?>
                    <div class="lesson-history-row">
                        <span class="lesson-history-row__date">
                            <?= e(local_datetime($record['start_at'], 'd.m.Y')) ?><br>
                            <span class="muted"><?= e(local_datetime($record['start_at'], 'H:i')) ?></span>
                        </span>

                        <span class="lesson-history-row__body">
                            <span class="lesson-history-row__title"><?= e($record['title']) ?></span>
                            <span class="lesson-history-row__meta">
                                <?= e($record['trainer_first_name'] . ' ' . $record['trainer_last_name']) ?>
                                &middot; <?= $record['lesson_type'] === 'private' ? t('Özel') : t('Grup') ?>
                            </span>
                        </span>

                        <span class="lesson-history-row__side">
                            <?= participant_status_badge($record['participant_status']) ?>
                            <?php if ((int) $record['credit_delta'] !== 0): ?>
                                <?= credit_amount_label((int) $record['credit_delta']) ?>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

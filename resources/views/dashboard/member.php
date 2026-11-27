<?php

/**
 * Member dashboard.
 *
 * Is verisi Service katmanindan gelir; bu dosya yalnizca hiyerarsi kurar.
 *
 * @var array  $user
 * @var string $today
 */

$nutrition = $nutrition ?? null;
$pinnedNote = $pinnedNote ?? null;
$todayLesson = $todayLesson ?? null;
$credit = $credit ?? null;
$upcoming = $upcoming ?? [];
$measurement = $measurement ?? ['latest' => null, 'previous' => null, 'deltas' => []];
$lastMeasurement = $measurement['latest'];

$calorieTarget = (int) ($nutrition['calorie_target'] ?? 0);
$calorieConsumed = (int) ($nutrition['calorie_consumed'] ?? 0);
$calorieRemaining = (int) ($nutrition['calorie_remaining'] ?? 0);
$caloriePercentBar = min(100, max(0, (float) ($nutrition['percent_bar'] ?? 0)));
$calorieOver = (int) ($nutrition['calorie_over'] ?? 0);

$creditRemaining = $credit !== null ? (int) $credit['remaining'] : 0;
$creditLevel = $credit['level'] ?? 'empty';
$creditLabels = [
    'normal' => t('Yeterli kredin var'),
    'low' => t('Kredin azalıyor'),
    'critical' => t('Son dersin'),
    'empty' => t('Paketin bitti'),
];
$lessonTypeLabels = ['private' => t('Özel ders'), 'group' => t('Grup dersi')];

$macros = [
    ['label' => 'Protein', 'value' => display_number($nutrition['protein'] ?? 0)],
    ['label' => t('Karbonhidrat'), 'value' => display_number($nutrition['carbohydrate'] ?? 0)],
    ['label' => t('Yağ'), 'value' => display_number($nutrition['fat'] ?? 0)],
];
?>
<div class="app-page">

    <?php /* Kredi + bugünkü ders: günün en kritik iki bilgisi tek yüzeyde. */ ?>
    <section class="app-card app-card--flush">
        <a class="flex items-center gap-4 px-[18px] pb-4 pt-[18px]" href="<?= e(url('/packages')) ?>">
            <span class="app-row__icon app-row__icon--mint h-11 w-11 rounded-[14px]">
                <?= svg_icon('wallet', 20) ?>
            </span>

            <span class="app-metric flex-1">
                <span class="app-metric__value"><?= e((string) $creditRemaining) ?> <span class="text-base font-medium text-[var(--text-faint)]"><?= e(t('ders')) ?></span></span>
                <span class="app-metric__label"><?= e($creditLabels[$creditLevel] ?? t('Ders kredin')) ?></span>
            </span>

            <span class="app-chevron"><?= svg_icon('chevron-right', 18) ?></span>
        </a>

        <div class="border-t border-[var(--line)] px-[18px] py-4">
            <?php if ($todayLesson): ?>
                <a class="flex items-center gap-4" href="<?= e(url('/lessons/' . (int) $todayLesson['id'])) ?>">
                    <span class="grid gap-0.5">
                        <span class="app-num text-lg font-semibold leading-none">
                            <?= e(local_datetime($todayLesson['start_at'], 'H:i')) ?>
                        </span>
                        <span class="app-num text-2xs text-[var(--text-faint)]">
                            <?= e(local_datetime($todayLesson['end_at'], 'H:i')) ?>
                        </span>
                    </span>

                    <span class="h-9 w-px bg-[var(--line)]" aria-hidden="true"></span>

                    <span class="app-row__body">
                        <span class="app-row__title"><?= e($todayLesson['title']) ?></span>
                        <span class="app-row__meta">
                            <?= e($lessonTypeLabels[$todayLesson['lesson_type']] ?? '') ?>
                            · <?= e($todayLesson['trainer_first_name'] . ' ' . $todayLesson['trainer_last_name']) ?>
                        </span>
                    </span>

                    <span class="app-chevron"><?= svg_icon('chevron-right', 18) ?></span>
                </a>
            <?php else: ?>
                <div class="flex items-center gap-3 text-[var(--text-faint)]">
                    <span class="app-row__icon"><?= svg_icon('dumbbell', 18) ?></span>
                    <span class="text-sm"><?= e(t('Bugün planlanmış dersin yok.')) ?></span>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <?php /* Beslenme: kalori ilerlemesi ve makrolar tek blokta. */ ?>
    <section class="app-section">
        <div class="app-section__head">
            <h2 class="app-section__title"><?= e(t('Bugünkü beslenme')) ?></h2>
            <a class="app-section__link" href="<?= e(url('/nutrition')) ?>"><?= e(t('Detay')) ?></a>
        </div>

        <div class="app-card grid gap-4">
            <div class="flex items-end justify-between gap-3">
                <div class="app-metric">
                    <span class="app-metric__value app-num"><?= e((string) $calorieConsumed) ?></span>
                    <span class="app-metric__label">
                        <?= $calorieTarget > 0 ? e($calorieTarget . t(' kcal hedef')) : t('kcal alındı') ?>
                    </span>
                </div>

                <?php if ($calorieTarget > 0): ?>
                    <span class="app-badge <?= $calorieOver > 0 ? 'app-badge--lilac' : 'app-badge--mint' ?>">
                        <?= $calorieOver > 0
                            ? e($calorieOver . t(' kcal fazla'))
                            : e($calorieRemaining . t(' kcal kaldı')) ?>
                    </span>
                <?php endif; ?>
            </div>

            <div class="app-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100"
                 aria-valuenow="<?= e((string) (int) $caloriePercentBar) ?>" aria-label="<?= e(t('Kalori ilerlemesi')) ?>">
                <div class="app-progress__bar<?= $calorieOver > 0 ? ' app-progress__bar--over' : '' ?>"
                     style="width: <?= e((string) $caloriePercentBar) ?>%"></div>
            </div>

            <div class="grid grid-cols-3 gap-2 border-t border-[var(--line)] pt-3">
                <?php foreach ($macros as $macro): ?>
                    <div class="grid gap-0.5">
                        <span class="app-num text-base font-semibold"><?= e($macro['value']) ?><span class="text-xs font-medium text-[var(--text-faint)]">g</span></span>
                        <span class="text-2xs text-[var(--text-faint)]"><?= e($macro['label']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <?php /* Son ölçüm: kompakt özet satırı. */ ?>
    <section class="app-section">
        <div class="app-section__head">
            <h2 class="app-section__title"><?= e(t('Son ölçüm')) ?></h2>
            <a class="app-section__link" href="<?= e(url('/measurements')) ?>"><?= e(t('Geçmiş')) ?></a>
        </div>

        <?php if ($lastMeasurement): ?>
            <a class="app-card app-row app-row--link rounded-[18px]"
               href="<?= e(url('/measurements/' . (int) $lastMeasurement['id'])) ?>">
                <span class="app-row__icon app-row__icon--lilac"><?= svg_icon('scale', 18) ?></span>

                <span class="app-row__body">
                    <span class="app-row__title app-num">
                        <?= e(measurement_value($lastMeasurement, 'weight')) ?>
                        <?= measurement_delta($measurement['deltas'], 'weight') ?>
                    </span>
                    <span class="app-row__meta">
                        <?= e(business_date_label($lastMeasurement['measurement_date'])) ?>
                    </span>
                </span>

                <span class="app-chevron"><?= svg_icon('chevron-right', 18) ?></span>
            </a>
        <?php else: ?>
            <a class="app-empty" href="<?= e(url('/measurements/create')) ?>">
                <span class="app-empty__icon"><?= svg_icon('scale', 18) ?></span>
                <span><?= e(t('Henüz ölçüm eklemedin. İlk ölçümünü ekle.')) ?></span>
            </a>
        <?php endif; ?>
    </section>

    <?php /* Yaklaşan: ders + kişisel etkinlik birleşimi. */ ?>
    <section class="app-section">
        <div class="app-section__head">
            <h2 class="app-section__title"><?= e(t('Yaklaşan')) ?></h2>
            <a class="app-section__link" href="<?= e(url('/calendar')) ?>"><?= e(t('Takvim')) ?></a>
        </div>

        <?php if ($upcoming): ?>
            <div class="app-card app-card--flush app-divide">
                <?php foreach ($upcoming as $item): ?>
                    <a class="app-row app-row--link" href="<?= e(url($item['url'])) ?>">
                        <span class="app-row__icon <?= $item['source'] === 'lesson' ? 'app-row__icon--mint' : 'app-row__icon--lilac' ?>">
                            <?= svg_icon($item['source'] === 'lesson' ? 'dumbbell' : 'calendar', 18) ?>
                        </span>

                        <span class="app-row__body">
                            <span class="app-row__title"><?= e($item['title']) ?></span>
                            <span class="app-row__meta">
                                <?= e(local_datetime($item['start_at'], 'd.m.Y · H:i')) ?>
                            </span>
                        </span>

                        <span class="app-chevron"><?= svg_icon('chevron-right', 18) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="app-empty">
                <span class="app-empty__icon"><?= svg_icon('calendar', 18) ?></span>
                <span><?= e(t('Yaklaşan kaydın bulunmuyor.')) ?></span>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($pinnedNote): ?>
        <a class="app-card flex items-start gap-3" href="<?= e(url('/notes/' . (int) $pinnedNote['id'])) ?>">
            <span class="app-row__icon app-row__icon--lilac"><?= svg_icon('pin', 18) ?></span>

            <span class="grid flex-1 gap-1">
                <span class="font-medium"><?= e($pinnedNote['title']) ?></span>
                <span class="app-clamp-2 text-sm text-[var(--text-faint)]">
                    <?= note_preview($pinnedNote['content'], App\Services\NoteService::PREVIEW_LENGTH) ?>
                </span>
            </span>

            <span class="app-chevron"><?= svg_icon('chevron-right', 18) ?></span>
        </a>
    <?php endif; ?>
</div>

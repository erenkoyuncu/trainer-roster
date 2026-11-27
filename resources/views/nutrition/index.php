<?php

/**
 * Uyenin gunluk beslenme ozeti.
 *
 * Kayit yoksa hedef profildeki gunluk hedeften gosterilir ama DB'ye
 * hicbir sey yazilmaz (has_record = false). Okuma side-effect uretmez.
 *
 * @var array       $day       NutritionService::dayView() cikti
 * @var string      $date      Secili business date
 * @var string      $today
 * @var string      $prevDate
 * @var string      $nextDate
 * @var string|null $success
 * @var string|null $error
 */

$isFuture = $nextDate > $today;
$litres = $day['water_ml'] > 0 ? display_number($day['water_ml'] / 1000, 2) : '0';

$macros = [
    ['label' => 'Protein', 'value' => $day['protein']],
    ['label' => t('Karbonhidrat'), 'value' => $day['carbohydrate']],
    ['label' => t('Yağ'), 'value' => $day['fat']],
];
?>
<div class="page">
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="card daypicker">
        <a class="icon-button"
           href="<?= e(url('/nutrition?date=' . $prevDate)) ?>"
           aria-label="<?= e(t('Önceki gün')) ?>"><?= svg_icon('chevron-left', 18) ?></a>

        <div class="daypicker__label">
            <span class="daypicker__date"><?= e(calendar_long_date($date)) ?></span>
            <?php if ($date === $today): ?>
                <span class="daypicker__today"><?= e(t('Bugün')) ?></span>
            <?php endif; ?>
        </div>

        <?php if ($isFuture): ?>
            <span class="icon-button is-disabled" aria-hidden="true"><?= svg_icon('chevron-right', 18) ?></span>
        <?php else: ?>
            <a class="icon-button"
               href="<?= e(url('/nutrition?date=' . $nextDate)) ?>"
               aria-label="<?= e(t('Sonraki gün')) ?>"><?= svg_icon('chevron-right', 18) ?></a>
        <?php endif; ?>
    </div>

    <?php if ($date !== $today): ?>
        <div class="toolbar">
            <a class="button-link button-link--ghost" href="<?= e(url('/nutrition')) ?>"><?= e(t('Bugüne Dön')) ?></a>
        </div>
    <?php endif; ?>

    <section class="section" aria-labelledby="calorie-title">
        <div class="section__head">
            <h2 class="section__title" id="calorie-title"><?= e(t('Kalori')) ?></h2>
            <?php if ($day['calorie_target'] > 0): ?>
                <span class="muted">%<?= e((string) $day['percent']) ?></span>
            <?php endif; ?>
        </div>

        <div class="card calorie">
            <div class="calorie__numbers">
                <div>
                    <div class="calorie__value"><?= e((string) $day['calorie_target']) ?></div>
                    <div class="calorie__label"><?= e(t('Hedef')) ?></div>
                </div>
                <div>
                    <div class="calorie__value"><?= e((string) $day['calorie_consumed']) ?></div>
                    <div class="calorie__label"><?= e(t('Tüketilen')) ?></div>
                </div>
                <div>
                    <div class="calorie__value"><?= e((string) $day['calorie_remaining']) ?></div>
                    <div class="calorie__label"><?= e(t('Kalan')) ?></div>
                </div>
            </div>

            <div
                class="progress"
                role="progressbar"
                aria-valuenow="<?= e((string) $day['percent']) ?>"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-label="<?= e(t('Günlük kalori ilerlemesi')) ?>"
            >
                <div class="progress__bar<?= $day['calorie_over'] > 0 ? ' progress__bar--over' : '' ?>"
                     style="width: <?= e((string) $day['percent_bar']) ?>%"></div>
            </div>

            <?php if ($day['calorie_over'] > 0): ?>
                <p class="muted">+<?= e((string) $day['calorie_over']) ?> <?= e(t('kcal hedef üstü')) ?></p>
            <?php elseif ($day['calorie_target'] === 0): ?>
                <p class="muted"><?= e(t('Henüz kalori hedefi belirlenmemiş.')) ?></p>
            <?php endif; ?>
        </div>
    </section>

    <section class="section" aria-labelledby="macro-title">
        <div class="section__head">
            <h2 class="section__title" id="macro-title"><?= e(t('Makrolar')) ?></h2>
        </div>

        <div class="macros">
            <?php foreach ($macros as $macro): ?>
                <div class="macro">
                    <span class="macro__value"><?= e(display_number($macro['value'])) ?> g</span>
                    <span class="macro__label"><?= e($macro['label']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="section" aria-labelledby="water-title">
        <div class="section__head">
            <h2 class="section__title" id="water-title"><?= e(t('Su')) ?></h2>
        </div>

        <div class="card row-between">
            <span class="stat__value"><?= e((string) $day['water_ml']) ?> ml</span>
            <span class="muted"><?= e($litres) ?> L</span>
        </div>
    </section>

    <?php if (!empty($day['notes'])): ?>
        <section class="section" aria-labelledby="note-title">
            <div class="section__head">
                <h2 class="section__title" id="note-title"><?= e(t('Not')) ?></h2>
            </div>

            <div class="card">
                <p class="muted"><?= e($day['notes']) ?></p>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!$day['has_record']): ?>
        <div class="card card--empty">
            <span class="empty__icon"><?= svg_icon('flame', 20) ?></span>
            <p class="muted"><?= e(t('Bu gün için henüz kayıt girilmemiş.')) ?></p>
        </div>
    <?php endif; ?>

    <div class="toolbar">
        <a class="button-link" href="<?= e(url('/nutrition/edit?date=' . $date)) ?>"><?= e(t('Günü Düzenle')) ?></a>
        <a class="button-link button-link--ghost" href="<?= e(url('/nutrition/history')) ?>"><?= e(t('Geçmiş')) ?></a>
    </div>
</div>

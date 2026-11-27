<?php

/**
 * Donem filtresi (tum raporlarda ortak).
 *
 * Yalnizca GET; kapsam degistiren hicbir alan (user_id / trainer_id /
 * member_id) YOKTUR. Kullanicinin degistirebildigi tek sey tarih araligidir.
 *
 * @var array $range
 * @var array $rangeErrors
 * @var int   $maxRangeDays
 * @var string $today
 */

$isCustom = $range['period'] === 'custom';
?>
<form method="get" action="<?= e(url('/reports')) ?>" class="card filters">
    <label class="field">
        <span class="field__label"><?= e(t('Dönem')) ?></span>
        <select name="period">
            <?php foreach (report_period_options() as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= $range['period'] === $key ? 'selected' : '' ?>>
                    <?= e($label) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>

    <div class="filters__row">
        <label class="field">
            <span class="field__label"><?= e(t('Başlangıç')) ?></span>
            <input type="date" name="start" value="<?= e($isCustom ? $range['start'] : '') ?>" max="<?= e($today) ?>">
            <?php if (!empty($rangeErrors['start'])): ?>
                <span class="field__error"><?= e($rangeErrors['start']) ?></span>
            <?php endif; ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Bitiş')) ?></span>
            <input type="date" name="end" value="<?= e($isCustom ? $range['end'] : '') ?>">
            <?php if (!empty($rangeErrors['end'])): ?>
                <span class="field__error"><?= e($rangeErrors['end']) ?></span>
            <?php endif; ?>
        </label>
    </div>

    <span class="field__hint">
        <?= e(sprintf(t('Özel aralık en fazla %d gün olabilir.'), $maxRangeDays)) ?>
        <?= e(t('Tarihler Türkiye saatiyle (Europe/Istanbul) değerlendirilir.')) ?>
    </span>

    <button type="submit"><?= e(t('Uygula')) ?></button>
</form>

<?php if ($rangeErrors): ?>
    <div class="alert"><?= e(t('Seçilen aralık geçersiz olduğu için bu ay gösteriliyor.')) ?></div>
<?php endif; ?>

<div class="card">
    <div class="row-between">
        <span class="list__title"><?= e($range['label']) ?></span>
        <span class="chip"><?= e((string) $range['days']) ?> <?= e(t('gün')) ?></span>
    </div>
</div>

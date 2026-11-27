<?php

/**
 * Olcum formu (create + edit ortak).
 *
 * Formda user_id YOKTUR; sahiplik her zaman Auth::id() ile belirlenir.
 * measurement_date bir business date'tir; gelecek tarih backend'de reddedilir.
 * Tum olcum alanlari opsiyoneldir ama en az biri dolu olmalidir.
 *
 * @var string     $csrf
 * @var string     $action
 * @var string     $today
 * @var array      $errors
 * @var array      $old
 * @var array|null $record
 */

use App\Services\MeasurementService;

$record = $record ?? null;

$value = function (string $key, $default = '') use ($old, $record) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }

    if ($record !== null && array_key_exists($key, $record) && $record[$key] !== null) {
        // REAL degerler formda sade gosterilir (84.000000 degil 84).
        return in_array($key, array_keys(MeasurementService::FIELDS), true)
            ? format_number($record[$key])
            : $record[$key];
    }

    return $default;
};

$error = function (string $key) use ($errors) {
    if (empty($errors[$key])) {
        return '';
    }

    return '<span class="field__error">' . e($errors[$key]) . '</span>';
};

/** Mobil UX: alanlar mantikli gruplara ayrilir. */
$groups = [
    t('Genel') => ['weight', 'body_fat', 'muscle_mass'],
    t('Çevre Ölçüleri') => ['chest', 'waist', 'hip', 'arm', 'leg'],
];
?>
<?php if (!empty($errors['general'])): ?>
    <div class="alert"><?= e($errors['general']) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url($action)) ?>" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

    <div class="card stack">
        <h2 class="card__title"><?= e(t('Tarih')) ?></h2>

        <label class="field">
            <span class="field__label"><?= e(t('Ölçüm tarihi')) ?></span>
            <input type="date" name="measurement_date" max="<?= e($today) ?>"
                   value="<?= e((string) $value('measurement_date', $today)) ?>" required>
            <span class="field__hint"><?= e(t('Gelecek tarihli ölçüm kaydedilemez.')) ?></span>
            <?= $error('measurement_date') ?>
        </label>
    </div>

    <?php foreach ($groups as $groupTitle => $fields): ?>
        <div class="card stack">
            <h2 class="card__title"><?= e($groupTitle) ?></h2>

            <?php foreach ($fields as $field): ?>
                <?php $rules = MeasurementService::FIELDS[$field]; ?>
                <label class="field">
                    <span class="field__label">
                        <?= e(t($rules['label'])) ?> (<?= e($rules['unit']) ?>)
                    </span>
                    <input type="number" name="<?= e($field) ?>" step="0.1"
                           min="<?= e((string) $rules['min']) ?>" max="<?= e((string) $rules['max']) ?>"
                           value="<?= e((string) $value($field)) ?>">
                    <?= $error($field) ?>
                </label>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

    <div class="card stack">
        <h2 class="card__title"><?= e(t('Not')) ?></h2>

        <label class="field">
            <span class="field__label"><?= e(t('Not')) ?></span>
            <textarea name="notes" rows="3"
                      maxlength="<?= e((string) MeasurementService::MAX_NOTES) ?>"><?= e((string) $value('notes')) ?></textarea>
            <?= $error('notes') ?>
        </label>

        <span class="field__hint"><?= e(t('Tüm alanları doldurmak zorunda değilsiniz; en az bir ölçüm alanı yeterlidir.')) ?></span>
    </div>

    <button type="submit"><?= $record === null ? t('Ölçümü Kaydet') : t('Değişiklikleri Kaydet') ?></button>
</form>

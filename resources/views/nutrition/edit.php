<?php

/**
 * Gunluk beslenme kaydi formu (tek gun = tek kayit, kontrollu UPSERT).
 *
 * Formda user_id YOKTUR; sahiplik her zaman Auth::id() ile belirlenir.
 * Tarih bir business date'tir; gelecek tarih backend'de reddedilir.
 *
 * @var array  $day    NutritionService::dayView() cikti (form varsayilanlari)
 * @var string $date
 * @var string $csrf
 * @var array  $errors
 * @var array  $old
 */

$value = function (string $key, $default = '') use ($old, $day) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }

    return $day[$key] ?? $default;
};

$error = function (string $key) use ($errors) {
    if (empty($errors[$key])) {
        return '';
    }

    return '<span class="field__error">' . e($errors[$key]) . '</span>';
};
?>
<div class="page">
    <?php if (!empty($errors['general'])): ?>
        <div class="alert"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="row-between">
            <span class="list__title"><?= e(calendar_long_date($date)) ?></span>
            <?php if (!$day['has_record']): ?>
                <span class="chip"><?= e(t('Yeni kayıt')) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <form method="post" action="<?= e(url('/nutrition')) ?>" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="date" value="<?= e($date) ?>">

        <div class="card stack">
            <h2 class="card__title"><?= e(t('Kalori')) ?></h2>

            <label class="field">
                <span class="field__label"><?= e(t('Kalori hedefi (kcal)')) ?></span>
                <input type="number" name="calorie_target" min="0" step="1"
                       max="<?= e((string) App\Services\NutritionService::MAX_CALORIES) ?>"
                       value="<?= e((string) $value('calorie_target')) ?>">
                <span class="field__hint"><?= e(t('Bu gün için kaydedilir; profil hedefiniz sonradan değişse bile geçmiş gün etkilenmez.')) ?></span>
                <?= $error('calorie_target') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Tüketilen kalori (kcal)')) ?></span>
                <input type="number" name="calorie_consumed" min="0" step="1"
                       max="<?= e((string) App\Services\NutritionService::MAX_CALORIES) ?>"
                       value="<?= e((string) $value('calorie_consumed')) ?>">
                <?= $error('calorie_consumed') ?>
            </label>
        </div>

        <div class="card stack">
            <h2 class="card__title"><?= e(t('Makrolar')) ?></h2>

            <label class="field">
                <span class="field__label">Protein (g)</span>
                <input type="number" name="protein" min="0" step="0.1"
                       max="<?= e((string) App\Services\NutritionService::MAX_MACRO_GRAMS) ?>"
                       value="<?= e(format_number($value('protein', 0))) ?>">
                <?= $error('protein') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Karbonhidrat (g)')) ?></span>
                <input type="number" name="carbohydrate" min="0" step="0.1"
                       max="<?= e((string) App\Services\NutritionService::MAX_MACRO_GRAMS) ?>"
                       value="<?= e(format_number($value('carbohydrate', 0))) ?>">
                <?= $error('carbohydrate') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Yağ (g)')) ?></span>
                <input type="number" name="fat" min="0" step="0.1"
                       max="<?= e((string) App\Services\NutritionService::MAX_MACRO_GRAMS) ?>"
                       value="<?= e(format_number($value('fat', 0))) ?>">
                <?= $error('fat') ?>
            </label>
        </div>

        <div class="card stack">
            <h2 class="card__title"><?= e(t('Su ve Not')) ?></h2>

            <label class="field">
                <span class="field__label"><?= e(t('Su (ml)')) ?></span>
                <input type="number" name="water_ml" min="0" step="50"
                       max="<?= e((string) App\Services\NutritionService::MAX_WATER_ML) ?>"
                       value="<?= e((string) $value('water_ml')) ?>">
                <?= $error('water_ml') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Not')) ?></span>
                <textarea name="notes" rows="3"
                          maxlength="<?= e((string) App\Services\NutritionService::MAX_NOTES) ?>"><?= e((string) $value('notes')) ?></textarea>
                <?= $error('notes') ?>
            </label>
        </div>

        <?= $error('date') ?>

        <button type="submit"><?= e(t('Kaydet')) ?></button>
    </form>
</div>

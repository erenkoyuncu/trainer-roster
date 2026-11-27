<?php

/**
 * Kisisel etkinlik formu (create + edit ortak).
 *
 * user_id formda YOKTUR; sahiplik her zaman Auth::id() uzerinden belirlenir.
 * datetime-local degerleri Europe/Istanbul'dur, kayitta UTC'ye cevrilir.
 *
 * @var string     $csrf
 * @var string     $action
 * @var array      $errors
 * @var array      $old
 * @var array|null $event
 */

$event = $event ?? null;

$value = function (string $key, $default = '') use ($old, $event) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }

    if ($event !== null && array_key_exists($key, $event) && $event[$key] !== null) {
        return $event[$key];
    }

    return $default;
};

// Zaman alanlari DB'de UTC; input'a local basilir.
$timeValue = function (string $key) use ($old, $event) {
    if (array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    if ($event !== null && !empty($event[$key])) {
        return utc_to_input($event[$key]);
    }

    return '';
};

$error = function (string $key) use ($errors) {
    if (empty($errors[$key])) {
        return '';
    }

    return '<span class="field__error">' . e($errors[$key]) . '</span>';
};

$types = [
    'personal' => t('Kişisel'),
    'workout' => t('Antrenman'),
    'measurement' => t('Ölçüm'),
    'reminder' => t('Hatırlatma'),
    'other' => t('Diğer'),
];
?>
<?php if (!empty($errors['general'])): ?>
    <div class="alert"><?= e($errors['general']) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url($action)) ?>" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

    <div class="card stack">
        <h2 class="card__title"><?= e(t('Etkinlik Bilgileri')) ?></h2>

        <label class="field">
            <span class="field__label"><?= e(t('Başlık')) ?></span>
            <input type="text" name="title" maxlength="120" value="<?= e($value('title')) ?>" required>
            <?= $error('title') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Tür')) ?></span>
            <select name="event_type">
                <?php foreach ($types as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= (string) $value('event_type', 'personal') === $key ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= $error('event_type') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Başlangıç')) ?></span>
            <input type="datetime-local" name="start_at" value="<?= e($timeValue('start_at')) ?>" required>
            <?= $error('start_at') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Bitiş')) ?> <span class="field__hint"><?= e(t('(isteğe bağlı)')) ?></span></span>
            <input type="datetime-local" name="end_at" value="<?= e($timeValue('end_at')) ?>">
            <?= $error('end_at') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Hatırlatma')) ?> <span class="field__hint"><?= e(t('(isteğe bağlı)')) ?></span></span>
            <input type="datetime-local" name="reminder_at" value="<?= e($timeValue('reminder_at')) ?>">
            <span class="field__hint"><?= e(t('Etkinlik başlangıcından sonra olamaz. Hatırlatma zamanı kaydedilir; bildirim gönderimi mobil uygulama sürümünde etkinleştirilecektir.')) ?></span>
            <?= $error('reminder_at') ?>
        </label>

        <span class="field__hint"><?= e(t('Saatler Türkiye saatiyle (Europe/Istanbul) girilir.')) ?></span>

        <label class="field">
            <span class="field__label"><?= e(t('Açıklama')) ?></span>
            <textarea name="description" rows="3"><?= e($value('description')) ?></textarea>
            <?= $error('description') ?>
        </label>

        <?php if ($event !== null): ?>
            <label class="field">
                <span class="field__label"><?= e(t('Durum')) ?></span>
                <select name="status">
                    <?php foreach (['active' => t('Aktif'), 'completed' => t('Tamamlandı'), 'cancelled' => t('İptal')] as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= (string) $value('status', 'active') === $key ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= $error('status') ?>
            </label>
        <?php endif; ?>
    </div>

    <button type="submit"><?= $event === null ? t('Etkinliği Oluştur') : t('Değişiklikleri Kaydet') ?></button>
</form>

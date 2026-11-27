<?php

/**
 * Ders formu (create + edit ortak).
 *
 * Trainer alani:
 *   - admin  : select (aktif egitmenler)
 *   - trainer: kendi hesabi, degistirilemez (readonly gosterim)
 * Trainer ID her durumda backend'de yeniden belirlenir; client degeri
 * trainer icin tamamen yoksayilir (LessonService::resolveTrainerId).
 *
 * datetime-local degerleri Europe/Istanbul'dur; kayitta UTC'ye cevrilir.
 *
 * @var string      $csrf
 * @var string      $action
 * @var array       $currentUser
 * @var array       $trainers
 * @var array       $privateMembers
 * @var array       $errors
 * @var array       $old
 * @var array|null  $lesson
 */

$lesson = $lesson ?? null;
$privateMembers = $privateMembers ?? [];

$value = function (string $key, $default = '') use ($old, $lesson) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }

    if ($lesson !== null && array_key_exists($key, $lesson) && $lesson[$key] !== null) {
        return $lesson[$key];
    }

    return $default;
};

// Zaman alanlari DB'de UTC; input'a local olarak basilir.
$timeValue = function (string $key) use ($old, $lesson) {
    if (array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    if ($lesson !== null && !empty($lesson[$key])) {
        return utc_to_input($lesson[$key]);
    }

    return '';
};

$error = function (string $key) use ($errors) {
    if (empty($errors[$key])) {
        return '';
    }

    return '<span class="field__error">' . e($errors[$key]) . '</span>';
};

$currentType = (string) $value('lesson_type', 'group');
$isAdmin = $currentUser['role'] === 'admin';
?>
<?php if (!empty($errors['general'])): ?>
    <div class="alert"><?= e($errors['general']) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url($action)) ?>" class="form" data-lesson-form>
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

    <div class="card stack">
        <h2 class="card__title"><?= e(t('Ders Bilgileri')) ?></h2>

        <label class="field">
            <span class="field__label"><?= e(t('Ders adı')) ?></span>
            <input type="text" name="title" maxlength="120" value="<?= e($value('title')) ?>" required>
            <?= $error('title') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Ders tipi')) ?></span>
            <select name="lesson_type" data-lesson-type>
                <?php foreach (['group' => t('Grup dersi'), 'private' => t('Özel ders')] as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $currentType === $key ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= $error('lesson_type') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Eğitmen')) ?></span>
            <?php if ($isAdmin): ?>
                <select name="trainer_id" required>
                    <option value=""><?= e(t('Seçiniz')) ?></option>
                    <?php foreach ($trainers as $trainer): ?>
                        <option value="<?= e((string) $trainer['id']) ?>"
                            <?= (string) $value('trainer_id') === (string) $trainer['id'] ? 'selected' : '' ?>>
                            <?= e($trainer['first_name'] . ' ' . $trainer['last_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php else: ?>
                <input type="text"
                       value="<?= e($currentUser['first_name'] . ' ' . $currentUser['last_name']) ?>"
                       readonly disabled>
                <span class="field__hint"><?= e(t('Ders kendi hesabınıza kaydedilir.')) ?></span>
            <?php endif; ?>
            <?= $error('trainer_id') ?>
        </label>

        <div class="filters__row">
            <label class="field">
                <span class="field__label"><?= e(t('Başlangıç')) ?></span>
                <input type="datetime-local" name="start_at" value="<?= e($timeValue('start_at')) ?>" required>
                <?= $error('start_at') ?>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Bitiş')) ?></span>
                <input type="datetime-local" name="end_at" value="<?= e($timeValue('end_at')) ?>" required>
                <?= $error('end_at') ?>
            </label>
        </div>
        <span class="field__hint"><?= e(t('Saatler Türkiye saatiyle (Europe/Istanbul) girilir.')) ?></span>

        <label class="field" data-capacity-field <?= $currentType === 'private' ? 'hidden' : '' ?>>
            <span class="field__label"><?= e(t('Kapasite')) ?></span>
            <input type="number" name="capacity" min="2" step="1" value="<?= e($value('capacity', '10')) ?>">
            <span class="field__hint"><?= e(t('Grup dersinde en az 2 olmalıdır. Özel derste kapasite her zaman 1\'dir.')) ?></span>
            <?= $error('capacity') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Açıklama')) ?></span>
            <textarea name="description" rows="3"><?= e($value('description')) ?></textarea>
            <?= $error('description') ?>
        </label>

        <label class="field">
            <span class="field__label"><?= e(t('Durum')) ?></span>
            <select name="status">
                <?php foreach (($lesson['status'] ?? null) === 'cancelled' ? ['cancelled' => t('İptal')] : ['active' => t('Aktif'), 'cancelled' => t('İptal'), 'completed' => t('Tamamlandı')] as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= (string) (($lesson['status'] ?? null) === 'cancelled' ? 'cancelled' : $value('status', 'active')) === $key ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= $error('status') ?>
        </label>
    </div>

    <?php if ($lesson === null && $privateMembers): ?>
        <div class="card stack" data-private-only <?= $currentType === 'private' ? '' : 'hidden' ?>>
            <h2 class="card__title"><?= e(t('Özel Ders Üyesi')) ?></h2>
            <p class="muted"><?= e(t('İsteğe bağlı. Ders ile birlikte tek işlemde kaydedilir.')) ?></p>

            <label class="field">
                <span class="field__label"><?= e(t('Üye')) ?></span>
                <select name="member_id">
                    <option value=""><?= e(t('Sonra ekleyeceğim')) ?></option>
                    <?php foreach ($privateMembers as $member): ?>
                        <option value="<?= e((string) $member['id']) ?>"
                            <?= (string) $value('member_id') === (string) $member['id'] ? 'selected' : '' ?>>
                            <?= e($member['first_name'] . ' ' . $member['last_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= $error('member_id') ?>
            </label>
        </div>
    <?php endif; ?>

    <button type="submit"><?= $lesson === null ? t('Dersi Oluştur') : t('Değişiklikleri Kaydet') ?></button>
</form>
